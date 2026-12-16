import { readFileSync } from "node:fs";
import { join } from "node:path";
import { expect, it } from "vitest";
import type { z } from "zod";
import { codCollection } from "@/features/codCollections/codCollectionsApi";
import { operatingExpense, shipmentCost } from "@/features/costs/costsApi";
import {
  shipmentDetail,
  shipmentSummary,
} from "@/features/shipments/shipmentsApi";
import { undeclaredKeys } from "./undeclaredKeys";

/**
 * Every read body the server can send is a body some panel already decodes.
 *
 * The file this reads is the server's own output: `backend/tests/Support/export_admin_read_inventory.php` prints
 * each projection for a representative row, and `ci-backend.yml` re-runs it and diffs the result, so a server
 * change that alters a shape fails at the pull request that makes it rather than in a panel nobody captured.
 *
 * Each shape is parsed with the schema the panel itself uses, imported rather than copied, and one case per shape
 * means a failure names the shape rather than a list index. The bodies are not all the happy shape: a null amount
 * that means "nobody knows what this cost", a null evidence id, a null order id and a null original name are all
 * in there, because a fixture made only of the happy shape would have passed the defects this exists to catch.
 */
const inventory = JSON.parse(
  readFileSync(join(process.cwd(), "src/test/adminReadInventory.json"), "utf8"),
) as Record<string, unknown[]>;

/** The shapes this test decodes, in the order the cases below name them. */
const covered = [
  "shipment_summary",
  "shipment_detail",
  "shipment_cost",
  "operating_expense",
  "cod_collection",
];

it("every shape in the inventory has a decoder test here", () => {
  expect(
    Object.keys(inventory).sort(),
    "a shape was added to adminReadInventory.json and no panel schema is tested against it",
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

it("fails when a shipment body carries a key its schema does not declare", () => {
  for (const [shape, schema] of [
    ["shipment_summary", shipmentSummary],
    ["shipment_detail", shipmentDetail],
  ] as const) {
    for (const body of inventory[shape])
      expect(
        undeclaredKeys(schema, body),
        `the server sends a key ${shape} does not declare, and the screen would drop it`,
      ).toEqual([]);
  }
});

it(
  "decodes every shipment_summary body the server sends",
  decode("shipment_summary", shipmentSummary),
);

it(
  "decodes every shipment_detail body the server sends",
  decode("shipment_detail", shipmentDetail),
);

it(
  "decodes every shipment_cost body the server sends",
  decode("shipment_cost", shipmentCost),
);

it(
  "decodes every operating_expense body the server sends",
  decode("operating_expense", operatingExpense),
);

it(
  "decodes every cod_collection body the server sends",
  decode("cod_collection", codCollection),
);
