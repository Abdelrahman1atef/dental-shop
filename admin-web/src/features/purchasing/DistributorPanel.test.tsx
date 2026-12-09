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

const emptyPage = (page = 1, total = 0) => ({
  status: true,
  message: "",
  data: [],
  pagination: {
    current_page: page,
    per_page: 20,
    last_page: Math.max(1, Math.ceil(total / 20)),
    total,
    has_more: page < Math.max(1, Math.ceil(total / 20)),
  },
});

const record = (
  id: string,
  legal_name: string,
  contact_details: string | null = null,
) => ({
  id,
  legal_name,
  contact_details,
  terms_document_id: null,
  status: "pending",
  version: 1,
});

async function english() {
  await localization.changeLanguage("en");
}

it("hides unavailable purchasing journeys and does not infer permission from a role", async () => {
  await english();
  const view = render(
    <DistributorPanel
      access={{ read_operations: [], write_operations: [] }}
      scope="staff:session-a"
    />,
  );
  expect(
    screen.queryByRole("heading", { name: "Distributor records" }),
  ).toBeNull();
  view.rerender(
    <DistributorPanel
      access={{ read_operations: [], write_operations: ["F07-API-004"] }}
      scope="staff:session-a"
    />,
  );
  expect(
    screen.queryByRole("heading", { name: "Distributor records" }),
  ).toBeNull();
  view.rerender(
    <DistributorPanel
      access={{ read_operations: ["F07-API-002"], write_operations: [] }}
      scope="staff:session-a"
    />,
  );
  expect(
    screen.queryByRole("heading", { name: "Distributor records" }),
  ).toBeNull();
});

it("clears private list data when the authenticated principal or session scope changes", async () => {
  await english();
  let calls = 0;
  server.use(
    http.get("*/api/v1/admin/distributors", () => {
      calls += 1;
      return HttpResponse.json(
        calls === 1
          ? { ...emptyPage(), data: [record("1", "Private synthetic record")] }
          : emptyPage(),
      );
    }),
  );
  const access = { read_operations: ["F07-API-001"], write_operations: [] };
  const view = render(
    <DistributorPanel access={access} scope="staff-a:session-a" />,
  );
  await screen.findByText("Private synthetic record — Pending");
  view.rerender(<DistributorPanel access={access} scope="staff-b:session-b" />);
  await screen.findByText("No distributor records match.");
  expect(screen.queryByText("Private synthetic record — Pending")).toBeNull();
});

it("list-only users see rows but cannot issue unauthorized detail calls", async () => {
  await english();
  const detail = vi.fn(() =>
    HttpResponse.json(
      { status: true, message: "", data: record("1", "Hidden detail") },
      { headers: { ETag: '"distributor-1-v1"' } },
    ),
  );
  server.use(
    http.get("*/api/v1/admin/distributors", () =>
      HttpResponse.json({ ...emptyPage(), data: [record("1", "List row")] }),
    ),
    http.get("*/api/v1/admin/distributors/1", detail),
  );
  render(
    <DistributorPanel
      access={{ read_operations: ["F07-API-001"], write_operations: [] }}
      scope="staff:session"
    />,
  );
  await screen.findByText("List row — Pending");
  expect(screen.queryByRole("button", { name: "View details" })).toBeNull();
  expect(detail).not.toHaveBeenCalled();
});

it("shows an independent read-only detail journey only with its exact grant", async () => {
  await english();
  server.use(
    http.get("*/api/v1/admin/distributors", () =>
      HttpResponse.json({
        ...emptyPage(),
        data: [record("1", "Read only supplier", "fixture contact")],
      }),
    ),
    http.get("*/api/v1/admin/distributors/1", () =>
      HttpResponse.json(
        {
          status: true,
          message: "",
          data: record("1", "Read only supplier", "fixture contact"),
        },
        { headers: { ETag: '"distributor-1-v1"' } },
      ),
    ),
  );
  render(
    <DistributorPanel
      access={{
        read_operations: ["F07-API-001", "F07-API-002"],
        write_operations: [],
      }}
      scope="staff:session"
    />,
  );
  fireEvent.click(await screen.findByRole("button", { name: "View details" }));
  expect(await screen.findByText("fixture contact")).toBeTruthy();
  expect(screen.getByText("No attached evidence")).toBeTruthy();
  expect(screen.queryByRole("button", { name: "Edit facts" })).toBeNull();
  expect(screen.queryByLabelText("Legal name")).toBeNull();
  expect(
    screen.queryByRole("button", { name: "Download terms document" }),
  ).toBeNull();
});

