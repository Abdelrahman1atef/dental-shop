import {
  act,
  cleanup,
  fireEvent,
  render,
  screen,
  waitFor,
} from "@testing-library/react";
import { http, HttpResponse } from "msw";
import { afterEach, expect, it, vi } from "vitest";
import { localization } from "@/core/localization";
import { ApiError } from "@/core/api/client";
import { server } from "@/test/setup";
import { procurementApi } from "./procurementApi";
import { DistributorQuotePanel } from "./DistributorQuotePanel";

afterEach(() => {
  cleanup();
  vi.restoreAllMocks();
});

const sku = "01JGF3QX9P1G8R1DVW9K0C2ABC";
const quote = (id: string) => ({
  id,
  distributor_id: "22",
  sku_id: sku,
  unit_cost: "123.450000",
  currency: "EGP",
  quote_date: "2026-12-08",
  valid_until: null,
  terms_document_id: null,
  quality_document_id: null,
  pack_basis: "supplier stated pack",
});

function fillQuoteDraft(distributorId = "22", unitCost = "1.000000") {
  fireEvent.change(screen.getByLabelText("Distributor ID"), {
    target: { value: distributorId },
  });
  fireEvent.change(screen.getAllByLabelText("Public SKU ID").at(-1)!, {
    target: { value: sku },
  });
  fireEvent.change(screen.getByLabelText(/Unit cost/), {
    target: { value: unitCost },
  });
  fireEvent.change(screen.getByLabelText("Quote date"), {
    target: { value: "2026-12-08" },
  });
  fireEvent.change(screen.getByLabelText("Supplied pack basis"), {
    target: { value: "single" },
  });
}

it("uses bounded canonical pages and renders unknown comparison without recommending a supplier", async () => {
  await localization.changeLanguage("en");
  const requests: string[] = [];
  server.use(
    http.get("*/api/v1/admin/distributor-quotes", ({ request }) => {
      requests.push(new URL(request.url).search);
      return HttpResponse.json({
        status: true,
        message: "",
        data: [quote("9")],
        pagination: {
          current_page: 1,
          per_page: 20,
          total: 21,
          last_page: 2,
          has_more: true,
        },
      });
    }),
    http.get("*/api/v1/admin/distributor-quotes/compare", ({ request }) => {
      const url = new URL(request.url);
      expect(url.searchParams.get("sku_id")).toBe(sku);
      expect(url.searchParams.get("page")).toBe("1");
      expect(url.searchParams.get("per_page")).toBe("20");
      return HttpResponse.json({
        status: true,
        message: "",
        data: [
          {
            ...quote("9"),
            comparison_status: "unknown",
            comparison_reason: "criteria_unapproved",
          },
        ],
        pagination: {
          current_page: 1,
          per_page: 20,
          total: 1,
          last_page: 1,
          has_more: false,
        },
      });
    }),
  );
  render(
    <DistributorQuotePanel
      access={{
        read_operations: ["F07-API-006", "F07-API-009"],
        write_operations: [],
      }}
      scope="staff:session-a"
    />,
  );
  await screen.findByText("123.450000");
  expect(requests[0]).toContain("page=1");
  expect(requests[0]).toContain("per_page=20");
  fireEvent.click(screen.getByRole("button", { name: "Next" }));
  await waitFor(() =>
    expect(requests.some((query) => query.includes("page=2"))).toBe(true),
  );
  fireEvent.change(screen.getByLabelText("Public SKU ID"), {
    target: { value: sku },
  });
  fireEvent.click(screen.getByRole("button", { name: "Compare facts" }));
  expect(
    await screen.findByText("Unknown — criteria not approved"),
  ).toBeTruthy();
  expect(screen.queryByText(/recommended|winner/i)).toBeNull();
});

