import { expect, test } from "@playwright/test";
import { signIn } from "./adminSignIn";
import { capture } from "./capture";

/**
 * The receiving screen, photographed against the real stack.
 *
 * No stub exists for this one - there is no `receiving.spec.ts` - so nothing has ever opened it except a unit test
 * that mounts the panel with made-up access. This is the first time the screen runs against a real session and real
 * reads, which is exactly the gap the picking capture found a 500 in.
 */
test("the receiving screen renders, at both widths", async ({ page }) => {
  await signIn(page);
  // The screen has its own address: the router builds one route per section.
  await page.goto("/receiving");

  await expect(
    page.getByRole("heading", {
      name: /^Receiving, QC & lots$|^الاستلام وفحص الجودة والدفعات$/,
    }),
  ).toBeVisible();

  // Both lists render only when the session carries their reads - `F06-API-001` for the lots, `F06-API-004` for the
  // receipts - so their headings are the proof that the seeded owner's receiving grant reaches this far. The section
  // is outside the read, so this is about the grant and not yet about the answer.
  await expect(
    page.getByRole("heading", { name: /^Inventory lots$|^دفعات المخزون$/ }),
  ).toBeVisible();
  await expect(
    page.getByRole("heading", { name: /^Receipts$|^الإيصالات$/ }),
  ).toBeVisible();

  // The reads answered. This panel gives an empty list no sentence of its own, so a list with nothing in it and a
  // successful read look identical in the DOM; the one thing a failed read adds is its notice, rendered as a status.
  // Absence of that notice is therefore the strongest thing this screen allows, and it fails the moment either read
  // errors - which is how the picking capture caught a 500 that no test could see.
  await expect(page.getByRole("status")).toHaveCount(0);

  // The panel's actions are live, not shut. The ledger's submit is the one action a fresh shop can use without a row,
  // so asserting it is enabled says the form is wired - and it is the assertion #279 needs to keep: today that button
  // carries no class and renders as bare text, so a disabled state and an enabled one look the same in the frame. The
  // enabled state is what the DOM can still prove.
  await expect(
    page.getByRole("button", { name: /حمّل السجل|Load the ledger/ }),
  ).toBeEnabled();

  // Named for the state: this stack has received nothing, so both lists are empty and the frame says so in its name
  // rather than presenting an empty screen as the whole of receiving.
  await capture(page, "admin-receiving-empty");
});
