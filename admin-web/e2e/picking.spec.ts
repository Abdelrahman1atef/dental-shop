import { expect, test } from "@playwright/test";

/**
 * The picking slice, reached the way the owner reaches it: a session that carries the picking grant, the orders screen
 * where an order becomes something to pick, and the picking screen itself.
 *
 * The session and the responses are stubbed from the server's own projection shapes, so this runs without a backend.
 * The refusal is a real one - the create call answers 409 `INVALID_STATE_TRANSITION` the way the controller does, and
 * the frame shows the sentence the screen derives from that code. Nothing here types the sentence into the page.
 */

const session = (picking: boolean) => ({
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
      read_operations: picking ? ["F05-API-001", "F05-API-002"] : [],
      write_operations: picking
        ? [
            "F05-API-003",
            "F05-API-004",
            "F05-API-005",
            "F05-API-006",
            "F05-API-007",
            "F05-API-008",
            "F05-API-009",
          ]
        : [],
      // The dispatch grant stages the handover document through F14-API-034; without the type the handover form is
      // withheld, which is the gate the seam's own sentence describes.
      procurement_evidence_types: picking
        ? { "F14-API-034": ["dispatch_handover"] }
        : {},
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
});

const page_ = (rows: unknown[]) => ({
  status: true,
  message: "",
  data: rows,
  pagination: {
    current_page: 1,
    per_page: 20,
    last_page: 1,
    total: rows.length,
    has_more: false,
  },
});

const hold = (id: string, quantity: number, status = "held") => ({
  id,
  order_line_id: "11",
  sku_id: "41",
  lot_id: null,
  quantity,
  status,
  expires_at: "2026-12-14T10:15:00.000000Z",
});

const order = (
  id: string,
  overrides: Record<string, unknown> = {},
  reservations: unknown[] = [hold("91", 2), hold("92", 1)],
) => ({
  id,
  order_number: `DS-${id.padStart(4, "0")}`,
  customer_id: "5",
  order_state: "confirmed",
  payment_method: "cod",
  confirmed_at: "2026-12-14T10:00:00.000000Z",
  self_cancel_until: null,
  subtotal: "185.00",
  discount_total: "0.00",
  tax_total: "0.00",
  delivery_fee: "0.00",
  grand_total: "185.00",
  currency: "EGP",
  current_revision: 1,
  version: 1,
  created_at: "2026-12-14T09:59:00.000000Z",
  payment_state: "unpaid",
  delivery_state: "not_dispatched",
  refund_state: "none",
  allowed_actions: ["cancel"],
  items: [
    {
      line_key: "line-1",
      revision: 1,
      sku_id: "41",
      sku_code_snapshot: "GLV-NIT-M",
      name_ar_snapshot: "جوانتي نيتريل",
      name_en_snapshot: "Nitrile gloves",
      pack_snapshot: "box of 100",
      quantity: 2,
      unit_price: "92.50",
      discount_amount: "0.00",
      tax_amount: "0.00",
      line_total: "185.00",
    },
  ],
  address: {
    recipient_name: "Samir Fathy",
    mobile: "01012345678",
    street_details: "12 El Gomhoria St",
    region_code: "DK",
    region_label: "Dakahlia",
    delivery_notes: null,
    revision: 1,
  },
  reservations,
  // The pick F04-API-011 carries, null until a pick exists. Dispatch gates on its status, so the frames that show a
  // handover pass one in.
  pick: null,
  ...overrides,
});

/**
 * The list row: the same order without the holds, because F04-API-010 does not send them and its schema is strict
 * about the fields it does send.
 */
const summary = (row: ReturnType<typeof order>) => {
  const copy: Record<string, unknown> = { ...row };
  delete copy.reservations;
  delete copy.pick;
  return copy;
};

const pick = (overrides: Record<string, unknown> = {}) => ({
  id: "5",
  order_id: "7",
  status: "picking",
  revision: 1,
  created_at: "2026-12-14T10:05:00.000000Z",
  packed_at: null,
  validated_at: null,
  ...overrides,
});

async function shoot(page: import("@playwright/test").Page, name: string) {
  await page.setViewportSize({ width: 390, height: 900 });
  await page.screenshot({
    path: `test-results/screenshots/${name}-390.png`,
    fullPage: true,
  });
  await page.setViewportSize({ width: 1440, height: 900 });
  await page.screenshot({
    path: `test-results/screenshots/${name}-1440.png`,
    fullPage: true,
  });
}

