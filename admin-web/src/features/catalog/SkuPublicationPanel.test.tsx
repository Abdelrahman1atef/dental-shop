import {
  cleanup,
  fireEvent,
  render,
  screen,
  waitFor,
} from "@testing-library/react";
import { http, HttpResponse } from "msw";
import { afterEach, expect, it, vi } from "vitest";
import { localization } from "@/core/localization";
import { server } from "@/test/setup";
import type { Sku } from "./catalogApi";
import { SkuPublicationPanel } from "./SkuPublicationPanel";

afterEach(() => {
  cleanup();
  vi.restoreAllMocks();
});

const ID = "01ARZ3NDEKTSV4RRFFQ69G5FAV";
const TAG = `"sku-${ID}-v1"`;

const sku = (overrides: Partial<Sku> = {}): Sku =>
  ({
    id: ID,
    sku_code: "PUBLISH-ME",
    category_id: "1",
    product_group_id: null,
    option_values: [],
    name_ar: "صنف",
    name_en: "SKU",
    description_ar: null,
    description_en: null,
    brand: null,
    shade: null,
    pack_variant: "Single",
    pack_units: null,
    tracking_mode: "batch",
    expiry_required: true,
    min_remaining_days: null,
    low_stock_threshold: null,
    near_expiry_days: null,
    publication_status: "draft",
    current_price: "100.00",
    currency: "EGP",
    version: 1,
    images: [
      {
        id: "92",
        alt_ar: null,
        alt_en: "Existing",
        sort_order: 0,
        url: "/media/92.png",
      },
    ],
    documents: [],
    ...overrides,
  }) as Sku;

const bothSteps = {
  read_operations: ["F02-API-026"],
  write_operations: ["F02-API-015", "F02-API-016"],
};