it("does not mount financial quotation data without an exact projected operation", async () => {
  await localization.changeLanguage("en");
  const request = vi.fn();
  server.use(http.get("*/api/v1/admin/distributor-quotes", request));
  render(
    <DistributorQuotePanel
      access={{ read_operations: [], write_operations: [] }}
      scope="staff:session-a"
    />,
  );
  expect(
    screen.queryByRole("heading", { name: "Distributor quotations" }),
  ).toBeNull();
  await waitFor(() => expect(request).not.toHaveBeenCalled());
});

it("keeps the exact-ID detail journey reachable to detail-only users", async () => {
  await localization.changeLanguage("en");
  const list = vi.fn();
  const detail = vi.fn(() =>
    HttpResponse.json({ status: true, message: "", data: quote("7") }),
  );
  server.use(
    http.get("*/api/v1/admin/distributor-quotes", list),
    http.get("*/api/v1/admin/distributor-quotes/7", detail),
  );
  render(
    <DistributorQuotePanel
      access={{ read_operations: ["F07-API-007"], write_operations: [] }}
      scope="staff:session-detail-only"
    />,
  );
  fireEvent.change(screen.getByLabelText("Quotation ID"), {
    target: { value: "7" },
  });
  fireEvent.click(screen.getByRole("button", { name: "Read detail" }));
  expect(
    await screen.findByText(
      // The date is written the way a person reads it (#285), so the assertion is on the rendered form rather than
      // on the API's ISO string: this line used to pin `2026-12-08`, which is the defect the helper removes.
      /123\.450000 EGP.*8 Dec 2026.*supplier stated pack/,
    ),
  ).toBeTruthy();
  expect(list).not.toHaveBeenCalled();
  expect(detail).toHaveBeenCalledTimes(1);
});

it("retries an uncertain quotation with the same key and exact request body", async () => {
  await localization.changeLanguage("en");
  const received: Array<{ key: string | null; body: unknown }> = [];
  let calls = 0;
  server.use(
    http.post("*/api/v1/admin/distributor-quotes", async ({ request }) => {
      received.push({
        key: request.headers.get("Idempotency-Key"),
        body: await request.json(),
      });
      calls += 1;
      if (calls === 1)
        return HttpResponse.json(
          {
            status: false,
            message: "Unavailable",
            code: "SERVICE_UNAVAILABLE",
            data: null,
          },
          { status: 503 },
        );
      return HttpResponse.json(
        { status: true, message: "", data: quote("31") },
        { status: 201 },
      );
    }),
  );
  const view = render(
    <DistributorQuotePanel
      access={{ read_operations: [], write_operations: ["F07-API-008"] }}
      scope="staff:session-a"
    />,
  );
  fireEvent.change(screen.getByLabelText("Distributor ID"), {
    target: { value: "22" },
  });
  fireEvent.change(screen.getByLabelText("Public SKU ID"), {
    target: { value: sku },
  });
  fireEvent.change(screen.getByLabelText(/Unit cost/), {
    target: { value: "1.000000" },
  });
  fireEvent.change(screen.getByLabelText("Quote date"), {
    target: { value: "2026-12-08" },
  });
  fireEvent.change(screen.getByLabelText("Supplied pack basis"), {
    target: { value: "single" },
  });
  fireEvent.click(screen.getByRole("button", { name: "Record quotation" }));
  view.rerender(
    <DistributorQuotePanel
      access={{
        read_operations: ["F02-API-020"],
        write_operations: ["F07-API-008"],
      }}
      scope="staff:session-a"
    />,
  );
  fireEvent.click(
    await screen.findByRole("button", { name: "Retry original quotation" }),
  );
  await screen.findByText("Quotation recorded.");
  expect(received).toHaveLength(2);
  expect(received[0].key).toBeTruthy();
  expect(received[1].key).toBe(received[0].key);
  expect(received[1].body).toEqual(received[0].body);
});