it("gives create-only users an explicit form without list or detail requests", async () => {
  await english();
  Object.defineProperty(document, "cookie", {
    configurable: true,
    value: "__Host-dental-admin-csrf=csrf-fixture",
  });
  const list = vi.fn(() => HttpResponse.json(emptyPage()));
  const create = vi.fn(async ({ request }: { request: Request }) => {
    const body = (await request.json()) as { legal_name: string };
    return HttpResponse.json(
      { status: true, message: "", data: record("3", body.legal_name) },
      {
        status: 201,
        headers: {
          ETag: '"distributor-3-v1"',
          Location: "/api/v1/admin/distributors/3",
        },
      },
    );
  });
  server.use(
    http.get("*/api/v1/admin/distributors", list),
    http.post("*/api/v1/admin/distributors", create),
  );
  render(
    <DistributorPanel
      access={{ read_operations: [], write_operations: ["F07-API-003"] }}
      scope="staff:session"
    />,
  );
  fireEvent.click(screen.getByRole("button", { name: "New distributor" }));
  fireEvent.change(screen.getByLabelText("Legal name"), {
    target: { value: "Synthetic supplier" },
  });
  fireEvent.click(
    screen.getByRole("button", { name: "Create pending record" }),
  );
  await screen.findByText("Distributor record created.");
  expect(create).toHaveBeenCalledTimes(1);
  expect(screen.queryByLabelText("Terms document (optional)")).toBeNull();
  expect(list).not.toHaveBeenCalled();
  expect(screen.queryByLabelText("Unit cost")).toBeNull();
});

it("creates a distributor with optional terms using only its exact create and upload grants", async () => {
  await english();
  Object.defineProperty(document, "cookie", {
    configurable: true,
    value: "__Host-dental-admin-csrf=csrf-fixture",
  });
  const uploads: Array<{ key: string | null; contentType: string | null }> = [];
  let createBody: Record<string, unknown> | undefined;
  server.use(
    http.post("*/api/v1/admin/procurement-evidence/staging", ({ request }) => {
      uploads.push({
        key: request.headers.get("Idempotency-Key"),
        contentType: request.headers.get("Content-Type"),
      });
      return HttpResponse.json(
        {
          status: true,
          message: "",
          data: {
            id: "41",
            staging_handle: "A".repeat(43),
            document_type: "distributor_terms",
            mime_type: "application/pdf",
            byte_size: "16",
            sha256: "a".repeat(64),
            original_name: "terms.pdf",
            expires_at: "2026-12-09T12:00:00.000000Z",
          },
        },
        { status: 201 },
      );
    }),
    http.post("*/api/v1/admin/distributors", async ({ request }) => {
      createBody = (await request.json()) as Record<string, unknown>;
      return HttpResponse.json(
        {
          status: true,
          message: "",
          data: { ...record("12", "Terms supplier"), terms_document_id: "41" },
        },
        { status: 201, headers: { ETag: '"distributor-12-v1"' } },
      );
    }),
  );
  render(
    <DistributorPanel
      access={{
        read_operations: [],
        write_operations: ["F07-API-003", "F14-API-034"],
      }}
      scope="staff:terms-create"
    />,
  );
  fireEvent.click(screen.getByRole("button", { name: "New distributor" }));
  fireEvent.change(screen.getByLabelText("Legal name"), {
    target: { value: "Terms supplier" },
  });
  const fileInput = screen.getByLabelText(
    "Terms document (optional)",
  ) as HTMLInputElement;
  const file = new File(["synthetic terms"], "terms.pdf", {
    type: "application/pdf",
  });
  fireEvent.change(fileInput, { target: { files: [file] } });
  expect(
    screen
      .getByRole("button", { name: "Create pending record" })
      .hasAttribute("disabled"),
  ).toBe(true);
  fireEvent.click(
    screen.getByRole("button", { name: "Upload terms document" }),
  );
  await screen.findByText("Terms document ready to attach.");
  fireEvent.click(
    screen.getByRole("button", { name: "Create pending record" }),
  );
  await screen.findByText("Distributor record created.");
  expect(uploads).toHaveLength(1);
  expect(uploads[0].contentType).toMatch(/^multipart\/form-data; boundary=/);
  expect(uploads[0].key).toBeTruthy();
  expect(createBody?.terms_document_id).toBe("41");
  expect(fileInput.value).toBe("");
});

