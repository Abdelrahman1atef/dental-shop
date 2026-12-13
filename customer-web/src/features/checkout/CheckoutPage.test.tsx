import { cleanup, fireEvent, render, screen } from "@testing-library/react";
import { MemoryRouter } from "react-router";
import { afterEach, expect, it, vi } from "vitest";
import { localization } from "@/core/localization";
import { checkoutCartApi } from "./checkoutCartApi";
import { CheckoutPage } from "./CheckoutPage";
import { deliveryAreasApi } from "./deliveryAreasApi";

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

function renderPage(signedIn = false, held: unknown = cart) {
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
  return render(
    <MemoryRouter>
      <CheckoutPage signedIn={signedIn} />
    </MemoryRouter>,
  );
}

it("brings back the address the buyer typed before signing in", async () => {
  await english();
  vi.spyOn(deliveryAreasApi, "list").mockResolvedValue({
    status: 200,
    body: {
      status: true,
      message: "",
      data: [
        {
          code: "EG",
          name_ar: "مصر",
          name_en: "Egypt",
          regions: [{ code: "DK", name_ar: "الدقهلية", name_en: "Dakahlia" }],
        },
      ],
    },
  } as never);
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
    (screen.getByLabelText("Street and number") as HTMLInputElement).value,
  ).toBe("12 El Gomhoria St");
  expect(
    ((await screen.findByLabelText("Governorate")) as HTMLSelectElement).value,
  ).toBe("DK");
});

it("keeps what is typed in the draft as it is typed", async () => {
  await english();
  vi.spyOn(deliveryAreasApi, "list").mockResolvedValue({
    status: 200,
    body: { status: true, message: "", data: [] },
  } as never);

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
  vi.spyOn(deliveryAreasApi, "list").mockResolvedValue({
    status: 200,
    body: { status: true, message: "", data: [] },
  } as never);

  renderPage();

  const link = await screen.findByRole("link", {
    name: /sign in to continue/i,
  });
  expect(link.getAttribute("href")).toBe("/account?next=%2Fcheckout");
});

it("shows what the cart holds before anything is placed", async () => {
  await english();
  vi.spyOn(deliveryAreasApi, "list").mockResolvedValue({
    status: 200,
    body: { status: true, message: "", data: [] },
  } as never);

  renderPage();

  expect(await screen.findByText(/Nitrile gloves/)).toBeTruthy();
  expect(screen.getByText("× 2")).toBeTruthy();
  expect(screen.getByTestId("checkout-subtotal").textContent).toContain(
    "370.00 EGP",
  );
});

it("says plainly when no delivery area can be named, instead of guessing one", async () => {
  await english();
  // The shape the endpoint returns today: names, no region code.
  vi.spyOn(deliveryAreasApi, "list").mockResolvedValue({
    status: 200,
    body: {
      status: true,
      message: "",
      data: [
        {
          code: "EG",
          name_ar: "مصر",
          name_en: "Egypt",
          regions: [{ name_ar: "الدقهلية", name_en: "Dakahlia" }],
        },
      ],
    },
  } as never);

  renderPage();

  // Wait for the areas to arrive: the answer that matters is what the screen
  // says once it knows the regions carry no code, not before it asked.
  await screen.findByRole("option", { name: "Dakahlia" });
  const select = screen.getByLabelText("Governorate") as HTMLSelectElement;
  expect(select.disabled).toBe(true);
  expect(
    await screen.findByText(/cannot name a delivery area yet/i),
  ).toBeTruthy();
});

it("keeps the place-order action on screen but shut while placement is not wired", async () => {
  await english();
  vi.spyOn(deliveryAreasApi, "list").mockResolvedValue({
    status: 200,
    body: {
      status: true,
      message: "",
      data: [
        {
          code: "EG",
          name_ar: "مصر",
          name_en: "Egypt",
          regions: [{ code: "DK", name_ar: "الدقهلية", name_en: "Dakahlia" }],
        },
      ],
    },
  } as never);

  renderPage(true);

  await screen.findByRole("option", { name: "Dakahlia" });
  const place = screen.getByRole("button", { name: /place the order/i });
  expect((place as HTMLButtonElement).disabled).toBe(true);
  expect(
    await screen.findByText(/placing the order is not available yet/i),
  ).toBeTruthy();
  // A shut button has to say why, to a screen reader as well as to the eye.
  const describedBy = place.getAttribute("aria-describedby") ?? "";
  expect(document.getElementById(describedBy)?.textContent).toMatch(
    /placing the order is not available yet/i,
  );
});

it("sends an empty cart back to the catalogue instead of offering checkout", async () => {
  await english();
  vi.spyOn(deliveryAreasApi, "list").mockResolvedValue({
    status: 200,
    body: { status: true, message: "", data: [] },
  } as never);
  renderPage(false, null);

  expect(await screen.findByText(/nothing to check out/i)).toBeTruthy();
  expect(screen.queryByRole("button", { name: /place the order/i })).toBeNull();
  expect(
    screen.queryByRole("link", { name: /sign in to continue/i }),
  ).toBeNull();
});
