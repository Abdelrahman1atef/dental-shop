import { expect, type Page } from "@playwright/test";

/** Where the pictures land, which the workflow uploads on every run. */
export const SCREENSHOT_DIR = "test-results/screenshots";

/**
 * The screen at both widths the design is judged at, and the width assertion.
 *
 * The same shape as the storefront's capture(): a full-page screenshot is as wide as
 * the page's scroll width, so a capture wider than 390 is a phone layout that scrolls
 * sideways. That went unnoticed on the storefront for weeks because nothing looked at
 * the width of what it was photographing, so it is checked here from the start.
 */
export async function capture(page: Page, name: string): Promise<void> {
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
      : `${name} scrolls sideways at 390: the page is ${overflow.scrollWidth}px wide in a ${overflow.viewport}px viewport, widest element ${overflow.widest.name} at ${overflow.widest.width}px`,
  ).toBeNull();
  if (original !== null) await page.setViewportSize(original);
}