it("attaches terms to an existing distributor with its ETag and downloads only with both read grants", async () => {
  await english();
  Object.defineProperty(document, "cookie", {
    configurable: true,
    value: "__Host-dental-admin-csrf=csrf-fixture",
  });
  const patches: Array<{ etag: string | null; body: unknown }> = [];
  let detailVersion = 1;
  let detailReads = 0;
  const urlDescriptor = Object.getOwnPropertyDescriptor(URL, "createObjectURL");
  const createObjectURL = vi.fn(() => "blob:synthetic-evidence");
  Object.defineProperty(URL, "createObjectURL", {
    configurable: true,
    value: createObjectURL,
  });
  const click = vi
    .spyOn(HTMLAnchorElement.prototype, "click")
    .mockImplementation(() => undefined);
  server.use(
    http.get("*/api/v1/admin/distributors", () =>
      HttpResponse.json({
        ...emptyPage(),
        data: [record("13", "Existing supplier")],
      }),
    ),
    http.get("*/api/v1/admin/distributors/13", () => {
      detailReads += 1;
      return HttpResponse.json(
        {
          status: true,
          message: "",
          data: {
            ...record("13", "Existing supplier"),
            version: detailVersion,
            terms_document_id: detailVersion === 1 ? null : "42",
          },
        },
        { headers: { ETag: `"distributor-13-v${detailVersion}"` } },
      );
    }),
    http.post("*/api/v1/admin/procurement-evidence/staging", () =>
      HttpResponse.json(
        {
          status: true,
          message: "",
          data: {
            id: "42",
            staging_handle: "B".repeat(43),
            document_type: "distributor_terms",
            mime_type: "application/pdf",
            byte_size: "16",
            sha256: "b".repeat(64),
            original_name: "terms.pdf",
            expires_at: "2026-12-09T12:00:00.000000Z",
          },
        },
        { status: 201 },
      ),
    ),
    http.patch("*/api/v1/admin/distributors/13", async ({ request }) => {
      patches.push({
        etag: request.headers.get("If-Match"),
        body: await request.json(),
      });
      detailVersion = 2;
      return HttpResponse.json(
        {
          status: true,
          message: "",
          data: {
            ...record("13", "Existing supplier"),
            version: 2,
            terms_document_id: "42",
          },
        },
        { headers: { ETag: '"distributor-13-v2"' } },
      );
    }),
    http.get(
      "*/api/v1/admin/procurement-evidence/42/content",
      () =>
        new HttpResponse(
          new Blob(["private synthetic terms"], { type: "application/pdf" }),
          { headers: { "Content-Type": "application/pdf" } },
        ),
    ),
  );
  try {
    render(
      <DistributorPanel
        access={{
          read_operations: ["F07-API-001", "F07-API-002", "F14-API-036"],
          write_operations: ["F07-API-004", "F14-API-034"],
        }}
        scope="staff:terms-edit"
      />,
    );
    await screen.findByText("Existing supplier — Pending");
    const editButton = await screen.findByRole("button", {
      name: "Edit facts",
    });
    await waitFor(() =>
      expect(editButton.hasAttribute("disabled")).toBe(false),
    );
    fireEvent.click(editButton);
    await waitFor(() => expect(detailReads).toBe(1));
    await screen.findByLabelText("Terms document (optional)");
    const file = new File(["synthetic terms"], "terms.pdf", {
      type: "application/pdf",
    });
    fireEvent.change(screen.getByLabelText("Terms document (optional)"), {
      target: { files: [file] },
    });
    fireEvent.click(
      screen.getByRole("button", { name: "Upload terms document" }),
    );
    await screen.findByText("Terms document ready to attach.");
    fireEvent.click(screen.getByRole("button", { name: "Save facts" }));
    await screen.findByText("42");
    expect(patches).toEqual([
      {
        etag: '"distributor-13-v1"',
        body: {
          legal_name: "Existing supplier",
          contact_details: null,
          terms_document_id: "42",
        },
      },
    ]);
    fireEvent.click(
      screen.getByRole("button", { name: "Download terms document" }),
    );
    await waitFor(() => expect(createObjectURL).toHaveBeenCalledTimes(1));
    expect(click).toHaveBeenCalledTimes(1);
  } finally {
    click.mockRestore();
    if (urlDescriptor)
      Object.defineProperty(URL, "createObjectURL", urlDescriptor);
    else
      delete (URL as unknown as { createObjectURL?: unknown }).createObjectURL;
    vi.restoreAllMocks();
  }
});

it("sends exact S02 filters and traverses bounded pages without assuming page one is complete", async () => {
  await english();
  const seen: URL[] = [];
  server.use(
    http.get("*/api/v1/admin/distributors", ({ request }) => {
      const url = new URL(request.url);
      seen.push(url);
      const page = Number(url.searchParams.get("page") ?? 1);
      return HttpResponse.json({
        status: true,
        message: "",
        data: page === 1 ? [record("9", "Newest")] : [record("8", "Older")],
        pagination: {
          current_page: page,
          per_page: 20,
          last_page: 2,
          total: 21,
          has_more: page < 2,
        },
      });
    }),
  );
  render(
    <DistributorPanel
      access={{ read_operations: ["F07-API-001"], write_operations: [] }}
      scope="staff:session"
    />,
  );
  await screen.findByText("Newest — Pending");
  fireEvent.change(screen.getByLabelText("Search name"), {
    target: { value: "Alpha_%" },
  });
  await screen.findByText("Newest — Pending");
  fireEvent.change(screen.getByLabelText("Status"), {
    target: { value: "pending" },
  });
  fireEvent.change(screen.getByLabelText("Sort by"), {
    target: { value: "legal_name" },
  });
  fireEvent.change(screen.getByLabelText("Sort direction"), {
    target: { value: "asc" },
  });
  await waitFor(() =>
    expect(seen.at(-1)?.searchParams.get("sort_direction")).toBe("asc"),
  );
  expect(seen.at(-1)?.searchParams.get("search")).toBe("Alpha_%");
  expect(seen.at(-1)?.searchParams.get("status")).toBe("pending");
  expect(seen.at(-1)?.searchParams.get("sort_by")).toBe("legal_name");
  expect(seen.at(-1)?.searchParams.get("per_page")).toBe("20");
  fireEvent.click(screen.getByRole("button", { name: "Next" }));
  await screen.findByText("Older — Pending");
  expect(seen.at(-1)?.searchParams.get("page")).toBe("2");
  fireEvent.click(screen.getByRole("button", { name: "Previous" }));
  await screen.findByText("Newest — Pending");
  expect(seen.at(-1)?.searchParams.get("page")).toBe("1");
});