test("a shop that has never picked is told what a pick is, not that there is nothing", async ({
  page,
}) => {
  await page.route("**/api/v1/admin/me", (route) =>
    route.fulfill({ json: session(true) }),
  );
  await page.route(/\/api\/v1\/admin\/picks(\?.*)?$/, (route) =>
    route.fulfill({ json: page_([]) }),
  );

  await page.goto("/");

  const panel = page.getByRole("region", { name: /Picking|التجهيز/ }).first();
  await expect(
    panel,
    "a session holding the picking read must be shown the picking screen",
  ).toBeVisible();
  await expect(
    panel.getByText(/Nothing has been picked yet|لم يبدأ تجهيز أي طلب بعد/),
  ).toBeVisible();

  await shoot(page, "picking-empty");
});

test("one pick says its state in words and what went wrong with it", async ({
  page,
}) => {
  await page.route("**/api/v1/admin/me", (route) =>
    route.fulfill({ json: session(true) }),
  );
  await page.route(/\/api\/v1\/admin\/picks(\?.*)?$/, (route) =>
    route.fulfill({ json: page_([pick({ status: "exception" })]) }),
  );
  await page.route("**/api/v1/admin/picks/5", (route) =>
    route.fulfill({
      json: {
        status: true,
        message: "",
        data: {
          ...pick({ status: "exception" }),
          lines: [
            {
              pick_pack_line_id: "31",
              reservation_id: "91",
              lot_id: null,
              quantity: 2,
              status: "allocated",
              reversed_at: null,
              reversal_reason: null,
            },
          ],
          exceptions: [
            {
              id: "12",
              pick_pack_line_id: "31",
              reservation_id: "91",
              reason: "The box was open when it came off the shelf.",
              recorded_at: "2026-12-14T10:10:00.000000Z",
            },
          ],
        },
      },
      headers: { ETag: '"v1-pick-5-v1"' },
    }),
  );

  await page.goto("/");

  const panel = page.getByRole("region", { name: /Picking|التجهيز/ }).first();
  await panel
    .getByRole("button", { name: /Open|فتح/ })
    .first()
    .click();

  // Scoped to the row: the same words are an option in the status filter, and an option is not visible.
  await expect(
    panel
      .locator(".admin-row")
      .getByText(/Paused, something is wrong|متوقفة، هناك مشكلة/),
  ).toBeVisible();
  await expect(
    panel.getByText("The box was open when it came off the shelf."),
  ).toBeVisible();
  // The enum is not what a person reads.
  await expect(panel.getByText("exception", { exact: true })).toHaveCount(0);

  await shoot(page, "picking-exception");
});

test("the order detail offers the seam, and shows the server's refusal in words", async ({
  page,
}) => {
  await page.route("**/api/v1/admin/me", (route) =>
    route.fulfill({ json: session(true) }),
  );
  await page.route(/\/api\/v1\/admin\/orders(\?.*)?$/, (route) => {
    console.log("ORDERS LIST HIT", route.request().url());
    return route.fulfill({ json: page_([summary(order("7"))]) });
  });
  await page.route("**/api/v1/admin/orders/7", (route) =>
    route.fulfill({
      json: { status: true, message: "", data: order("7") },
      headers: { ETag: '"order-7-v1"' },
    }),
  );
  // The refusal the controller gives when the order already has a pick.
  await page.route("**/api/v1/admin/picks", (route) =>
    route.fulfill({
      status: 409,
      json: {
        status: false,
        message: "This order already has a pick.",
        code: "INVALID_STATE_TRANSITION",
        data: null,
      },
    }),
  );

  await page.goto("/");

  // The orders card is a section named by its heading rather than by an aria-label, so it is reached from the heading.
  const orders = page
    .getByRole("heading", { name: /^(Orders|الطلبات)$/, level: 2 })
    .first()
    .locator("xpath=ancestor::section[1]");
  await orders
    .getByRole("button", { name: /Open order|فتح الطلب/ })
    .first()
    .click();

  const seam = orders.getByRole("heading", { name: /Picking|التجهيز/ }).first();
  await expect(seam).toBeVisible();
  await expect(
    orders.getByText(
      /Nothing has been picked for this order yet|لم يُجهَّز أي شيء لهذا الطلب بعد/,
    ),
  ).toBeVisible();

  await shoot(page, "picking-seam-before");

  await page.getByRole("button", { name: /Start a pick|ابدأ التجهيز/ }).click();

  await expect(
    page.getByText(
      /may already have one, or it may no longer be confirmed|قد يكون له تجهيز بالفعل أو لم يعد مؤكدًا/,
    ),
  ).toBeVisible();

  await shoot(page, "picking-seam-refused");
});

