import { account, submission } from "@/features/catalog/supplierApi";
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
import { category, evidence } from "@/features/catalog/catalogApi";
import { role } from "@/features/identity/identityApi";
import {
  approval,
  approvalDetail,
  po,
  poList,
} from "@/features/purchasing/purchaseOrderApi";
import { undeclaredKeys, widenEverywhere } from "./undeclaredKeys";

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
 *
 * The seven shapes at the end - category, evidence, role, po, po_list, approval, approval_detail - are the ones
 * #288 found both strict and unpinned. They are pinned here first and converted to tolerant schemas second, in
 * this change and in this order, because a conversion without a pinned body would remove the only evidence of
 * what the shape was. The projections they needed moved out of their controllers so this file could be produced
 * from them; see the exporter's docblock.
 */
const inventory = JSON.parse(
  readFileSync(join(process.cwd(), "src/test/adminReadInventory.json"), "utf8"),
) as Record<string, unknown[]>;

/** The shapes this test decodes, in the order the cases below name them. */
const covered = [
  "supplier_account",
  "supplier_submission",
  "shipment_summary",
  "shipment_detail",
  "shipment_cost",
  "operating_expense",
  "cod_collection",
  "category",
  "evidence",
  "role",
  "po",
  "po_list",
  "approval",
  "approval_detail",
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

/**
 * Every pinned shape in this half, and the schema the panel decodes it with.
 *
 * This is the direction `decode()` cannot see: a tolerant schema drops a key it does not declare, so a server that
 * starts sending a field the panel never reads passes every decode above without a word. The walk asserts the
 * other way round - that the schema declares everything the recorded body carries, at every depth - which is how
 * #288's defect would have been caught: the storefront's `link` key was missing inside `payment_options[]`, not at
 * the top of the body.
 */
const pinned: Array<[string, z.ZodType]> = [
  ["supplier_account", account],
  ["supplier_submission", submission],
  ["shipment_summary", shipmentSummary],
  ["shipment_detail", shipmentDetail],
  ["shipment_cost", shipmentCost],
  ["operating_expense", operatingExpense],
  ["cod_collection", codCollection],
  ["category", category],
  ["evidence", evidence],
  ["role", role],
  ["po", po],
  ["po_list", poList],
  ["approval", approval],
  ["approval_detail", approvalDetail],
];

it("no pinned body carries a key its schema does not declare, at any depth", () => {
  for (const [shape, schema] of pinned) {
    const bodies = inventory[shape];
    expect(
      bodies,
      `${shape} is pinned here and absent from the inventory`,
    ).toBeDefined();
    for (const [index, body] of bodies.entries())
      expect(
        undeclaredKeys(schema, body),
        `${shape} body ${index} carries a key its schema does not declare, so the panel drops it without a word`,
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

/**
 * The asymmetry itself, on every pinned shape in this half: a key the schema does not declare is *stripped*, not
 * refused, and the walk names it so CI fails instead of the screen (#288, #290).
 *
 * This is the assertion the seven shapes could not have passed before this change - they were `z.strictObject`, so the
 * added key was a contract rejection and the panel in front of the owner rendered "Could not load" for a server that
 * had only widened the contract.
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

it(
  "decodes every category body the server sends",
  decode("category", category),
);

it(
  "decodes every evidence body the server sends",
  decode("evidence", evidence),
);

it("decodes every role body the server sends", decode("role", role));

it("decodes every po body the server sends", decode("po", po));

it("decodes every po_list body the server sends", decode("po_list", poList));

it(
  "decodes every approval body the server sends",
  decode("approval", approval),
);

it(
  "decodes every approval_detail body the server sends",
  decode("approval_detail", approvalDetail),
);

it("decodes supplier accounts", decode("supplier_account", account));
it("decodes supplier submissions", decode("supplier_submission", submission));