it("releases create-only action ownership after success and a definitive rejection", async () => {
  await localization.changeLanguage("en");
  const requests: Array<{ key: string | null; body: Record<string, unknown> }> =
    [];
  let calls = 0;
  server.use(
    http.post("*/api/v1/admin/distributor-quotes", async ({ request }) => {
      requests.push({
        key: request.headers.get("Idempotency-Key"),
        body: (await request.json()) as Record<string, unknown>,
      });
      calls += 1;
      if (calls === 2)
        return HttpResponse.json(
          {
            status: false,
            message: "Invalid cost",
            code: "VALIDATION_ERROR",
            data: null,
          },
          { status: 422 },
        );
      return HttpResponse.json(
        { status: true, message: "", data: quote(String(40 + calls)) },
        { status: 201 },
      );
    }),
  );
  render(
    <DistributorQuotePanel
      access={{ read_operations: [], write_operations: ["F07-API-008"] }}
      scope="staff:create-only"
    />,
  );
  fillQuoteDraft();
  fireEvent.click(screen.getByRole("button", { name: "Record quotation" }));
  await screen.findByText("Quotation recorded.");
  expect(
    screen
      .getByRole("button", { name: "Record quotation" })
      .hasAttribute("disabled"),
  ).toBe(false);

  fillQuoteDraft("23", "2.000000");
  fireEvent.click(screen.getByRole("button", { name: "Record quotation" }));
  await screen.findByText(
    "Quotation was not recorded. Your draft remains available.",
  );
  expect(
    screen
      .getByRole("button", { name: "Record quotation" })
      .hasAttribute("disabled"),
  ).toBe(false);
  fireEvent.change(screen.getByLabelText(/Unit cost/), {
    target: { value: "2.000001" },
  });
  fireEvent.click(screen.getByRole("button", { name: "Record quotation" }));
  await screen.findByText("Quotation recorded.");
  expect(requests).toHaveLength(3);
  expect(requests[0].key).not.toBe(requests[1].key);
  expect(requests[1].key).not.toBe(requests[2].key);
  expect(requests[2].body.unit_cost).toBe("2.000001");
});

it("unlocks the successful quote action after its authorized list refresh fails", async () => {
  await localization.changeLanguage("en");
  let listCalls = 0;
  let createCalls = 0;
  server.use(
    http.get("*/api/v1/admin/distributor-quotes", () => {
      listCalls += 1;
      if (listCalls === 2)
        return HttpResponse.json(
          {
            status: false,
            message: "Unavailable",
            code: "SERVICE_UNAVAILABLE",
            data: null,
          },
          { status: 503 },
        );
      return HttpResponse.json({
        status: true,
        message: "",
        data: [],
        pagination: {
          current_page: 1,
          per_page: 20,
          total: 0,
          last_page: 1,
          has_more: false,
        },
      });
    }),
    http.post("*/api/v1/admin/distributor-quotes", () => {
      createCalls += 1;
      return HttpResponse.json(
        { status: true, message: "", data: quote(String(50 + createCalls)) },
        { status: 201 },
      );
    }),
  );
  render(
    <DistributorQuotePanel
      access={{
        read_operations: ["F07-API-006"],
        write_operations: ["F07-API-008"],
      }}
      scope="staff:list-refresh"
    />,
  );
  await screen.findByText("No quotations found.");
  fillQuoteDraft();
  fireEvent.click(screen.getByRole("button", { name: "Record quotation" }));
  await screen.findByText("Could not load quotations.");
  // The busy flag has to clear before the empty sentence can be asserted absent: while the load is still marked busy
  // the panel shows neither, so an assertion taken then passes whether or not the panel is honest.
  await waitFor(() =>
    expect(
      screen
        .getByRole("button", { name: "Record quotation" })
        .hasAttribute("disabled"),
    ).toBe(false),
  );
  // Two contradictory statements on one screen is the same lie in a softer voice: a refused read says the list could
  // not be loaded, and it must not also say no quotation exists.
  expect(screen.queryByText("No quotations found.")).toBeNull();
  fillQuoteDraft("23", "2.000000");
  fireEvent.click(screen.getByRole("button", { name: "Record quotation" }));
  await waitFor(() => expect(createCalls).toBe(2));
  await screen.findByText("No quotations found.");
  expect(
    screen
      .getByRole("button", { name: "Record quotation" })
      .hasAttribute("disabled"),
  ).toBe(false);
});

