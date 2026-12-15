import { expect, test } from "@playwright/test";
import { signIn } from "./adminSignIn";
import { capture } from "./capture";

/**
 * The picking screen, photographed against the real stack.
 *
 * `picking.spec.ts` already drives this panel's commands, but it stubs the session and the responses from the
 * server's own shapes. What a stub cannot show is the whole screen rendered from a real grant and a real read: the
 * filter that exists only on the reading branch, and the empty state a shop that has never picked anything shows.
 */
test("the picking screen renders, at both widths", async ({ page }) => {
  await signIn(page);
  // The screen has its own address: the router builds one route per section.
  await page.goto("/picking");

  await expect(
    page.getByRole("heading", { name: /^Picking$|^التجهيز$/ }),
  ).toBeVisible();

  // The filter renders only on the reading branch. Without F05-API-001 the panel returns the "your grant does not
  // include reading picks" sentence instead of the whole body, so a rendered select is the proof that the seeded
  // owner's session carries the picking read - not just that a page loaded.
  await expect(page.getByLabel(/Status|الحالة/)).toBeVisible();

  // The read landed. The panel's own chain is `failed ? null : rows === null ? "Loading…" : rows.length === 0 ?
  // sentence : list`, and `failed` is tested first - so a failed read renders neither the sentence nor a row, and this
  // either/or accepts exactly the two states that require a server answer. This stack seeds a catalogue and an owner
  // but no orders, so the sentence is the one it should show; a row would mean the seed grew a pick, not that the
  // screen broke.
  //
  // The listitem half can only be a pick today: `AdminNav` renders `NavLink` with no `<li>`, and the panel's other two
  // lists live inside a selected pick, which this test never opens. If a future panel puts a list above the pick list,
  // that half would match it, and the assertion should then name the pick list's own role.
  await expect(
    page
      .getByText(/Nothing has been picked yet|لم يبدأ تجهيز أي طلب بعد/)
      .or(page.getByRole("listitem").first()),
  ).toBeVisible();

  // Named for the state, not the screen: this is the empty state, and a frame called "the picking screen" would
  // claim more than it shows. The populated capture is its own issue.
  await capture(page, "admin-picking-empty");
});
