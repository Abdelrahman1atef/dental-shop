import { afterEach, expect, it, vi } from "vitest";
import { http, HttpResponse } from "msw";
import { server } from "@/test/setup";
import { api } from "@/core/api/client";
import { checkoutApi } from "./checkoutApi";

afterEach(() => {
  // The upload test spies on the shared transport; without this the spy would
  // answer every later call in this file.
  vi.restoreAllMocks();
  document.cookie =
    "__Host-dental-customer-csrf=; Path=/; Max-Age=0; Secure; SameSite=Lax";
});

const address = {
  recipient_name: "Samir Fathy",
  mobile: "201012345678",
  street_details: "12 El Gomhoria St",
  region_code: "DK",
  delivery_notes: null,
};

const preview = {
  cart_version: 3,
  quote_token: "quote-1",
  quote_expires_at: null,
  items: [],
  subtotal: "370.00",
  discount_total: "0.00",
  tax_total: null,
  delivery_fee: null,
  grand_total: "370.00",
  currency: "EGP",
  can_place_order: true,
  issues: [],
  payment_options: [],
};

function cookie(value: string) {
  document.cookie = `__Host-dental-customer-csrf=${value}; Path=/; Secure; SameSite=Lax`;
}

/**
 * Every unsafe customer call has to carry the CSRF proof, or the guard answers
 * 403 and the buyer cannot preview, place or send a screenshot at all.
 */
it("sends the CSRF proof on the preview", async () => {
  cookie("csrf-proof-1");
  let seen: string | null = null;
  server.use(
    http.post("*/api/v1/checkout/preview", ({ request }) => {
      seen = request.headers.get("X-Customer-CSRF");
      return HttpResponse.json({ status: true, message: "", data: preview });
    }),
  );

  await checkoutApi.preview({
    cart_version: 3,
    payment_method: "online",
    address,
  });

  expect(seen).toBe("csrf-proof-1");
});

it("sends the CSRF proof on the placement", async () => {
  cookie("csrf-proof-2");
  let seen: string | null = null;
  server.use(
    http.post("*/api/v1/orders", ({ request }) => {
      seen = request.headers.get("X-Customer-CSRF");
      return HttpResponse.json(
        {
          status: true,
          message: "",
          data: {
            order: {
              id: "77",
              order_number: "DS-0077",
              order_state: "created",
              payment_method: "online",
              confirmed_at: null,
              self_cancel_until: null,
              grand_total: "370.00",
              currency: "EGP",
              created_at: "2026-12-13T00:05:00.000000Z",
              payment_state: "pending",
              delivery_state: "not_dispatched",
              items: [],
              address: { ...address, region_label: "Dakahlia", revision: 1 },
            },
            payment: null,
          },
        },
        { status: 201 },
      );
    }),
  );

  await checkoutApi.place(
    {
      cart_version: 3,
      quote_token: "quote-1",
      payment_method: "online",
      payment_option: "instapay",
      address,
    },
    crypto.randomUUID(),
  );

  expect(seen).toBe("csrf-proof-2");
});

it("fetches a proof and sends it when the browser has no CSRF cookie yet", async () => {
  let seen: string | null = null;
  server.use(
    http.get("*/sanctum/customer/csrf-cookie", () => {
      cookie("csrf-proof-3");
      return new HttpResponse(null, { status: 204 });
    }),
    http.post("*/api/v1/checkout/preview", ({ request }) => {
      seen = request.headers.get("X-Customer-CSRF");
      return HttpResponse.json({ status: true, message: "", data: preview });
    }),
  );

  await checkoutApi.preview({
    cart_version: 3,
    payment_method: "cod",
    address,
  });

  expect(seen).toBe("csrf-proof-3");
});

it("sends the CSRF proof with the transfer screenshot", async () => {
  cookie("csrf-proof-4");
  // The multipart call is pinned at the call site rather than through msw: the
  // interceptor re-serialises a FormData that carries a File, which on the CI
  // Node version never settles (the part arrives as "blob" and the request
  // hangs), so a wire-level assertion here would test the interceptor's mood
  // rather than our code. The other three calls prove the header on the wire.
  const mutate = vi.spyOn(api, "mutate").mockResolvedValue({
    status: 201,
    body: {
      status: true,
      message: "",
      data: {
        proof: {
          id: "9",
          order_id: "77",
          mime_type: "image/png",
          byte_size: 128,
          sha256: "abc",
          original_name: "transfer.png",
          uploaded_at: "2026-12-13T00:06:00.000000Z",
        },
      },
    },
  } as never);

  await checkoutApi.uploadProof(
    "77",
    new window.File(["png"], "transfer.png", { type: "image/png" }),
    crypto.randomUUID(),
  );

  const [, path, , options] = mutate.mock.calls[0] ?? [];
  expect(path).toBe("/orders/77/payment-proof");
  expect(options).toMatchObject({ customerCsrf: "csrf-proof-4" });
  const body = (options as { body: FormData }).body;
  expect(body.get("file")).not.toBeNull();
});
