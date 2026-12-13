// This script photographed the storefront prototype that was approved on 2026-12-13.
// It is kept as the record of how the images beside it were made. It no longer runs:
// it reads docs/design/prototype/<screen>.html, and that directory was never in the
// repository and is gone. The images are the surviving copy of the design.
import { chromium } from "playwright";
import { mkdirSync } from "node:fs";

const screens = ["home", "listing", "product", "cart", "checkout", "confirm"];
const widths = [
  { name: "1440", width: 1440, height: 1000 },
  { name: "390", width: 390, height: 844 },
];

mkdirSync("shots", { recursive: true });
const browser = await chromium.launch();
for (const w of widths) {
  const page = await browser.newPage({ viewport: { width: w.width, height: w.height }, deviceScaleFactor: 1 });
  for (const screen of screens) {
    await page.goto(`file:///home/sandbox/work/dental-shop/docs/design/prototype/${screen}.html`, { waitUntil: "networkidle" });
    await page.waitForTimeout(400);
    await page.screenshot({ path: `/home/sandbox/work/dental-shop/docs/design/prototype/shots/${screen}-${w.name}.png`, fullPage: true });
    console.log(screen, w.name);
  }
  await page.close();
}
await browser.close();
