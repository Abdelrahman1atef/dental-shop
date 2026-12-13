import { cleanup, fireEvent, render, screen } from "@testing-library/react";
import { MemoryRouter } from "react-router";
import { afterEach, expect, it, vi } from "vitest";
import { localization } from "@/core/localization";
import { ApiError } from "@/core/api/client";
import { checkoutApi } from "./checkoutApi";
import { checkoutCartApi } from "./checkoutCartApi";
import { CheckoutPage } from "./CheckoutPage";
import { deliveryAreasApi } from "./deliveryAreasApi";
import { storefrontTextApi } from "./storefrontTextApi";

afterEach(() => {
  cleanup();
  vi.restoreAllMocks();
  window.sessionStorage.clear();
});

async function english() {
  await localization.changeLanguage("en");
}

const cart = {
  id: "5",
  version: 3,
  items: [
    {
      sku_id: "41",
      quantity: 2,
      unit_price: "185.00",
      last_seen_unit_price: "185.00",
      line_total: "370.00",
      is_purchasable: true,
      requires_assent: false,
      issues: [],
    },
  ],
  subtotal: "370.00",
};

const areas = [
  { code: "DK", label_ar: "الدقهلية", label_en: "Dakahlia", available: true },
  {
    code: "ALX",
    label_ar: "الإسكندرية",
    label_en: "Alexandria",
    available: false,
  },
];

const transfer = {
  code: "instapay",
  name_ar: "إنستاباي",
  name_en: "InstaPay",
  destination: "shop@instapay",
  instructions: "Send the total, then upload the screenshot.",
};

const cash = {
  code: "cash_on_delivery",
  name_ar: "الدفع عند الاستلام",
  name_en: "Cash on delivery",
  destination: null,
  instructions: null,
};

const preview = (over: Record<string, unknown> = {}) => ({
  status: 200,
  body: {
    status: true,
    message: "",
    data: {
      cart_version: 3,
      quote_token: "quote-1",
      quote_expires_at: "2026-12-13T00:15:00.000000Z",
      items: [
        {
          sku_id: "41",
          quantity: 2,
          unit_price: "185.00",
          line_total: "370.00",
          is_purchasable: true,
          issues: [],
        },
      ],
      subtotal: "370.00",
      discount_total: "0.00",
      tax_total: null,
      delivery_fee: null,
      grand_total: "370.00",
      currency: "EGP",
      can_place_order: true,
      issues: [],
      payment_options: [transfer, cash],
      ...over,
    },
  },
});

const placed = {
  id: "77",
  // The real shape: a prefix and a ULID. A seven-character fixture cannot show whether the
  // number wraps or where it sits.
  order_number: "ORD-01M9RKH7Q4THPZRPSEJYHXFSPP",
  order_state: "created",
  payment_method: "online" as const,
  confirmed_at: null,
  self_cancel_until: null,
  grand_total: "370.00",
  currency: "EGP",
  created_at: "2026-12-13T00:05:00.000000Z",
  payment_state: "unpaid",
  delivery_state: "not_dispatched",
  items: [
    {
      line_key: "l1",
      sku_id: "41",
      name_ar_snapshot: "جوانتي نيتريل",
      name_en_snapshot: "Nitrile gloves",
      pack_snapshot: "box of 100",
      quantity: 2,
      unit_price: "185.00",
      line_total: "370.00",
    },
  ],
  address: {
    recipient_name: "Samir Fathy",
    mobile: "201012345678",
    street_details: "12 El Gomhoria St",
    region_code: "DK",
    region_label: "Dakahlia",
    delivery_notes: null,
    revision: 1,
  },
};

function mockReads(held: unknown = cart) {
  vi.spyOn(checkoutCartApi, "read").mockResolvedValue({
    status: 200,
    body: { status: true, message: "", data: held },
    etag: '"v3-cart"',
  } as never);
  vi.spyOn(checkoutCartApi, "sku").mockResolvedValue({
    status: 200,
    body: {
      status: true,
      message: "",
      data: {
        id: "41",
        name_ar: "جوانتي نيتريل",
        name_en: "Nitrile gloves",
        pack_variant: "box of 100",
      },
    },
    etag: '"sku-1-abc"',
  } as never);
  vi.spyOn(deliveryAreasApi, "list").mockResolvedValue({
    status: 200,
    body: { status: true, message: "", data: areas },
  } as never);
  vi.spyOn(storefrontTextApi, "read").mockResolvedValue({
    status: 200,
    body: {
      status: true,
      message: "",
      data: { payment_options: [transfer, cash], refund_policy: "" },
    },
  } as never);
}

