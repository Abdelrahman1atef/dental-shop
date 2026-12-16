/**
 * The procurement evidence types the pickers know how to name.
 *
 * The session may carry more than this: the API validates the shape of a type and the client filters at the
 * picker, so a type added on the server costs an option rather than the whole session. It lives beside the
 * API client because the identity session and every picker need it, and a feature may not import a feature.
 */
export const KNOWN_EVIDENCE_TYPES = [
  "distributor_terms",
  "quote_terms",
  "quote_quality",
  "po_line_source",
  "po_owner_decision",
  "po_commitment",
  "receipt_source_document",
  "qc_inspection_record",
  "lot_hold_reason",
  "landed_cost_document",
  "receipt_pricing_cost",
  // The handover document F05-API-009 requires. Added with the dispatch slice: the session offers it to the pick write
  // grant, and a type the picker cannot name is a type the console silently drops from every menu.
  "dispatch_handover",
  // The receipt F11-API-006 and 008 require. Added with the cost screens for the same reason, and this list is the
  // second half of the binding: the session offering a type the picker cannot name is a form with no upload.
  "expense_evidence",
  // The receipt a cash-on-delivery collection rests on (F08-API-006). Added with #335: the session offered the
  // type, the staging path refused it, and the picker could not name it, so a collection could not be recorded.
  "cod_collection_receipt",
] as const;

export function knownEvidenceTypes(values: readonly string[]): string[] {
  return values.filter((value) =>
    (KNOWN_EVIDENCE_TYPES as readonly string[]).includes(value),
  );
}
