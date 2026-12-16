import { cleanup, fireEvent, render, screen } from "@testing-library/react";
import { http, HttpResponse } from "msw";
import { afterEach, expect, it, vi } from "vitest";
import { localization } from "@/core/localization";
import { server } from "@/test/setup";
import { TaxSettingPanel } from "./TaxSettingPanel";

afterEach(() => {
  cleanup();
  vi.restoreAllMocks();
});

async function english() {
  await localization.changeLanguage("en");
}

const row = (over: Record<string, unknown> = {}) => ({
  label: "ضريبة القيمة المضافة",
  rate_percent: "14.00",
  note: "مسجلة يدويًا",
  recorded_manually: true,
  version: 1,
  updated_at: "2026-12-13T00:00:00.000000Z",
  ...over,
});

function servesTax(over: Record<string, unknown> = {}) {
  server.use(
    http.get("*/api/v1/admin/settings/tax", () =>
      HttpResponse.json(
        { status: true, message: "", data: row(over) },
        { headers: { ETag: `"v${over.version ?? 1}-tax-setting-v1"` } },
      ),
    ),
  );
}

it("writes the version's moment the way a person reads it, not as the API's string", async () => {
  await english();
  servesTax();
  render(<TaxSettingPanel />);

  const line = await screen.findByText(
    (_content, element) =>
      element?.tagName === "P" &&
      (element.textContent ?? "").includes("Version"),
  );

  expect(line.textContent).toContain("13 Dec 2026");
  expect(line.textContent).not.toContain("2026-12-13T00:00:00");
});

it("shows what the owner recorded, and saves it under the tag it was read with", async () => {
  await english();
  servesTax();
  const seen: Array<{
    body: unknown;
    ifMatch: string | null;
    key: string | null;
  }> = [];
  server.use(
    http.patch("*/api/v1/admin/settings/tax", async ({ request }) => {
      seen.push({
        body: await request.json(),
        ifMatch: request.headers.get("If-Match"),
        key: request.headers.get("Idempotency-Key"),
      });
      return HttpResponse.json(
        { status: true, message: "", data: row({ version: 2 }) },
        { headers: { ETag: '"v2-tax-setting-v1"' } },
      );
    }),
  );

  render(<TaxSettingPanel />);

  expect(await screen.findByDisplayValue("ضريبة القيمة المضافة")).toBeTruthy();
  expect(screen.getByDisplayValue("14.00")).toBeTruthy();

  fireEvent.change(screen.getByLabelText("Label"), {
    target: { value: "VAT" },
  });
  fireEvent.click(screen.getByRole("button", { name: "Save tax setting" }));

  expect(await screen.findByText(/tax setting saved/i)).toBeTruthy();
  expect(seen).toHaveLength(1);
  expect(seen[0].body).toEqual({
    label: "VAT",
    rate_percent: "14.00",
    note: "مسجلة يدويًا",
  });
  expect(seen[0].ifMatch).toBe('"v1-tax-setting-v1"');
  expect(seen[0].key).toMatch(/^[0-9a-f-]{36}$/i);
});

it("renders the seeded empty label, and keeps the save shut until one is typed", async () => {
  await english();
  // The migration seeds this row with an empty label on purpose, so the first thing an owner sees on a fresh
  // profile is a form with a blank label. The read schema used to require a non-empty one, which made the panel
  // throw on the server's own seeded state and render an error instead of a form: the owner could not record a
  // tax setting at all, and no write could repair it because the write needs the same non-empty label.
  servesTax({ label: "", rate_percent: null, note: null });

  render(<TaxSettingPanel />);

  expect(
    await screen.findByRole("heading", { name: "Tax" }),
    "the seeded empty label must render as a form, not as a load failure",
  ).toBeTruthy();
  expect(screen.queryByRole("alert")).toBeNull();
  const save = screen.getByRole("button", {
    name: "Save tax setting",
  }) as HTMLButtonElement;
  expect(
    save.disabled,
    "with no label there is nothing lawful to save, so the button stays shut",
  ).toBe(true);
});

