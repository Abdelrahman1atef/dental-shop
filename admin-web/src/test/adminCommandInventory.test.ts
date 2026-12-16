import { readFileSync } from "node:fs";
import { join } from "node:path";
import { expect, it } from "vitest";
import { catalogPrice } from "@/features/catalog/catalogApi";

/**
 * The command half of the inventory: a body the console decodes that the seeded server produced, with the request
 * that earned it recorded beside it.
 *
 * The read inventory cannot hold this one, and that is the reason for a second file rather than an entry in the
 * first: its invariant is "a shape the seeded server answers to a GET", and a PATCH answer would make that false for
 * every later reader. `F02CatalogPriceMySqlTest` generates this file against the seeded profile and compares it byte
 * for byte, so what is committed here is the server's answer and not something typed.
 */
const inventory = JSON.parse(
  readFileSync(
    join(process.cwd(), "src/test/adminCommandInventorySeeded.json"),
    "utf8",
  ),
) as {
  catalog_price_patch: {
    request: {
      method: string;
      path: string;
      body: Record<string, unknown>;
      preconditions: { if_match: boolean; idempotency_key: boolean };
    };
    response: { status: boolean; message: string; data: unknown };
  }[];
};

const entries = inventory.catalog_price_patch;

it("decodes the price PATCH answer the seeded server sends", () => {
  expect(entries.length, "the command inventory records the PATCH once").toBe(
    1,
  );

  for (const [index, entry] of entries.entries()) {
    const parsed = catalogPrice.safeParse(entry.response.data);
    expect(
      parsed.success,
      `entry ${index} is one the console cannot decode: ${JSON.stringify(
        parsed.success ? [] : parsed.error.issues,
      )}`,
    ).toBe(true);
  }
});

it("records the request the answer was earned by", () => {
  const [entry] = entries;

  expect(entry.request.method).toBe("PATCH");
  expect(entry.request.path).toMatch(
    /\/admin\/skus\/[0-9A-HJKMNP-TV-Z]{26}\/price$/,
  );
  // The two preconditions the endpoint refuses without: a stale tag is a 412 and a missing key is a refusal, so a
  // body recorded without them would be one no caller could have received.
  expect(entry.request.preconditions).toEqual({
    if_match: true,
    idempotency_key: true,
  });
  // The cost basis is the field this body exists to pin: the console shows it beside the price, and it is only
  // present because the endpoint is owner-only and the owner always holds both grants.
  expect(entry.response.data).toHaveProperty("cost_basis.below_cost");
});

it("refuses the same answer with a key the schema does not declare", () => {
  // Strictness is the console's runtime behaviour for this body: an added key is a contract rejection rather than a
  // silently dropped field. The seeded server does not send one, so this pins what would happen if it did.
  const [entry] = entries;
  const parsed = catalogPrice.safeParse({
    ...(entry.response.data as Record<string, unknown>),
    added: 1,
  });

  expect(parsed.success).toBe(false);
});
