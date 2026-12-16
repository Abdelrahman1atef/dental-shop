import { readFileSync } from "node:fs";
import { join } from "node:path";
import { expect, it } from "vitest";
import { z } from "zod";
import {
  deliveryCoverage,
  storefrontContentDocument,
  taxSetting,
} from "@/features/settings/settingsApi";
import { adjustment, count, lotOption } from "@/features/counts/countsApi";
import { landedCost } from "@/features/landedCosts/landedCostsApi";
import { pick, pickDetail } from "@/features/picking/pickingApi";
import { bundle } from "@/features/bundles/bundlesApi";
import { sku } from "@/features/catalog/catalogApi";
import { undeclaredKeys, widenEverywhere } from "./undeclaredKeys";
import { adminOrder, adminOrderDetail } from "@/features/orders/ordersApi";
import { skuStock } from "@/features/stock/stockApi";
import { paginated } from "@/core/api/client";

/**
 * The seeded half of the read inventory: the reads whose body only exists once the database holds rows.
 *
 * `adminReadInventory.json` covers the reads a projection can answer from a row the script builds. This file covers
 * the ones it cannot, and it is checked on the other side by `AdminReadInventoryMySqlTest`, which re-runs the same
 * projections against the seeded profile in the MySQL job and fails on any difference. So the two files are produced
 * by different jobs and each names its own evidence.
 *
 * The bodies here are the seed's, not a happy row written for the test. The tax setting ships with an empty label on
 * purpose, and that empty label is the shape a fixture written for the test would have missed.
 */
const inventory = JSON.parse(
  readFileSync(
    join(process.cwd(), "src/test/adminReadInventorySeeded.json"),
    "utf8",
  ),
) as Record<string, unknown[]>;

/** The shapes this file decodes, in the order the cases below name them. */
const covered = [
  "tax_setting",
  "storefront_text",
  "delivery_coverage",
  "stock",
  "admin_orders",
  "admin_orders_detail",
  "stock_counts",
  "stock_count_detail",
  "landed_costs",
  "landed_costs_by_line",
  "picks",
  "picks_detail",
  "bundles",
  "bundles_detail",
  "sku_detail",
  "stock_adjustments",
  "stock_adjustment_detail",
  "lot_options",
];

it("every seeded shape in the inventory has a decoder test here", () => {
  expect(
    Object.keys(inventory).sort(),
    "a shape was added to adminReadInventorySeeded.json and no panel schema is tested against it",
  ).toEqual([...covered].sort());
});

function decode(shape: string, schema: z.ZodType) {
  return () => {
    const bodies = inventory[shape];
    expect(bodies.length, `${shape} has no body to decode`).toBeGreaterThan(0);

    for (const [index, body] of bodies.entries()) {
      const parsed = schema.safeParse(body);
      expect(
        parsed.success,
        `${shape} body ${index} is one the panel cannot decode: ${JSON.stringify(
          parsed.success ? [] : parsed.error.issues,
        )}`,
      ).toBe(true);
    }
  };
}

it(
  "decodes every tax_setting body the seeded server sends",
  decode("tax_setting", taxSetting),
);

it(
  "decodes every storefront_text body the seeded server sends",
  decode("storefront_text", storefrontContentDocument),
);

it(
  "decodes every delivery_coverage body the seeded server sends",
  decode("delivery_coverage", deliveryCoverage),
);

/**
 * Both stock pages, whole bodies, because the envelope is what a consumer branches on.
 *
 * `availableBySku()` pages this endpoint and stops on `pagination.has_more`, so the shape that matters is not the row
 * but the pair of answers: page 1 must say there is more and page 2 must say there is not. The fixture is two recorded
 * answers from the seeded server, and `paginated(skuStock)` is the schema the panel itself uses, so this fails if the
 * envelope's keys move, if `has_more` stops agreeing with `current_page < last_page`, or if a page stops decoding.
 * A fixture that only recorded `false` would bless a read that answered `false` while a second page existed. #287
 */
it("decodes both stock pages the seeded server sends, envelope and all", () => {
  const pages = inventory.stock;
  expect(pages.length, "the stock shape is two pages").toBe(2);

  const parsed = pages.map((body) => paginated(skuStock).safeParse(body));
  for (const [index, result] of parsed.entries())
    expect(
      result.success,
      `stock page ${index + 1} is one the panel cannot decode: ${JSON.stringify(
        result.success ? [] : result.error.issues,
      )}`,
    ).toBe(true);

  const pagination = parsed.map((result) =>
    result.success ? result.data.pagination : null,
  );
  expect(pagination[0]?.has_more, "page 1 must say there is more").toBe(true);
  expect(pagination[1]?.has_more, "the last page must say there is not").toBe(
    false,
  );
  expect(pagination[0]?.total).toBe(pagination[1]?.total);
});