function renderPage(signedIn = false, held: unknown = cart) {
  mockReads(held);
  return render(
    <MemoryRouter>
      <CheckoutPage signedIn={signedIn} />
    </MemoryRouter>,
  );
}

async function fillAddress() {
  fireEvent.change(screen.getByLabelText("Recipient"), {
    target: { value: "Samir Fathy" },
  });
  fireEvent.change(screen.getByLabelText("Mobile"), {
    target: { value: "01012345678" },
  });
  fireEvent.change(screen.getByLabelText("Street and number"), {
    target: { value: "12 El Gomhoria St" },
  });
  fireEvent.change(await screen.findByLabelText("Governorate"), {
    target: { value: "DK" },
  });
}

it("brings back the address the buyer typed before signing in", async () => {
  await english();
  window.sessionStorage.setItem(
    "dental-shop.checkout.address",
    JSON.stringify({
      recipient_name: "Samir Fathy",
      mobile: "01012345678",
      street_details: "12 El Gomhoria St",
      region_code: "DK",
      delivery_notes: "Call before arriving",
    }),
  );

  renderPage();

  expect((screen.getByLabelText("Recipient") as HTMLInputElement).value).toBe(
    "Samir Fathy",
  );
  expect(
    ((await screen.findByLabelText("Governorate")) as HTMLSelectElement).value,
  ).toBe("DK");
});

it("keeps what is typed in the draft as it is typed", async () => {
  await english();
  renderPage();

  fireEvent.change(screen.getByLabelText("Recipient"), {
    target: { value: "Samir" },
  });

  expect(
    JSON.parse(
      window.sessionStorage.getItem("dental-shop.checkout.address") ?? "{}",
    ),
  ).toMatchObject({ recipient_name: "Samir" });
});

it("sends a signed-out buyer to sign in, and back to this page", async () => {
  await english();
  renderPage();

  const link = await screen.findByRole("link", {
    name: /sign in to continue/i,
  });
  expect(link.getAttribute("href")).toBe("/account?next=%2Fcheckout");
});

it("shows what the cart holds before anything is placed", async () => {
  await english();
  renderPage();

  expect(await screen.findByText(/Nitrile gloves/)).toBeTruthy();
  expect(screen.getByText("× 2")).toBeTruthy();
  expect(screen.getByTestId("checkout-subtotal").textContent).toContain(
    "370.00 EGP",
  );
});

it("offers only the governorates the shop delivers to, and sends the code", async () => {
  await english();
  const review = vi
    .spyOn(checkoutApi, "preview")
    .mockResolvedValue(preview() as never);
  renderPage(true);

  const select = (await screen.findByLabelText(
    "Governorate",
  )) as HTMLSelectElement;
  expect(
    (screen.getByRole("option", { name: "Alexandria" }) as HTMLOptionElement)
      .disabled,
  ).toBe(true);
  await fillAddress();
  expect(select.value).toBe("DK");

  fireEvent.click(screen.getByRole("button", { name: /review the order/i }));

  await screen.findByTestId("checkout-delivery");
  expect(review.mock.calls[0]?.[0]).toMatchObject({
    cart_version: 3,
    payment_method: "online",
    address: { region_code: "DK", recipient_name: "Samir Fathy" },
  });
});

it("puts the delivery and the total the review gave in the summary", async () => {
  await english();
  const review = vi
    .spyOn(checkoutApi, "preview")
    .mockResolvedValue(
      preview({ delivery_fee: "45.00", grand_total: "415.00" }) as never,
    );
  renderPage(true);
  await fillAddress();

  fireEvent.click(screen.getByRole("button", { name: /review the order/i }));

  // The cart knows the subtotal and the review knows the delivery, so the summary shows both
  // rather than a subtotal wearing the word total.
  expect(
    (await screen.findByTestId("checkout-delivery")).textContent,
  ).toContain("45.00 EGP");
  expect(screen.getByTestId("preview-total").textContent).toContain(
    "415.00 EGP",
  );
  expect(review).toHaveBeenCalledTimes(1);
});

