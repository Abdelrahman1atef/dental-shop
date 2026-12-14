import {
  cleanup,
  fireEvent,
  render,
  screen,
  waitFor,
} from "@testing-library/react";
import { http, HttpResponse } from "msw";
import { afterEach, expect, it, vi } from "vitest";
import { localization } from "@/core/localization";
import { server } from "@/test/setup";
import { SecurityReviewPanel } from "./SecurityReviewPanel";

afterEach(() => {
  cleanup();
  vi.restoreAllMocks();
});

async function english() {
  await localization.changeLanguage("en");
}

const review = (over: Record<string, unknown> = {}) => ({
  id: "31",
  reviewer_id: "8801",
  version: 1,
  review_date: "2026-12-13",
  status: "open",
  notes: "Quiet day.",
  suspicious_event_id: null,
  suspicious_event: null,
  escalation: null,
  escalated_at: null,
  completed_at: null,
  created_at: "2026-12-13T05:00:00.000000Z",
  ...over,
});

const escalated = review({
  id: "32",
  version: 2,
  status: "escalated",
  suspicious_event_id: "41",
  suspicious_event: {
    id: "41",
    event_type: "identity.login_failed",
    occurred_at: "2026-12-13T05:30:00.000000Z",
  },
  escalation: { target_admin_id: "8801", delivery_state: "queued" },
  escalated_at: "2026-12-13T06:00:00.000000Z",
  completed_at: "2026-12-13T06:00:00.000000Z",
});

const listPath = /\/api\/v1\/admin\/security-reviews(?:\?.*)?$/;
const detailPath = /\/api\/v1\/admin\/security-reviews\/\d+(?:\?.*)?$/;
const completePath = /\/api\/v1\/admin\/security-reviews\/\d+\/complete$/;

function page(rows: unknown[]) {
  return {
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
  };
}

it("lists the reviews the server returned, and opens one by its id", async () => {
  await english();
  const asked: string[] = [];
  server.use(
    http.get(listPath, () => HttpResponse.json(page([review(), escalated]))),
    http.get(detailPath, ({ request }) => {
      asked.push(request.url);
      return HttpResponse.json(
        { status: true, message: "", data: escalated },
        { headers: { ETag: '"v2-32"' } },
      );
    }),
  );

  render(<SecurityReviewPanel />);
  fireEvent.click(screen.getByRole("button", { name: "Load the reviews" }));

  // The date reads the way a person writes it, not as the stored ISO date.
  expect((await screen.findAllByText(/13 Dec 2026/)).length).toBeGreaterThan(0);
  expect(screen.getAllByText(/escalated/).length).toBeGreaterThan(0);
  expect(screen.getAllByRole("button", { name: "Open review" })).toHaveLength(
    2,
  );
  fireEvent.click(screen.getAllByRole("button", { name: "Open review" })[1]!);

  // The detail is asked for by the id the list returned, and nothing else.
  expect(await screen.findByText(/identity\.login_failed/)).toBeTruthy();
  // The id is one of the things being made readable, so it is pinned as well as the type.
  expect(screen.getByText("#41")).toBeTruthy();
  expect(asked[0]).toContain("/admin/security-reviews/32");
});

it("says an escalation is queued and not delivered, because nothing delivers it", async () => {
  await english();
  server.use(
    http.get(listPath, () => HttpResponse.json(page([escalated]))),
    http.get(detailPath, () =>
      HttpResponse.json(
        { status: true, message: "", data: escalated },
        { headers: { ETag: '"v2-32"' } },
      ),
    ),
  );

  render(<SecurityReviewPanel />);
  fireEvent.click(screen.getByRole("button", { name: "Load the reviews" }));
  fireEvent.click(await screen.findByRole("button", { name: "Open review" }));

  // One sentence says it: escalated, not sent, and why. The state is neither printed as an enum
  // nor said three times in three paragraphs.
  expect(
    await screen.findByText(
      /Escalated to you, and not sent: delivery is recorded and waiting/,
    ),
  ).toBeTruthy();
  expect(screen.queryByText("queued")).toBeNull();
  // Nothing offers to complete a review the server already escalated.
  expect(
    screen.queryByRole("button", { name: "Mark the review complete" }),
  ).toBeNull();
});