it("retries an uncertain create, including REQUEST_IN_PROGRESS, with its immutable key and body", async () => {
  await english();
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
      if (attempts === 1)
        return HttpResponse.json(
          {
            status: false,
            message: "In progress",
            code: "REQUEST_IN_PROGRESS",
            data: null,
          },
          { status: 409 },
        );
      const body = (await request.json()) as { legal_name: string };
      return HttpResponse.json(
        { status: true, message: "", data: record("2", body.legal_name) },
        { status: 201, headers: { ETag: '"distributor-2-v1"' } },
      );
    }),
  );
  render(
    <DistributorPanel
      access={{ read_operations: [], write_operations: ["F07-API-003"] }}
      scope="staff:session"
    />,
  );
  fireEvent.click(screen.getByRole("button", { name: "New distributor" }));
  fireEvent.change(screen.getByLabelText("Legal name"), {
    target: { value: "Retry supplier" },
  });
  fireEvent.click(
    screen.getByRole("button", { name: "Create pending record" }),
  );
  fireEvent.click(
    await screen.findByRole("button", { name: "Retry original request" }),
  );
  await screen.findByText("Distributor record created.");
  expect(keys[0]).toBeTruthy();
  expect(keys[1]).toBe(keys[0]);
});

it("does not apply a revoked write grant or old mutation response to a new session", async () => {
  await english();
  Object.defineProperty(document, "cookie", {
    configurable: true,
    value: "__Host-dental-admin-csrf=csrf-fixture",
  });
  let finish!: () => void;
  const pending = new Promise<void>((resolve) => {
    finish = resolve;
  });
  server.use(
    http.post("*/api/v1/admin/distributors", async ({ request }) => {
      await pending;
      const body = (await request.json()) as { legal_name: string };
      return HttpResponse.json(
        { status: true, message: "", data: record("4", body.legal_name) },
        { status: 201, headers: { ETag: '"distributor-4-v1"' } },
      );
    }),
  );
  const view = render(
    <DistributorPanel
      access={{ read_operations: [], write_operations: ["F07-API-003"] }}
      scope="staff-a:session-a"
    />,
  );
  fireEvent.click(screen.getByRole("button", { name: "New distributor" }));
  fireEvent.change(screen.getByLabelText("Legal name"), {
    target: { value: "Sensitive old draft" },
  });
  fireEvent.click(
    screen.getByRole("button", { name: "Create pending record" }),
  );
  await waitFor(() =>
    expect(
      screen
        .getByRole("button", { name: "Create pending record" })
        .hasAttribute("disabled"),
    ).toBe(true),
  );
  view.rerender(
    <DistributorPanel
      access={{ read_operations: [], write_operations: [] }}
      scope="staff-b:session-b"
    />,
  );
  finish();
  await waitFor(() =>
    expect(screen.queryByText("Sensitive old draft")).toBeNull(),
  );
  expect(
    screen.queryByRole("heading", { name: "Distributor records" }),
  ).toBeNull();
});

it("supports the authorized detail and edit journey using the source ETag", async () => {
  await english();
  const validators: string[] = [];
  server.use(
    http.get("*/api/v1/admin/distributors", () =>
      HttpResponse.json({ ...emptyPage(), data: [record("6", "Before edit")] }),
    ),
    http.get("*/api/v1/admin/distributors/6", () =>
      HttpResponse.json(
        { status: true, message: "", data: record("6", "Before edit") },
        { headers: { ETag: '"distributor-6-v1"' } },
      ),
    ),
    http.patch("*/api/v1/admin/distributors/6", async ({ request }) => {
      validators.push(request.headers.get("If-Match") ?? "");
      const body = (await request.json()) as { legal_name: string };
      return HttpResponse.json(
        { status: true, message: "", data: record("6", body.legal_name) },
        { headers: { ETag: '"distributor-6-v2"' } },
      );
    }),
  );
  render(
    <DistributorPanel
      access={{
        read_operations: ["F07-API-001", "F07-API-002"],
        write_operations: ["F07-API-004"],
      }}
      scope="staff:session"
    />,
  );
  fireEvent.click(await screen.findByRole("button", { name: "Edit facts" }));
  fireEvent.change(await screen.findByLabelText("Legal name"), {
    target: { value: "After edit" },
  });
  fireEvent.click(screen.getByRole("button", { name: "Save facts" }));
  await screen.findByText("After edit");
  expect(validators).toEqual(['"distributor-6-v1"']);
});

