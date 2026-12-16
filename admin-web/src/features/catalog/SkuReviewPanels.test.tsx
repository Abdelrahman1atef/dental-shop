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
import { sku as skuSchema, type Sku } from "./catalogApi";
import { CatalogPricePanel } from "./CatalogPricePanel";
import { SkuAxesPanel } from "./SkuAxesPanel";

afterEach(() => {
  cleanup();
  vi.restoreAllMocks();
});

async function english() {
  await localization.changeLanguage("en");
}

const id = "01ARZ3NDEKTSV4RRFFQ69G5FAV";

const sku = (over: Partial<Sku> = {}): Sku => ({
  id,
  sku_code: "GLV-NIT-M",
  category_id: "1",
  product_group_id: null,
  option_values: [],
  name_ar: "جوانتي",
  name_en: "Glove",
  description_ar: null,
  description_en: null,
  brand: null,
  shade: null,
  pack_variant: "box of 100",
  pack_units: null,
  tracking_mode: "untracked",
  expiry_required: false,
  min_remaining_days: null,
  low_stock_threshold: null,
  near_expiry_days: null,
  publication_status: "draft",
  current_price: "185.00",
  currency: "EGP",
  version: 2,
  images: [],
  documents: [],
  ...over,
});

const axis = {
  option_code: "size",
  option_name_ar: "المقاس",
  option_name_en: "Size",
  value_ar: "وسط",
  value_en: "Medium",
  sort_order: 0,
};

it("sends a catalogue price under the product's own tag, with its reason", async () => {
  await english();
  const seen: Array<{
    body: unknown;
    ifMatch: string | null;
    key: string | null;
  }> = [];
  server.use(
    http.patch(`*/api/v1/admin/skus/${id}/price`, async ({ request }) => {
      seen.push({
        body: await request.json(),
        ifMatch: request.headers.get("If-Match"),
        key: request.headers.get("Idempotency-Key"),
      });
      return HttpResponse.json(
        {
          status: true,
          message: "",
          data: {
            id,
            sku_code: "GLV-NIT-M",
            price: "199.00",
            previous_price: "185.00",
            compare_at_price: null,
            cost_basis: {
              method: "sellable_batch_weighted",
              unit_cost: "205.000000",
              below_cost: true,
            },
            reason: "pilot price",
            version: 3,
          },
        },
        { headers: { ETag: `"sku-${id}-v3"` } },
      );
    }),
  );

  render(
    <CatalogPricePanel
      sku={sku()}
      etag={`"sku-${id}-v2"`}
      onSaved={() => undefined}
    />,
  );

  fireEvent.change(screen.getByLabelText("New price"), {
    target: { value: "199.00" },
  });
  fireEvent.change(screen.getByLabelText("Reason (optional)"), {
    target: { value: "pilot price" },
  });
  fireEvent.click(screen.getByRole("button", { name: "Save price" }));

  await screen.findByText(/changed from/i);
  expect(seen).toHaveLength(1);
  expect(seen[0].body).toEqual({
    compare_at_price: null,
    price: "199.00",
    reason: "pilot price",
  });
  expect(seen[0].ifMatch).toBe(`"sku-${id}-v2"`);
  expect(seen[0].key).toMatch(/^[0-9a-f-]{36}$/i);
  expect(screen.getByText(/below the advisory cost/)).toBeTruthy();
  expect(screen.getByText("205.00 EGP")).toBeTruthy();
});

it("saves without a reason or known cost", async () => {
  await english();
  const bodies: unknown[] = [];
  server.use(
    http.patch(`*/api/v1/admin/skus/${id}/price`, async ({ request }) => {
      bodies.push(await request.json());
      return HttpResponse.json({
        status: true,
        message: "",
        data: {
          id,
          sku_code: "GLV-NIT-M",
          price: "199.00",
          previous_price: "185.00",
          compare_at_price: null,
          reason: null,
          version: 3,
          cost_basis: {
            method: "sellable_batch_weighted",
            unit_cost: null,
            below_cost: false,
          },
        },
      });
    }),
  );
  render(
    <CatalogPricePanel
      sku={sku()}
      etag={`"sku-${id}-v2"`}
      onSaved={() => undefined}
    />,
  );
  fireEvent.change(screen.getByLabelText("New price"), {
    target: { value: "199.00" },
  });
  fireEvent.click(screen.getByRole("button", { name: "Save price" }));
  await screen.findByText("Price saved.");
  expect(bodies).toEqual([{ price: "199.00", compare_at_price: null }]);
  expect(screen.getByText(/unavailable/i)).toBeTruthy();
});

