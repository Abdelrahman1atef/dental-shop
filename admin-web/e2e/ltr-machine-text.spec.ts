import { expect, test, type Locator, type Page } from "@playwright/test";

/**
 * Machine text inside a `dir="ltr"` container has to read the way it is written (#318).
 *
 * The direction attribute on these containers is not decoration: in a right-to-left page a value whose leading or
 * trailing character is neutral is laid out against the paragraph, so `185.00 EGP` renders `EGP 185.00` and
 * `quarantine +12` renders `quarantine 12+`. That is a visible defect in an Arabic console and nothing in the repo
 * would catch it today - which is why this exists, written the opposite way round from the guard #318 proposed.
 *
 * #318 asked for a test that fails when a *localised moment* sits inside `dir="ltr"`. That was measured and the
 * premise does not hold: the `ar-EG` moment is Arabic letters and Arabic-Indic digits with no strong `L` character,
 * so its rendering is identical with and without the attribute (three screens, crops byte-for-byte equal). The
 * attribute is load-bearing on machine text and inert on the moments, so this file pins the half that is real.
 *
 * One value, chosen because it is the one that was measured to move. The ledger's `quarantine +12` was the obvious
 * second candidate and it is not used: that string starts with a strong left-to-right word, so the whole run is laid
 * out left to right whether or not the container says so, and it passes with the attribute removed - a test that
 * cannot fail. `185.00 EGP` is digits followed by a Latin unit, which is the shape the paragraph direction reorders.
 *
 * It measures pixels, not attributes: the test reads each character's own box and compares the order the reader sees
 * with the order the text is written in. A `dir` attribute assertion would pass on a page where the value still
 * rendered backwards, and the whole point is that the DOM can be right while the reader is misled.
 */

const session = {
  status: true,
  message: "",
  data: {
    stage: "active",
    mfa_required: true,
    mfa_verified: true,
    session_context: "a".repeat(64),
    expires_at: "2099-01-01T00:00:00Z",
    mfa_expires_at: "2098-12-31T00:00:00Z",
    fresh_mfa_expires_at: "2098-12-31T00:00:00Z",
    owner_security_access: {
      staff_onboarding: false,
      staff_recovery: false,
      staff_security_management: false,
      security_review: false,
    },
    catalog_draft_access: { read_operations: [], write_operations: [] },
    purchasing_access: {
      read_operations: [],
      write_operations: [],
      receiving_access: {
        read_operations: [
          "F06-API-001",
          "F06-API-003",
          "F06-API-004",
          "F06-API-005",
        ],
        write_operations: [],
        // The receipt's cost panel is mounted only for a session whose evidence types include this one, which is
        // `ReceivingPanel.tsx:1345`. Without it the amount is never rendered and this file would assert on nothing.
        evidence_read_types: ["receipt_pricing_cost"],
      },
      procurement_evidence_types: {
        "F14-API-034": ["receipt_pricing_cost"],
      },
    },
    user: {
      id: "8801",
      username: "owner-8801",
      display_name: "Owner 8801",
      status: "active",
      version: 1,
      role_codes: ["owner"],
    },
  },
};

const empty = (data: unknown[] = []) => ({
  status: true,
  message: "",
  data,
  pagination: {
    current_page: 1,
    per_page: 20,
    last_page: 1,
    total: data.length,
    has_more: false,
  },
});

const receiptLine = {
  id: "51",
  goods_receipt_id: "18",
  po_line_id: "61",
  lot_id: "41",
  received_qty: 12,
  accepted_qty: 12,
  rejected_qty: 0,
  // The amount is the value this file exists for: a currency figure whose unit is written after the number.
  pricing_cost: {
    receipt_line_id: "51",
    version: 1,
    unit_cost: "185.00",
    etag: '"v1-cost-51"',
  },
};

const receipt = {
  id: "18",
  receipt_number: "GRN-18",
  purchase_order_id: "61",
  source_document_id: "71",
  received_at: "2026-12-13T21:14:00.000000Z",
  status: "received",
  version: 1,
  items: [receiptLine],
};

async function stub(page: Page): Promise<void> {
  await page.route("**/api/v1/admin/me", (route) =>
    route.fulfill({ json: session }),
  );
  await page.route("**/api/v1/admin/inventory/lots?**", (route) =>
    route.fulfill({ json: empty() }),
  );
  await page.route("**/api/v1/admin/receipts?**", (route) =>
    route.fulfill({ json: empty([receipt]) }),
  );
  await page.route("**/api/v1/admin/receipts/18", (route) =>
    route.fulfill({
      json: { status: true, message: "", data: receipt },
      headers: { ETag: '"v1-receipt-18"' },
    }),
  );
}

