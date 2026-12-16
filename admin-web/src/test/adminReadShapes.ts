/**
 * Every read the admin panel decodes, and the recorded server body that pins it.
 *
 * #288 found the panel split in two: 29 read decoders tolerated a key they did not declare and 21 refused one, with no
 * written rule either way. The refusal is the dangerous half - it turns a server addition that widens a contract into a
 * dead screen in front of the owner, which is what #290 was: a whole orders list answering "Could not load the
 * orders". The rule that replaced the split is in `STANDARDS.md` under "API response decoding": a read strips a key it
 * does not declare, a write refuses one, and an unexpected enum value is refused in both directions.
 *
 * The rule is only worth having if a read cannot arrive without evidence of the shape it decodes, so this file is the
 * ledger that gate reads. Each entry names the module and the schema, and either the recorded body that pins it
 * (`adminReadInventory.json` from `backend/tests/Support/export_admin_read_inventory.php`, or
 * `adminReadInventorySeeded.json` from `AdminReadInventoryMySqlTest`) or why it has none yet.
 *
 * `adminReadCoverage.test.ts` walks the source and fails when a read decoder is missing from this ledger, when a
 * ledger entry no longer exists in the source, and when a shape with no pinned body is not one of the names in
 * `unpinnedBaseline`.
 */
export type PinnedBody = {
  /** the inventory file that carries the body */
  file: "adminReadInventory.json" | "adminReadInventorySeeded.json";
  /** the keys under which this schema's bodies are recorded */
  keys: string[];
};

export type ReadShape = {
  /** the module that decodes the read, relative to `admin-web/` */
  file: string;
  /** the schema identifier the read call site passes to `success()` or `paginated()` */
  identifier: string;
  /** the recorded bodies that pin this shape, when there are any */
  pinned?: PinnedBody;
  /** why this shape has no recorded body yet. Required when `pinned` is absent. */
  unpinned?: string;
};

const script: PinnedBody["file"] = "adminReadInventory.json";
const seeded: PinnedBody["file"] = "adminReadInventorySeeded.json";