it("refuses a rate that is not a percentage, and sends nothing", async () => {
  await english();
  servesTax();
  let called = 0;
  server.use(
    http.patch("*/api/v1/admin/settings/tax", () => {
      called += 1;
      return HttpResponse.json({ status: true, message: "", data: row() });
    }),
  );

  render(<TaxSettingPanel />);
  await screen.findByDisplayValue("14.00");

  fireEvent.change(screen.getByLabelText("Rate percent"), {
    target: { value: "14,5" },
  });

  expect(screen.getByText(/at most two decimals/i)).toBeTruthy();
  expect(
    (
      screen.getByRole("button", {
        name: "Save tax setting",
      }) as HTMLButtonElement
    ).disabled,
  ).toBe(true);
  expect(called).toBe(0);
});

it("says the setting changed elsewhere instead of pretending the save worked", async () => {
  await english();
  servesTax();
  server.use(
    http.patch("*/api/v1/admin/settings/tax", () =>
      HttpResponse.json(
        {
          status: false,
          message: "Conflict",
          code: "VERSION_CONFLICT",
          data: null,
        },
        { status: 412 },
      ),
    ),
  );

  render(<TaxSettingPanel />);
  await screen.findByDisplayValue("14.00");

  fireEvent.change(screen.getByLabelText("Label"), {
    target: { value: "VAT" },
  });
  fireEvent.click(screen.getByRole("button", { name: "Save tax setting" }));

  const alert = await screen.findByRole("alert");
  expect(alert.textContent).toMatch(/someone else changed/i);
  expect(screen.queryByText(/tax setting saved/i)).toBeNull();
});

it("keeps one key when the same edit is retried", async () => {
  await english();
  servesTax();
  const keys: Array<string | null> = [];
  server.use(
    http.patch("*/api/v1/admin/settings/tax", ({ request }) => {
      keys.push(request.headers.get("Idempotency-Key"));
      if (keys.length === 1) {
        return HttpResponse.json(
          {
            status: false,
            message: "boom",
            code: "INTERNAL_ERROR",
            data: null,
          },
          { status: 500 },
        );
      }
      return HttpResponse.json(
        { status: true, message: "", data: row({ version: 2 }) },
        { headers: { ETag: '"v2-tax-setting-v1"' } },
      );
    }),
  );

  render(<TaxSettingPanel />);
  await screen.findByDisplayValue("14.00");

  fireEvent.change(screen.getByLabelText("Label"), {
    target: { value: "VAT" },
  });
  fireEvent.click(screen.getByRole("button", { name: "Save tax setting" }));
  await screen.findByRole("alert");
  fireEvent.click(screen.getByRole("button", { name: "Save tax setting" }));
  await screen.findByText(/tax setting saved/i);

  expect(keys).toHaveLength(2);
  expect(keys[0]).toBe(keys[1]);
});

it("keeps the save shut when the read came back without a version", async () => {
  await english();
  // A read with no ETag: the write would be refused, so it is not offered.
  server.use(
    http.get("*/api/v1/admin/settings/tax", () =>
      HttpResponse.json({ status: true, message: "", data: row() }),
    ),
  );
  let called = 0;
  server.use(
    http.patch("*/api/v1/admin/settings/tax", () => {
      called += 1;
      return HttpResponse.json({ status: true, message: "", data: row() });
    }),
  );

  render(<TaxSettingPanel />);
  await screen.findByDisplayValue("14.00");

  expect(screen.getByText(/read without a version/i)).toBeTruthy();
  expect(
    (
      screen.getByRole("button", {
        name: "Save tax setting",
      }) as HTMLButtonElement
    ).disabled,
  ).toBe(true);

  fireEvent.click(screen.getByRole("button", { name: "Save tax setting" }));
  expect(called).toBe(0);
});