it(
  "decodes every admin_orders body the seeded server sends",
  decode("admin_orders", adminOrder),
);

it(
  "decodes every admin_orders_detail body the seeded server sends",
  decode("admin_orders_detail", adminOrderDetail),
);

it(
  "decodes every stock_counts body the seeded server sends",
  decode("stock_counts", count),
);

it(
  "decodes every stock_count_detail body the seeded server sends",
  decode("stock_count_detail", count),
);

it(
  "decodes every landed_costs body the seeded server sends",
  decode("landed_costs", landedCost),
);

it(
  "decodes every landed_costs_by_line body the seeded server sends",
  decode("landed_costs_by_line", landedCost),
);

/**
 * Every pinned shape, and the schema the panel decodes it with.
 *
 * `lot_options` is the one shape left out, and it has its own case below: `lotOption` is a deliberate subset, so a
 * body that sends more than the schema declares is the design rather than a defect, and `undeclaredKeys` would fail
 * on it forever. `stock` is the one shape whose recorded bodies are whole envelopes rather than rows, so it is paired
 * with the envelope schema the panel itself uses.
 */
const pinned: Array<[string, z.ZodType]> = [
  ["tax_setting", taxSetting],
  ["storefront_text", storefrontContentDocument],
  ["delivery_coverage", deliveryCoverage],
  ["stock", paginated(skuStock)],
  ["admin_orders", adminOrder],
  ["admin_orders_detail", adminOrderDetail],
  ["stock_counts", count],
  ["stock_count_detail", count],
  ["landed_costs", landedCost],
  ["landed_costs_by_line", landedCost],
  ["picks", pick],
  ["picks_detail", pickDetail],
  ["bundles", bundle],
  ["bundles_detail", bundle],
  ["sku_detail", sku],
  ["stock_adjustments", adjustment],
  ["stock_adjustment_detail", adjustment],
];

/**
 * The other direction from `decode()` above, over every pinned shape rather than only the picks (#288).
 *
 * A fixture over a lenient schema answers "did the fields we declared decode" and nothing more: `z.object` drops a
 * key it does not know, so a server that starts sending a field the panel never reads passes every case above. This
 * walks the recorded body against the schema's own shape at every level - through arrays and nested objects, which is
 * where the defect that started this line of work lived: the storefront's `link` key was missing inside
 * `payment_options[]`, not at the top of the body. A top-level-only check would have passed straight through it.
 *
 * It is a guard and not a fix: every pinned body passes today, and that is the point of saying so - what this adds is
 * a named failure the day a projection starts sending a field the panel does not declare, instead of a field that is
 * silently dropped in production.
 *
 * The walk throws on a schema type it cannot read (`undeclaredKeys`), so a `z.union` or `z.record` added to one of
 * these shapes fails here rather than returning a clean answer for a body it never read.
 */
it("no pinned body carries a key its schema does not declare, at any depth", () => {
  for (const [shape, schema] of pinned) {
    const bodies = inventory[shape];
    expect(
      bodies,
      `${shape} is pinned here and absent from the inventory`,
    ).toBeDefined();
    expect(bodies.length, `${shape} has no body to walk`).toBeGreaterThan(0);
    for (const [index, body] of bodies.entries())
      expect(
        undeclaredKeys(schema, body),
        `${shape} body ${index} carries a key its schema does not declare, so the panel drops it without a word`,
      ).toEqual([]);
  }
});

it("pins the keys the lot body carries and its schema does not declare", () => {
  // `lotOption` is a deliberate subset, so `undeclaredKeys` cannot be used here: it asserts the schema declares
  // everything the body sends, and this body sends more on purpose. The missing direction is the other one - a body
  // that gains or loses a key must fail here rather than as an unexplained byte diff in the MySQL job. Eight of the
  // nineteen keys are declared and validated by the decoder (five at the top, three inside `stock`); these two lists
  // are the other eleven, which nothing else checks.
  for (const body of inventory.lot_options) {
    expect(
      Object.keys(body as Record<string, unknown>).sort(),
      "the lot body's top-level keys moved",
    ).toEqual([
      "block_reason",
      "blocked",
      "expiry_date",
      "id",
      "internal_code",
      "manufactured_date",
      "manufacturer_lot",
      "sku_id",
      "stock",
      "version",
    ]);
    expect(
      Object.keys((body as { stock: Record<string, unknown> }).stock).sort(),
      "the keys inside the lot body's stock moved",
    ).toEqual([
      "available_qty",
      "blocked_qty",
      "id",
      "lot_id",
      "physical_qty",
      "quarantine_qty",
      "released_qty",
      "reserved_qty",
      "version",
    ]);
  }
});