test("an order that holds no stock says so rather than offering an empty pick", async ({
  page,
}) => {
  await page.route("**/api/v1/admin/me", (route) =>
    route.fulfill({ json: session(true) }),
  );
  await page.route(/\/api\/v1\/admin\/orders(\?.*)?$/, (route) =>
    route.fulfill({ json: page_([summary(order("8", {}, []))]) }),
  );
  await page.route("**/api/v1/admin/orders/8", (route) =>
    route.fulfill({
      json: { status: true, message: "", data: order("8", {}, []) },
      headers: { ETag: '"order-8-v1"' },
    }),
  );

  await page.goto("/");

  // The orders card is a section named by its heading rather than by an aria-label, so it is reached from the heading.
  const orders = page
    .getByRole("heading", { name: /^(Orders|الطلبات)$/, level: 2 })
    .first()
    .locator("xpath=ancestor::section[1]");
  await orders
    .getByRole("button", { name: /Open order|فتح الطلب/ })
    .first()
    .click();

  await expect(
    page.getByText(
      /holds no stock, so there is nothing to pick|لا يحجز أي مخزون، فلا يوجد ما يُجهَّز/,
    ),
  ).toBeVisible();
  await expect(
    page.getByRole("button", { name: /Start a pick|ابدأ التجهيز/ }),
  ).toHaveCount(0);

  await shoot(page, "picking-seam-no-stock");
});

const pickDetail = (overrides: Record<string, unknown> = {}) => ({
  ...pick(),
  lines: [
    {
      pick_pack_line_id: "31",
      reservation_id: "91",
      lot_id: null,
      quantity: 2,
      status: "allocated",
      reversed_at: null,
      reversal_reason: null,
    },
  ],
  exceptions: [],
  ...overrides,
});

async function openPickOnBench(
  page: import("@playwright/test").Page,
  detail: Record<string, unknown> = {},
) {
  await page.route("**/api/v1/admin/me", (route) =>
    route.fulfill({ json: session(true) }),
  );
  await page.route(/\/api\/v1\/admin\/picks(\?.*)?$/, (route) =>
    route.fulfill({ json: page_([pick()]) }),
  );
  await page.route("**/api/v1/admin/picks/5", (route) =>
    route.fulfill({
      json: { status: true, message: "", data: pickDetail(detail) },
      headers: { ETag: '"v1-pick-5-v1"' },
    }),
  );
  await page.goto("/");
  const panel = page.getByRole("region", { name: /Picking|التجهيز/ }).first();
  await panel
    .getByRole("button", { name: /Open|فتح/ })
    .first()
    .click();
  await expect(panel.getByText(/Units|الوحدات/).first()).toBeVisible();
  return panel;
}

test("the bench can pause a pick, and the pause says what lifts it", async ({
  page,
}) => {
  const panel = await openPickOnBench(page);
  await page.route("**/api/v1/admin/picks/5/exceptions", (route) =>
    route.fulfill({
      json: {
        status: true,
        message: "",
        data: pickDetail({
          status: "exception",
          exceptions: [
            {
              id: "12",
              pick_pack_line_id: "31",
              reservation_id: "91",
              reason: "The box was open when it came off the shelf.",
              recorded_at: "2026-12-14T10:10:00.000000Z",
            },
          ],
        }),
      },
      headers: { ETag: '"v2-pick-5-v1"' },
    }),
  );

  await panel
    .getByRole("button", { name: /Record a problem|سجّل مشكلة/ })
    .click();
  await panel
    .getByLabel(/What went wrong|ما الذي حدث/)
    .fill("The box was open when it came off the shelf.");
  await panel
    .getByRole("button", { name: /Pause the pick|أوقف التجهيز/ })
    .click();

  await expect(
    panel.getByText(
      /It goes back to being picked when the problem is given up|يعود التجهيز إلى العمل/,
    ),
  ).toBeVisible();
  await expect(
    panel.getByText("The box was open when it came off the shelf."),
  ).toBeVisible();

  await shoot(page, "picking-paused");
});

test("the allocation quantity is the person's, not the hold's", async ({
  page,
}) => {
  const panel = await openPickOnBench(page);
  let sent: { items: { reservation_id: string; quantity: number }[] } | null =
    null;
  await page.route("**/api/v1/admin/picks/5/allocations", async (route) => {
    sent = (await route.request().postDataJSON()) as {
      items: { reservation_id: string; quantity: number }[];
    };
    await route.fulfill({
      json: { status: true, message: "", data: pickDetail() },
      headers: { ETag: '"v2-pick-5-v1"' },
    });
  });

  await panel.getByLabel(/Hold|الحجز/).fill("91");
  // The line's hold carries 2. The person asks for 1 and that is what goes on the wire.
  await panel.getByLabel(/Quantity|الكمية/).fill("1");
  // The frame is shot with both fields filled: an empty form is not evidence of a typed quantity.
  await shoot(page, "picking-allocate");
  await panel.getByRole("button", { name: /Allocate|خصّص/ }).click();

  await expect
    .poll(() => sent)
    .toEqual({ items: [{ reservation_id: "91", quantity: 1 }] });
});

