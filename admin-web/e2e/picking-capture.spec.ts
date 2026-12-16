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
  // either/or accepts exactly the two states that require a server answer. This capture runs before the job seeds
  // the pick (see the workflow), so the sentence is the state it should find; a row here would mean the stack
  // already held a pick, and the populated frame's test below would then be photographing the wrong screen.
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

/**
 * The half the daily work happens in (#271): the list with a pick on it, and the detail view behind `Open` - the
 * units the pick took off the shelf, the state it is in, and the controls a pause turns on.
 *
 * This one runs after `picking:seed-preview` has written a confirmed cash order and started its pick, so the row and
 * the detail are the API's own answer about that order rather than a stub's. The assertions name what the seed
 * guarantees and nothing more: a pick row exists, opening it renders the pick, and its unit list has the two lines
 * the seed's order carries. Everything else on the screen is the panel's business, and `picking.spec.ts` already
 * drives its commands.
 */
test("the picking screen renders a pick and its units, at both widths", async ({
  page,
}) => {
  await signIn(page);
  await page.goto("/picking");

  await expect(
    page.getByRole("heading", { name: /^Picking$|^التجهيز$/ }),
  ).toBeVisible();

  // The seeded pick is the only one this stack has, so the first row is it. A row is a `listitem`; the empty-state
  // sentence this screen shows without a seed is the thing that must not be here.
  const row = page.getByRole("listitem").first();
  await expect(row).toBeVisible();
  await expect(
    page.getByText(/Nothing has been picked yet|لم يبدأ تجهيز أي طلب بعد/),
  ).toHaveCount(0);

  await row.getByRole("button", { name: /Open|فتح/ }).click();

  // The detail's own heading is "Pick #<id>", which is not the screen's "Picking" heading above it.
  await expect(
    page.getByRole("heading", { name: /^(Pick|التجهيز)\s*#\d+/ }),
  ).toBeVisible();
  await expect(
    page.getByRole("heading", { name: /^Units$|^الوحدات$/ }),
  ).toBeVisible();

  // One row in the pick list, then the detail's two unit lines: the seed's order carries two quantities.
  await expect(page.getByRole("listitem")).toHaveCount(3);

  // The seeded SKUs are untracked, so every unit line says it has no lot. That sentence is the read telling the
  // truth about the seed rather than a line the panel drew from nothing.
  await expect(page.getByText(/no lot|بدون تشغيلة/).first()).toBeVisible();

  // The commands a pause turns on, offered because this pick is being picked and the owner's grant carries them.
  await expect(
    page.getByRole("button", { name: /Record a problem|سجّل مشكلة/ }).first(),
  ).toBeVisible();

  // Named for what it shows: the pick and its units, not "the picking screen", which the empty frame already is.
  await capture(page, "admin-picking-detail");
});