it("preserves the original create key after timeout even when the server accepted it", async () => {
  await english();
  Object.defineProperty(document, "cookie", {
    configurable: true,
    value: "__Host-dental-admin-csrf=csrf-fixture",
  });
  let acceptedBody = "";
  let effects = 0;
  let details = 0;
  const keys: string[] = [];
  server.use(
    http.post("*/api/v1/admin/distributors", async ({ request }) => {
      keys.push(request.headers.get("Idempotency-Key") ?? "");
      const body = (await request.json()) as { legal_name: string };
      if (effects === 0) {
        effects += 1;
        acceptedBody = body.legal_name;
        return HttpResponse.error();
      }
      expect(body.legal_name).toBe(acceptedBody);
      return HttpResponse.json(
        { status: true, message: "", data: record("7", "[redacted]") },
        { status: 201, headers: { ETag: '"distributor-7-v1-receipt"' } },
      );
    }),
    http.get("*/api/v1/admin/distributors/7", () => {
      details += 1;
      return HttpResponse.json(
        { status: true, message: "", data: record("7", "Actual vendor") },
        { headers: { ETag: '"distributor-7-v1"' } },
      );
    }),
  );
  render(
    <DistributorPanel
      access={{ read_operations: [], write_operations: ["F07-API-003"] }}
      scope="staff:session"
    />,
  );
  fireEvent.click(screen.getByRole("button", { name: "New distributor" }));
  fireEvent.change(screen.getByLabelText("Legal name"), {
    target: { value: "Accepted before timeout" },
  });
  fireEvent.click(
    screen.getByRole("button", { name: "Create pending record" }),
  );
  fireEvent.click(
    await screen.findByRole("button", { name: "Retry original request" }),
  );
  await screen.findByText("Creation was acknowledged. Record reference: 7");
  expect(screen.queryByText("[redacted]")).toBeNull();
  expect(screen.queryByText("Accepted before timeout")).toBeNull();
  expect(details).toBe(0);
  fireEvent.click(screen.getByRole("button", { name: "New distributor" }));
  expect((screen.getByLabelText("Legal name") as HTMLInputElement).value).toBe(
    "",
  );
  expect(effects).toBe(1);
  expect(keys[0]).toBeTruthy();
  expect(keys[1]).toBe(keys[0]);
});

it("opens current details after a receipt only with the exact detail grant", async () => {
  await english();
  Object.defineProperty(document, "cookie", {
    configurable: true,
    value: "__Host-dental-admin-csrf=csrf-fixture",
  });
  const keys: string[] = [];
  const validators: string[] = [];
  let detailReads = 0;
  let createAttempts = 0;
  server.use(
    http.get("*/api/v1/admin/distributors", () =>
      HttpResponse.json(emptyPage()),
    ),
    http.post("*/api/v1/admin/distributors", async ({ request }) => {
      keys.push(request.headers.get("Idempotency-Key") ?? "");
      createAttempts += 1;
      if (createAttempts === 1) return HttpResponse.error();
      return HttpResponse.json(
        { status: true, message: "", data: record("12", "[redacted]") },
        { status: 201, headers: { ETag: '"distributor-12-v1-receipt"' } },
      );
    }),
    http.get("*/api/v1/admin/distributors/12", () => {
      detailReads += 1;
      return HttpResponse.json(
        {
          status: true,
          message: "",
          data: record("12", "Current canonical vendor", "Current contact"),
        },
        { headers: { ETag: '"distributor-12-v2"' } },
      );
    }),
    http.patch("*/api/v1/admin/distributors/12", async ({ request }) => {
      validators.push(request.headers.get("If-Match") ?? "");
      const body = (await request.json()) as { legal_name: string };
      return HttpResponse.json(
        { status: true, message: "", data: record("12", body.legal_name) },
        { headers: { ETag: '"distributor-12-v3"' } },
      );
    }),
  );
  render(
    <DistributorPanel
      access={{
        read_operations: ["F07-API-001", "F07-API-002"],
        write_operations: ["F07-API-003", "F07-API-004"],
      }}
      scope="staff:session"
    />,
  );
  fireEvent.click(
    await screen.findByRole("button", { name: "New distributor" }),
  );
  fireEvent.change(screen.getByLabelText("Legal name"), {
    target: { value: "Vendor before timeout" },
  });
  fireEvent.click(
    screen.getByRole("button", { name: "Create pending record" }),
  );
  fireEvent.click(
    await screen.findByRole("button", { name: "Retry original request" }),
  );
  await screen.findByText("Current canonical vendor");
  expect(screen.queryByText("[redacted]")).toBeNull();
  expect(detailReads).toBe(1);
  fireEvent.click(screen.getByRole("button", { name: "Edit facts" }));
  fireEvent.change(screen.getByLabelText("Legal name"), {
    target: { value: "Edited from current details" },
  });
  fireEvent.click(screen.getByRole("button", { name: "Save facts" }));
  await screen.findByText("Edited from current details");
  expect(validators).toEqual(['"distributor-12-v2"']);
  expect(keys[0]).toBe(keys[1]);
});

