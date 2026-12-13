import { cleanup, fireEvent, render, screen } from "@testing-library/react";
import { http, HttpResponse } from "msw";
import { afterEach, expect, it, vi } from "vitest";
import { localization } from "@/core/localization";
import { server } from "@/test/setup";
import { AuditEventsPanel } from "./AuditEventsPanel";

afterEach(() => {
  cleanup();
  vi.restoreAllMocks();
});

async function english() {
  await localization.changeLanguage("en");
}

const event = (over: Record<string, unknown> = {}) => ({
  id: "41",
  actor_admin_id: "8801",
  event_type: "identity.staff_created",
  subject_id: "8802",
  occurred_at: "2026-12-13T05:00:00.000000Z",
  correlation_id: "corr-9f2",
  outcome: "success",
  reason_code: "PHONE_AND_CODE_LOST",
  ...over,
});

const other = event({
  id: "42",
  event_type: "identity.session_revoked",
  subject_id: "8803",
  actor_admin_id: null,
  correlation_id: null,
  outcome: "denied",
  reason_code: null,
});

// Matches with or without a query string, so a request that carried one is still
// answered and the test can judge it, instead of failing to reach the mock.
const detailPath = /\/api\/v1\/admin\/audit-events\/\d+(?:\?.*)?$/;

function servesList(rows = [event(), other]) {
  server.use(
    http.get("*/api/v1/admin/audit-events", () =>
      HttpResponse.json({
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
      }),
    ),
  );
}

it("lists every event the audit returned, without a filter of its own, and opens one by id alone", async () => {
  await english();
  servesList();
  const asked: string[] = [];
  server.use(
    http.get(detailPath, ({ request }) => {
      asked.push(request.url);
      return HttpResponse.json({ status: true, message: "", data: event() });
    }),
  );

  render(<AuditEventsPanel />);
  fireEvent.click(screen.getByRole("button", { name: "View identity audit" }));

  expect(await screen.findByText(/identity\.staff_created/)).toBeTruthy();
  // The server decides which events a session may see; a panel that filtered by
  // type here would hide a row the audit was willing to show.
  expect(screen.getByText(/identity\.session_revoked/)).toBeTruthy();

  fireEvent.click(screen.getAllByRole("button", { name: "Open event" })[0]);

  const detail = await screen.findByRole("region", { name: "Audit event" });
  expect(detail.textContent).toContain("8801");
  expect(detail.textContent).toContain("8802");
  expect(detail.textContent).toContain("PHONE_AND_CODE_LOST");
  expect(detail.textContent).toContain("corr-9f2");

  expect(asked).toHaveLength(1);
  // Scope is the controller's; this read carries nothing that could widen it.
  expect(new URL(asked[0]).pathname).toMatch(/\/admin\/audit-events\/41$/);
  expect(new URL(asked[0]).search).toBe("");
});

it("says an event is not in the audit you can see when the read comes back missing", async () => {
  await english();
  servesList([event()]);
  server.use(
    http.get(detailPath, () =>
      HttpResponse.json(
        { status: false, message: "Not found", data: null },
        { status: 404 },
      ),
    ),
  );

  render(<AuditEventsPanel />);
  fireEvent.click(screen.getByRole("button", { name: "View identity audit" }));
  fireEvent.click(await screen.findByRole("button", { name: "Open event" }));

  expect(
    await screen.findByText("That event is not in the audit you can see."),
  ).toBeTruthy();
  expect(screen.queryByRole("region", { name: "Audit event" })).toBeNull();
});

it("reports a refusal that is not a missing event as a failed read, and asks the session to refresh", async () => {
  await english();
  servesList([event()]);
  server.use(
    http.get(detailPath, () =>
      HttpResponse.json(
        { status: false, message: "Forbidden", data: null },
        { status: 403 },
      ),
    ),
  );
  const refresh = vi.fn().mockResolvedValue(undefined);

  render(<AuditEventsPanel onAuthorizationFailure={refresh} />);
  fireEvent.click(screen.getByRole("button", { name: "View identity audit" }));
  fireEvent.click(await screen.findByRole("button", { name: "Open event" }));

  await vi.waitFor(() => expect(refresh).toHaveBeenCalled());
  expect(
    screen.queryByText("That event is not in the audit you can see."),
  ).toBeNull();
});
