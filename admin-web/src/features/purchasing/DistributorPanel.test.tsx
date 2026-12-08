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
import { DistributorPanel } from "./DistributorPanel";

afterEach(() => cleanup());

it("hides unavailable purchasing navigation and actions", () => {
  render(
    <DistributorPanel
      access={{ read_operations: [], write_operations: [] }}
      scope="staff:session-a"
    />,
  );
  expect(
    screen.queryByRole("navigation", { name: "Purchasing navigation" }),
  ).toBeNull();
  expect(
    screen.queryByRole("heading", { name: "Distributor records" }),
  ).toBeNull();
});

it("clears distributor data when the authenticated session scope changes", async () => {
  await localization.changeLanguage("en");
  let calls = 0;
  server.use(
    http.get("*/api/v1/admin/distributors", () => {
      calls += 1;
      return HttpResponse.json({
        status: true,
        message: "",
        data:
          calls === 1
            ? [
                {
                  id: "1",
                  legal_name: "Private synthetic record",
                  contact_details: null,
                  terms_document_id: null,
                  status: "pending",
                  version: 1,
                },
              ]
            : [],
        pagination: {
          current_page: 1,
          per_page: 20,
          last_page: 1,
          total: calls === 1 ? 1 : 0,
          has_more: false,
        },
      });
    }),
  );
  const access = { read_operations: ["F07-API-001"], write_operations: [] };
  const view = render(
    <DistributorPanel access={access} scope="staff-a:session-a" />,
  );
  await screen.findByText("Private synthetic record — pending");
  view.rerender(<DistributorPanel access={access} scope="staff-b:session-b" />);
  await screen.findByText("No distributor records yet.");
  expect(screen.queryByText("Private synthetic record — pending")).toBeNull();
});

it("lists and creates distributor records only for the exact projected grants", async () => {
  await localization.changeLanguage("en");
  Object.defineProperty(document, "cookie", {
    configurable: true,
    value: "__Host-dental-admin-csrf=csrf-fixture",
  });
  const list = vi.fn(() =>
    HttpResponse.json({
      status: true,
      message: "",
      data: [],
      pagination: {
        current_page: 1,
        per_page: 20,
        last_page: 1,
        total: 0,
        has_more: false,
      },
    }),
  );
  const create = vi.fn(async ({ request }: { request: Request }) => {
    const body = await request.json();
    return HttpResponse.json(
      {
        status: true,
        message: "",
        data: {
          id: "1",
          legal_name: (body as { legal_name: string }).legal_name,
          contact_details: null,
          terms_document_id: null,
          status: "pending",
          version: 1,
        },
      },
      { status: 201 },
    );
  });
  server.use(
    http.get("*/api/v1/admin/distributors", () => list()),
    http.post("*/api/v1/admin/distributors", create),
  );
  render(
    <DistributorPanel
      access={{
        read_operations: ["F07-API-001", "F07-API-002"],
        write_operations: ["F07-API-003"],
      }}
      scope="staff:session-a"
    />,
  );
  await screen.findByText("No distributor records yet.");
  fireEvent.change(screen.getByLabelText("Legal name"), {
    target: { value: "Synthetic supplier" },
  });
  fireEvent.click(
    screen.getByRole("button", { name: "Create pending record" }),
  );
  await waitFor(() => expect(create).toHaveBeenCalledTimes(1));
  expect(list).toHaveBeenCalled();
  expect(screen.queryByLabelText("Unit cost")).toBeNull();
});

it("retries an uncertain create with the same immutable request intent", async () => {
  await localization.changeLanguage("en");
  Object.defineProperty(document, "cookie", {
    configurable: true,
    value: "__Host-dental-admin-csrf=csrf-fixture",
  });
  const keys: string[] = [];
  let attempts = 0;
  server.use(
    http.post("*/api/v1/admin/distributors", async ({ request }) => {
      keys.push(request.headers.get("Idempotency-Key") ?? "");
      attempts += 1;
      if (attempts === 1) {
        return HttpResponse.json(
          {
            status: false,
            message: "Unavailable",
            code: "SERVICE_UNAVAILABLE",
            data: null,
          },
          { status: 503 },
        );
      }
      return HttpResponse.json(
        {
          status: true,
          message: "",
          data: {
            id: "2",
            legal_name: "Retry supplier",
            contact_details: null,
            terms_document_id: null,
            status: "pending",
            version: 1,
          },
        },
        { status: 201 },
      );
    }),
  );
  render(
    <DistributorPanel
      access={{ read_operations: [], write_operations: ["F07-API-003"] }}
      scope="staff:session-a"
    />,
  );
  fireEvent.change(screen.getByLabelText("Legal name"), {
    target: { value: "Retry supplier" },
  });
  fireEvent.click(
    screen.getByRole("button", { name: "Create pending record" }),
  );
  const retry = await screen.findByRole("button", {
    name: "Retry original request",
  });
  fireEvent.click(retry);
  await screen.findByText("Distributor record created.");
  expect(keys[0]).toBeTruthy();
  expect(keys[1]).toBe(keys[0]);
});
