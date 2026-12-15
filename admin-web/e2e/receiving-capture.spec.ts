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

  // A failed read renders its notice as `{notice && <p role="status">}`, and the load path's catch calls `showError` ->
  // `setNotice`, so a failed read produces exactly one status and this count fails. That is the assertion that would
  // have caught the picking 500.
  await expect(page.getByRole("status")).toHaveCount(0);

  // Wait for the lists to answer before the shutter. The first frame taken at this screen photographed
  // "جارٍ التحميل…" in both boxes, because a capture fires whenever the page happens to be ready - and that is the
  // ambiguity #278 is about: before the sentences, an empty list, a loading list and a failed list all photographed
  // identically. Waiting for the sentence makes the frame evidence of the state it names.
  await expect(
    page.getByText(/Nothing has been received yet|لم يُستلم شيء بعد/),
  ).toBeVisible();
  await expect(
    page.getByText(/No receipt has been recorded yet|لم يُسجّل أي إيصال بعد/),
  ).toBeVisible();

  // The ledger's form is wired: a labelled input that accepts typing, and a submit that will take the click. The
  // input is the assertion that can fail - `toBeEditable()` is false for a disabled *or* a readonly input - and it is
  // the stronger fact, because it says the form a person fills in is open rather than that a button would respond.
  await expect(page.getByLabel(/Lot ID|معرّف الدفعة/)).toBeEditable();
  // The submit has no `disabled` attribute today (`ReceivingPanel.tsx:1019`), so this passes unconditionally and is
  // kept as a pin rather than as proof: it becomes a real assertion the day the button gains `disabled={busy}`, which
  // #279's fix may add. It is not evidence that the action is live - the input above is.
  await expect(
    page.getByRole("button", { name: /حمّل السجل|Load the ledger/ }),
  ).toBeEnabled();

  // The three assertions above are not equal, and the file should not read as if they were: only the status count can
  // fail today (any read error makes it one); the input's editability guards a plausible regression and fails when a
  // busy or readonly state arrives; the submit's enabled state cannot fail until that button gains a `disabled`, and is
  // a marker for #279 rather than coverage.

  // Named for the state: this stack has received nothing, so both lists are empty and the frame says so in its name
  // rather than presenting an empty screen as the whole of receiving.
  await capture(page, "admin-receiving-empty");
});