it("reads a zero delivery fee as free and still prints the total", async () => {
  await english();
  vi.spyOn(checkoutApi, "preview").mockResolvedValue(
    preview({ delivery_fee: "0.00", grand_total: "370.00" }) as never,
  );
  renderPage(true);
  await fillAddress();

  fireEvent.click(screen.getByRole("button", { name: /review the order/i }));

  // Free delivery is a price the shop set, so the buyer sees a total. Unknown delivery is not a
  // price, and the two cases must not render the same.
  expect(
    (await screen.findByTestId("checkout-delivery-amount")).textContent,
  ).toBe("Free");
  expect(screen.getByTestId("preview-total").textContent).toContain(
    "370.00 EGP",
  );
});

it("clears the review when the address changes after it", async () => {
  await english();
  vi.spyOn(checkoutApi, "preview").mockResolvedValue(
    preview({ delivery_fee: "45.00", grand_total: "415.00" }) as never,
  );
  renderPage(true);
  await fillAddress();

  fireEvent.click(screen.getByRole("button", { name: /review the order/i }));
  await screen.findByTestId("preview-total");

  fireEvent.change(screen.getByLabelText("Street and number"), {
    target: { value: "9 El Nasr St" },
  });

  // The review quoted the old street. Leaving the card up would show a total for an address the
  // buyer no longer has, and the server only refuses the stale quote after they press place.
  expect(screen.queryByTestId("preview-total")).toBeNull();
  expect(
    screen.getByRole("button", { name: /review the order/i }),
  ).toBeTruthy();
});

it("clears the review when the payment method changes after it", async () => {
  await english();
  vi.spyOn(checkoutApi, "preview").mockResolvedValue(
    preview({ delivery_fee: "45.00", grand_total: "415.00" }) as never,
  );
  renderPage(true);
  await fillAddress();

  fireEvent.click(screen.getByRole("button", { name: /review the order/i }));
  await screen.findByTestId("preview-total");

  fireEvent.click(screen.getByLabelText(/cash on delivery/i));

  expect(screen.queryByTestId("preview-total")).toBeNull();
  expect(
    screen.getByRole("button", { name: /review the order/i }),
  ).toBeTruthy();
});

it("prints the total once, in the review card", async () => {
  await english();
  vi.spyOn(checkoutApi, "preview").mockResolvedValue(
    preview({ delivery_fee: "45.00", grand_total: "415.00" }) as never,
  );
  renderPage(true);
  await fillAddress();

  fireEvent.click(screen.getByRole("button", { name: /review the order/i }));

  await screen.findByTestId("preview-total");
  // The summary row and the review card both printed it, so the same figure appeared twice on
  // one screen and the buyer had to check whether they were the same number. It stays beside the
  // button that charges it.
  const shown =
    (document.body.textContent ?? "").split("415.00 EGP").length - 1;
  expect(shown).toBe(1);
});

it("prints the total and says delivery is not charged when the fee is unpriced", async () => {
  await english();
  vi.spyOn(checkoutApi, "preview").mockResolvedValue(
    preview({ delivery_fee: null, grand_total: "415.00" }) as never,
  );
  renderPage(true);
  await fillAddress();

  fireEvent.click(screen.getByRole("button", { name: /review the order/i }));

  // Shipping is unpriced, so an order placed now carries no delivery charge: the row says that,
  // and the total is what the buyer pays. It must not read as a delivery charge still to come.
  expect(
    (await screen.findByTestId("checkout-delivery-amount")).textContent,
  ).toBe("Not charged on this order");
  expect(screen.getByTestId("preview-total").textContent).toContain(
    "415.00 EGP",
  );
  expect(document.body.textContent).not.toContain("Set by the governorate");
});

it("says the transfer screenshot comes after the order has a number", async () => {
  await english();
  renderPage(true);
  await fillAddress();

  fireEvent.click(screen.getByLabelText(/instapay/i));

  // The upload needs an order id, so the buyer is told here where the screenshot goes instead of
  // hunting for it on the next screen.
  expect(await screen.findByTestId("proof-after-placing")).toBeTruthy();
  expect(screen.queryByTestId("proof-after-placing")?.textContent).toContain(
    "next screen",
  );
});

it("shows the reasons the review gives instead of offering to place", async () => {
  await english();
  vi.spyOn(checkoutApi, "preview").mockResolvedValue(
    preview({
      can_place_order: false,
      quote_token: null,
      grand_total: null,
      issues: [
        {
          code: "DELIVERY_AREA_UNAVAILABLE",
          sku_id: null,
          field: "region_code",
          message: "We do not deliver there yet.",
        },
      ],
    }) as never,
  );
  renderPage(true);
  await fillAddress();

  fireEvent.click(screen.getByRole("button", { name: /review the order/i }));

  expect(await screen.findByText(/we do not deliver there yet/i)).toBeTruthy();
  expect(screen.queryByRole("button", { name: /place the order/i })).toBeNull();
});

