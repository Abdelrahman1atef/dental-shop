import { expect, test } from "@playwright/test";

/**
 * The security review card, reached the way the owner reaches it: a session that carries the
 * grant, then the card inside the admin page.
 *
 * The session and the review responses are stubbed from the server's own projection shapes, so
 * this runs without a backend. Its job is the gate as much as the pixels: if the card stops being
 * mounted for a session that holds `security_review`, the first test fails rather than capturing
 * a page with the card missing.
 */

const session = (securityReview: boolean) => ({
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
      security_review: securityReview,
    },
    catalog_draft_access: { read_operations: [], write_operations: [] },
    purchasing_access: { read_operations: [], write_operations: [] },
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

const escalatedReview = {
  id: "32",
  reviewer_id: "8801",
  version: 2,
  review_date: "2026-12-13",
  status: "escalated",
  notes: "Two failed sign-ins overnight.",
  suspicious_event_id: "41",
  suspicious_event: {
    id: "41",
    event_type: "identity.login_failed",
    occurred_at: "2026-12-13T05:30:00.000000Z",
  },
  escalation: { target_admin_id: "8801", delivery_state: "queued" },
  escalated_at: "2026-12-13T06:00:00.000000Z",
  completed_at: "2026-12-13T06:00:00.000000Z",
  created_at: "2026-12-13T05:00:00.000000Z",
};

test("the escalation names its event and says nothing was sent", async ({
  page,
}) => {
  await page.route("**/api/v1/admin/me", (route) =>
    route.fulfill({ json: session(true) }),
  );
  await page.route("**/api/v1/admin/security-reviews?**", (route) =>
    route.fulfill({
      json: {
        status: true,
        message: "",
        data: [escalatedReview],
        pagination: {
          current_page: 1,
          per_page: 20,
          last_page: 1,
          total: 1,
          has_more: false,
        },
      },
    }),
  );
  await page.route("**/api/v1/admin/audit-events?**", (route) =>
    route.fulfill({
      json: {
        status: true,
        message: "",
        data: [
          {
            id: "41",
            actor_admin_id: null,
            event_type: "identity.login_failed",
            subject_id: null,
            occurred_at: "2026-12-13T05:30:00.000000Z",
            correlation_id: null,
            outcome: "denied",
            reason_code: null,
          },
        ],
        pagination: {
          current_page: 1,
          per_page: 20,
          last_page: 1,
          total: 1,
          has_more: false,
        },
      },
    }),
  );
  await page.route("**/api/v1/admin/security-reviews/32", (route) =>
    route.fulfill({
      json: { status: true, message: "", data: escalatedReview },
      headers: { ETag: '"v2-32"' },
    }),
  );

  await page.goto("/");

  // The app opens in Arabic, which is the language he reads it in.
  const card = page.getByRole("region", {
    name: /Daily security review|المراجعة الأمنية اليومية/,
  });
  await expect(
    card,
    "a session holding security_review must be shown the review card",
  ).toBeVisible();

  await card
    .getByRole("button", { name: /Load the reviews|حمّل المراجعات/ })
    .click();
  await card.getByRole("button", { name: /Open review|فتح المراجعة/ }).click();

  // What he is told about, in words: the event's own name, and a delivery state that does not
  // read as "somebody was told".
  await expect(card.getByText("identity.login_failed")).toBeVisible();
  await expect(
    card.getByText(
      /Escalated to you, and not sent: delivery is recorded and waiting|صُعّدت إليك ولم تُرسل: الإرسال مسجّل وبانتظار/,
    ),
  ).toBeVisible();
  await expect(card.getByText("queued")).toHaveCount(0);

  // The picker is part of the record he reads: its entries have to be as legible as the detail.
  await card
    .getByRole("button", {
      name: /Show the recent entries|اعرض السجلات الأخيرة/,
    })
    .click();
  await expect(
    card.getByRole("radio", { name: /identity\.login_failed/ }),
  ).toBeVisible();

  await page.setViewportSize({ width: 390, height: 900 });
  await page.screenshot({
    path: "test-results/screenshots/security-review-390.png",
    fullPage: true,
  });
  await page.setViewportSize({ width: 1440, height: 900 });
  await page.screenshot({
    path: "test-results/screenshots/security-review-1440.png",
    fullPage: true,
  });
});

test("a session without the grant is shown no review card", async ({
  page,
}) => {
  await page.route("**/api/v1/admin/me", (route) =>
    route.fulfill({ json: session(false) }),
  );
  await page.goto("/");

  await expect(
    page.getByRole("region", {
      name: /Daily security review|المراجعة الأمنية اليومية/,
    }),
  ).toHaveCount(0);
});
