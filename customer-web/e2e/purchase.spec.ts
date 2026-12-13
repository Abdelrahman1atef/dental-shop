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

// The seed writes both names; the app renders whichever locale is active, so the
// spec matches by either rather than assuming one.
const PRODUCT_NAME = /Nitrile gloves|جوانتي نيتريل/;
// The reference the owner asked for: ORD- and six characters from an alphabet without the
// confusables, so no O, 0, I, 1, L or U can appear in it.
const ORDER_NUMBER = /ORD-[2-9A-HJKMNP-TV-Z]{6}/;

/**
 * What the screens look like, captured on the way through the flow.
 *
 * These land under `test-results/`, which the workflow already uploads on every run
 * (`if: always()`), so a green run hands back the pictures as well as a red one. They
 * are the only visual evidence of the storefront that exists: PHP is not in every
 * agent's environment, so "verified by DOM assertions" stops being the best answer.
 */
const SCREENSHOT_DIR = "test-results/screenshots";

async function capture(page: Page, name: string): Promise<void> {
  // A full-page screenshot does not scroll the page, and the cards load their images
  // lazily, so without this the rows below the fold come out blank and read as products
  // with no picture. Step down the page once, then return to the top before capturing.
  await page.evaluate(async () => {
    for (let y = 0; y < document.body.scrollHeight; y += window.innerHeight) {
      window.scrollTo(0, y);
      await new Promise((resolve) => setTimeout(resolve, 50));
    }
    window.scrollTo(0, 0);
    // Wait on the images rather than on the clock: every image the page has asked for
    // is either decoded or failed, which is what "loaded" means here. The timeout is
    // tolerated rather than thrown, so a slow run captures what it has instead of
    // failing the purchase it came to prove.
    await Promise.race([
      new Promise<void>((resolve) => {
        const check = () =>
          Array.from(document.images).every((image) => image.complete)
            ? resolve()
            : window.setTimeout(check, 50);
        check();
      }),
      new Promise<void>((resolve) => window.setTimeout(resolve, 3000)),
    ]);
  });
  // Both widths the design is judged at. The desktop capture keeps the flow's own
  // viewport; the phone one is set, shot and put back, so a later step in the flow
  // still sees the page it expects.
  const original = page.viewportSize();
  await page.setViewportSize({ width: 1440, height: 900 });
  await page.screenshot({
    path: `${SCREENSHOT_DIR}/${name}-1440.png`,
    fullPage: true,
  });
  await page.setViewportSize({ width: 390, height: 844 });
  await page.screenshot({
    path: `${SCREENSHOT_DIR}/${name}-390.png`,
    fullPage: true,
  });
  // The smallest width the design is judged at. A layout that only holds at 390 is the failure
  // this catches, and it is the width the owner's own prototype was checked at.
  await page.setViewportSize({ width: 320, height: 844 });
  await page.screenshot({
    path: `${SCREENSHOT_DIR}/${name}-320.png`,
    fullPage: true,
  });
  // A full-page screenshot is as wide as the page's scroll width, so a capture that
  // comes back wider than the viewport is a phone layout that scrolls sideways, which is what a
  // buyer on a phone sees: the header and the grid clipped at the edge. This ran on every pull
  // request for weeks and never failed, because nothing here looked at the width of what it was
  // photographing. Both widths are checked, since a layout can hold at 390 and break at 320.
  for (const width of [390, 320]) {
    await page.setViewportSize({ width, height: 844 });
    const overflow = await page.evaluate(() => {
      const viewport = document.documentElement.clientWidth;
      const scrollWidth = document.documentElement.scrollWidth;
      if (scrollWidth <= viewport) return null;
      const widest = Array.from(document.querySelectorAll("body *"))
        .map((element) => ({
          name: `${element.tagName.toLowerCase()}.${String(element.className)}`,
          width: Math.round(element.getBoundingClientRect().width),
        }))
        .sort((left, right) => right.width - left.width)[0];
      return { viewport, scrollWidth, widest };
    });
    expect(
      overflow,
      overflow === null
        ? ""
        : `${name} scrolls sideways at ${width}: the page is ${overflow.scrollWidth}px wide in a ${overflow.viewport}px viewport, widest element ${overflow.widest.name} at ${overflow.widest.width}px`,
    ).toBeNull();
  }
  if (original !== null) await page.setViewportSize(original);
}