it("does not read a delivery state it does not know as a failed send", async () => {
  await english();
  // delivery_state is a plain VARCHAR the backend writes only "queued" into. Anything else is a
  // state this screen has not been taught, so it says what it knows - escalated - and that it
  // cannot describe the delivery. Claiming a send happened reads as a dispatch that went out;
  // claiming it failed describes a state that may be on its way as a failure. Neither is true, and
  // in Arabic "الإرسال مسجّل" reads as a dispatch that happened unless something qualifies it.
  const sending = review({
    id: "33",
    status: "escalated",
    suspicious_event_id: "41",
    suspicious_event: {
      id: "41",
      event_type: "identity.login_failed",
      occurred_at: "2026-12-13T05:30:00.000000Z",
    },
    escalation: { target_admin_id: "8801", delivery_state: "sending" },
    escalated_at: "2026-12-13T06:00:00.000000Z",
  });
  server.use(
    http.get(listPath, () => HttpResponse.json(page([sending]))),
    http.get(detailPath, () =>
      HttpResponse.json(
        { status: true, message: "", data: sending },
        { headers: { ETag: '"v3-33"' } },
      ),
    ),
  );

  render(<SecurityReviewPanel />);
  fireEvent.click(screen.getByRole("button", { name: "Load the reviews" }));
  fireEvent.click(await screen.findByRole("button", { name: "Open review" }));

  expect(
    await screen.findByText(
      /Escalated to you\. This screen does not show the delivery state for this escalation\./,
    ),
  ).toBeTruthy();
  expect(screen.queryByText(/the attempt to send it failed/)).toBeNull();
  expect(screen.queryByText(/not sent/)).toBeNull();
});

it("records a review under one key, and names the review flow's own conflicts", async () => {
  await english();
  const keys: string[] = [];
  server.use(
    http.get(listPath, () => HttpResponse.json(page([review()]))),
    http.get(detailPath, () =>
      HttpResponse.json(
        { status: true, message: "", data: review() },
        { headers: { ETag: '"v1-31"' } },
      ),
    ),
    http.post(listPath, async ({ request }) => {
      keys.push(request.headers.get("Idempotency-Key") ?? "");
      return HttpResponse.json(
        { status: true, message: "", data: review() },
        { status: 201 },
      );
    }),
    http.post(completePath, () =>
      HttpResponse.json(
        {
          status: false,
          message: "The request conflicts with current state.",
          code: "IDEMPOTENCY_CONFLICT",
          data: null,
        },
        { status: 409 },
      ),
    ),
  );

  render(<SecurityReviewPanel />);
  fireEvent.change(screen.getByLabelText("Review date"), {
    target: { value: "2026-12-12" },
  });
  fireEvent.change(screen.getByLabelText("Notes"), {
    target: { value: "Every entry read." },
  });
  fireEvent.click(screen.getByRole("button", { name: "Record the review" }));

  // The record is written under a key the panel generated, not without one.
  await screen.findByRole("region", { name: "Security review" });
  expect(keys).toHaveLength(1);
  expect(keys[0]).toMatch(/^[0-9a-f-]{36}$/);

  fireEvent.click(
    screen.getByRole("button", { name: "Mark the review complete" }),
  );

  // The conflict is named from the code the flow returned, not described by analogy.
  expect(
    await screen.findByText(
      /That key was already used for a different request/,
    ),
  ).toBeTruthy();
});

