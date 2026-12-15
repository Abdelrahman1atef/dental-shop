import { readFileSync } from "node:fs";
import { join } from "node:path";
import { expect, it } from "vitest";
import type { z } from "zod";
import {
  deliveryCoverage,
  storefrontContentDocument,
  taxSetting,
} from "@/features/settings/settingsApi";
import { count } from "@/features/counts/countsApi";
import { landedCost } from "@/features/landedCosts/landedCostsApi";
import { pick, pickDetail } from "@/features/picking/pickingApi";
import { bundle } from "@/features/bundles/bundlesApi";
import { adminOrder, adminOrderDetail } from "@/features/orders/ordersApi";
import { skuStock } from "@/features/stock/stockApi";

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

it(
  "decodes every stock body the seeded server sends",
  decode("stock", skuStock),
);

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
 * The keys a recorded body carries that the schema does not declare, at every level.
 *
 * This is what replaced the `z.strictObject` these shapes used to be. Strictness at runtime turned an added server
 * field into a visible contract rejection - a screen broken by a backend change that widened the contract rather than
 * broke it - so the detection moved here, where it fails the build instead of the shop. The walk reads the schema's
 * own shape, so it stays correct when the shape changes, and it names the path (`lines.0.added`) so the failure says
 * which field is undeclared rather than only that one is. #306.
 */
function undeclaredKeys(
  schema: z.ZodType,
  value: unknown,
  path = "",
): string[] {
  const node = schema as unknown as {
    def: { type: string };
    unwrap?: () => z.ZodType;
    element?: z.ZodType;
    shape?: Record<string, z.ZodType>;
  };
  if (node.def.type === "nullable" || node.def.type === "optional")
    return undeclaredKeys(node.unwrap!(), value, path);
  if (node.def.type === "array") {
    if (!Array.isArray(value)) return [];
    return value.flatMap((item, index) =>
      undeclaredKeys(node.element!, item, `${path}.${index}`),
    );
  }
  if (
    node.def.type !== "object" ||
    value === null ||
    typeof value !== "object" ||
    Array.isArray(value)
  )
    return [];
  const shape = node.shape ?? {};
  const found: string[] = [];
  for (const [key, child] of Object.entries(value as Record<string, unknown>)) {
    const at = path ? `${path}.${key}` : key;
    if (!(key in shape)) {
      found.push(at);
      continue;
    }
    found.push(...undeclaredKeys(shape[key], child, at));
  }
  return found;
}

it("fails when the seeded picks bodies carry a key their schema does not declare", () => {
  for (const [shape, schema] of [
    ["picks", pick],
    ["picks_detail", pickDetail],
  ] as const) {
    for (const body of inventory[shape])
      expect(
        undeclaredKeys(schema, body),
        `the server sends a key ${shape} does not declare, and the screen would drop it`,
      ).toEqual([]);
  }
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