export const readShapes: ReadShape[] = [
  // --- the shared storefront client ------------------------------------------------------------------------------
  {
    file: "src/core/api/storefront.ts",
    identifier: "skuByCodeRow",
    unpinned:
      "the published-catalogue row the storefront reads; its body needs a published SKU, so it belongs in the seeded half once the preview screens are next touched (#288)",
  },

  // --- F10 bundles ------------------------------------------------------------------------------------------------
  {
    file: "src/features/bundles/bundlesApi.ts",
    identifier: "bundle",
    pinned: { file: seeded, keys: ["bundles", "bundles_detail"] },
  },

  // --- F02 catalogue ----------------------------------------------------------------------------------------------
  {
    file: "src/features/catalog/catalogApi.ts",
    identifier: "category",
    pinned: { file: script, keys: ["category"] },
  },
  {
    file: "src/features/catalog/catalogApi.ts",
    identifier: "sku",
    pinned: { file: seeded, keys: ["sku_detail"] },
  },
  {
    file: "src/features/catalog/catalogApi.ts",
    identifier: "evidence",
    pinned: { file: script, keys: ["evidence"] },
  },

  // --- F08 cash on delivery ---------------------------------------------------------------------------------------
  {
    file: "src/features/codCollections/codCollectionsApi.ts",
    identifier: "codCollection",
    pinned: { file: script, keys: ["cod_collection"] },
  },

  // --- F11 costs and reporting ------------------------------------------------------------------------------------
  {
    file: "src/features/costs/costsApi.ts",
    identifier: "shipmentCost",
    pinned: { file: script, keys: ["shipment_cost"] },
  },
  {
    file: "src/features/costs/costsApi.ts",
    identifier: "operatingExpense",
    pinned: { file: script, keys: ["operating_expense"] },
  },

  // --- F06 counts and adjustments ---------------------------------------------------------------------------------
  {
    // A deliberate subset: the panel declares the lot fields the count screens read and passes the rest through, so
    // `undeclaredKeys` cannot walk it and `adminReadInventorySeeded.test.ts` pins its key set by hand instead.
    file: "src/features/counts/countsApi.ts",
    identifier: "lotOption",
    pinned: { file: seeded, keys: ["lot_options"] },
  },
  {
    file: "src/features/counts/countsApi.ts",
    identifier: "count",
    pinned: { file: seeded, keys: ["stock_counts", "stock_count_detail"] },
  },
  {
    file: "src/features/counts/countsApi.ts",
    identifier: "adjustment",
    pinned: {
      file: seeded,
      keys: ["stock_adjustments", "stock_adjustment_detail"],
    },
  },

  // --- F14 identity ----------------------------------------------------------------------------------------------
  {
    file: "src/features/identity/identityApi.ts",
    identifier: "session",
    unpinned:
      "the session body's operation-id lists are pinned by adminSessionInventory.json, but the body around them has no recorded one; it is the read that takes the whole dashboard away when it fails, so it is first in line (#288)",
  },
  {
    file: "src/features/identity/identityApi.ts",
    identifier: "staff",
    unpinned:
      "answers from the admin accounts the export script cannot build; pinned when the accounts screens are next touched (#288)",
  },
  {
    file: "src/features/identity/identityApi.ts",
    identifier: "role",
    pinned: { file: script, keys: ["role"] },
  },
  {
    file: "src/features/identity/identityApi.ts",
    identifier: "auditEvent",
    unpinned:
      "a recorded audit row carries the correlation id and moment of the run that wrote it; pinned when the audit screen is next touched (#288)",
  },
  {
    file: "src/features/identity/identityApi.ts",
    identifier: "securityReview",
    unpinned:
      "answers from a review row an operator creates; pinned when the security screens are next touched (#288)",
  },

  // --- F07 landed costs -------------------------------------------------------------------------------------------
  {
    file: "src/features/landedCosts/landedCostsApi.ts",
    identifier: "landedCost",
    pinned: { file: seeded, keys: ["landed_costs", "landed_costs_by_line"] },
  },

  // --- F04 orders -------------------------------------------------------------------------------------------------
  {
    file: "src/features/orders/ordersApi.ts",
    identifier: "adminOrder",
    pinned: { file: seeded, keys: ["admin_orders"] },
  },
  {
    file: "src/features/orders/ordersApi.ts",
    identifier: "adminOrderDetail",
    pinned: { file: seeded, keys: ["admin_orders_detail"] },
  },

  // --- F05 picking ------------------------------------------------------------------------------------------------
  {
    file: "src/features/picking/pickingApi.ts",
    identifier: "summary",
    pinned: { file: seeded, keys: ["picks"] },
  },
  {
    file: "src/features/picking/pickingApi.ts",
    identifier: "detail",
    pinned: { file: seeded, keys: ["picks_detail"] },
  },

  // --- F07 purchasing ---------------------------------------------------------------------------------------------
  {
    file: "src/features/purchasing/distributorApi.ts",
    identifier: "distributor",
    unpinned:
      "answers from a distributor row the export script cannot build; pinned when the purchasing screens are next touched (#288)",
  },
  {
    file: "src/features/purchasing/procurementApi.ts",
    identifier: "quote",
    unpinned:
      "answers from a quote row a distributor supplies; pinned when the procurement screens are next touched (#288)",
  },
  {
    file: "src/features/purchasing/procurementApi.ts",
    identifier: "comparison",
    unpinned:
      "a quote with the comparison verdict on it, so it is pinned with the quote it derives from (#288)",
  },
  {
    file: "src/features/purchasing/procurementApi.ts",
    identifier: "stageMetadata",
    unpinned:
      "answers from a staging row an upload creates; pinned when the procurement screens are next touched (#288)",
  },
  {
    file: "src/features/purchasing/purchaseOrderApi.ts",
    identifier: "poList",
    pinned: { file: script, keys: ["po_list"] },
  },
  {
    file: "src/features/purchasing/purchaseOrderApi.ts",
    identifier: "po",
    pinned: { file: script, keys: ["po"] },
  },
  {
    file: "src/features/purchasing/purchaseOrderApi.ts",
    identifier: "approval",
    pinned: { file: script, keys: ["approval"] },
  },
  {
    file: "src/features/purchasing/purchaseOrderApi.ts",
    identifier: "approvalDetail",
    pinned: { file: script, keys: ["approval_detail"] },
  },

  // --- F06 receiving ----------------------------------------------------------------------------------------------
  {
    // `lot` is a passthrough object on purpose: the receiving screens read a subset and the rest of the row reaches the
    // components untouched, which is a decision rather than an omission, so it is left alone here.
    file: "src/features/receiving/receivingApi.ts",
    identifier: "lot",
    unpinned:
      "passthrough on purpose: the receiving screens read a subset of the lot row and pass the rest through, so a body pinned against this schema would pin a shape the screen never declares (#288 leaves it alone)",
  },
  {
    file: "src/features/receiving/receivingApi.ts",
    identifier: "movement",
    unpinned:
      "answers from a stock-movement row the export script cannot build; pinned when the receiving screens are next touched (#288)",
  },
  {
    file: "src/features/receiving/receivingApi.ts",
    identifier: "receipt",
    unpinned:
      "answers from a receipt row an operator records; pinned when the receiving screens are next touched (#288)",
  },
  {
    file: "src/features/receiving/receivingApi.ts",
    identifier: "receivingPo",
    unpinned:
      "the purchase order as the receiving screen reads it; pinned with the receiving screens (#288)",
  },

  // --- F14 owner settings -----------------------------------------------------------------------------------------
  {
    file: "src/features/settings/settingsApi.ts",
    identifier: "storefrontText",
    unpinned:
      "the flat storefront text the panel reads before the document schema took over the write path; pinned or retired when that route is next touched (#288)",
  },
  {
    file: "src/features/settings/settingsApi.ts",
    identifier: "storefrontContentDocument",
    pinned: { file: seeded, keys: ["storefront_text"] },
  },
  {
    file: "src/features/settings/settingsApi.ts",
    identifier: "taxSetting",
    pinned: { file: seeded, keys: ["tax_setting"] },
  },
  {
    file: "src/features/settings/settingsApi.ts",
    identifier: "deliveryCoverage",
    pinned: { file: seeded, keys: ["delivery_coverage"] },
  },

  // --- F05 shipments ----------------------------------------------------------------------------------------------
  {
    file: "src/features/shipments/shipmentsApi.ts",
    identifier: "shipmentSummary",
    pinned: { file: script, keys: ["shipment_summary"] },
  },
  {
    file: "src/features/shipments/shipmentsApi.ts",
    identifier: "shipmentDetail",
    pinned: { file: script, keys: ["shipment_detail"] },
  },

  // --- F06 stock --------------------------------------------------------------------------------------------------
  {
    file: "src/features/stock/stockApi.ts",
    identifier: "skuStock",
    pinned: { file: seeded, keys: ["stock"] },
  },
];