/**
 * The order the reader sees, read from the characters' own boxes.
 *
 * `textContent` is logical order and cannot show this defect: the string is the same either way. Each character is
 * given its own range and its own box, the boxes are grouped into lines by their vertical centre, and each line is
 * sorted left to right - which is what the eye does.
 *
 * The grouping is not decoration. This file runs at both widths, and at 390 the amount can wrap: a sort by `x` alone
 * would interleave two lines and report a wrapped value as reordered, which is a false red on a correct page. Glyph
 * boxes differ in height, so the line test is a tolerance on the centre rather than an equality on `y` - half a
 * font-size is what separates one line from the next.
 *
 * Whitespace is dropped from both sides of the comparison for the same reason: a wrap replaces a space with a line
 * break, and the order of the letters is the fact under test.
 *
 * The line count is returned because the guard needs the value on **one** line to see the reordering at all: once the
 * unit sits on its own line, reading top to bottom gives the written order and a value with no `dir` measures as
 * correct - the guard would go green on the defect it exists for, and stay green. So the caller asserts one line, and
 * the failure says to widen the fixture rather than to drop the assertion.
 *
 * Which way this helper fails, measured rather than assumed: when the tolerance is too small for the line spacing the
 * two lines are not merged, their centres fall together and the measured string comes out interleaved - `18E5G.0P0`
 * for this value - which fails loudly. A grouping that is too tight gives a red on a correct page; it never gives a
 * green on a broken one. That is the direction worth having.
 */
async function seenOrder(
  target: Locator,
): Promise<{ written: string; seen: string; lines: number }> {
  return target.evaluate((element) => {
    const written = (element.textContent ?? "").replace(/\s+/g, "");
    const fontSize =
      Number.parseFloat(getComputedStyle(element).fontSize) || 16;
    const walker = document.createTreeWalker(element, NodeFilter.SHOW_TEXT);
    const characters: Array<{ character: string; x: number; y: number }> = [];
    for (
      let node = walker.nextNode();
      node !== null;
      node = walker.nextNode()
    ) {
      const data = node.textContent ?? "";
      for (let index = 0; index < data.length; index += 1) {
        const range = document.createRange();
        range.setStart(node, index);
        range.setEnd(node, index + 1);
        const box = range.getBoundingClientRect();
        if (box.width === 0 && box.height === 0) continue;
        characters.push({
          character: data[index],
          x: box.x,
          y: box.y + box.height / 2,
        });
      }
    }
    const lines: Array<Array<{ character: string; x: number; y: number }>> = [];
    for (const character of [...characters].sort(
      (left, right) => left.y - right.y,
    )) {
      const line = lines[lines.length - 1];
      if (line === undefined || character.y - line[0].y > fontSize / 2) {
        lines.push([character]);
      } else {
        line.push(character);
      }
    }
    const seen = lines
      .map((line) =>
        [...line]
          .sort((left, right) => left.x - right.x)
          .map((entry) => entry.character)
          .join(""),
      )
      .join("")
      .replace(/\s+/g, "");
    return { written, seen, lines: lines.length };
  });
}

for (const [width, height] of [
  [1440, 900],
  [390, 844],
] as const) {
  test(`the receipt's unit cost reads as it is written at ${width}`, async ({
    page,
  }) => {
    await page.setViewportSize({ width, height });
    await stub(page);
    await page.goto("/receiving");

    // The app opens in Arabic and lays itself out right to left. Without that this file proves nothing, so it is an
    // assertion rather than an assumption.
    expect(
      await page.evaluate(() => document.documentElement.dir),
      "the console must be right to left, or there is no paragraph direction to get wrong",
    ).toBe("rtl");

    await page.getByRole("button", { name: /GRN-18/ }).click();

    const amount = page.getByText("185.00 EGP", { exact: true });
    await expect(amount).toBeVisible();

    const { written, seen, lines } = await seenOrder(amount);
    expect(
      lines,
      "the guard needs the amount on one line to see a reordering: wrapped, a value with no dir reads as written and this test would pass on the defect it exists for. Widen the fixture, do not drop this assertion",
    ).toBe(1);
    expect(written, "the value under test is the currency amount").toBe(
      "185.00EGP",
    );
    expect(
      seen,
      "the reader sees this value reordered: without dir=ltr the unit is laid out before the number",
    ).toBe(written);
  });
}

/**
 * The one-line assertion can fail, shown through the helper this file uses rather than a copy of it.
 *
 * A wrapped value reads top to bottom in written order, so a value with no `dir` measures as correct once it wraps -
 * the guard would go green on the defect. That is what the line assertion in the test above is for, and this test is
 * the proof it is not decorative: the same container, rendered narrow enough to wrap, gives two lines and an order
 * that matches with and without the attribute. Nothing here touches the app; it is the measurement the assertion
 * rests on, kept beside it so a later reader can see the failure it prevents.
 */
test("a wrapped value reads as written, which is why the line count is asserted", async ({
  page,
}) => {
  await page.setContent(`<!doctype html><html dir="rtl" lang="ar"><head><meta charset="utf-8">
    <style>body{font:16px sans-serif} span{display:inline-block;width:46px}</style></head><body>
    <p>مرحبا <span id="guarded" dir="ltr">185.00 EGP</span></p>
    <p>مرحبا <span id="unguarded">185.00 EGP</span></p></body></html>`);

  for (const id of ["guarded", "unguarded"]) {
    const { written, seen, lines } = await seenOrder(page.locator(`#${id}`));
    expect(lines, `${id} is narrow enough to wrap, so it is not one line`).toBe(
      2,
    );
    expect(
      seen,
      `${id} wrapped, and a wrapped value reads as written whether or not the container says so - which is the silent pass the line assertion prevents`,
    ).toBe(written);
  }
});