it("sends a draft for review with its version tag and one idempotency key", async () => {
  await localization.changeLanguage("en");
  const seen: Array<{
    key: string | null;
    etag: string | null;
    body: string;
  }> = [];
  server.use(
    http.post(
      `*/api/v1/admin/skus/${ID}/submit-review`,
      async ({ request }) => {
        seen.push({
          key: request.headers.get("Idempotency-Key"),
          etag: request.headers.get("If-Match"),
          body: await request.text(),
        });
        return HttpResponse.json(
          {
            status: true,
            message: "",
            data: sku({ publication_status: "review", version: 2 }),
          },
          { status: 200, headers: { ETag: `"sku-${ID}-v2"` } },
        );
      },
    ),
  );
  const onPublished = vi.fn(async () => undefined);
  render(
    <SkuPublicationPanel
      sku={sku()}
      etag={TAG}
      access={bothSteps}
      onPublished={onPublished}
    />,
  );
  fireEvent.click(screen.getByRole("button", { name: "Send for review" }));
  await screen.findByText("Sent for review.");
  expect(seen).toHaveLength(1);
  expect(seen[0].etag).toBe(TAG);
  expect(seen[0].key).toMatch(
    /^[0-9a-f]{8}-[0-9a-f]{4}-4[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/,
  );
  // The server refuses a body on this step, so the panel sends none.
  expect(seen[0].body).toBe("");
  expect(onPublished).toHaveBeenCalledWith(
    expect.objectContaining({ publication_status: "review", version: 2 }),
    `"sku-${ID}-v2"`,
  );
});

it("publishes a reviewed product with the reason the reader gave", async () => {
  await localization.changeLanguage("en");
  const bodies: unknown[] = [];
  server.use(
    http.post(`*/api/v1/admin/skus/${ID}/publish`, async ({ request }) => {
      bodies.push(await request.json());
      return HttpResponse.json(
        {
          status: true,
          message: "",
          data: sku({ publication_status: "published", version: 3 }),
        },
        { status: 200, headers: { ETag: `"sku-${ID}-v3"` } },
      );
    }),
  );
  const onPublished = vi.fn(async () => undefined);
  render(
    <SkuPublicationPanel
      sku={sku({ publication_status: "review", version: 2 })}
      etag={`"sku-${ID}-v2"`}
      access={bothSteps}
      onPublished={onPublished}
    />,
  );
  const publish = screen.getByRole("button", { name: "Publish" });
  // The contract needs a reason, so the button stays shut until there is one.
  expect((publish as HTMLButtonElement).disabled).toBe(true);
  fireEvent.change(screen.getByLabelText("Why it is ready to publish"), {
    target: { value: "price and photo checked" },
  });
  fireEvent.click(publish);
  await screen.findByText("Published.");
  expect(bodies).toEqual([{ reason: "price and photo checked" }]);
  expect(onPublished).toHaveBeenCalledWith(
    expect.objectContaining({ publication_status: "published" }),
    `"sku-${ID}-v3"`,
  );
});

it("does not offer a step the account cannot take, and says so in words", async () => {
  await localization.changeLanguage("en");
  const { rerender } = render(
    <SkuPublicationPanel
      sku={sku()}
      etag={TAG}
      access={{ read_operations: [], write_operations: [] }}
      onPublished={async () => undefined}
    />,
  );
  expect(screen.queryByRole("button", { name: "Send for review" })).toBeNull();
  expect(
    screen.getByText("This account cannot move a product to review."),
  ).not.toBeNull();

  rerender(
    <SkuPublicationPanel
      sku={sku({ publication_status: "review", version: 2 })}
      etag={`"sku-${ID}-v2"`}
      access={{ read_operations: [], write_operations: ["F02-API-015"] }}
      onPublished={async () => undefined}
    />,
  );
  expect(screen.queryByRole("button", { name: "Publish" })).toBeNull();
  expect(
    screen.getByText("This account cannot publish a product."),
  ).not.toBeNull();
});

it("keeps the step shut and names the verification when the proof is not fresh", async () => {
  await localization.changeLanguage("en");
  render(
    <SkuPublicationPanel
      sku={sku()}
      etag={TAG}
      access={bothSteps}
      freshProof={false}
      onPublished={async () => undefined}
    />,
  );
  expect(
    (
      screen.getByRole("button", {
        name: "Send for review",
      }) as HTMLButtonElement
    ).disabled,
  ).toBe(true);
  expect(
    screen.getByText("Verify again to send it for review."),
  ).not.toBeNull();
});

it("names the verification, not the permission, when the shell has blanked the grants for an expired proof", async () => {
  await localization.changeLanguage("en");
  // What the shell actually hands down when the fresh proof expires: the write grants are emptied, so the panel
  // cannot read the grant list to tell the two states apart and goes by the proof instead.
  render(
    <SkuPublicationPanel
      sku={sku()}
      etag={TAG}
      access={{ read_operations: ["F02-API-026"], write_operations: [] }}
      freshProof={false}
      onPublished={async () => undefined}
    />,
  );
  expect(
    screen.getByText("Verify again to send it for review."),
  ).not.toBeNull();
  expect(
    screen.queryByText("This account cannot move a product to review."),
  ).toBeNull();
});

it("says which condition the server refused, in words the reader can act on", async () => {
  await localization.changeLanguage("en");
  const cases = [
    {
      status: 409,
      code: "PRICE_NOT_APPROVED",
      text: "A product needs an approved price before this step.",
    },
    {
      status: 409,
      code: "IMAGE_REQUIRED",
      text: "Publishing needs at least one image.",
    },
    {
      status: 409,
      code: "INVALID_STATE_TRANSITION",
      text: "This product is not in the state this step needs. Reload it.",
    },
    {
      status: 412,
      code: "STALE",
      text: "This product changed. Reload it before trying again.",
    },
  ];
  for (const one of cases) {
    server.use(
      http.post(`*/api/v1/admin/skus/${ID}/submit-review`, () =>
        HttpResponse.json(
          { status: false, message: one.code, code: one.code, data: null },
          { status: one.status },
        ),
      ),
    );
    const view = render(
      <SkuPublicationPanel
        sku={sku()}
        etag={TAG}
        access={bothSteps}
        onPublished={async () => undefined}
      />,
    );
    fireEvent.click(screen.getByRole("button", { name: "Send for review" }));
    await screen.findByText(one.text);
    view.unmount();
  }
});

it("keeps the same idempotency key when the same step is retried after a failure", async () => {
  await localization.changeLanguage("en");
  const keys: Array<string | null> = [];
  let attempt = 0;
  server.use(
    http.post(`*/api/v1/admin/skus/${ID}/submit-review`, ({ request }) => {
      keys.push(request.headers.get("Idempotency-Key"));
      attempt++;
      if (attempt === 1)
        return HttpResponse.json(
          {
            status: false,
            message: "Server error",
            code: "SERVER_ERROR",
            data: null,
          },
          { status: 500 },
        );
      return HttpResponse.json(
        {
          status: true,
          message: "",
          data: sku({ publication_status: "review", version: 2 }),
        },
        { status: 200, headers: { ETag: `"sku-${ID}-v2"` } },
      );
    }),
  );
  render(
    <SkuPublicationPanel
      sku={sku()}
      etag={TAG}
      access={bothSteps}
      onPublished={async () => undefined}
    />,
  );
  fireEvent.click(screen.getByRole("button", { name: "Send for review" }));
  await screen.findByText("The step did not complete.");
  fireEvent.click(screen.getByRole("button", { name: "Send for review" }));
  await screen.findByText("Sent for review.");
  expect(keys).toHaveLength(2);
  expect(keys[0]).toBe(keys[1]);
});

it("says the outcome is unknown on a network failure, and the retry carries the same key", async () => {
  await localization.changeLanguage("en");
  const keys: Array<string | null> = [];
  let attempt = 0;
  server.use(
    http.post(`*/api/v1/admin/skus/${ID}/submit-review`, ({ request }) => {
      keys.push(request.headers.get("Idempotency-Key"));
      attempt++;
      if (attempt === 1) return HttpResponse.error();
      return HttpResponse.json(
        {
          status: true,
          message: "",
          data: sku({ publication_status: "review", version: 2 }),
        },
        { status: 200, headers: { ETag: `"sku-${ID}-v2"` } },
      );
    }),
  );
  render(
    <SkuPublicationPanel
      sku={sku()}
      etag={TAG}
      access={bothSteps}
      onPublished={async () => undefined}
    />,
  );
  fireEvent.click(screen.getByRole("button", { name: "Send for review" }));
  // Not "did not complete": the command is idempotent, so the honest answer is that we do not know.
  await screen.findByText(
    "Outcome unknown. Retry the same step: it carries the same key, so a repeat cannot publish twice.",
  );
  expect(screen.queryByText("The step did not complete.")).toBeNull();
  fireEvent.click(screen.getByRole("button", { name: "Send for review" }));
  await screen.findByText("Sent for review.");
  expect(keys).toHaveLength(2);
  expect(keys[0]).toBe(keys[1]);
});

it("gives a deleted product its own words, and asks the shell to re-read when a proof is stale", async () => {
  await localization.changeLanguage("en");
  server.use(
    http.post(`*/api/v1/admin/skus/${ID}/submit-review`, () =>
      HttpResponse.json(
        { status: false, message: "Missing", code: "NOT_FOUND", data: null },
        { status: 404 },
      ),
    ),
  );
  const view = render(
    <SkuPublicationPanel
      sku={sku()}
      etag={TAG}
      access={bothSteps}
      onPublished={async () => undefined}
    />,
  );
  fireEvent.click(screen.getByRole("button", { name: "Send for review" }));
  await screen.findByText(
    "This product no longer exists. It may have been deleted.",
  );
  expect(screen.queryByText("The step did not complete.")).toBeNull();
  view.unmount();

  server.use(
    http.post(`*/api/v1/admin/skus/${ID}/submit-review`, () =>
      HttpResponse.json(
        {
          status: false,
          message: "Verify",
          code: "MFA_REQUIRED",
          data: null,
        },
        { status: 401 },
      ),
    ),
  );
  const onAuthorizationFailure = vi.fn(async () => true);
  render(
    <SkuPublicationPanel
      sku={sku()}
      etag={TAG}
      access={bothSteps}
      onPublished={async () => undefined}
      onAuthorizationFailure={onAuthorizationFailure}
    />,
  );
  fireEvent.click(screen.getByRole("button", { name: "Send for review" }));
  await screen.findByText("Verify again to continue.");
  // Words alone left the button enabled; the shell has to re-read the session so the disabled state can appear.
  await waitFor(() => expect(onAuthorizationFailure).toHaveBeenCalledTimes(1));
});

it("does not claim the screen is current when the reload after the step fails", async () => {
  await localization.changeLanguage("en");
  server.use(
    http.post(`*/api/v1/admin/skus/${ID}/submit-review`, () =>
      HttpResponse.json(
        {
          status: true,
          message: "",
          data: sku({ publication_status: "review", version: 2 }),
        },
        { status: 200, headers: { ETag: `"sku-${ID}-v2"` } },
      ),
    ),
  );
  render(
    <SkuPublicationPanel
      sku={sku()}
      etag={TAG}
      access={bothSteps}
      onPublished={async () => {
        throw new Error("reload failed");
      }}
    />,
  );
  fireEvent.click(screen.getByRole("button", { name: "Send for review" }));
  await screen.findByText(
    "Done, but the product could not be reloaded. Reload it.",
  );
  expect(screen.queryByText("Sent for review.")).toBeNull();
});
