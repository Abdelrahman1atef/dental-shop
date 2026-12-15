import { execFileSync } from "node:child_process";
import { expect, type APIRequestContext, type Page } from "@playwright/test";

/**
 * The admin journey: one door a later screen adds a step to.
 *
 * The "Buy one product end to end" job boots MySQL, Laravel and the storefront, and until now nothing in it touched the
 * admin app. This module is that path. It signs in through the console's own local sign-in, drives the real admin API
 * through the app's own Vite proxy with the Origin and CSRF headers the console really sends, and leaves the browser on
 * a screen so a caller can assert and photograph it.
 *
 * Every step is registered, and `expectEveryStepCalled()` fails the run when a registered step never ran, so a later
 * screen cannot add a step and have it silently skipped.
 */

const APP = "http://127.0.0.1:5174";

export type JourneyState = {
  orderId: string;
  pickId: string;
  evidenceId: string;
  shipmentId: string;
};

export type Journey = {
  page: Page;
  api: APIRequestContext;
  state: JourneyState;
  called: Set<StepName>;
  call: (
    method: "GET" | "POST",
    path: string,
    body?: unknown,
    headers?: Record<string, string>,
  ) => Promise<ApiAnswer>;
  step: (name: StepName) => Promise<void>;
};

type ApiAnswer = { status: number; data: unknown; etag: string | null };

export type StepName =
  | "signIn"
  | "newestOrder"
  | "pickPackValidate"
  | "stageHandover"
  | "dispatch"
  | "openShipments"
  | "openRefusedShipment";

const STEPS: Record<StepName, (journey: Journey) => Promise<void>> = {
  signIn: async ({ call }) => {
    const answer = await call("POST", "/api/v1/admin/auth/dev-login", {});
    expect(answer.status, "the local sign-in must issue a session").toBe(200);
  },

  newestOrder: async ({ call, state }) => {
    const answer = await call("GET", "/api/v1/admin/orders?per_page=5");
    expect(answer.status).toBe(200);
    const rows = (answer.data as { data: Array<{ id: string }> }).data;
    expect(
      rows.length,
      "the purchase must have left an order for the console to read",
    ).toBeGreaterThan(0);
    state.orderId = rows[0].id;
  },

  pickPackValidate: async ({ call, state }) => {
    const detail = await call("GET", `/api/v1/admin/orders/${state.orderId}`);
    const order = (
      detail.data as {
        data: {
          reservations: Array<{ id: string; quantity: number; status: string }>;
        };
      }
    ).data;
    const held = order.reservations.filter((hold) => hold.status === "held");
    expect(
      held.length,
      "the order must still hold its units when the pick is created",
    ).toBeGreaterThan(0);

    const created = await call(
      "POST",
      "/api/v1/admin/picks",
      {
        order_id: state.orderId,
        items: held.map((hold) => ({
          reservation_id: hold.id,
          quantity: hold.quantity,
        })),
      },
      { "If-Match": detail.etag ?? "" },
    );
    // F05-API-003 answers 201 for a new pick and 200 for a replay, so both are a created pick.
    expect([200, 201], "the pick must be created").toContain(created.status);
    state.pickId = (created.data as { data: { id: string } }).data.id;

    const packed = await call(
      "POST",
      `/api/v1/admin/picks/${state.pickId}/pack`,
      {},
      { "If-Match": created.etag ?? "" },
    );
    expect(packed.status, "the pick must pack").toBe(200);

    const validated = await call(
      "POST",
      `/api/v1/admin/picks/${state.pickId}/validate`,
      { reason: "end to end journey", evidence_id: null },
      { "If-Match": packed.etag ?? "" },
    );
    expect(validated.status, "the pick must validate").toBe(200);
  },

  stageHandover: async ({ api, call, state }) => {
    // The multipart staging path F14-API-034 leaves behind, through the same session as every other call: the stage is
    // bound to the session handle, so this and the dispatch must come from one browser context.
    const answer = await api.post(
      "/api/v1/admin/procurement-evidence/staging",
      {
        headers: {
          ...csrfHeaders(await cookie(api, "__Host-dental-admin-csrf")),
          // The staging route refuses with 400 unless this is exactly one v4 uuid, and the JSON calls carry one
          // through `call()`. The multipart call has to carry its own.
          "Idempotency-Key": crypto.randomUUID(),
        },
        multipart: {
          document_type: "dispatch_handover",
          file: {
            name: "handover.png",
            mimeType: "image/png",
            // A real 1x1 PNG. The first version of this was hand-typed hex that passed the magic-byte check and
            // failed the decoder, which is how the route's own `file` refusal was discovered.
            buffer: Buffer.from(
              "iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mP8z8BQDwAEhQGAhKmMIQAAAABJRU5ErkJggg==",
              "base64",
            ),
          },
        },
      },
    );
    const raw = await answer.text();
    // The status alone does not say which field the route refused, and the body is the only place it says so.
    expect(
      answer.status(),
      `the handover document must stage: ${answer.status()} ${raw}`,
    ).toBe(201);
    const body = JSON.parse(raw) as { data: { id: string } };
    state.evidenceId = body.data.id;
    expect(state.evidenceId).not.toBe("");
    // The call helper is not used for multipart; this keeps the shape honest for readers.
    void call;
  },

  dispatch: async ({ call, state }) => {
    const detail = await call("GET", `/api/v1/admin/orders/${state.orderId}`);
    const dispatched = await call(
      "POST",
      `/api/v1/admin/orders/${state.orderId}/dispatch`,
      {
        carrier_code: "aramex",
        carrier_reference: "JOURNEY-1",
        // F05-API-009 reads the moment with its zone on it: a local-looking "YYYY-MM-DD HH:MM:SS" is refused before the
        // carrier is looked at, and a moment in the future is refused too.
        handover_at: new Date().toISOString(),
        evidence_id: state.evidenceId,
      },
      { "If-Match": detail.etag ?? "" },
    );
    expect(dispatched.status, "the order must hand over").toBe(200);
    state.shipmentId = (dispatched.data as { data: { id: string } }).data.id;
  },

  openShipments: async ({ page }) => {
    await page.goto("/");
    // The console opens in Arabic and every assertion below is written in English, so the language is chosen here
    // rather than assumed. Nothing persists it, which is why the reload in the next step sets it again.
    await page.selectOption("#admin-language", "en");
    // One screen per address (#222): the shipments panel is at /shipments and the index is the identity screen, so
    // the sidebar item is the way in. Going through the link rather than the address is what proves the item leads to
    // a screen, which is the defect the table was written to end.
    await page.getByRole("link", { name: "Shipments", exact: true }).click();
    const panel = page.getByRole("region", { name: "Shipments" });
    await expect(panel).toBeVisible();
    await expect(
      panel.getByRole("button", { name: /ORD-/ }).first(),
    ).toBeVisible();
  },

  openRefusedShipment: async ({ page }) => {
    // The state the API cannot produce on purpose, manufactured here: F05-API-009 consumes the stage in the same
    // transaction, which is the guarantee #207 added. Flipping the stage back is what makes the refusal real rather
    // than mocked - the controller and the projection see a shipment whose document nothing consumed, and say so.
    await page.reload();
    await page.selectOption("#admin-language", "en");
    const row = page
      .getByRole("region", { name: "Shipments" })
      .getByRole("button", { name: /ORD-/ })
      .first();
    await expect(row).toBeVisible();
    await row.click();
    // What the refusal means, not what a working screen would show: the detail read answers 409 for a shipment whose
    // handover document its own handover never consumed, the panel says so in an alert, and the record is not drawn.
    // Asserting the absence is the half that matters - a step that only checked the alert would pass on a screen that
    // showed the alert and the detail article together, which is exactly the bug this refusal exists to prevent.
    await expect(
      page.getByRole("region", { name: "Shipments" }).getByRole("alert"),
    ).toContainText(
      "This shipment's handover document was not consumed by its own handover, so the record cannot be shown.",
    );
    await expect(row).toBeVisible();
    await expect(
      page.getByRole("article", { name: "Shipment detail" }),
    ).toHaveCount(0);
  },
};

