import { cleanup, fireEvent, render, screen } from "@testing-library/react";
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

  expect((await screen.findAllByText(/2026-12-13/)).length).toBeGreaterThan(0);
  expect(screen.getAllByText(/escalated/).length).toBeGreaterThan(0);
  expect(screen.getAllByRole("button", { name: "Open review" })).toHaveLength(
    2,
  );
  fireEvent.click(screen.getAllByRole("button", { name: "Open review" })[1]!);

  // The detail is asked for by the id the list returned, and nothing else.
  expect(await screen.findByText("41")).toBeTruthy();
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

  // "escalated" alone would read as "somebody was told"; the delivery state and the sentence say otherwise.
  expect(
    await screen.findByText(/Escalated to you, and recorded as queued/),
  ).toBeTruthy();
  expect(
    screen.getByText(/Alerts are recorded but not delivered yet/),
  ).toBeTruthy();
  expect(screen.getByText("queued")).toBeTruthy();
  // Nothing offers to complete a review the server already escalated.
  expect(
    screen.queryByRole("button", { name: "Mark the review complete" }),
  ).toBeNull();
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

it("reopens a review that changed under it rather than retrying blindly", async () => {
  await english();
  let reads = 0;
  server.use(
    http.get(listPath, () => HttpResponse.json(page([review()]))),
    http.get(detailPath, () => {
      reads += 1;
      return HttpResponse.json(
        { status: true, message: "", data: review({ version: reads }) },
        { headers: { ETag: `"v${reads}-31"` } },
      );
    }),
    http.post(completePath, () =>
      HttpResponse.json(
        {
          status: false,
          message: "The version you sent is not the current one.",
          code: "PRECONDITION_FAILED",
          data: null,
        },
        { status: 412 },
      ),
    ),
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
});