it("reopens a review that changed under it, and completes it under the tag that reopen read", async () => {
  await english();
  let reads = 0;
  const validators: string[] = [];
  server.use(
    http.get(listPath, () => HttpResponse.json(page([review()]))),
    http.get(detailPath, () => {
      reads += 1;
      return HttpResponse.json(
        { status: true, message: "", data: review({ version: reads }) },
        { headers: { ETag: `"v${reads}-31"` } },
      );
    }),
    http.post(completePath, ({ request }) => {
      validators.push(request.headers.get("If-Match") ?? "");
      // Only the tag from the second read is accepted: the first one is stale by definition.
      if (validators.length === 1) {
        return HttpResponse.json(
          {
            status: false,
            message: "The version you sent is not the current one.",
            code: "PRECONDITION_FAILED",
            data: null,
          },
          { status: 412 },
        );
      }
      return HttpResponse.json({
        status: true,
        message: "",
        data: review({ version: 2, status: "completed" }),
      });
    }),
  );

  render(<SecurityReviewPanel />);
  fireEvent.click(screen.getByRole("button", { name: "Load the reviews" }));
  fireEvent.click(await screen.findByRole("button", { name: "Open review" }));
  fireEvent.click(
    await screen.findByRole("button", { name: "Mark the review complete" }),
  );

  expect(
    await screen.findByText(/This review changed while you were looking at it/),
  ).toBeTruthy();
  // Reopened with what is stored now, so the next attempt carries the current tag.
  expect(reads).toBe(2);
  expect(validators).toEqual(['"v1-31"']);
  fireEvent.click(
    screen.getByRole("button", { name: "Mark the review complete" }),
  );
  // The retry carries the tag the reopen read, not the one that just failed: that is what stops the loop of
  // 412s the reopen exists to end.
  await waitFor(() => expect(validators).toEqual(['"v1-31"', '"v2-31"']));
});

it("keeps the closing notes he typed when a conflict reopens the review", async () => {
  await english();
  let completions = 0;
  server.use(
    http.get(listPath, () => HttpResponse.json(page([review()]))),
    http.get(detailPath, () =>
      HttpResponse.json(
        { status: true, message: "", data: review({ version: 2 }) },
        { headers: { ETag: '"v2-31"' } },
      ),
    ),
    http.post(completePath, () => {
      completions += 1;
      if (completions === 1) {
        return HttpResponse.json(
          {
            status: false,
            message: "The version you sent is not the current one.",
            code: "PRECONDITION_FAILED",
            data: null,
          },
          { status: 412 },
        );
      }
      return HttpResponse.json({
        status: true,
        message: "",
        data: review({ version: 3, status: "completed" }),
      });
    }),
  );

  render(<SecurityReviewPanel />);
  fireEvent.click(screen.getByRole("button", { name: "Load the reviews" }));
  fireEvent.click(await screen.findByRole("button", { name: "Open review" }));
  fireEvent.change(await screen.findByLabelText("Closing notes"), {
    target: { value: "Read every entry twice." },
  });
  fireEvent.click(
    screen.getByRole("button", { name: "Mark the review complete" }),
  );

  // The reopen replaces the review, not his sentence: the box still holds what he typed, and the message says
  // so, because replacing it silently would lose work he had already done.
  expect(
    await screen.findByText(/the closing notes you typed are still in the box/),
  ).toBeTruthy();
  expect(
    (screen.getByLabelText("Closing notes") as HTMLTextAreaElement).value,
  ).toBe("Read every entry twice.");
});

it("keeps the key across a failed attempt, and mints a new one only for a changed body", async () => {
  await english();
  const keys: string[] = [];
  let attempts = 0;
  server.use(
    http.get(listPath, () => HttpResponse.json(page([review()]))),
    http.get(detailPath, () =>
      HttpResponse.json(
        { status: true, message: "", data: review() },
        { headers: { ETag: '"v1-31"' } },
      ),
    ),
    http.post(listPath, ({ request }) => {
      keys.push(request.headers.get("Idempotency-Key") ?? "");
      attempts += 1;
      // The first attempt is lost in transit, which is exactly the case the key has to survive.
      if (attempts === 1) return HttpResponse.error();
      return HttpResponse.json(
        { status: true, message: "", data: review() },
        { status: 201 },
      );
    }),
  );

  render(<SecurityReviewPanel />);
  fireEvent.change(screen.getByLabelText("Review date"), {
    target: { value: "2026-12-12" },
  });
  fireEvent.change(screen.getByLabelText("Notes"), {
    target: { value: "Every entry read." },
  });
  fireEvent.click(screen.getByRole("button", { name: "Record the review" }));

  // The panel says the same body is safe to resend, so the resend has to be the same body under the same key.
  expect(
    await screen.findByText(/Sending it again with the same key is safe/),
  ).toBeTruthy();
  fireEvent.click(screen.getByRole("button", { name: "Record the review" }));
  await screen.findByRole("region", { name: "Security review" });
  expect(keys).toHaveLength(2);
  expect(keys[0]).toMatch(/^[0-9a-f-]{36}$/);
  expect(keys[1]).toBe(keys[0]);

  // A different body under that key would be a conflict by definition, so it gets a key of its own.
  fireEvent.change(screen.getByLabelText("Notes"), {
    target: { value: "Every entry read, and the late login explained." },
  });
  fireEvent.click(screen.getByRole("button", { name: "Record the review" }));
  await waitFor(() => expect(keys).toHaveLength(3));
  expect(keys[2]).not.toBe(keys[1]);
});