it("fails when the seeded SKU bodies carry a key their schema does not declare", () => {
  // #307's walk, applied to the shape this slice adds. `sku` is a `z.strictObject`, so the decoder already refuses an
  // added key; what the walk adds is a failure that names the path (`images.0.caption`) and the same detection applied
  // to every shape rather than only where a shape happens to be strict. Both bodies are walked, so a key in the narrow
  // one alone is reported too.
  for (const body of inventory.sku_detail)
    expect(
      undeclaredKeys(sku, body),
      "the server sends a key sku_detail does not declare, and the screen would drop it",
    ).toEqual([]);
});

it("sees an added key at the top level and inside a line", () => {
  const summaryBody = inventory.picks[0] as Record<string, unknown>;
  expect(undeclaredKeys(pick, { ...summaryBody, added: 1 })).toEqual(["added"]);

  const detailBody = inventory.picks_detail[1] as {
    lines: Record<string, unknown>[];
  } & Record<string, unknown>;
  expect(
    undeclaredKeys(pickDetail, {
      ...detailBody,
      lines: [{ ...detailBody.lines[0], added: 1 }],
    }),
  ).toEqual(["lines.0.added"]);
});

it("refuses to walk a shape it does not handle instead of reporting it clean", () => {
  const union = z.union([z.string(), z.number()]);
  expect(() => undeclaredKeys(union, "x")).toThrow(
    /undeclaredKeys cannot walk a "union" shape/,
  );
  const tuple = z.tuple([z.string()]);
  expect(() => undeclaredKeys(tuple, ["x"])).toThrow(/cannot walk a "tuple"/);
  const record = z.record(z.string(), z.string());
  expect(() => undeclaredKeys(record, { a: "x" })).toThrow(
    /cannot walk a "record"/,
  );
  const wrapped = z.object({ outer: z.union([z.string(), z.number()]) });
  expect(() => undeclaredKeys(wrapped, { outer: "x" })).toThrow(
    /cannot walk a "union" shape at outer/,
  );
});

/**
 * The asymmetry on every pinned shape in this half: a key the schema does not declare is stripped, not refused, and the
 * walk names it so CI fails instead of the screen (#288, #290).
 *
 * `lot_options` is not in `pinned` because `lotOption` is a deliberate subset, so an added key is the design there
 * rather than drift; its own case above pins the key set by hand.
 */
it("accepts a key the shape does not declare, and names it in the walk", () => {
  for (const [shape, schema] of pinned) {
    const body = inventory[shape][0] as Record<string, unknown>;
    // Every object in the body gets the key, not only the root: a strict object nested inside a tolerant read is
    // invisible to a root-only widening, and it takes the screen down the same way (#344).
    const widened = widenEverywhere(body) as Record<string, unknown>;
    expect(
      schema.safeParse(widened).success,
      `${shape} refuses a key it does not declare, so one server addition takes the screen down`,
    ).toBe(true);
    expect(
      undeclaredKeys(schema, widened),
      `${shape} does not name the added key, so the drift would go unreported`,
    ).toContain("added_by_the_server");
  }
});

it("decodes every picks body the seeded server sends", decode("picks", pick));

it(
  "decodes every picks_detail body the seeded server sends",
  decode("picks_detail", pickDetail),
);

it(
  "decodes every bundles body the seeded server sends",
  decode("bundles", bundle),
);

it(
  "decodes every bundles_detail body the seeded server sends",
  decode("bundles_detail", bundle),
);

it(
  "decodes every sku_detail body the seeded server sends",
  decode("sku_detail", sku),
);

it(
  "decodes every stock_adjustments body the seeded server sends",
  decode("stock_adjustments", adjustment),
);

it(
  "decodes every stock_adjustment_detail body the seeded server sends",
  decode("stock_adjustment_detail", adjustment),
);

it(
  "decodes every lot_options body the seeded server sends",
  decode("lot_options", lotOption),
);
