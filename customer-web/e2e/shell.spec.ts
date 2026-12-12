import { expect, test } from "@playwright/test";

test("loads the storefront", async ({ page }) => {
  await page.goto("/");
  // The shop is the front page now; the account page lives at /account.
  await expect(
    page.getByRole("heading", {
      name: "كل ما تحتاجه العيادة في متجر واحد",
    }),
  ).toBeVisible();
  await expect(
    page.getByRole("link", { name: /متجر مستلزمات الأسنان/ }),
  ).toBeVisible();
});
