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
import { costsApi } from "./costsApi";
import { OperatingExpensesPanel } from "./OperatingExpensesPanel";

afterEach(() => {
  cleanup();
  vi.restoreAllMocks();
});

async function english() {
  await localization.changeLanguage("en");
}

const readOnly = { read_operations: ["F11-API-007"], write_operations: [] };

const both = {
  read_operations: ["F11-API-007"],
  write_operations: ["F11-API-008"],
};

const row = (index = 1, overrides: Record<string, unknown> = {}) => ({
  id: String(index),
  expense_type: `expense_${index}`,
  classification: "fixed",
  order_id: null,
  amount: "3000.00",
  currency: "EGP",
  incurred_on: "2026-12-14",
  evidence_id: "9",
  recorded_by: "7",
  recorded_at: "2026-12-14T10:00:00Z",
  ...overrides,
});

const page = (data: unknown[], hasMore = false) => ({
  status: true,
  message: "",
  data,
  pagination: {
    current_page: 1,
    per_page: 30,
    last_page: hasMore ? 2 : 1,
    total: data.length,
    has_more: hasMore,
  },
});

it("renders nothing without the expense read operation", async () => {
  await english();
  const { container } = render(
    <OperatingExpensesPanel
      access={{ read_operations: [], write_operations: [] }}
    />,
  );
  expect(container.innerHTML).toBe("");
});

it("says the read was refused rather than that no expense matches", async () => {
  await english();
  server.use(
    http.get("*/api/v1/admin/operating-expenses", () =>
      HttpResponse.json(
        {
          status: false,
          message: "The request could not be verified.",
          code: "CSRF_FAILED",
          data: null,
        },
        { status: 403 },
      ),
    ),
  );
  const refreshed = vi.fn().mockResolvedValue(undefined);

  render(
    <OperatingExpensesPanel
      access={readOnly}
      onAuthorizationFailure={refreshed}
    />,
  );

  await screen.findByRole("alert");
  expect(screen.getByRole("alert").textContent).toContain(
    "The server refused this read",
  );
  expect(screen.queryByText("No expense matches.")).toBeNull();
  await waitFor(() => expect(refreshed).toHaveBeenCalled());
});

it("offers a read-only grant the list and no way to record", async () => {
  await english();
  server.use(
    http.get("*/api/v1/admin/operating-expenses", () =>
      HttpResponse.json(page([row(1)])),
    ),
  );

  const { container } = render(<OperatingExpensesPanel access={readOnly} />);
  await screen.findByText("expense_1");

  expect(screen.queryAllByRole("button")).toHaveLength(0);
  // Two date windows and the classification select, which is a filter and not
  // a control that writes. Counted as inputs rather than by role: a date input
  // has no textbox role, and asking for one would pass with the dates missing.
  expect(container.querySelectorAll("input")).toHaveLength(2);
  expect(container.querySelectorAll('input[type="date"]')).toHaveLength(2);
  expect(screen.getAllByRole("combobox")).toHaveLength(1);
});

it("sends the date window and the classification only when they are set", async () => {
  await english();
  const calls: Array<Record<string, string | number>> = [];
  vi.spyOn(costsApi, "listExpenses").mockImplementation((async (
    params: Record<string, string | number>,
  ) => {
    calls.push(params);
    return {
      status: 200,
      body: {
        status: true,
        message: "",
        data: [row(1)],
        pagination: {
          current_page: 1,
          per_page: 30,
          last_page: 1,
          total: 1,
          has_more: false,
        },
      },
    };
  }) as never);

  render(<OperatingExpensesPanel access={readOnly} />);
  await screen.findByText("expense_1");
  expect(calls[0]).toEqual({ per_page: 30, page: 1 });

  fireEvent.change(screen.getByLabelText("Incurred from"), {
    target: { value: "2026-12-01" },
  });
  await waitFor(() =>
    expect(calls.some((params) => params.from === "2026-12-01")).toBe(true),
  );
  expect(calls.every((params) => params.classification === undefined)).toBe(
    true,
  );

  fireEvent.change(screen.getByLabelText("Filter by classification"), {
    target: { value: "variable" },
  });
  await waitFor(() =>
    expect(calls.some((params) => params.classification === "variable")).toBe(
      true,
    ),
  );
});

