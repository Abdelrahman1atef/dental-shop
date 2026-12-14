import { http, HttpResponse } from "msw";
import { expect, it } from "vitest";
import { server } from "@/test/setup";
import { availableBySku } from "./stockApi";

const alphabet = "0123456789ABCDEFGHJKMNPQRSTVWXYZ";
// The client validates the opaque id at exactly 26 characters, so the fixture ids are the same shape the server sends.
const id = (index: number) =>
  `01M9SEPKPFFJH6S75693X2B${alphabet[index % alphabet.length]}${
    alphabet[(index + 7) % alphabet.length]
  }A`;

const row = (index: number, available: number) => ({
  sku_id: id(index),
  sku_code: `SKU-${index}`,
  lot_count: 1,
  released_qty: available,
  quarantine_qty: 0,
  blocked_qty: 0,
  reserved_qty: 0,
  physical_qty: available,
  available_qty: available,
});

const page = (
  data: unknown[],
  number: number,
  lastPage: number,
  total: number,
) => ({
  status: true,
  message: "",
  data,
  pagination: {
    current_page: number,
    per_page: 100,
    last_page: lastPage,
    total,
    has_more: number < lastPage,
  },
});

it("pages until the server says there is no more and returns every quantity it read", async () => {
  const requested: number[] = [];
  server.use(
    http.get("*/api/v1/admin/inventory/stock", ({ request }) => {
      const number = Number(new URL(request.url).searchParams.get("page"));
      requested.push(number);
      // 150 products at 100 a page is two pages, and the second one is the last.
      return HttpResponse.json(
        number === 1
          ? page([row(1, 8), row(2, 3)], 1, 2, 150)
          : page([row(3, 0)], 2, 2, 150),
      );
    }),
  );

  const totals = await availableBySku();

  expect(requested).toEqual([1, 2]);
  expect([...totals.entries()]).toEqual([
    [id(1), 8],
    [id(2), 3],
    [id(3), 0],
  ]);
});

it("stops after twenty pages instead of paging a catalogue that never ends", async () => {
  let calls = 0;
  server.use(
    http.get("*/api/v1/admin/inventory/stock", ({ request }) => {
      calls += 1;
      const number = Number(new URL(request.url).searchParams.get("page"));
      // 3000 products at 100 a page is 30 pages, so the bound is what ends the loop.
      return HttpResponse.json(page([row(number, number)], number, 30, 3000));
    }),
  );

  const totals = await availableBySku();

  expect(calls).toBe(20);
  expect(totals.size).toBe(20);
  expect(totals.get(id(20))).toBe(20);
});
