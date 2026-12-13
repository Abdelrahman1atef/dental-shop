import { expect, test, type Page } from "@playwright/test";

/**
 * One whole purchase, through the screens, against a running API.
 *
 * This is a flow test rather than a screen test, so it crosses the app boundary on
 * purpose: every assertion is made through what the buyer sees, while the state it
 * depends on lives in the API and the database behind it.
 *
 * The sign-in is the dev endpoint the launcher's one-click page calls, posted from
 * the app's own origin because that is the origin whose cookie the app reads.
 */

// The seed writes both names; the app renders whichever locale is active, so
// the spec matches the product by either rather than assuming one.
const PRODUCT_NAME = /Nitrile gloves|جوانتي نيتريل/;

async function signInAsDevCustomer(page: Page): Promise<void> {
  const response = await page.request.post("/api/v1/auth/dev-login", {
    headers: { Origin: "http://127.0.0.1:5175", Accept: "application/json" },
  });
  expect(response.status(), "the dev sign-in must be available in this environment").toBe(200);
}

test("a guest fills a cart, signs in, keeps the address, and places an order the history shows", async ({ page }) => {
  // 1. The shop, and the product the seed asserts by name rather than by id.
  await page.goto("/");
  const product = page.getByRole("link", { name: PRODUCT_NAME }).first();
  await expect(product).toBeVisible();
  await product.click();

  // 2. The product page, and the variant's own add button.
  await expect(page.getByRole("heading", { level: 1 })).toContainText(PRODUCT_NAME);
  const add = page.getByRole("button").filter({ hasText: /أضف|Add/ }).first();
  await add.click();

  // 3. The cart holds the line, as a guest with no account.
  await page.goto("/cart");
  await expect(page.getByRole("heading", { level: 1 })).toBeVisible();
  await expect(page.getByText(PRODUCT_NAME).first()).toBeVisible();

  // 4. Checkout asks for the address before it asks for an account.
  await page.goto("/checkout");
  const address = {
    recipient: "منى عاطف",
    mobile: "01022322742",
    street: "٧ شارع الجمهورية",
  };
  await page.getByLabel(/المستلم|Recipient/).fill(address.recipient);
  await page.getByLabel(/رقم الموبايل|Mobile/).fill(address.mobile);
  await page.getByLabel(/الشارع|Street/).fill(address.street);
  await page.getByLabel(/المحافظة|Governorate/).click();
  await page.getByRole("option").first().click();

  // 5. Signing in, through the same endpoint the one-click page calls.
  await signInAsDevCustomer(page);

  // 6. Back on checkout with the address still there: the whole point of the flow.
  await page.goto("/checkout");
  await expect(page.getByLabel(/المستلم|Recipient/)).toHaveValue(address.recipient);
  await expect(page.getByLabel(/رقم الموبايل|Mobile/)).toHaveValue(address.mobile);
  await expect(page.getByLabel(/الشارع|Street/)).toHaveValue(address.street);

  // 7. The cart line survived the sign-in merge.
  await expect(page.getByText(PRODUCT_NAME).first()).toBeVisible();

  // 8. Place it, and keep the number the placed screen shows.
  await page.getByRole("button").filter({ hasText: /إتمام|Place/ }).first().click();
  await expect(page.getByRole("heading", { name: /تم إنشاء الطلب|Order placed/ })).toBeVisible();
  const placedNumber = (await page.getByText(/ORD-[A-Z0-9]+/).first().textContent())?.match(/ORD-[A-Z0-9]+/)?.[0];
  expect(placedNumber, "the placed screen must show the order number").toBeTruthy();

  // 9. The buyer's own history shows that order, found by number rather than position.
  await page.goto("/orders");
  await expect(page.getByText(placedNumber as string)).toBeVisible();
});
