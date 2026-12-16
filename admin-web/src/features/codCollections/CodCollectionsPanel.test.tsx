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
import { CodCollectionsPanel } from "./CodCollectionsPanel";

afterEach(() => {
  cleanup();
  vi.restoreAllMocks();
});

async function english() {
  await localization.changeLanguage("en");
}

const read = {
  read_operations: ["F08-API-004", "F08-API-005"],
  write_operations: [],
};

const collection = (over: Record<string, unknown> = {}) => ({
  id: "4",
  shipment_id: "7",
  gross_collected: "1250.00",
  currency: "EGP" as const,
  collected_at: "2026-12-15T18:20:00Z",
  remittance_due_at: "2026-12-18T18:20:00Z",
  status: "collected" as const,
  evidence_id: "11",
  recorded_by: "1",
  recorded_at: "2026-12-15T18:25:00Z",
  ...over,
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

/** Every request the panel actually made, by method and path. */
function recordRequests() {
  const seen: Array<{ method: string; path: string; query: string }> = [];
  const listener = ({ request }: { request: Request }) =>
    seen.push({
      method: request.method,
      path: new URL(request.url).pathname,
      query: new URL(request.url).search,
    });
  server.events.on("request:start", listener);
  return {
    seen,
    stop: () => server.events.removeListener("request:start", listener),
  };
}

it("renders nothing without the collection read operation", async () => {
  await english();
  const { container } = render(
    <CodCollectionsPanel
      access={{ read_operations: [], write_operations: [] }}
    />,
  );
  expect(container.innerHTML).toBe("");
});

it("says the read was refused rather than that no collection matches", async () => {
  await english();
  server.use(
    http.get("*/api/v1/admin/cod-collections", () =>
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
    <CodCollectionsPanel access={read} onAuthorizationFailure={refreshed} />,
  );

  // A refused read is a refusal, not an empty list: "No collection matches." would be a false statement about the
  // shop's own data.
  await screen.findByRole("alert");
  expect(screen.getByRole("alert").textContent).toContain(
    "The server refused this read",
  );
  expect(screen.queryByText("No collection matches.")).toBeNull();
  await waitFor(() => expect(refreshed).toHaveBeenCalled());
});

it("offers exactly the controls a read has, and makes no request that writes", async () => {
  await english();
  const log = recordRequests();
  server.use(
    http.get("*/api/v1/admin/cod-collections", () =>
      HttpResponse.json(page([collection()])),
    ),
    http.get("*/api/v1/admin/cod-collections/4", () =>
      HttpResponse.json({ status: true, message: "", data: collection() }),
    ),
  );

  render(<CodCollectionsPanel access={read} />);
  await screen.findByText("7");

  // The control set is pinned, not sampled: one button per row, one text box (the shipment id) and one select (the
  // status). A "record a collection" button added here fails whether or not it is called that, because recording is a
  // different operation with its own guards and it is not this screen.
  expect(
    screen.getAllByRole("button").map((element) => element.textContent),
  ).toEqual(["7"]);
  expect(screen.getAllByRole("textbox")).toHaveLength(1);
  expect(screen.getAllByRole("combobox")).toHaveLength(1);

  fireEvent.click(screen.getByRole("button", { name: "7" }));
  await screen.findByRole("article", { name: "Collection detail" });
  for (const input of screen.getAllByRole("textbox")) {
    fireEvent.change(input, { target: { value: "7" } });
  }
  for (const button of screen.getAllByRole("button")) {
    fireEvent.click(button);
  }
  await waitFor(() => expect(log.seen.length).toBeGreaterThan(0));
  log.stop();

  expect(log.seen.filter((request) => request.method !== "GET")).toEqual([]);
  expect(
    log.seen.filter(
      (request) => !request.path.startsWith("/api/v1/admin/cod-collections"),
    ),
  ).toEqual([]);
});

it("sends the status and the shipment the reader typed, and nothing else", async () => {
  await english();
  const log = recordRequests();
  server.use(
    http.get("*/api/v1/admin/cod-collections", () =>
      HttpResponse.json(page([collection()])),
    ),
  );

  render(<CodCollectionsPanel access={read} />);
  await screen.findByText("7");

  fireEvent.change(screen.getByRole("combobox"), {
    target: { value: "disputed" },
  });
  await waitFor(() =>
    expect(
      log.seen.filter((request) => request.query.includes("status=disputed"))
        .length,
    ).toBeGreaterThan(0),
  );

  fireEvent.change(screen.getByRole("textbox"), {
    target: { value: "7" },
  });
  await waitFor(() =>
    expect(
      log.seen.filter((request) => request.query.includes("shipment_id=7"))
        .length,
    ).toBeGreaterThan(0),
  );
  log.stop();

  // A filter the reader left alone is absent, not empty: `status=` would ask the server to match the empty string,
  // and `shipment_id=` would be a filter on nothing. The first request is the one made with both untouched.
  const first = log.seen[0]?.query ?? "";
  expect(first).not.toContain("status=");
  expect(first).not.toContain("shipment_id=");
  const last = log.seen.at(-1)?.query ?? "";
  expect(last).toContain("shipment_id=7");
  expect(last).toContain("status=disputed");
});

it("shows the receipt, both moments, and the absent due date as a sentence", async () => {
  await english();
  server.use(
    http.get("*/api/v1/admin/cod-collections", () =>
      HttpResponse.json(page([collection({ remittance_due_at: null })])),
    ),
    http.get("*/api/v1/admin/cod-collections/4", () =>
      HttpResponse.json({
        status: true,
        message: "",
        data: collection({ remittance_due_at: null }),
      }),
    ),
  );

  render(<CodCollectionsPanel access={read} />);
  fireEvent.click(await screen.findByText("7"));

  const article = await screen.findByRole("article", {
    name: "Collection detail",
  });
  // The amount carries its currency, because the read sends a literal `EGP` and a bare "1250.00" would be a number
  // with no unit in a shop that also buys in dollars.
  expect(article.textContent).toContain("1250.00 EGP");
  // The receipt is the id the read carries. The projection joins nothing, so a document name here would be invented.
  expect(article.textContent).toContain("11");
  // A collection whose due date nobody set is a legal row, and it reads as a sentence rather than as a blank line.
  expect(article.textContent).toContain("No due date set");
  // Rendered through Intl, so the raw ISO string is not what a person reads.
  expect(article.textContent).not.toContain("2026-12-15T18:20:00Z");
  expect(article.textContent).not.toContain("2026-12-15T18:25:00Z");
  // No fee, net or settlement figure exists in the read, so none may appear on the screen.
  for (const invented of ["fee", "net", "settlement"]) {
    expect(article.textContent?.toLowerCase()).not.toContain(invented);
  }
});