it("preserves an uncertain create key across same-session unrelated grant changes", async () => {
  await english();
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
      if (attempts === 1) return HttpResponse.error();
      return HttpResponse.json(
        { status: true, message: "", data: record("13", "[redacted]") },
        { status: 201, headers: { ETag: '"distributor-13-v1-receipt"' } },
      );
    }),
  );
  const view = render(
    <DistributorPanel
      access={{ read_operations: [], write_operations: ["F07-API-003"] }}
      scope="staff:session"
    />,
  );
  fireEvent.click(screen.getByRole("button", { name: "New distributor" }));
  fireEvent.change(screen.getByLabelText("Legal name"), {
    target: { value: "Same session intent" },
  });
  fireEvent.click(
    screen.getByRole("button", { name: "Create pending record" }),
  );
  await screen.findByRole("button", { name: "Retry original request" });
  view.rerender(
    <DistributorPanel
      access={{
        read_operations: [],
        write_operations: ["F07-API-003", "F02-API-020"],
      }}
      scope="staff:session"
    />,
  );
  fireEvent.click(
    await screen.findByRole("button", { name: "Retry original request" }),
  );
  await screen.findByText("Creation was acknowledged. Record reference: 13");
  expect(keys).toHaveLength(2);
  expect(keys[0]).toBe(keys[1]);
});

it("discards a delayed detail response after its read grant is removed", async () => {
  await english();
  let finish!: () => void;
  const pending = new Promise<void>((resolve) => {
    finish = resolve;
  });
  server.use(
    http.get("*/api/v1/admin/distributors", () =>
      HttpResponse.json({ ...emptyPage(), data: [record("8", "Visible row")] }),
    ),
    http.get("*/api/v1/admin/distributors/8", async () => {
      await pending;
      return HttpResponse.json(
        {
          status: true,
          message: "",
          data: record("8", "Visible row", "Private delayed contact"),
        },
        { headers: { ETag: '"distributor-8-v1"' } },
      );
    }),
  );
  const view = render(
    <DistributorPanel
      access={{
        read_operations: ["F07-API-001", "F07-API-002"],
        write_operations: [],
      }}
      scope="staff:session-a"
    />,
  );
  fireEvent.click(await screen.findByRole("button", { name: "View details" }));
  view.rerender(
    <DistributorPanel
      access={{ read_operations: ["F07-API-001"], write_operations: [] }}
      scope="staff:session-a"
    />,
  );
  finish();
  await screen.findByText("Visible row — Pending");
  expect(screen.queryByText("Private delayed contact")).toBeNull();
  expect(
    screen.queryByRole("region", { name: "Distributor details" }),
  ).toBeNull();
});

it("reconciles a stale ETag with a fresh detail read and keeps the user's draft", async () => {
  await english();
  Object.defineProperty(document, "cookie", {
    configurable: true,
    value: "__Host-dental-admin-csrf=csrf-fixture",
  });
  const detailEtags = ['"distributor-9-v1"', '"distributor-9-v2"'];
  let detailReads = 0;
  let patchValidator = "";
  server.use(
    http.get("*/api/v1/admin/distributors", () =>
      HttpResponse.json({
        ...emptyPage(),
        data: [record("9", "Original name")],
      }),
    ),
    http.get("*/api/v1/admin/distributors/9", () => {
      const current = detailReads++ === 0 ? "Original name" : "Concurrent name";
      return HttpResponse.json(
        { status: true, message: "", data: record("9", current) },
        { headers: { ETag: detailEtags[Math.min(detailReads - 1, 1)] } },
      );
    }),
    http.patch("*/api/v1/admin/distributors/9", ({ request }) => {
      patchValidator = request.headers.get("If-Match") ?? "";
      return HttpResponse.json(
        {
          status: false,
          message: "Changed",
          code: "VERSION_CONFLICT",
          data: null,
        },
        { status: 412 },
      );
    }),
  );
  render(
    <DistributorPanel
      access={{
        read_operations: ["F07-API-001", "F07-API-002"],
        write_operations: ["F07-API-004"],
      }}
      scope="staff:session"
    />,
  );
  fireEvent.click(await screen.findByRole("button", { name: "Edit facts" }));
  const input = await screen.findByLabelText("Legal name");
  fireEvent.change(input, { target: { value: "My retained draft" } });
  fireEvent.click(screen.getByRole("button", { name: "Save facts" }));
  await screen.findByText("Concurrent name");
  expect(patchValidator).toBe('"distributor-9-v1"');
  expect(detailReads).toBe(2);
  expect((screen.getByLabelText("Legal name") as HTMLInputElement).value).toBe(
    "My retained draft",
  );
  expect(
    screen.getByRole("button", { name: "Save facts" }).hasAttribute("disabled"),
  ).toBe(true);
  fireEvent.click(
    screen.getByRole("button", {
      name: "I reviewed the current record and draft",
    }),
  );
  expect(
    screen.getByRole("button", { name: "Save facts" }).hasAttribute("disabled"),
  ).toBe(false);
});