export async function adminJourney(page: Page): Promise<Journey> {
  const api = page.context().request;
  const called = new Set<StepName>();
  const journey: Journey = {
    page,
    api,
    state: { orderId: "", pickId: "", evidenceId: "", shipmentId: "" },
    called,
    call: (method, path, body, headers) =>
      call(api, method, path, body, headers),
    step: async (name) => {
      called.add(name);
      await STEPS[name](journey);
    },
  };
  return journey;
}

/** Fails the run when a registered step was never called, so a step cannot be added and quietly skipped. */
export function expectEveryStepCalled(called: Set<StepName>): void {
  const missing = Object.keys(STEPS).filter(
    (name) => !called.has(name as StepName),
  );
  expect(missing, "a registered journey step never ran").toEqual([]);
}

/** The state flip that manufactures a refusal the API refuses to create. One row, one column. */
export function unconsumedStage(evidenceId: string): void {
  execFileSync(
    "php",
    [
      "artisan",
      "tinker",
      "--execute",
      `DB::table('procurement_evidence_staging')->where('evidence_id', ${Number(evidenceId)})` +
        `->update(['state' => 'staged', 'consumed_at' => null]);`,
    ],
    { cwd: "../backend", stdio: "inherit" },
  );
}

function csrfHeaders(token: string): Record<string, string> {
  return { Origin: APP, "X-Admin-CSRF": token, Accept: "application/json" };
}

async function cookie(api: APIRequestContext, name: string): Promise<string> {
  const cookies = await api.storageState();
  return cookies.cookies.find((entry) => entry.name === name)?.value ?? "";
}

async function call(
  api: APIRequestContext,
  method: "GET" | "POST",
  path: string,
  body?: unknown,
  headers: Record<string, string> = {},
): Promise<ApiAnswer> {
  const csrf = await cookie(api, "__Host-dental-admin-csrf");
  const answer = await api.fetch(path, {
    method,
    headers: {
      ...csrfHeaders(csrf),
      ...(method === "POST"
        ? {
            "Idempotency-Key": crypto.randomUUID(),
            "Content-Type": "application/json",
          }
        : {}),
      ...headers,
    },
    data: method === "POST" ? JSON.stringify(body ?? {}) : undefined,
  });
  const text = await answer.text();
  return {
    status: answer.status(),
    data: text === "" ? null : JSON.parse(text),
    etag: answer.headers()["etag"] ?? null,
  };
}
