import { expect, test } from "@playwright/test";

test("loads the foundation shell", async ({ page }) => {
  await page.goto("/");
  await expect(page.getByRole("heading", { name: "كيلان كير" })).toBeVisible();

  // The top bar is the one place the brand's mark appears in this app, and it is the only screen
  // a reviewer can look at to see it. The file is checked rather than the pixels: a broken path
  // renders nothing, and the name beside it would still pass the assertion above.
  const mark = page.locator(".admin-brand-mark");
  await expect(mark).toHaveAttribute("src", "/brand/kelancare-mark.svg");
  await expect
    .poll(() => mark.evaluate((image: HTMLImageElement) => image.naturalWidth))
    .toBeGreaterThan(0);

  await page.setViewportSize({ width: 390, height: 844 });
  await page.screenshot({ path: "test-results/screenshots/admin-390.png" });
});