it("locks PATCH retry after a 5xx until current state is fetched and reviewed", async () => {
  await english();
  Object.defineProperty(document, "cookie", {
    configurable: true,
    value: "__Host-dental-admin-csrf=csrf-fixture",
  });
  let detailReads = 0;
  let patches = 0;
  const validators: string[] = [];
  server.use(
    http.get("*/api/v1/admin/distributors", () =>
      HttpResponse.json({ ...emptyPage(), data: [record("19", "Before")] }),
    ),
    http.get("*/api/v1/admin/distributors/19", () => {
      detailReads += 1;
      const current = detailReads === 1 ? "Before" : "Committed despite 5xx";
      const version = detailReads === 1 ? 1 : 2;
      return HttpResponse.json(
        {
          status: true,
          message: "",
          data: { ...record("19", current), version },
        },
        { headers: { ETag: `"distributor-19-v${version}"` } },
      );
    }),
    http.patch("*/api/v1/admin/distributors/19", async ({ request }) => {
      validators.push(request.headers.get("If-Match") ?? "");
      patches += 1;
      if (patches === 1)
        return HttpResponse.json(
          {
            status: false,
            message: "Unknown result",
            code: "INTERNAL_ERROR",
            data: null,
          },
          { status: 500 },
        );
      const body = (await request.json()) as { legal_name: string };
      return HttpResponse.json(
        {
          status: true,
          message: "",
          data: { ...record("19", body.legal_name), version: 3 },
        },
        { headers: { ETag: '"distributor-19-v3"' } },
      );
    }),
  );
  render(
    <DistributorPanel
      access={{
        read_operations: ["F07-API-001", "F07-API-002"],
        write_operations: ["F07-API-004"],
      }}
      scope="staff:session"
    />,
  );
  fireEvent.click(await screen.findByRole("button", { name: "Edit facts" }));
  fireEvent.change(await screen.findByLabelText("Legal name"), {
    target: { value: "Retained user draft" },
  });
  fireEvent.click(screen.getByRole("button", { name: "Save facts" }));
  await screen.findByText("Committed despite 5xx");
  expect(detailReads).toBe(2);
  expect((screen.getByLabelText("Legal name") as HTMLInputElement).value).toBe(
    "Retained user draft",
  );
  expect(
    screen.getByRole("button", { name: "Save facts" }).hasAttribute("disabled"),
  ).toBe(true);
  fireEvent.click(
    screen.getByRole("button", {
      name: "I reviewed the current record and draft",
    }),
  );
  fireEvent.click(screen.getByRole("button", { name: "Save facts" }));
  await screen.findByText("Retained user draft");
  expect(validators).toEqual(['"distributor-19-v1"', '"distributor-19-v2"']);
});

it("keeps PATCH blocked when reconciliation GET fails, then requires explicit review", async () => {
  await english();
  Object.defineProperty(document, "cookie", {
    configurable: true,
    value: "__Host-dental-admin-csrf=csrf-fixture",
  });
  let detailReads = 0;
  let patchReads = 0;
  server.use(
    http.get("*/api/v1/admin/distributors", () =>
      HttpResponse.json({ ...emptyPage(), data: [record("20", "Initial")] }),
    ),
    http.get("*/api/v1/admin/distributors/20", () => {
      detailReads += 1;
      if (detailReads === 2)
        return HttpResponse.json(
          {
            status: false,
            message: "Unavailable",
            code: "SERVICE_UNAVAILABLE",
            data: null,
          },
          { status: 503 },
        );
      const version = detailReads === 1 ? 1 : 2;
      return HttpResponse.json(
        {
          status: true,
          message: "",
          data: { ...record("20", "Current after retry"), version },
        },
        { headers: { ETag: `"distributor-20-v${version}"` } },
      );
    }),
    http.patch("*/api/v1/admin/distributors/20", () => {
      patchReads += 1;
      return HttpResponse.json(
        {
          status: false,
          message: "Unknown result",
          code: "INTERNAL_ERROR",
          data: null,
        },
        { status: 503 },
      );
    }),
  );
  render(
    <DistributorPanel
      access={{
        read_operations: ["F07-API-001", "F07-API-002"],
        write_operations: ["F07-API-004"],
      }}
      scope="staff:session"
    />,
  );
  fireEvent.click(await screen.findByRole("button", { name: "Edit facts" }));
  fireEvent.change(await screen.findByLabelText("Legal name"), {
    target: { value: "Draft stays" },
  });
  fireEvent.click(screen.getByRole("button", { name: "Save facts" }));
  expect(
    await screen.findByText(
      "The current record could not be verified. Saving is disabled.",
    ),
  ).toBeTruthy();
  expect((screen.getByLabelText("Legal name") as HTMLInputElement).value).toBe(
    "Draft stays",
  );
  expect(
    screen.getByRole("button", { name: "Save facts" }).hasAttribute("disabled"),
  ).toBe(true);
  fireEvent.click(screen.getByRole("button", { name: "Retry status check" }));
  await screen.findByText("Current after retry");
  expect(detailReads).toBe(3);
  expect(
    screen.getByRole("button", { name: "Save facts" }).hasAttribute("disabled"),
  ).toBe(true);
  fireEvent.click(
    screen.getByRole("button", {
      name: "I reviewed the current record and draft",
    }),
  );
  expect(
    screen.getByRole("button", { name: "Save facts" }).hasAttribute("disabled"),
  ).toBe(false);
  expect(patchReads).toBe(1);
});