it("clears private draft on principal change and ignores the prior principal's late response", async () => {
  await localization.changeLanguage("en");
  let resolveCreate!: (
    value: Awaited<ReturnType<typeof procurementApi.create>>,
  ) => void;
  vi.spyOn(procurementApi, "create").mockImplementation(
    () =>
      new Promise((resolve) => {
        resolveCreate = resolve;
      }),
  );
  const view = render(
    <DistributorQuotePanel
      access={{ read_operations: [], write_operations: ["F07-API-008"] }}
      scope="staff:principal-a"
    />,
  );
  fillQuoteDraft("22", "1.000000");
  fireEvent.click(screen.getByRole("button", { name: "Record quotation" }));
  view.rerender(
    <DistributorQuotePanel
      access={{ read_operations: [], write_operations: ["F07-API-008"] }}
      scope="staff:principal-b"
    />,
  );
  expect(
    (screen.getByLabelText("Distributor ID") as HTMLInputElement).value,
  ).toBe("");
  fillQuoteDraft("99", "9.000000");
  await act(async () => {
    resolveCreate({
      status: 201,
      body: { status: true, message: "", data: quote("77") },
    } as Awaited<ReturnType<typeof procurementApi.create>>);
  });
  expect(
    (screen.getByLabelText("Distributor ID") as HTMLInputElement).value,
  ).toBe("99");
  expect(screen.queryByText("Quotation recorded.")).toBeNull();
  expect(
    screen
      .getByRole("button", { name: "Record quotation" })
      .hasAttribute("disabled"),
  ).toBe(false);
});

it("retains an uncertain intent across same-session create-grant loss and retries only its original key after restoration", async () => {
  await localization.changeLanguage("en");
  const requests: Array<{ body: unknown; key: string }> = [];
  let rejectFirst!: (reason: unknown) => void;
  vi.spyOn(procurementApi, "create").mockImplementation((body, key) => {
    requests.push({ body, key });
    if (requests.length === 1)
      return new Promise((_, reject) => {
        rejectFirst = reject;
      });
    return Promise.resolve({
      status: 201,
      body: { status: true, message: "", data: quote("88") },
    } as Awaited<ReturnType<typeof procurementApi.create>>);
  });
  const view = render(
    <DistributorQuotePanel
      access={{ read_operations: [], write_operations: ["F07-API-008"] }}
      scope="staff:grant-loss"
    />,
  );
  fillQuoteDraft("22", "4.000000");
  fireEvent.click(screen.getByRole("button", { name: "Record quotation" }));
  await waitFor(() => expect(requests).toHaveLength(1));
  view.rerender(
    <DistributorQuotePanel
      access={{ read_operations: [], write_operations: [] }}
      scope="staff:grant-loss"
    />,
  );
  await act(async () => rejectFirst(new ApiError("http", "POST", 503)));
  view.rerender(
    <DistributorQuotePanel
      access={{ read_operations: [], write_operations: ["F07-API-008"] }}
      scope="staff:grant-loss"
    />,
  );
  expect(
    (screen.getByLabelText("Distributor ID") as HTMLInputElement).value,
  ).toBe("22");
  expect((screen.getByLabelText(/Unit cost/) as HTMLInputElement).value).toBe(
    "4.000000",
  );
  fireEvent.click(
    screen.getByRole("button", { name: "Retry original quotation" }),
  );
  await screen.findByText("Quotation recorded.");
  expect(requests).toHaveLength(2);
  expect(requests[1].key).toBe(requests[0].key);
  expect(requests[1].body).toEqual(requests[0].body);
});

