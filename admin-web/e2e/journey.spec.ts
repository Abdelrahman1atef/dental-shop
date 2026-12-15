import { mkdirSync } from "node:fs";
import { dirname, resolve } from "node:path";
import { expect, test } from "@playwright/test";
import {
  adminJourney,
  expectEveryStepCalled,
  unconsumedStage,
} from "./journey/adminJourney";

/**
 * Where a frame is written. Playwright runs from `admin-web`, and the frames belong with the other evidence at the repo
 * root, so the path is resolved once here rather than typed into four calls that could drift apart.
 */
function evidenceFrame(name: string): string {
  const file = resolve(
    process.cwd(),
    "..",
    "docs/evidence/f05-shipments",
    name,
  );
  mkdirSync(dirname(file), { recursive: true });
  return file;
}

/**
 * The admin journey: a real order, driven through the real API, landing on a real screen.
 *
 * Nothing here is stubbed. The order is the one the storefront purchase created, the pick, pack, validate, stage and
 * dispatch are the console's own operations against MySQL, and the two screens are photographed from that stack. The
 * stub specs beside this one keep testing wiring without a backend; this is the thing that proves a server answered.
 *
 * The frames show the admin's unstyled class names exactly as they ship: `admin-hint` and its eight neighbours are
 * recorded in admin-web/src/core/theme/classNames.test.ts as deferred, and styling them here would be the design pass
 * that comment says must happen all at once.
 */
test("an order becomes a shipment the console can read, and a document its handover did not consume is refused", async ({
  page,
}) => {
  const journey = await adminJourney(page);

  await journey.step("signIn");
  await journey.step("newestOrder");
  await journey.step("pickPackValidate");
  await journey.step("stageHandover");
  await journey.step("dispatch");

  // The document backs the shipment before anything is flipped: a refusal that came from a broken stack would be
  // indistinguishable from the guard working, so the successful render comes first.
  await journey.step("openShipments");
  const panel = page.getByRole("region", { name: "Shipments" });
  await panel.getByRole("button", { name: /ORD-/ }).first().click();
  const detail = page.getByRole("article", { name: "Shipment detail" });
  await expect(detail).toBeVisible();
  await expect(detail).toContainText("handover.png");

  for (const width of [390, 1440] as const) {
    await page.setViewportSize({ width, height: 900 });
    await expect(detail).toBeVisible();
    await page.screenshot({
      path: evidenceFrame(`shipment-detail-${width}.png`),
      fullPage: true,
    });
  }

  // Now the flip, and only now: the same shipment, with the stage its handover consumed put back to staged.
  unconsumedStage(journey.state.evidenceId);
  await journey.step("openRefusedShipment");
  const refusal = page.getByRole("alert");
  await expect(refusal).toContainText("was not consumed by its own handover");
  await expect(
    page.getByRole("article", { name: "Shipment detail" }),
  ).toHaveCount(0);

  for (const width of [390, 1440] as const) {
    await page.setViewportSize({ width, height: 900 });
    await expect(refusal).toBeVisible();
    await page.screenshot({
      path: evidenceFrame(`shipment-refused-${width}.png`),
      fullPage: true,
    });
  }

  expectEveryStepCalled(journey.called);
});
