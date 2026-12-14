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
import { PickingPanel } from "./PickingPanel";

afterEach(() => {
  cleanup();
  vi.restoreAllMocks();
});

async function english() {
  await localization.changeLanguage("en");
}

const access = {
  read_operations: ["F05-API-001", "F05-API-002"],
  write_operations: ["F05-API-003"],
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

const page = (rows: unknown[]) => ({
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

it("tells a shop that has never picked what a pick is and when one appears", async () => {
  await english();
  server.use(
    http.get(/\/api\/v1\/admin\/picks(?:\?.*)?$/, () =>
      HttpResponse.json(page([])),
    ),
  );

  render(<PickingPanel access={access} />);

  // The first thing the owner sees is the empty state, so it has to explain the screen rather than say "none".
  expect(await screen.findByText(/Nothing has been picked yet\./)).toBeTruthy();
  expect(
    screen.getByText(
      /that is what turns the order's holds into a list of units/i,
    ),
  ).toBeTruthy();
});

it("lists a pick with its state in words and the moment it started", async () => {
  await english();
  server.use(
    http.get(/\/api\/v1\/admin\/picks(?:\?.*)?$/, () =>
      HttpResponse.json(
        page([pick(), pick({ id: "6", order_id: "8", status: "exception" })]),
      ),
    ),
  );

  render(<PickingPanel access={access} />);

  expect(await screen.findByText("#5")).toBeTruthy();
  // The words appear in the row and in the filter's option, so the assertion counts rows rather than texts.
  expect(screen.getAllByText("Being picked")).toHaveLength(2);
  // An exception is a pause with a reason, and the list says so rather than printing the enum.
  expect(screen.getAllByText("Paused, something is wrong")).toHaveLength(2);
  expect(screen.queryByText("picking")).toBeNull();
});

it("opens one pick with its lines, its lots and what went wrong", async () => {
  await english();
  server.use(
    http.get(/\/api\/v1\/admin\/picks(?:\?.*)?$/, () =>
      HttpResponse.json(page([pick()])),
    ),
    http.get("*/api/v1/admin/picks/5", () =>
      HttpResponse.json(
        {
          status: true,
          message: "",
          data: {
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
        { headers: { ETag: '"v1-pick-5-v1"' } },
      ),
    ),
  );

  render(<PickingPanel access={access} />);
  fireEvent.click(await screen.findByRole("button", { name: "Open" }));

  expect(await screen.findByText("Units")).toBeTruthy();
  // The reservation is named on the line and again on the exception it raised.
  expect(screen.getAllByText("#91")).toHaveLength(2);
  expect(screen.getByText("no lot")).toBeTruthy();
  expect(screen.getByText("allocated")).toBeTruthy();
  expect(
    screen.getByText("The box was open when it came off the shelf."),
  ).toBeTruthy();
});

it("says the grant is missing rather than showing a screen with no rows", async () => {
  await english();
  render(
    <PickingPanel access={{ read_operations: [], write_operations: [] }} />,
  );

  expect(
    screen.getByText(/Your grant does not include reading picks/i),
  ).toBeTruthy();
});

it("says the request failed instead of showing an empty list as if it were a fact", async () => {
  await english();
  server.use(
    http.get(/\/api\/v1\/admin\/picks(?:\?.*)?$/, () =>
      HttpResponse.json(
        {
          status: false,
          message: "Server error",
          code: "INTERNAL",
          data: null,
        },
        { status: 500 },
      ),
    ),
  );

  render(<PickingPanel access={access} />);

  expect(await screen.findByRole("alert")).toBeTruthy();
  expect(screen.queryByText(/Nothing has been picked yet/)).toBeNull();
});

it("reports an authorization failure to the shell when the list is refused", async () => {
  await english();
  server.use(
    http.get(/\/api\/v1\/admin\/picks(\?.*)?$/, () =>
      HttpResponse.json(
        { status: false, message: "Forbidden", code: "FORBIDDEN", data: null },
        { status: 403 },
      ),
    ),
  );
  const revalidate = vi.fn().mockResolvedValue(true);

  render(<PickingPanel access={access} onAuthorizationFailure={revalidate} />);

  await waitFor(() => expect(revalidate).toHaveBeenCalledTimes(1));
});
