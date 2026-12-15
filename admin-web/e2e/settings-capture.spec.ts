import { expect, test } from "@playwright/test";
import { signIn } from "./adminSignIn";
import { capture } from "./capture";

/**
 * The two settings screens, photographed against the real stack.
 *
 * These are the next two after the content panel, and the reason is the shape that broke there rather than
 * convenience: both have their own projection (`TaxSettingProjection`, `DeliveryCoverageProjection`), their own
 * ETag and their own write path, which is exactly the structure whose mismatch no unit test can see - the unit
 * tests stub the projection, so a key the server omits and the client requires passes every one of them.
 *
 * One file, one test per screen: a red names the screen rather than "the settings capture".
 *
 * Both sign in through the shared `signIn` helper, which is the launcher's one-click page - the only sign-in the
 * local stack has - and it lands on "/" before either screen is opened.
 */
test("the tax setting renders, at both widths", async ({ page }) => {
  await signIn(page);
  // The screen has its own address: the router builds one route per section.
  await page.goto("/tax");

  // The panel only renders once the read returned a document with an ETag: it returns null while `setting` is
  // null, so a refused session or an unseeded row leaves no heading and no save button at all.
  await expect(
    page.getByRole("heading", { name: /^Tax$|^الضريبة$/ }),
  ).toBeVisible();
  // Disabled, and disabled is the stronger assertion here: the panel returns null without a document, so a
  // rendered button already means the read landed, and the save then stays shut because the seeded label is
  // empty and `canSave` requires a non-empty one. Typing a label first would photograph text nobody approved.
  await expect(
    page.getByRole("button", { name: /Save tax setting|حفظ إعداد الضريبة/ }),
  ).toBeDisabled();

  await capture(page, "admin-tax-setting");
});

test("the delivery coverage renders, at both widths", async ({ page }) => {
  await signIn(page);
  await page.goto("/delivery-areas");

  await expect(
    page.getByRole("heading", { name: /Delivery areas|مناطق التوصيل/ }),
  ).toBeVisible();
  // The save button is disabled while a write is in flight, not while the read is missing, so enabled means the
  // countries came back: an empty list would render an empty fieldset rather than an error.
  await expect(
    page.getByRole("button", { name: /Save delivery areas|حفظ مناطق التوصيل/ }),
  ).toBeEnabled();
  await expect(
    page.getByRole("listitem").first(),
    "the seeded catalogue must include at least one delivery country, or this screen renders an empty tree",
  ).toBeVisible();

  await capture(page, "admin-delivery-coverage");
});