it("reports a refused field for a 422 instead of a general failure", async () => {
  await english();
  server.use(
    http.get(listPath, () => HttpResponse.json(page([review()]))),
    http.get(detailPath, () =>
      HttpResponse.json(
        { status: true, message: "", data: review() },
        { headers: { ETag: '"v1-31"' } },
      ),
    ),
    http.post(listPath, () =>
      // The event id is not in the audit log, and the server says so with a bare 422: no field map, no
      // message worth showing. The form still has to say which fields to check.
      HttpResponse.json(
        {
          status: false,
          message: "This action is unauthorized.",
          code: "VALIDATION_ERROR",
          data: null,
        },
        { status: 422 },
      ),
    ),
  );

  render(<SecurityReviewPanel />);
  fireEvent.change(screen.getByLabelText("Suspicious event id (optional)"), {
    target: { value: "999" },
  });
  fireEvent.change(screen.getByLabelText("Notes"), {
    target: { value: "Something odd at 02:10." },
  });
  fireEvent.click(screen.getByRole("button", { name: "Record the review" }));

  expect(
    await screen.findByText(
      /The server refused this review. Check the review date and the suspicious event id/,
    ),
  ).toBeTruthy();
  expect(screen.queryByText(/The review could not be recorded/)).toBeNull();
  // Nothing is lost: he corrects the field he got wrong rather than typing the review again.
  expect((screen.getByLabelText("Notes") as HTMLTextAreaElement).value).toBe(
    "Something odd at 02:10.",
  );
  expect(
    (
      screen.getByLabelText(
        "Suspicious event id (optional)",
      ) as HTMLInputElement
    ).value,
  ).toBe("999");
});

it("offers the entries he is reviewing instead of asking him for a number", async () => {
  await english();
  let posted: Record<string, unknown> | null = null;
  server.use(
    http.get(/\/api\/v1\/admin\/audit-events(?:\?.*)?$/, () =>
      HttpResponse.json(
        page([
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
        ]),
      ),
    ),
    http.post(listPath, async ({ request }) => {
      posted = (await request.json()) as Record<string, unknown>;
      return HttpResponse.json(
        { status: true, message: "", data: review() },
        { status: 201 },
      );
    }),
  );

  render(<SecurityReviewPanel />);
  fireEvent.click(
    screen.getByRole("button", { name: "Show the recent entries" }),
  );

  // The entry is named by what it was and when, not by an id he would have to look up elsewhere.
  const choice = await screen.findByRole("radio", {
    name: /identity\.login_failed/,
  });
  // ...and the when is a formatted time, not the payload's own string. Matching the type alone
  // let a raw occurred_at sit in the picker unguarded, so the time is asserted where it prints.
  const entry = choice.closest("label");
  expect(entry?.textContent).toMatch(/13 Dec 2026/);
  expect(entry?.textContent).not.toMatch(/2026-12-13T05:30:00/);
  expect(screen.queryByText(/2026-12-13T05:30:00/)).toBeNull();
  fireEvent.click(choice);
  fireEvent.change(screen.getByLabelText("Review date"), {
    target: { value: "2026-12-13" },
  });
  fireEvent.click(screen.getByRole("button", { name: "Record the review" }));

  await screen.findByRole("button", { name: "Record the review" });
  expect(posted).toMatchObject({ suspicious_event_id: "41" });
});
