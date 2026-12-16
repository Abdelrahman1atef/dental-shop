import { readFileSync } from "node:fs";
import { join } from "node:path";
import { expect, it } from "vitest";
import { KNOWN_EVIDENCE_TYPES } from "@/core/api/evidenceTypes";

/**
 * The console's evidence picker names exactly the types the session offers.
 *
 * `evidenceTypes.ts` says a type the picker cannot name is a type the console silently drops from every menu, and the
 * session's own list is `AdminIdentity::PROCUREMENT_EVIDENCE_TYPES`. The two are kept by hand in different languages,
 * so #335 was a type in neither: `cod_collection_receipt` was in both document-type CHECKs and in no list, and the
 * write that requires it could not be called.
 *
 * This reads the PHP constants rather than a copy of them. It compares the two sets and not their order: the lists
 * have never been in the same order - the picker renders in its own - and asserting an order would pin a fact nobody
 * chose. What it cannot see: a type added to the session and to the picker but never accepted by the staging path,
 * which is `EvidenceTypeListsTest`'s job on the backend side.
 */
const identity = readFileSync(
  join(process.cwd(), "../backend/app/Identity/AdminIdentity.php"),
  "utf8",
);

/** Every `public const NAME = 'value';` in the identity class. */
function constants(): Record<string, string> {
  const found: Record<string, string> = {};
  for (const match of identity.matchAll(
    /public const ([A-Z_]+) = '([^']+)';/g,
  )) {
    found[match[1]] = match[2];
  }
  return found;
}

/** The session's own evidence-type list, as the constants it names. */
function sessionEvidenceTypes(): string[] {
  const list = identity.match(/PROCUREMENT_EVIDENCE_TYPES = \[([\s\S]*?)\];/);
  expect(
    list,
    "AdminIdentity no longer declares PROCUREMENT_EVIDENCE_TYPES",
  ).not.toBeNull();
  const names = [...(list?.[1] ?? "").matchAll(/self::([A-Z_]+)/g)].map(
    (match) => match[1],
  );
  expect(names.length, "the session's list names no constants").toBeGreaterThan(
    0,
  );

  const values = constants();
  return names.map((name) => {
    expect(
      values[name],
      `AdminIdentity::${name} has no string value`,
    ).toBeDefined();
    return values[name];
  });
}

it("names every type the session offers, and no others", () => {
  expect([...KNOWN_EVIDENCE_TYPES].sort()).toEqual(
    sessionEvidenceTypes().sort(),
  );
});

it("names the receipt a cash-on-delivery collection requires", () => {
  // The type #335 was filed on, named here as well as compared, so a session list that quietly loses it fails twice.
  expect(KNOWN_EVIDENCE_TYPES).toContain("cod_collection_receipt");
});