test("a packed pick is validated with a reason, and the reason is what goes on the wire", async ({
  page,
}) => {
  const panel = await openPickOnBench(page, { status: "packed" });
  let sent: { reason?: string; evidence_id?: string } | null = null;
  await page.route("**/api/v1/admin/picks/5/validate", async (route) => {
    sent = (await route.request().postDataJSON()) as {
      reason?: string;
      evidence_id?: string;
    };
    await route.fulfill({
      json: {
        status: true,
        message: "",
        data: pickDetail({ status: "validated" }),
      },
      headers: { ETag: '"v2-pick-5-v1"' },
    });
  });

  // A packed pick has nothing left to pack, and the step it is at is the one offered.
  await expect(
    panel.getByRole("button", { name: /Pack the pick|غلّف التجهيز/ }),
  ).toHaveCount(0);
  await panel
    .getByLabel(/Why it is validated|لماذا تم التحقق/)
    .fill("Checked against the order");
  await shoot(page, "picking-validate");
  await panel
    .getByRole("button", { name: /Validate the pick|تحقّق من التجهيز/ })
    .click();

  await expect
    .poll(() => sent)
    .toEqual({ reason: "Checked against the order" });
});

const shipment = {
  id: "31",
  order_id: "7",
  carrier_code: "ARAMEX",
  carrier_reference: "AWB-77",
  handover_at: "2026-12-15T07:40:00Z",
  evidence_id: "97",
  dispatched_by: "8801",
  dispatched_at: "2026-12-15T07:41:00Z",
};

test("a packed order with a validated pick is handed over with a document behind it", async ({
  page,
}) => {
  await page.route("**/api/v1/admin/me", (route) =>
    route.fulfill({ json: session(true) }),
  );
  const packed = {
    order_state: "packed",
    pick: { id: "5", status: "validated" },
  };
  await page.route(/\/api\/v1\/admin\/orders(\?.*)?$/, (route) =>
    route.fulfill({ json: page_([summary(order("7", packed))]) }),
  );
  // The first read is the packed order; every read after the handover is what the server recorded, so the frame
  // after the click shows the state the command wrote rather than one the screen assumed.
  let reads = 0;
  await page.route("**/api/v1/admin/orders/7", (route) => {
    reads += 1;
    const state =
      reads === 1 ? packed : { ...packed, order_state: "handed_to_carrier" };
    return route.fulfill({
      json: { status: true, message: "", data: order("7", state) },
      headers: { ETag: `"order-7-v${reads}"` },
    });
  });
  await page.route("**/api/v1/admin/procurement-evidence/staging", (route) =>
    route.fulfill({
      status: 201,
      json: {
        status: true,
        message: "",
        data: {
          id: "97",
          staging_handle: "A".repeat(43),
          state: "staged",
          document_type: "dispatch_handover",
        },
      },
    }),
  );
  let sent: Record<string, unknown> | null = null;
  await page.route("**/api/v1/admin/orders/7/dispatch", async (route) => {
    sent = (await route.request().postDataJSON()) as Record<string, unknown>;
    await route.fulfill({
      json: { status: true, message: "", data: shipment },
      headers: { ETag: '"order-7-v2"' },
    });
  });

  await page.goto("/");

  const orders = page
    .getByRole("heading", { name: /^(Orders|الطلبات)$/, level: 2 })
    .first()
    .locator("xpath=ancestor::section[1]");
  await orders
    .getByRole("button", { name: /Open order|فتح الطلب/ })
    .first()
    .click();

  const seam = orders
    .getByRole("heading", { name: /Handover to a carrier|التسليم إلى الناقل/ })
    .first();
  await expect(seam).toBeVisible();
  // Nothing can be sent before a document is staged, so the form is not there yet.
  await expect(
    orders.getByRole("button", { name: /Hand the order over|سلّم الطلب/ }),
  ).toHaveCount(0);

  await orders.getByLabel(/Handover document|مستند التسليم/).setInputFiles({
    name: "handover.pdf",
    mimeType: "application/pdf",
    buffer: Buffer.from("%PDF-1.4\n% synthetic handover\n"),
  });
  await orders
    .getByRole("button", { name: /Stage the document|جهّز المستند/ })
    .click();

  await orders.getByLabel(/Carrier code|رمز الناقل/).fill("ARAMEX");
  await orders.getByLabel(/Carrier reference|مرجع الناقل/).fill("AWB-77");
  await shoot(page, "dispatch-form");

  await orders
    .getByRole("button", { name: /Hand the order over|سلّم الطلب/ })
    .click();

  await expect(
    orders.getByText(/already left the shop|غادر المنشأة بالفعل/),
  ).toBeVisible();
  expect(sent).toMatchObject({
    carrier_code: "ARAMEX",
    carrier_reference: "AWB-77",
    evidence_id: "97",
  });

  await shoot(page, "dispatch-done");
});