it("keeps one key when the same price edit is retried", async () => {
  await english();
  const keys: Array<string | null> = [];
  server.use(
    http.patch(`*/api/v1/admin/skus/${id}/price`, ({ request }) => {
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
        {
          status: true,
          message: "",
          data: {
            id,
            sku_code: "GLV-NIT-M",
            price: "199.00",
            previous_price: "185.00",
            compare_at_price: null,
            cost_basis: {
              method: "sellable_batch_weighted",
              unit_cost: "205.000000",
              below_cost: true,
            },
            reason: "pilot price",
            version: 3,
          },
        },
        { headers: { ETag: `"sku-${id}-v3"` } },
      );
    }),
  );

  render(
    <CatalogPricePanel
      sku={sku()}
      etag={`"sku-${id}-v2"`}
      onSaved={() => undefined}
    />,
  );

  fireEvent.change(screen.getByLabelText("New price"), {
    target: { value: "199.00" },
  });
  fireEvent.change(screen.getByLabelText("Reason (optional)"), {
    target: { value: "pilot price" },
  });
  fireEvent.click(screen.getByRole("button", { name: "Save price" }));
  await screen.findByText(/could not be saved/i);
  fireEvent.click(screen.getByRole("button", { name: "Save price" }));

  await screen.findByText(/changed from/i);
  expect(keys).toHaveLength(2);
  expect(keys[0]).toBe(keys[1]);
});

it("shows the stored axes and sends them only when they changed", async () => {
  await english();
  const bodies: unknown[] = [];
  server.use(
    http.patch(`*/api/v1/admin/skus/${id}`, async ({ request }) => {
      bodies.push(await request.json());
      return HttpResponse.json(
        {
          status: true,
          message: "",
          data: sku({
            option_values: [{ ...axis, value_en: "Large" }],
            version: 3,
          }),
        },
        { headers: { ETag: `"sku-${id}-v3"` } },
      );
    }),
  );

  render(
    <SkuAxesPanel
      sku={sku({ option_values: [axis] })}
      etag={`"sku-${id}-v2"`}
      onSaved={() => undefined}
    />,
  );

  expect((screen.getByLabelText("value_en 0") as HTMLInputElement).value).toBe(
    "Medium",
  );
  // Nothing changed, so nothing is offered to send.
  expect(
    (screen.getByRole("button", { name: "Save axes" }) as HTMLButtonElement)
      .disabled,
  ).toBe(true);

  fireEvent.change(screen.getByLabelText("value_en 0"), {
    target: { value: "Large" },
  });
  fireEvent.click(screen.getByRole("button", { name: "Save axes" }));

  await screen.findByText(/axes saved/i);
  expect(bodies).toEqual([{ option_values: [{ ...axis, value_en: "Large" }] }]);
});

it("clears the axes with an explicit empty array", async () => {
  await english();
  const bodies: unknown[] = [];
  server.use(
    http.patch(`*/api/v1/admin/skus/${id}`, async ({ request }) => {
      bodies.push(await request.json());
      return HttpResponse.json(
        {
          status: true,
          message: "",
          data: sku({ option_values: [], version: 3 }),
        },
        { headers: { ETag: `"sku-${id}-v3"` } },
      );
    }),
  );

  render(
    <SkuAxesPanel
      sku={sku({ option_values: [axis] })}
      etag={`"sku-${id}-v2"`}
      onSaved={() => undefined}
    />,
  );

  fireEvent.click(screen.getByRole("button", { name: "Clear all axes" }));

  await waitFor(() => expect(bodies).toEqual([{ option_values: [] }]));
  expect(screen.getByText(/has no axes/i)).toBeTruthy();
});