async function signInAsDevCustomer(
  page: Page,
  baseURL: string | undefined,
): Promise<void> {
  // The origin comes from the config rather than from a literal: the dev sign-in answers
  // 403 to an origin it does not recognise, and two places to change a port is one too many.
  const origin = new URL(baseURL ?? "http://127.0.0.1:5175").origin;
  const response = await page.request.post("/api/v1/auth/dev-login", {
    headers: { Origin: origin, Accept: "application/json" },
  });
  expect(
    response.status(),
    "the dev sign-in must be available in this environment",
  ).toBe(200);
}

test("a guest fills a cart, signs in, keeps the address, and places an order the history shows", async ({
  page,
  baseURL,
}) => {
  // 1. The shop, and the product the seed asserts by name rather than by id. It is found by searching
  //    for it: the grid opens sorted by name, twelve to a page, and the seeded catalogue is larger than a
  //    page, so scanning page one for a card is a test of where a product happens to sort rather than of
  //    whether a buyer can find and buy it.
  await page.goto("/");
  // The home is being rebuilt under this flow, and it no longer opens on a searchable grid: it opens on a
  // band and the quick-order panel. Rather than assert a layout that is mid-change, the spec asks the API
  // for the seeded code and opens that product's page. The purchase is what this test is for; the shape of
  // the home is a screen test's business, and it has its own.
  await expect(page.getByRole("heading", { level: 1 })).toBeVisible();
  await capture(page, "home");
  const found = await page.request.get("/api/v1/catalog/skus?code=GLV-NIT-M");
  expect(
    found.ok(),
    `the catalogue refused the code lookup: ${found.status()}`,
  ).toBe(true);
  const body = await found.json();
  expect(
    body.pagination.total,
    "the seed must carry the code the flow buys, and the code filter must find exactly it",
  ).toBe(1);
  // The product page takes the product group, not the SKU: the SKU the code names is one variant of it.
  const productId = body.data[0].product_group_id;
  expect(
    productId,
    "the seeded SKU must belong to a product group",
  ).toBeTruthy();
  await page.goto(`/product/${productId}`);

  // 2. The product page. Add is disabled until a variant is chosen, which is the
  //    rule the whole catalogue rests on, so the spec takes the same path a buyer
  //    does: pick a size, then add.
  await expect(page.getByRole("heading", { level: 1 })).toContainText(
    PRODUCT_NAME,
  );
  await capture(page, "product");
  const add = page.getByRole("button", { name: /أضف إلى السلة|Add to cart/ });
  await expect(add).toBeDisabled();
  await page
    .getByRole("group", { name: /المقاس|Size/ })
    .getByRole("button")
    .first()
    .click();
  await expect(add).toBeEnabled();
  // The click is only half the story: the line has to reach the API, and a refusal
  // here would otherwise show up three screens later as an empty cart.
  // Adding a line is PUT /cart/items/{sku}, not the POST that opens the cart: the
  // open can answer 200 while the line is refused, so the wait names the write.
  const [added] = await Promise.all([
    page.waitForResponse(
      (response) =>
        response.request().method() === "PUT" &&
        /\/cart\/items\//.test(response.url()),
    ),
    add.click(),
  ]);
  expect(
    added.ok(),
    `the cart refused the line: ${added.status()} ${await added.text()}`,
  ).toBe(true);

  // 3. The cart holds the line, as a guest with no account.
  await page.goto("/cart");
  await expect(page.getByRole("heading", { level: 1 })).toContainText(
    /سلتك|Your cart/,
  );
  await expect(page.getByText(PRODUCT_NAME).first()).toBeVisible();
  // The same width assertion runs inside capture(), so every screen the flow passes
  // through is now checked for a sideways scroll, not only the two it started with.
  await capture(page, "cart");

  // 4. Checkout asks for the address before it asks for an account.
  await page.goto("/checkout");
  const address = {
    recipient: "منى عاطف",
    mobile: "01022322742",
    street: "٧ شارع الجمهورية",
  };
  await page.getByLabel(/المستلم|Recipient/).fill(address.recipient);
  await page.getByLabel(/رقم الموبايل|Mobile/).fill(address.mobile);
  await page.getByLabel(/الشارع والرقم|Street and number/).fill(address.street);
  const governorate = page.getByLabel(/المحافظة|Governorate/);
  // The first governorate the shop actually delivers to, rather than a code the
  // spec would have to keep in step with the seed.
  const covered = await governorate
    .locator("option:not([disabled])")
    .nth(1)
    .getAttribute("value");
  expect(covered, "the seed must open at least one governorate").toBeTruthy();
  await governorate.selectOption(covered as string);
  // By label, not by position: if the seed ever lists another method first, a positional
  // pick takes that path and fails at the placed screen, which reads like a broken order.
  await page
    .getByRole("radio", { name: /الدفع عند الاستلام|Cash on delivery/ })
    .check();

  // A guest cannot review or place: the rail offers the sign-in link instead.
  await expect(
    page.getByRole("button", { name: /مراجعة الطلب|Review the order/ }),
  ).toHaveCount(0);

  // 5. Signing in, through the same endpoint the one-click page calls.
  await signInAsDevCustomer(page, baseURL);

  // 6. Back on checkout with the address still there: the whole point of the flow.
  await page.goto("/checkout");
  await expect(page.getByLabel(/المستلم|Recipient/)).toHaveValue(
    address.recipient,
  );
  await expect(page.getByLabel(/رقم الموبايل|Mobile/)).toHaveValue(
    address.mobile,
  );
  await expect(page.getByLabel(/الشارع والرقم|Street and number/)).toHaveValue(
    address.street,
  );
  await expect(governorate).toHaveValue(covered as string);

  // 7. The cart line survived the sign-in merge.
  await expect(page.getByText(PRODUCT_NAME).first()).toBeVisible();
  await capture(page, "checkout");

  // 8. Review, then place. The total the review shows is the one the order must
  //    charge, so the spec carries it across rather than accepting any number.
  await page
    .getByRole("button", { name: /مراجعة الطلب|Review the order/ })
    .click();
  const total = page.getByTestId("preview-total");
  await expect(total).toContainText("EGP");
  const reviewed = (await total.textContent())?.match(/[\d,]+\.\d{2}/)?.[0];
  expect(reviewed, "the review must show a total").toBeTruthy();
  // The delivery row and the total only exist after the review, so this frame is the only
  // evidence of what the buyer is shown before they place.
  await capture(page, "checkout-review");

  await page
    .getByRole("button", { name: /تأكيد الطلب|Place the order/ })
    .click();
  await expect(
    page.getByRole("heading", { name: /تم إنشاء الطلب|Order placed/ }),
  ).toBeVisible();
  const number = (await page.getByTestId("placed-number").textContent())?.match(
    ORDER_NUMBER,
  )?.[0];
  expect(number, "the placed screen must show the order number").toBeTruthy();
  await expect(page.getByText(reviewed as string).first()).toBeVisible();
  await capture(page, "confirmation");

  // 9. The buyer's own history shows that order, found by number rather than position.
  await page.goto("/orders");
  await expect(page.getByRole("heading", { level: 1 })).toContainText(
    /طلباتي|My orders/,
  );
  await expect(page.getByText(number as string)).toBeVisible();
});