/**
 * The reads with no recorded body, by `file#identifier`.
 *
 * This list may only shrink. Converting a shape means giving it a pinned body and deleting its name here, in the same
 * change - the gate fails if a shape is unpinned and not named below, so a new read decoder cannot arrive without
 * evidence and cannot quietly join the backlog either.
 */
export const unpinnedBaseline = [
  "src/core/api/storefront.ts#skuByCodeRow",
  "src/features/identity/identityApi.ts#session",
  "src/features/identity/identityApi.ts#staff",
  "src/features/identity/identityApi.ts#auditEvent",
  "src/features/identity/identityApi.ts#securityReview",
  "src/features/purchasing/distributorApi.ts#distributor",
  "src/features/purchasing/procurementApi.ts#quote",
  "src/features/purchasing/procurementApi.ts#comparison",
  "src/features/purchasing/procurementApi.ts#stageMetadata",
  "src/features/receiving/receivingApi.ts#lot",
  "src/features/receiving/receivingApi.ts#movement",
  "src/features/receiving/receivingApi.ts#receipt",
  "src/features/receiving/receivingApi.ts#receivingPo",
  "src/features/settings/settingsApi.ts#storefrontText",
];

/**
 * The reads that are still strict, and why. Empty, and it may only stay empty.
 *
 * The rule says a read strips a key it does not declare. `sku`, `adminOrder` and `adminOrderDetail` were the last three
 * that did not, and they were converted with their nested shapes (`optionValue`, `media`, `document`, `costBasis`,
 * `line`, `address`, `reservation`, `pick`) because a tolerant parent with a strict child is still a dead screen.
 *
 * The list stays here rather than being deleted: the gate fails when a read arrives strict and is not named, and an
 * empty list is the statement that none does. `catalogPrice` is not here because it is a write answer with its own
 * pinned refusal case in `adminCommandInventory.test.ts`, not a read.
 */
export const strictReadBaseline: Array<{ key: string; reason: string }> = [];

/**
 * The strict objects a read is allowed to reach, and why. Empty, and it may only stay empty.
 *
 * #344: `strictReadBaseline` classifies the expression a read decodes with, so a strict object nested inside a
 * tolerant parent was invisible to the gate, the walk and the asymmetry case - the #290 failure one level down.
 * `adminReadCoverage.test.ts` now walks the closure of every read's schema and this is the list it compares against.
 *
 * A read that reaches a strict object is a dead screen waiting for the next server addition, so an entry here is not
 * a permit for a read: it is a named exception somebody had to write down. The one candidate is the write-answer kind
 * `catalogPrice` decodes, which is strict on purpose with its own pinned refusal case in `adminCommandInventory.test.ts`
 * and is not a read at all - it is not in this list because no read reaches it.
 */
export const strictChildExemptions: Array<{ key: string; reason: string }> = [];