it("refuses two axes that share a code", async () => {
  await english();
  let called = 0;
  server.use(
    http.patch(`*/api/v1/admin/skus/${id}`, () => {
      called += 1;
      return HttpResponse.json({ status: true, message: "", data: sku() });
    }),
  );

  render(
    <SkuAxesPanel
      sku={sku({ option_values: [axis] })}
      etag={`"sku-${id}-v2"`}
      onSaved={() => undefined}
    />,
  );

  fireEvent.click(screen.getByRole("button", { name: "Add an axis" }));
  fireEvent.change(screen.getByLabelText("option_code 1"), {
    target: { value: "size" },
  });
  fireEvent.change(screen.getByLabelText("option_name_ar 1"), {
    target: { value: "المقاس" },
  });
  fireEvent.change(screen.getByLabelText("option_name_en 1"), {
    target: { value: "Size" },
  });
  fireEvent.change(screen.getByLabelText("value_ar 1"), {
    target: { value: "كبير" },
  });
  fireEvent.change(screen.getByLabelText("value_en 1"), {
    target: { value: "Large" },
  });

  expect(screen.getByText(/share a code/i)).toBeTruthy();
  expect(
    (screen.getByRole("button", { name: "Save axes" }) as HTMLButtonElement)
      .disabled,
  ).toBe(true);
  expect(called).toBe(0);
});

it("treats the same axes in a different key order as unchanged", async () => {
  await english();
  let called = 0;
  server.use(
    http.patch(`*/api/v1/admin/skus/${id}`, () => {
      called += 1;
      return HttpResponse.json({ status: true, message: "", data: sku() });
    }),
  );

  // The same axis, with its fields arriving in a different order: serialising
  // would call this an edit and offer a save that changes nothing.
  const reordered = {
    value_en: axis.value_en,
    sort_order: axis.sort_order,
    option_name_en: axis.option_name_en,
    value_ar: axis.value_ar,
    option_code: axis.option_code,
    option_name_ar: axis.option_name_ar,
  };

  render(
    <SkuAxesPanel
      sku={sku({ option_values: [reordered] })}
      etag={`"sku-${id}-v2"`}
      onSaved={() => undefined}
    />,
  );

  expect(
    (screen.getByRole("button", { name: "Save axes" }) as HTMLButtonElement)
      .disabled,
  ).toBe(true);
  expect(called).toBe(0);
});

it("keeps a non-numeric order in the field and refuses to save it", async () => {
  await english();
  let called = 0;
  server.use(
    http.patch(`*/api/v1/admin/skus/${id}`, () => {
      called += 1;
      return HttpResponse.json({ status: true, message: "", data: sku() });
    }),
  );

  render(
    <SkuAxesPanel
      sku={sku({ option_values: [axis] })}
      etag={`"sku-${id}-v2"`}
      onSaved={() => undefined}
    />,
  );

  fireEvent.change(screen.getByLabelText("sort_order 0"), {
    target: { value: "first" },
  });

  // The typo stays where it was typed instead of becoming 0.
  expect(
    (screen.getByLabelText("sort_order 0") as HTMLInputElement).value,
  ).toBe("first");
  expect(screen.getByText(/has to be a whole number/i)).toBeTruthy();
  expect(
    (screen.getByRole("button", { name: "Save axes" }) as HTMLButtonElement)
      .disabled,
  ).toBe(true);
  expect(called).toBe(0);
});

/**
 * `compare_at_price` is `.optional()` in the schema and the server always sends it, so the only honest place to
 * exercise the tolerance is here: a body with the key absent, built by hand, with no server and no fixture.
 *
 * Both halves matter. A decoder that refused the absent key would reject a body the schema promised to accept, and a
 * panel that defaulted it would show a `0` or an empty string where a price belongs. The second is the failure mode a
 * decode-only test cannot see, because neither answer throws.
 */
it("reads an absent compare_at_price as an empty field, not as a default", async () => {
  await english();
  const present = sku();
  const withoutCompareAt: Record<string, unknown> = { ...present };
  delete withoutCompareAt.compare_at_price;

  expect(
    skuSchema.safeParse(withoutCompareAt).success,
    "the schema declares compare_at_price optional, so a body without it must decode",
  ).toBe(true);

  const { container } = render(
    <CatalogPricePanel
      sku={withoutCompareAt as unknown as Sku}
      etag={'"sku-' + id + '-v2"'}
      onSaved={() => undefined}
    />,
  );
  const field = container.querySelector(
    'input[name="compare_at_price"]',
  ) as HTMLInputElement | null;
  expect(field, "the compare-at field must be on the panel").not.toBeNull();
  expect(field?.value, "an absent price must read as nothing, not as 0").toBe(
    "",
  );
});
