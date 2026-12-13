import { http, HttpResponse } from "msw";
import { expect, it } from "vitest";
import { server } from "@/test/setup";
import { settingsApi } from "./settingsApi";

const block = {
  hero: { title: "Store title", subtitle: null, cta_label: null },
  trust: null,
  topbar: { phone: null, hours: "10 to 6", notice: null },
  footer: { note: null },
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