it("records an expense with its receipt, its day and the classification", async () => {
  await english();
  const bodies: unknown[] = [];
  let reads = 0;
  server.use(
    http.get("*/api/v1/admin/operating-expenses", () => {
      reads += 1;
      return HttpResponse.json(page([row(1)]));
    }),
    http.post("*/api/v1/admin/operating-expenses", async ({ request }) => {
      bodies.push(await request.json());
      return HttpResponse.json(
        { status: true, message: "", data: row(2) },
        { status: 201 },
      );
    }),
  );

  render(<OperatingExpensesPanel access={both} />);
  await screen.findByText("expense_1");
  const before = reads;

  fireEvent.change(screen.getByLabelText("Expense type"), {
    target: { value: "rent" },
  });
  // The form starts at "unclassified" on purpose: the screen does not decide
  // that rent is fixed, the admin does.
  expect(
    (screen.getByLabelText("Classification") as HTMLSelectElement).value,
  ).toBe("unclassified");
  fireEvent.change(screen.getByLabelText("Classification"), {
    target: { value: "fixed" },
  });
  fireEvent.change(screen.getByLabelText("Amount (EGP)"), {
    target: { value: "3000.00" },
  });
  fireEvent.change(screen.getByLabelText("Incurred on"), {
    target: { value: "2026-12-14" },
  });
  fireEvent.change(screen.getByLabelText("Receipt (evidence id)"), {
    target: { value: "9" },
  });
  fireEvent.click(screen.getByRole("button", { name: "Record" }));

  await waitFor(() => expect(bodies).toHaveLength(1));
  // An expense with no order is the ordinary case, and the body says so
  // instead of omitting the field the server expects to read.
  expect(bodies[0]).toEqual({
    expense_type: "rent",
    classification: "fixed",
    order_id: null,
    amount: "3000.00",
    incurred_on: "2026-12-14",
    evidence_id: "9",
  });
  await waitFor(() => expect(reads).toBeGreaterThan(before));
});

it("will not send an expense without its receipt", async () => {
  await english();
  let posted = 0;
  server.use(
    http.get("*/api/v1/admin/operating-expenses", () =>
      HttpResponse.json(page([row(1)])),
    ),
    http.post("*/api/v1/admin/operating-expenses", () => {
      posted += 1;
      return HttpResponse.json(
        { status: true, message: "", data: row(2) },
        { status: 201 },
      );
    }),
  );

  render(<OperatingExpensesPanel access={both} />);
  await screen.findByText("expense_1");

  fireEvent.change(screen.getByLabelText("Expense type"), {
    target: { value: "rent" },
  });
  fireEvent.change(screen.getByLabelText("Amount (EGP)"), {
    target: { value: "3000.00" },
  });
  fireEvent.click(screen.getByRole("button", { name: "Record" }));

  await waitFor(() =>
    expect(screen.getByRole("alert").textContent).toContain("receipt"),
  );
  expect(posted).toBe(0);
});

it("says the day is already recorded when the server refuses the duplicate", async () => {
  await english();
  server.use(
    http.get("*/api/v1/admin/operating-expenses", () =>
      HttpResponse.json(page([row(1)])),
    ),
    http.post("*/api/v1/admin/operating-expenses", () =>
      HttpResponse.json(
        {
          status: false,
          message: "The request conflicts with current state.",
          code: "INVALID_STATE_TRANSITION",
          data: null,
        },
        { status: 409 },
      ),
    ),
  );

  render(<OperatingExpensesPanel access={both} />);
  await screen.findByText("expense_1");

  fireEvent.change(screen.getByLabelText("Expense type"), {
    target: { value: "rent" },
  });
  fireEvent.change(screen.getByLabelText("Amount (EGP)"), {
    target: { value: "3000.00" },
  });
  fireEvent.change(screen.getByLabelText("Incurred on"), {
    target: { value: "2026-12-14" },
  });
  fireEvent.change(screen.getByLabelText("Receipt (evidence id)"), {
    target: { value: "9" },
  });
  fireEvent.click(screen.getByRole("button", { name: "Record" }));

  await waitFor(() =>
    expect(screen.getByRole("alert").textContent).toContain(
      "already recorded for that day",
    ),
  );
});
