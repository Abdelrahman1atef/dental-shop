import { http, HttpResponse } from "msw";
import { expect, it } from "vitest";
import { server } from "@/test/setup";
import { settingsApi } from "./settingsApi";
import { storefrontContentTransport } from "./storefrontContentTransport";

const block = {
  hero: { title: "Store title", subtitle: null, cta_label: null },
  trust: null,
  topbar: { phone: null, hours: "10 to 6", notice: null },
  footer: { note: null, address: null },
};

/**
 * The content panel's read, over the real client.
 *
 * The panel's own tests replace `storefrontContentTransport`, so they agree with
 * whatever `settingsApi.storefrontContent` does. This one answers the HTTP call and
 * lets the client's path rules run: a `?locale=` smuggled into the path is refused
 * before any request is made, and the panel then renders an error alert where the
 * document should be.
 */
it("reads the content document on the path the client allows, with the locale as a parameter", async () => {
  let asked: URL | null = null;
  server.use(
    http.get("*/api/v1/admin/settings/storefront-text", ({ request }) => {
      asked = new URL(request.url);
      return HttpResponse.json(
        {
          status: true,
          message: "",
          data: {
            payment_options: [],
            refund_policy: { body: "14 days", version: 1 },
            content: block,
            defaults: block,
            public_cache_seconds: 60,
            popular: { mode: "auto", skus: [] },
          },
        },
        { headers: { ETag: '"sf-synthetic"' } },
      );
    }),
  );

  const result = await settingsApi.storefrontContent("ar");

  expect(result.body.data.content.topbar.hours).toBe("10 to 6");
  expect(result.etag).toBe('"sf-synthetic"');
  expect(asked).not.toBeNull();
  expect(asked!.pathname).toBe("/api/v1/admin/settings/storefront-text");
  expect(asked!.searchParams.get("locale")).toBe("ar");
});

/**
 * The popular row's write, over the real client: the body it puts on the wire and
 * the tag it sends with it. The panel's tests replace the transport, so without this
 * a `popular` block the schema rejects would never be caught.
 */
it("writes the popular row as entries carrying their code, under the tag it was given", async () => {
  let body: unknown = null;
  let ifMatch: string | null = null;
  server.use(
    http.patch(
      "*/api/v1/admin/settings/storefront-text",
      async ({ request }) => {
        body = await request.json();
        ifMatch = request.headers.get("If-Match");
        return HttpResponse.json(
          {
            status: true,
            message: "",
            data: {
              payment_options: [],
              refund_policy: { body: "14 days", version: 1 },
              content: block,
              defaults: block,
              public_cache_seconds: 60,
              popular: {
                mode: "manual",
                skus: [
                  {
                    sku_public_id: null,
                    sku_code: "OLD-42",
                    name_ar: "",
                    name_en: "",
                    state: "missing",
                  },
                ],
              },
            },
          },
          { headers: { ETag: '"sf-next"' } },
        );
      },
    ),
  );

  const result = await settingsApi.updatePopular(
    {
      popular: {
        mode: "manual",
        skus: [
          { sku_public_id: null, sku_code: "OLD-42" },
          { sku_public_id: "01JLIVE", sku_code: "GLV-100" },
        ],
      },
    },
    '"sf-synthetic"',
    "key-1",
  );

  // The code travels with every entry, so an entry whose SKU is gone is not lost by
  // the write that reorders the row.
  expect(body).toEqual({
    popular: {
      mode: "manual",
      skus: [
        { sku_public_id: null, sku_code: "OLD-42" },
        { sku_public_id: "01JLIVE", sku_code: "GLV-100" },
      ],
    },
  });
  expect(ifMatch).toBe('"sf-synthetic"');
  expect(result.etag).toBe('"sf-next"');
  expect(result.body.data.popular.skus[0].state).toBe("missing");
});

/**
 * The same write through the panel's own transport: the mapping from the screen's
 * entries to the wire. `settingsApi.updatePopular` is given the body by this test, so
 * without this one a transport that dropped the code would still pass.
 */
it("carries each picked entry's code from the screen to the wire", async () => {
  let body: unknown = null;
  server.use(
    http.patch(
      "*/api/v1/admin/settings/storefront-text",
      async ({ request }) => {
        body = await request.json();
        return HttpResponse.json(
          {
            status: true,
            message: "",
            data: {
              payment_options: [],
              refund_policy: { body: "14 days", version: 1 },
              content: block,
              defaults: block,
              public_cache_seconds: 60,
              popular: {
                mode: "manual",
                skus: [
                  {
                    sku_public_id: null,
                    sku_code: "OLD-42",
                    name_ar: "",
                    name_en: "",
                    state: "missing",
                  },
                ],
              },
            },
          },
          { headers: { ETag: '"sf-next"' } },
        );
      },
    ),
  );

  const result = await storefrontContentTransport.savePopular(
    {
      mode: "manual",
      skus: [
        {
          sku_public_id: null,
          sku_code: "OLD-42",
          name_ar: "",
          name_en: "",
          state: "missing",
        },
      ],
    },
    '"sf-synthetic"',
  );

  expect(body).toEqual({
    popular: {
      mode: "manual",
      skus: [{ sku_public_id: null, sku_code: "OLD-42" }],
    },
  });
  expect(result.etag).toBe('"sf-next"');
  expect(result.data.popular.skus[0].state).toBe("missing");
});