it("retries a committed upload with the same file, type and key; a staged file blocks create and resets after quote success", async () => {
  await localization.changeLanguage("en");
  const attempts: Array<{ file: File; type: string; key: string }> = [];
  vi.spyOn(procurementApi, "stage").mockImplementation(
    async (file, type, key) => {
      attempts.push({ file, type, key });
      if (attempts.length === 1)
        throw new ApiError(
          "http",
          "POST",
          503,
          undefined,
          undefined,
          "SERVICE_UNAVAILABLE",
        );
      if (attempts.length === 2) throw new ApiError("cancelled", "POST", 0);
      if (attempts.length === 3) throw new ApiError("contract", "POST", 201);
      return {
        status: 201,
        body: {
          status: true,
          message: "",
          data: { id: "61", staging_handle: null, state: "staged" },
        },
      } as Awaited<ReturnType<typeof procurementApi.stage>>;
    },
  );
  const quoteBodies: Record<string, unknown>[] = [];
  server.use(
    http.post("*/api/v1/admin/distributor-quotes", async ({ request }) => {
      quoteBodies.push((await request.json()) as Record<string, unknown>);
      return HttpResponse.json(
        {
          status: true,
          message: "",
          data: {
            ...quote(String(61 + quoteBodies.length)),
            terms_document_id: "61",
          },
        },
        { status: 201 },
      );
    }),
  );
  render(
    <DistributorQuotePanel
      access={{
        read_operations: [],
        write_operations: ["F07-API-008", "F14-API-034"],
      }}
      scope="staff:upload-replay"
    />,
  );
  fillQuoteDraft();
  const input = screen.getByLabelText(
    "Quote terms document",
  ) as HTMLInputElement;
  const file = new File(["same synthetic bytes"], "quote-terms.pdf", {
    type: "application/pdf",
  });
  fireEvent.change(input, { target: { files: [file] } });
  fireEvent.click(
    screen.getAllByRole("button", { name: "Upload typed evidence" })[0],
  );
  await screen.findByRole("button", { name: "Resolve original upload" });
  expect(
    screen
      .getByRole("button", { name: "Record quotation" })
      .hasAttribute("disabled"),
  ).toBe(true);
  fireEvent.click(
    screen.getByRole("button", { name: "Resolve original upload" }),
  );
  await screen.findByRole("button", { name: "Resolve original upload" });
  fireEvent.click(
    screen.getByRole("button", { name: "Resolve original upload" }),
  );
  await screen.findByRole("button", { name: "Resolve original upload" });
  fireEvent.click(
    screen.getByRole("button", { name: "Resolve original upload" }),
  );
  await screen.findByRole("button", { name: "Evidence staged" });
  expect(attempts).toHaveLength(4);
  expect(attempts[0].file).toBe(file);
  expect(attempts[1].file).toBe(file);
  expect(attempts[2].file).toBe(file);
  expect(attempts[3].file).toBe(file);
  expect(attempts[0].file.size).toBe("same synthetic bytes".length);
  expect(attempts[1].file.size).toBe(attempts[0].file.size);
  expect(attempts[1].type).toBe("quote_terms");
  expect(
    attempts.slice(1).every((attempt) => attempt.key === attempts[0].key),
  ).toBe(true);
  expect(
    screen
      .getByRole("button", { name: "Evidence staged" })
      .hasAttribute("disabled"),
  ).toBe(true);
  await waitFor(() =>
    expect(
      screen
        .getByRole("button", { name: "Record quotation" })
        .hasAttribute("disabled"),
    ).toBe(false),
  );
  fillQuoteDraft();
  fireEvent.click(screen.getByRole("button", { name: "Record quotation" }));
  await waitFor(() => expect(quoteBodies).toHaveLength(1));
  await screen.findByText("Quotation recorded.");
  expect(quoteBodies[0].terms_document_id).toBe("61");
  expect(input.value).toBe("");
  expect(
    screen
      .getAllByRole("button", { name: "Upload typed evidence" })
      .every((button) => button.hasAttribute("disabled")),
  ).toBe(true);
});