it("places the order with the quote it showed, and clears the address draft", async () => {
  await english();
  vi.spyOn(checkoutApi, "preview").mockResolvedValue(preview() as never);
  const place = vi.spyOn(checkoutApi, "place").mockResolvedValue({
    status: 201,
    body: { status: true, message: "", data: { order: placed, payment: null } },
  } as never);
  renderPage(true);
  await fillAddress();

  fireEvent.click(screen.getByRole("button", { name: /review the order/i }));
  await screen.findByTestId("checkout-delivery");
  fireEvent.click(screen.getByRole("button", { name: /place the order/i }));

  expect(await screen.findByTestId("placed-number")).toBeTruthy();
  const [body, key] = place.mock.calls[0] ?? [];
  expect(body).toMatchObject({
    cart_version: 3,
    quote_token: "quote-1",
    payment_method: "online",
    payment_option: "instapay",
    address: { region_code: "DK" },
  });
  expect(key).toMatch(/^[0-9a-f-]{36}$/i);
  expect(
    window.sessionStorage.getItem("dental-shop.checkout.address"),
  ).toBeNull();
});

it("tells the buyer where to send a transfer and takes the screenshot", async () => {
  await english();
  vi.spyOn(checkoutApi, "preview").mockResolvedValue(preview() as never);
  vi.spyOn(checkoutApi, "place").mockResolvedValue({
    status: 201,
    body: { status: true, message: "", data: { order: placed, payment: null } },
  } as never);
  const upload = vi.spyOn(checkoutApi, "uploadProof").mockResolvedValue({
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
  renderPage(true);
  await fillAddress();

  fireEvent.click(screen.getByRole("button", { name: /review the order/i }));
  await screen.findByTestId("checkout-delivery");
  fireEvent.click(screen.getByRole("button", { name: /place the order/i }));
  await screen.findByTestId("placed-number");

  expect(screen.getByTestId("transfer-destination").textContent).toBe(
    "shop@instapay",
  );

  const file = new File(["png"], "transfer.png", { type: "image/png" });
  fireEvent.change(screen.getByLabelText("Transfer screenshot"), {
    target: { files: [file] },
  });
  fireEvent.click(screen.getByRole("button", { name: /send the screenshot/i }));

  expect(await screen.findByTestId("proof-sent")).toBeTruthy();
  expect(upload.mock.calls[0]?.[0]).toBe("77");
  expect(upload.mock.calls[0]?.[1]).toBe(file);
});

it("sends an empty cart back to the catalogue instead of offering checkout", async () => {
  await english();
  renderPage(false, null);

  expect(await screen.findByText(/nothing to check out/i)).toBeTruthy();
  expect(
    screen.queryByRole("button", { name: /review the order/i }),
  ).toBeNull();
  expect(
    screen.queryByRole("link", { name: /sign in to continue/i }),
  ).toBeNull();
});

it("reuses the same idempotency key when the buyer tries the same placement again", async () => {
  await english();
  vi.spyOn(checkoutApi, "preview").mockResolvedValue(preview() as never);
  const place = vi
    .spyOn(checkoutApi, "place")
    .mockRejectedValueOnce(new ApiError("network", "POST"))
    .mockResolvedValue({
      status: 201,
      body: {
        status: true,
        message: "",
        data: { order: placed, payment: null },
      },
    } as never);
  renderPage(true);
  await fillAddress();

  fireEvent.click(screen.getByRole("button", { name: /review the order/i }));
  await screen.findByTestId("checkout-delivery");
  fireEvent.click(screen.getByRole("button", { name: /place the order/i }));
  await screen.findByRole("alert");
  fireEvent.click(screen.getByRole("button", { name: /place the order/i }));
  await screen.findByTestId("placed-number");

  // The first attempt may have committed on the server before its response was
  // lost, so the retry has to be the same request, not a new one.
  expect(place).toHaveBeenCalledTimes(2);
  expect(place.mock.calls[0]?.[1]).toBe(place.mock.calls[1]?.[1]);
});

it("reuses the same idempotency key when the screenshot is sent again", async () => {
  await english();
  vi.spyOn(checkoutApi, "preview").mockResolvedValue(preview() as never);
  vi.spyOn(checkoutApi, "place").mockResolvedValue({
    status: 201,
    body: { status: true, message: "", data: { order: placed, payment: null } },
  } as never);
  const upload = vi
    .spyOn(checkoutApi, "uploadProof")
    .mockRejectedValueOnce(new ApiError("timeout", "POST"))
    .mockResolvedValue({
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
  renderPage(true);
  await fillAddress();

  fireEvent.click(screen.getByRole("button", { name: /review the order/i }));
  await screen.findByTestId("checkout-delivery");
  fireEvent.click(screen.getByRole("button", { name: /place the order/i }));
  await screen.findByTestId("placed-number");

  const file = new File(["png"], "transfer.png", { type: "image/png" });
  fireEvent.change(screen.getByLabelText("Transfer screenshot"), {
    target: { files: [file] },
  });
  fireEvent.click(screen.getByRole("button", { name: /send the screenshot/i }));
  await screen.findByRole("alert");
  fireEvent.click(screen.getByRole("button", { name: /send the screenshot/i }));
  await screen.findByTestId("proof-sent");

  expect(upload).toHaveBeenCalledTimes(2);
  expect(upload.mock.calls[0]?.[2]).toBe(upload.mock.calls[1]?.[2]);
});

it("says a stale review is stale instead of blaming the address", async () => {
  await english();
  vi.spyOn(checkoutApi, "preview").mockResolvedValue(preview() as never);
  vi.spyOn(checkoutApi, "place").mockRejectedValue(
    new ApiError("http", "POST", 422, undefined, undefined, "QUOTE_INVALID"),
  );
  renderPage(true);
  await fillAddress();

  fireEvent.click(screen.getByRole("button", { name: /review the order/i }));
  await screen.findByTestId("checkout-delivery");
  fireEvent.click(screen.getByRole("button", { name: /place the order/i }));

  const alert = await screen.findByRole("alert");
  expect(alert.textContent).toMatch(/review is out of date/i);
  expect(alert.textContent).not.toMatch(/address/i);
  // The stale review is dropped, so the buyer has to review again before placing.
  expect(screen.queryByRole("button", { name: /place the order/i })).toBeNull();
});

it("tells the buyer to check the address when the shop refuses it without a code", async () => {
  await english();
  vi.spyOn(checkoutApi, "preview").mockResolvedValue(preview() as never);
  // The controller answers a bad address with a bare 422 and no code today.
  vi.spyOn(checkoutApi, "place").mockRejectedValue(
    new ApiError("http", "POST", 422),
  );
  renderPage(true);
  await fillAddress();

  fireEvent.click(screen.getByRole("button", { name: /review the order/i }));
  await screen.findByTestId("checkout-delivery");
  fireEvent.click(screen.getByRole("button", { name: /place the order/i }));

  const alert = await screen.findByRole("alert");
  expect(alert.textContent).toMatch(/check it and try again/i);
});

it("sends the rail the buyer picked, not a fixed one", async () => {
  await english();
  vi.spyOn(checkoutApi, "preview").mockResolvedValue(preview() as never);
  const place = vi.spyOn(checkoutApi, "place").mockResolvedValue({
    status: 201,
    body: { status: true, message: "", data: { order: placed, payment: null } },
  } as never);
  renderPage(true);
  await fillAddress();

  fireEvent.click(screen.getByRole("radio", { name: /cash on delivery/i }));
  fireEvent.click(screen.getByRole("button", { name: /review the order/i }));
  await screen.findByTestId("checkout-delivery");
  fireEvent.click(screen.getByRole("button", { name: /place the order/i }));
  await screen.findByTestId("placed-number");

  expect(place.mock.calls[0]?.[0]).toMatchObject({
    payment_method: "cod",
    payment_option: "cash_on_delivery",
  });
});

it("does not call a failed cart read an empty cart", async () => {
  await english();
  vi.spyOn(checkoutCartApi, "read").mockRejectedValue(
    new ApiError("network", "GET"),
  );
  vi.spyOn(console, "error").mockImplementation(() => undefined);

  render(
    <MemoryRouter>
      <CheckoutPage signedIn={false} />
    </MemoryRouter>,
  );

  expect(await screen.findByText(/cart could not be loaded/i)).toBeTruthy();
  expect(screen.queryByText(/nothing to check out/i)).toBeNull();
  expect(screen.queryByText(/your cart is empty/i)).toBeNull();
});

it("tells the buyer a refused session is theirs to fix, not a generic failure", async () => {
  await english();
  vi.spyOn(checkoutApi, "preview").mockResolvedValue(preview() as never);
  vi.spyOn(checkoutApi, "place").mockRejectedValue(
    new ApiError("http", "POST", 403, undefined, undefined, "CSRF_FAILED"),
  );
  renderPage(true);
  await fillAddress();

  fireEvent.click(screen.getByRole("button", { name: /review the order/i }));
  await screen.findByTestId("checkout-delivery");
  fireEvent.click(screen.getByRole("button", { name: /place the order/i }));

  const alert = await screen.findByRole("alert");
  expect(alert.textContent).toMatch(/reload the page/i);
  expect(alert.textContent).not.toMatch(/could not be completed/i);
});

it("does not tell a buyer to reload when a 403 is not about the session proof", async () => {
  await english();
  vi.spyOn(checkoutApi, "preview").mockResolvedValue(preview() as never);
  // A disabled account or a missing capability: reloading cannot change it.
  vi.spyOn(checkoutApi, "place").mockRejectedValue(
    new ApiError("http", "POST", 403, undefined, undefined, "FORBIDDEN"),
  );
  renderPage(true);
  await fillAddress();

  fireEvent.click(screen.getByRole("button", { name: /review the order/i }));
  await screen.findByTestId("checkout-delivery");
  fireEvent.click(screen.getByRole("button", { name: /place the order/i }));

  const alert = await screen.findByRole("alert");
  expect(alert.textContent).toMatch(/could not be completed/i);
  expect(alert.textContent).not.toMatch(/reload/i);
});

it("shows the address the order carries, not the one in the form", async () => {
  await english();
  vi.spyOn(checkoutApi, "preview").mockResolvedValue(preview() as never);
  vi.spyOn(checkoutApi, "place").mockResolvedValue({
    status: 201,
    body: {
      status: true,
      message: "",
      data: {
        order: {
          ...placed,
          address: {
            ...placed.address,
            street_details: "99 El Nasr St",
            region_label: "Cairo",
          },
        },
        payment: null,
      },
    },
  } as never);
  renderPage(true);
  await fillAddress();

  fireEvent.click(screen.getByRole("button", { name: /review the order/i }));
  await screen.findByTestId("checkout-delivery");
  fireEvent.click(screen.getByRole("button", { name: /place the order/i }));

  // The order is what the shop will deliver to. Rendering the form's draft instead would show a
  // street the buyer typed after placing, or one the order never carried.
  const shown = (await screen.findByTestId("placed-address")).textContent ?? "";
  expect(shown).toContain("99 El Nasr St");
  expect(shown).toContain("Cairo");
  expect(shown).not.toContain("12 El Gomhoria St");
});

it("says what happens next once the order exists", async () => {
  await english();
  vi.spyOn(checkoutApi, "preview").mockResolvedValue(preview() as never);
  vi.spyOn(checkoutApi, "place").mockResolvedValue({
    status: 201,
    body: { status: true, message: "", data: { order: placed, payment: null } },
  } as never);
  renderPage(true);
  await fillAddress();

  fireEvent.click(screen.getByRole("button", { name: /review the order/i }));
  await screen.findByTestId("checkout-delivery");
  fireEvent.click(screen.getByRole("button", { name: /place the order/i }));

  await screen.findByTestId("placed-number");
  for (const step of [
    "We confirm the order",
    "We pack it",
    "You receive and pay",
  ]) {
    expect(screen.getByText(step)).toBeTruthy();
  }
});

it("keeps the transfer screenshot off a cash order", async () => {
  await english();
  vi.spyOn(checkoutApi, "preview").mockResolvedValue(preview() as never);
  vi.spyOn(checkoutApi, "place").mockResolvedValue({
    status: 201,
    body: {
      status: true,
      message: "",
      data: { order: { ...placed, payment_method: "cod" }, payment: null },
    },
  } as never);
  renderPage(true);
  await fillAddress();

  fireEvent.click(screen.getByLabelText(/cash on delivery/i));
  fireEvent.click(screen.getByRole("button", { name: /review the order/i }));
  await screen.findByTestId("checkout-delivery");
  fireEvent.click(screen.getByRole("button", { name: /place the order/i }));

  await screen.findByTestId("placed-number");
  // Nothing is transferred on a cash order, so there is nothing to send a screenshot of, and
  // the screen says where the money goes instead.
  expect(screen.queryByLabelText("Transfer screenshot")).toBeNull();
  expect(screen.getByText(/pay the courier in cash/i)).toBeTruthy();
});