it("refreshes identity and clears the draft when detail grant is revoked during reconciliation", async () => {
  await english();
  Object.defineProperty(document, "cookie", {
    configurable: true,
    value: "__Host-dental-admin-csrf=csrf-fixture",
  });
  let detailReads = 0;
  const viewRef: { current?: ReturnType<typeof render> } = {};
  const accessWithDetail = {
    read_operations: ["F07-API-001", "F07-API-002"],
    write_operations: ["F07-API-004"],
  };
  const accessWithoutDetail = {
    read_operations: ["F07-API-001"],
    write_operations: ["F07-API-004"],
  };
  const refreshIdentity = vi.fn(async () => {
    viewRef.current?.rerender(
      <DistributorPanel
        access={accessWithoutDetail}
        scope="staff:session"
        onAuthorizationFailure={refreshIdentity}
      />,
    );
  });
  server.use(
    http.get("*/api/v1/admin/distributors", () =>
      HttpResponse.json({
        ...emptyPage(),
        data: [record("21", "Private row")],
      }),
    ),
    http.get("*/api/v1/admin/distributors/21", () => {
      detailReads += 1;
      if (detailReads === 1)
        return HttpResponse.json(
          { status: true, message: "", data: record("21", "Private row") },
          { headers: { ETag: '"distributor-21-v1"' } },
        );
      return HttpResponse.json(
        { status: false, message: "Revoked", code: "FORBIDDEN", data: null },
        { status: 403 },
      );
    }),
    http.patch("*/api/v1/admin/distributors/21", () =>
      HttpResponse.json(
        {
          status: false,
          message: "Unknown result",
          code: "INTERNAL_ERROR",
          data: null,
        },
        { status: 500 },
      ),
    ),
  );
  viewRef.current = render(
    <DistributorPanel
      access={accessWithDetail}
      scope="staff:session"
      onAuthorizationFailure={refreshIdentity}
    />,
  );
  fireEvent.click(await screen.findByRole("button", { name: "Edit facts" }));
  fireEvent.change(await screen.findByLabelText("Legal name"), {
    target: { value: "Sensitive preserved draft" },
  });
  fireEvent.click(screen.getByRole("button", { name: "Save facts" }));
  await screen.findByText("Private row — Pending");
  expect(refreshIdentity).toHaveBeenCalledTimes(1);
  expect(screen.queryByLabelText("Legal name")).toBeNull();
  expect(screen.queryByText("Sensitive preserved draft")).toBeNull();
  expect(screen.queryByRole("button", { name: "Save facts" })).toBeNull();
});

it("shows a recoverable list error and retries the same bounded page", async () => {
  await english();
  let attempts = 0;
  server.use(
    http.get("*/api/v1/admin/distributors", () => {
      attempts += 1;
      return attempts === 1
        ? HttpResponse.json(
            {
              status: false,
              message: "Unavailable",
              code: "SERVICE_UNAVAILABLE",
              data: null,
            },
            { status: 503 },
          )
        : HttpResponse.json({
            ...emptyPage(),
            data: [record("10", "Recovered")],
          });
    }),
  );
  render(
    <DistributorPanel
      access={{ read_operations: ["F07-API-001"], write_operations: [] }}
      scope="staff:session"
    />,
  );
  expect(
    await screen.findByText("Could not load distributor records."),
  ).toBeTruthy();
  fireEvent.click(screen.getByRole("button", { name: "Retry list" }));
  expect(await screen.findByText("Recovered — Pending")).toBeTruthy();
  expect(attempts).toBe(2);
});

it("ignores an authorization failure returned after the panel unmounts", async () => {
  await english();
  Object.defineProperty(document, "cookie", {
    configurable: true,
    value: "__Host-dental-admin-csrf=csrf-fixture",
  });
  let finish!: () => void;
  const pending = new Promise<void>((resolve) => {
    finish = resolve;
  });
  const revalidate = vi.fn(async () => undefined);
  server.use(
    http.post("*/api/v1/admin/distributors", async () => {
      await pending;
      return HttpResponse.json(
        { status: false, message: "Denied", code: "FORBIDDEN", data: null },
        { status: 403 },
      );
    }),
  );
  const view = render(
    <DistributorPanel
      access={{ read_operations: [], write_operations: ["F07-API-003"] }}
      scope="staff:session"
      onAuthorizationFailure={revalidate}
    />,
  );
  fireEvent.click(screen.getByRole("button", { name: "New distributor" }));
  fireEvent.change(screen.getByLabelText("Legal name"), {
    target: { value: "Unmount fixture" },
  });
  fireEvent.click(
    screen.getByRole("button", { name: "Create pending record" }),
  );
  view.unmount();
  finish();
  await waitFor(() => expect(revalidate).not.toHaveBeenCalled());
});
