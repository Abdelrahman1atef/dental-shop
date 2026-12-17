import {
  act,
  cleanup,
  fireEvent,
  render,
  screen,
  waitFor,
  within,
} from "@testing-library/react";
import { http, HttpResponse } from "msw";
import { afterEach, expect, it, vi } from "vitest";
import { QueryClient, QueryClientProvider } from "@tanstack/react-query";
import { IdentityPanel } from "@/app/IdentityPanel";
import { localization } from "@/core/localization";
import { server } from "@/test/setup";
import { AdminSessionProvider } from "@/app/providers/AdminSessionProvider";
import { SECTIONS } from "@/app/routes";

const IDENTITY = SECTIONS[0];
const PRODUCTS = SECTIONS.find((section) => section.id === "catalog-drafts")!;

// This file used to clean up at the end of each case, which leaves the tree mounted whenever a case ends early. The
// next case then finds two of everything. Cleanup after every case does not depend on which case ran before it.
afterEach(cleanup);

const catalogSession = (principal = "8801", context = "a") => ({
  stage: "active",
  mfa_required: true,
  mfa_verified: true,
  session_context: context.repeat(64),
  expires_at: "2099-01-01T00:00:00Z",
  mfa_expires_at: "2098-12-31T00:00:00Z",
  fresh_mfa_expires_at: "2098-12-31T00:00:00Z",
  owner_security_access: {
    staff_onboarding: false,
    staff_recovery: false,
    staff_security_management: false,
  },
  catalog_draft_access: {
    read_operations: [
      "F02-API-007",
      "F02-API-011",
      "F02-API-012",
      "F02-API-026",
      "F14-API-023",
    ],
    write_operations: [
      "F02-API-009",
      "F02-API-013",
      "F02-API-014",
      "F02-API-018",
      "F02-API-020",
      "F02-API-021",
      "F14-API-022",
    ],
  },
  purchasing_access: { read_operations: [], write_operations: [] },
  user: {
    id: principal,
    username: `owner-${principal}`,
    display_name: `Owner ${principal}`,
    status: "active",
    version: 1,
    role_codes: ["owner"],
  },
});

const catalogCategory = {
  id: "70",
  parent_id: null,
  name_ar: "فئة",
  name_en: "Category",
  regulatory_class: null,
  active: false,
  version: 1,
};

const catalogSku = {
  id: "01ARZ3NDEKTSV4RRFFQ69G5FAV",
  sku_code: "IDENTITY-STAGE-B",
  category_id: "70",
  product_group_id: null,
  option_values: [],
  name_ar: "صنف",
  name_en: "Stage B SKU",
  description_ar: null,
  description_en: null,
  brand: null,
  shade: null,
  pack_variant: "Single",
  pack_units: 1,
  tracking_mode: "untracked" as const,
  expiry_required: false,
  min_remaining_days: null,
  low_stock_threshold: 0,
  near_expiry_days: null,
  publication_status: "draft" as const,
  current_price: null,
  currency: "EGP" as const,
  version: 1,
  images: [],
  documents: [],
};

const catalogPagination = {
  current_page: 1,
  per_page: 20,
  last_page: 1,
  total: 1,
  has_more: false,
};

const catalogSuccess = <T,>(data: T) =>
  HttpResponse.json({ status: true, message: "", data });

function renderIdentity() {
  const client = new QueryClient({
    defaultOptions: { queries: { retry: false } },
  });
  return render(
    <AdminSessionProvider>
      <QueryClientProvider client={client}>
        <IdentityPanel section={IDENTITY} />
      </QueryClientProvider>
    </AdminSessionProvider>,
  );
}

function renderCatalogIdentity() {
  const client = new QueryClient({
    defaultOptions: { queries: { retry: false } },
  });
  return render(
    <QueryClientProvider client={client}>
      <AdminSessionProvider>
        <IdentityPanel section={PRODUCTS} />
      </AdminSessionProvider>
    </QueryClientProvider>,
  );
}

it("explains the signed-out access check and identity actions", async () => {
  await localization.changeLanguage("en");
  server.use(
    http.get("*/api/v1/admin/me", () =>
      HttpResponse.json(
        { status: false, message: "Unauthenticated", data: null },
        { status: 401 },
      ),
    ),
  );

  renderIdentity();

  expect(
    await screen.findByRole("button", { name: "Check current access" }),
  ).toBeTruthy();
  const action = screen.getByRole("combobox", { name: /action/i });
  expect(action.getAttribute("aria-describedby")).toBe("identity-action-help");
  expect(screen.getByText("Use your existing staff credentials.")).toBeTruthy();

  fireEvent.change(action, { target: { value: "recover" } });
  expect(
    screen.getByText("Use an approved recovery proof to restore access."),
  ).toBeTruthy();
});

function catalogListHandlers(onSkuList: (request: Request) => Response) {
  return [
    http.get("*/api/v1/admin/categories", () =>
      HttpResponse.json({
        status: true,
        message: "",
        data: [catalogCategory],
        pagination: catalogPagination,
      }),
    ),
    http.get("*/api/v1/admin/skus", ({ request }) => onSkuList(request)),
  ];
}

it("limits a recovery session to enrollment", async () => {
  await localization.changeLanguage("en");
  server.use(
    http.get("*/api/v1/admin/me", () =>
      HttpResponse.json({
        status: true,
        message: "",
        data: {
          stage: "recovery_enrollment",
          mfa_required: true,
          mfa_verified: false,
          session_context: "a".repeat(64),
          expires_at: "2099-01-01T00:00:00Z",
          mfa_expires_at: null,
          fresh_mfa_expires_at: null,
          owner_security_access: {
            staff_onboarding: false,
            staff_recovery: false,
            staff_security_management: false,
          },
          catalog_draft_access: { read_operations: [], write_operations: [] },
          purchasing_access: { read_operations: [], write_operations: [] },
          user: {
            id: "1",
            username: "fixture",
            display_name: "Fixture Owner",
            status: "active",
            version: 1,
            role_codes: ["owner"],
          },
        },
      }),
    ),
  );

  render(
    <AdminSessionProvider>
      <IdentityPanel section={PRODUCTS} />
    </AdminSessionProvider>,
  );
  expect(
    await screen.findByRole("button", { name: "Set up authenticator" }),
  ).toBeTruthy();
  expect(
    screen.queryByRole("button", { name: "Create staff account" }),
  ).toBeNull();
  expect(screen.queryByRole("button", { name: "Change password" })).toBeNull();
  expect(
    screen.queryByRole("button", { name: "View identity audit" }),
  ).toBeNull();
});

it("fences a pending Stage B upload when a protected read is denied during unresolved IdentityPanel revalidation", async () => {
  cleanup();
  await localization.changeLanguage("en");
  Object.defineProperty(document, "cookie", {
    configurable: true,
    value: "__Host-dental-admin-csrf=csrf-fixture",
  });
  let meCalls = 0;
  let skuListCalls = 0;
  let detailCalls = 0;
  let uploadCalls = 0;
  let releaseMe!: () => void;
  let releaseUpload!: () => void;
  let revalidationStarted!: () => void;
  let uploadStarted!: () => void;
  const meGate = new Promise<void>((resolve) => (releaseMe = resolve));
  const uploadGate = new Promise<void>((resolve) => (releaseUpload = resolve));
  const revalidating = new Promise<void>(
    (resolve) => (revalidationStarted = resolve),
  );
  const uploading = new Promise<void>((resolve) => (uploadStarted = resolve));
  const uploadKeys: string[] = [];
  server.use(
    http.get("*/api/v1/admin/me", async () => {
      meCalls++;
      if (meCalls === 1)
        return HttpResponse.json({
          status: true,
          message: "",
          data: catalogSession(),
        });
      revalidationStarted();
      await meGate;
      return HttpResponse.json(
        {
          status: false,
          message: "Expired",
          code: "UNAUTHENTICATED",
          data: null,
        },
        { status: 401 },
      );
    }),
    ...catalogListHandlers((request) => {
      const params = new URL(request.url).searchParams;
      // The summary line above the list counts each publication state, and each count is its own read of the
      // same endpoint. This fence counts list reads, so the counts are answered without being counted.
      if (params.get("publication_status"))
        return HttpResponse.json({
          status: true,
          message: "",
          data: [],
          pagination: catalogPagination,
        });
      skuListCalls++;
      if (params.get("search"))
        return HttpResponse.json(
          { status: false, message: "Revoked", code: "FORBIDDEN", data: null },
          { status: 403 },
        );
      return HttpResponse.json({
        status: true,
        message: "",
        data: [catalogSku],
        pagination: catalogPagination,
      });
    }),
    http.get(`*/api/v1/admin/skus/${catalogSku.id}`, () => {
      detailCalls++;
      return HttpResponse.json(
        { status: true, message: "", data: catalogSku },
        { headers: { ETag: `"sku-${catalogSku.id}-v1"` } },
      );
    }),
    http.post(
      `*/api/v1/admin/skus/${catalogSku.id}/media`,
      async ({ request }) => {
        uploadCalls++;
        uploadKeys.push(request.headers.get("Idempotency-Key") ?? "");
        uploadStarted();
        await uploadGate;
        return HttpResponse.json(
          {
            status: true,
            message: "",
            data: {
              id: "91",
              alt_ar: null,
              alt_en: "Image",
              sort_order: 0,
              url: `/api/v1/admin/skus/${catalogSku.id}/media/91/preview`,
            },
          },
          { status: 201, headers: { ETag: `"sku-${catalogSku.id}-v2"` } },
        );
      },
    ),
  );

  renderCatalogIdentity();
  await screen.findByText("Owner 8801");
  await screen.findByText(/IDENTITY-STAGE-B/);
  fireEvent.click(await screen.findByRole("button", { name: "Edit" }));
  const file = new File(["synthetic image bytes"], "stage-b.png", {
    type: "image/png",
  });
  fireEvent.change(await screen.findByLabelText("Image file"), {
    target: { files: [file] },
  });
  fireEvent.change(screen.getByLabelText("English alternative text"), {
    target: { value: "Image" },
  });
  fireEvent.click(screen.getByRole("button", { name: "Upload image" }));
  await uploading;
  fireEvent.change(screen.getByLabelText("Search SKUs"), {
    target: { value: "denied" },
  });
  await revalidating;
  expect(meCalls).toBe(2);
  expect(skuListCalls).toBe(2);
  releaseUpload();
  await waitFor(() => expect(uploadCalls).toBe(1));
  expect(uploadKeys).toHaveLength(1);
  expect(detailCalls).toBe(1);
  expect(screen.queryByText("Saved.")).toBeNull();
  releaseMe();
  expect(await screen.findByLabelText("Username")).toBeTruthy();
  expect(screen.queryByText("Owner 8801")).toBeNull();
  expect(detailCalls).toBe(1);
  expect(uploadCalls).toBe(1);
});

it("fences a pending Stage B upload after IdentityPanel visibility invalidation and does not refresh protected data", async () => {
  cleanup();
  await localization.changeLanguage("en");
  Object.defineProperty(document, "cookie", {
    configurable: true,
    value: "__Host-dental-admin-csrf=csrf-fixture",
  });
  let detailCalls = 0;
  let uploadCalls = 0;
  let releaseUpload!: () => void;
  let uploadStarted!: () => void;
  const uploadGate = new Promise<void>((resolve) => (releaseUpload = resolve));
  const uploading = new Promise<void>((resolve) => (uploadStarted = resolve));
  server.use(
    http.get("*/api/v1/admin/me", () =>
      HttpResponse.json({ status: true, message: "", data: catalogSession() }),
    ),
    ...catalogListHandlers(() =>
      HttpResponse.json({
        status: true,
        message: "",
        data: [catalogSku],
        pagination: catalogPagination,
      }),
    ),
    http.get(`*/api/v1/admin/skus/${catalogSku.id}`, () => {
      detailCalls++;
      return HttpResponse.json(
        { status: true, message: "", data: catalogSku },
        { headers: { ETag: `"sku-${catalogSku.id}-v1"` } },
      );
    }),
    http.post(`*/api/v1/admin/skus/${catalogSku.id}/media`, async () => {
      uploadCalls++;
      uploadStarted();
      await uploadGate;
      return HttpResponse.json(
        {
          status: true,
          message: "",
          data: {
            id: "91",
            alt_ar: null,
            alt_en: "Image",
            sort_order: 0,
            url: `/api/v1/admin/skus/${catalogSku.id}/media/91/preview`,
          },
        },
        { status: 201, headers: { ETag: `"sku-${catalogSku.id}-v2"` } },
      );
    }),
  );
  renderCatalogIdentity();
  await screen.findByText("Owner 8801");
  await screen.findByText(/IDENTITY-STAGE-B/);
  fireEvent.click(await screen.findByRole("button", { name: "Edit" }));
  fireEvent.change(await screen.findByLabelText("Image file"), {
    target: {
      files: [
        new File(["synthetic image bytes"], "stage-b.png", {
          type: "image/png",
        }),
      ],
    },
  });
  fireEvent.change(screen.getByLabelText("English alternative text"), {
    target: { value: "Image" },
  });
  fireEvent.click(screen.getByRole("button", { name: "Upload image" }));
  await uploading;
  const hidden = vi.spyOn(document, "hidden", "get").mockReturnValue(true);
  await act(async () => {
    document.dispatchEvent(new Event("visibilitychange"));
  });
  expect(screen.queryByLabelText("Product evidence and media")).toBeNull();
  releaseUpload();
  await waitFor(() => expect(uploadCalls).toBe(1));
  expect(detailCalls).toBe(1);
  expect(screen.queryByText("Saved.")).toBeNull();
  hidden.mockRestore();
});

it("discards an old Stage B completion on IdentityPanel logout and a different-principal login", async () => {
  cleanup();
  await localization.changeLanguage("en");
  // The Edit lookups below wait rather than read the DOM once. #258 is this test failing on a tree that differs from
  // its base only by comments: the button was not absent and it was not unnamed - an unnamed button fails every run -
  // it had not been rendered yet when a synchronous `getByRole` asked, and a rerun of the same tree passed. `findByRole`
  // removes the race instead of documenting it.
  Object.defineProperty(document, "cookie", {
    configurable: true,
    value: "__Host-dental-admin-csrf=csrf-fixture",
  });
  let detailCalls = 0;
  let uploadCalls = 0;
  let loginCalls = 0;
  let releaseOldUpload!: () => void;
  let releaseNewUpload!: () => void;
  let oldUploadStarted!: () => void;
  let newUploadStarted!: () => void;
  const oldUploadGate = new Promise<void>(
    (resolve) => (releaseOldUpload = resolve),
  );
  const newUploadGate = new Promise<void>(
    (resolve) => (releaseNewUpload = resolve),
  );
  const oldUploading = new Promise<void>(
    (resolve) => (oldUploadStarted = resolve),
  );
  const newUploading = new Promise<void>(
    (resolve) => (newUploadStarted = resolve),
  );
  const uploadKeys: string[] = [];
  server.use(
    http.get(
      "*/sanctum/admin/csrf-cookie",
      () => new HttpResponse(null, { status: 204 }),
    ),
    http.get("*/api/v1/admin/me", () =>
      HttpResponse.json({ status: true, message: "", data: catalogSession() }),
    ),
    ...catalogListHandlers(() =>
      HttpResponse.json({
        status: true,
        message: "",
        data: [catalogSku],
        pagination: catalogPagination,
      }),
    ),
    http.get(`*/api/v1/admin/skus/${catalogSku.id}`, () => {
      detailCalls++;
      return HttpResponse.json(
        { status: true, message: "", data: catalogSku },
        { headers: { ETag: `"sku-${catalogSku.id}-v1"` } },
      );
    }),
    http.post(
      `*/api/v1/admin/skus/${catalogSku.id}/media`,
      async ({ request }) => {
        uploadCalls++;
        uploadKeys.push(request.headers.get("Idempotency-Key") ?? "");
        if (uploadCalls === 1) {
          oldUploadStarted();
          await oldUploadGate;
        } else {
          newUploadStarted();
          await newUploadGate;
        }
        return HttpResponse.json(
          {
            status: true,
            message: "",
            data: {
              id: "91",
              alt_ar: null,
              alt_en: "Image",
              sort_order: 0,
              url: `/api/v1/admin/skus/${catalogSku.id}/media/91/preview`,
            },
          },
          { status: 201, headers: { ETag: `"sku-${catalogSku.id}-v2"` } },
        );
      },
    ),
    http.post("*/api/v1/admin/auth/logout", () =>
      catalogSuccess({ revoked: true }),
    ),
    http.post("*/api/v1/admin/auth/login", () =>
      (() => {
        loginCalls++;
        return HttpResponse.json({
          status: true,
          message: "",
          data: catalogSession("8802", "b"),
        });
      })(),
    ),
  );
  renderCatalogIdentity();
  await screen.findByText("Owner 8801");
  await screen.findByText(/IDENTITY-STAGE-B/);
  fireEvent.click(await screen.findByRole("button", { name: "Edit" }));
  fireEvent.change(await screen.findByLabelText("Image file"), {
    target: {
      files: [
        new File(["synthetic image bytes"], "stage-b.png", {
          type: "image/png",
        }),
      ],
    },
  });
  fireEvent.change(screen.getByLabelText("English alternative text"), {
    target: { value: "Image" },
  });
  fireEvent.click(screen.getByRole("button", { name: "Upload image" }));
  await oldUploading;
  fireEvent.click(screen.getByRole("button", { name: "Sign out" }));
  await screen.findByLabelText("Username");
  fireEvent.change(screen.getByLabelText("Username"), {
    target: { value: "owner-8802" },
  });
  fireEvent.change(screen.getByLabelText("Password"), {
    target: { value: "synthetic-password" },
  });
  fireEvent.click(screen.getByRole("button", { name: "Continue" }));
  await waitFor(() => expect(loginCalls).toBe(1));
  await screen.findByText("Owner 8802");
  fireEvent.click(await screen.findByRole("button", { name: "Edit" }));
  fireEvent.change(await screen.findByLabelText("Image file"), {
    target: {
      files: [
        new File(["new principal image"], "new-principal.png", {
          type: "image/png",
        }),
      ],
    },
  });
  fireEvent.change(screen.getByLabelText("English alternative text"), {
    target: { value: "New principal image" },
  });
  fireEvent.click(screen.getByRole("button", { name: "Upload image" }));
  await newUploading;
  expect(uploadCalls).toBe(2);
  expect(new Set(uploadKeys).size).toBe(2);
  const detailCallsBeforeOldCompletion = detailCalls;
  await act(async () => {
    releaseOldUpload();
    await oldUploading;
    await new Promise((resolve) => setTimeout(resolve, 0));
  });
  expect(detailCalls).toBe(detailCallsBeforeOldCompletion);
  expect(screen.getByRole("button", { name: "Upload image" })).toHaveProperty(
    "disabled",
    true,
  );
  expect(screen.queryByText("Saved.")).toBeNull();
  releaseNewUpload();
  await screen.findByText("Saved.");
  expect(detailCalls).toBe(detailCallsBeforeOldCompletion + 1);
  expect(screen.getByText("Saved.")).toBeTruthy();
  expect(
    screen.queryByRole("button", { name: "Retry exact upload" }),
  ).toBeNull();
}, 15000);

it("fences an old pending catalog create across IdentityPanel logout and different-principal login", async () => {
  cleanup();
  await localization.changeLanguage("en");
  const session = (context: string, principal = "8801") => ({
    stage: "active",
    mfa_required: true,
    mfa_verified: true,
    session_context: context.repeat(64),
    expires_at: "2099-01-01T00:00:00Z",
    mfa_expires_at: "2098-12-31T00:00:00Z",
    fresh_mfa_expires_at: "2098-12-31T00:00:00Z",
    owner_security_access: {
      staff_onboarding: false,
      staff_recovery: false,
      staff_security_management: false,
    },
    catalog_draft_access: {
      read_operations: ["F02-API-007"],
      write_operations: ["F02-API-009"],
    },
    purchasing_access: { read_operations: [], write_operations: [] },
    user: {
      id: principal,
      username: principal === "8801" ? "owner" : "other-owner",
      display_name: "Synthetic owner",
      status: "active",
      version: 1,
      role_codes: ["owner"],
    },
  });
  let meCount = 0;
  let postCount = 0;
  let releaseOld!: () => void;
  let oldStarted!: () => void;
  const oldGate = new Promise<void>((resolve) => (releaseOld = resolve));
  const started = new Promise<void>((resolve) => (oldStarted = resolve));
  const keys: string[] = [];
  const bodies: unknown[] = [];
  server.use(
    http.get("*/api/v1/admin/me", () =>
      HttpResponse.json({
        status: true,
        message: "",
        data: session(meCount++ === 0 ? "a" : "b"),
      }),
    ),
    http.get("*/api/v1/admin/categories", () =>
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
    ),
    http.get(
      "*/sanctum/admin/csrf-cookie",
      () => new HttpResponse(null, { status: 204 }),
    ),
    http.post("*/api/v1/admin/auth/logout", () =>
      HttpResponse.json({ status: true, message: "", data: { revoked: true } }),
    ),
    http.post("*/api/v1/admin/auth/login", () =>
      HttpResponse.json({
        status: true,
        message: "",
        data: session("b", "8802"),
      }),
    ),
    http.post("*/api/v1/admin/categories", async ({ request }) => {
      postCount++;
      keys.push(request.headers.get("Idempotency-Key") ?? "");
      bodies.push(await request.json());
      if (postCount === 1) {
        oldStarted();
        await oldGate;
        return HttpResponse.json(
          {
            status: true,
            message: "",
            data: {
              id: "8801",
              parent_id: null,
              name_ar: "فئة",
              name_en: "Old pending",
              regulatory_class: null,
              active: false,
              version: 1,
            },
          },
          {
            status: 201,
            headers: {
              ETag: '"category-8801-v1"',
              Location: "/api/v1/admin/categories/8801",
            },
          },
        );
      }
      if (postCount === 2) return HttpResponse.error();
      return HttpResponse.json(
        {
          status: true,
          message: "",
          data: {
            id: "8802",
            parent_id: null,
            name_ar: "فئة",
            name_en: "New pending",
            regulatory_class: null,
            active: false,
            version: 1,
          },
        },
        {
          status: 201,
          headers: {
            ETag: '"category-8802-v1"',
            Location: "/api/v1/admin/categories/8802",
          },
        },
      );
    }),
  );
  const client = new QueryClient({
    defaultOptions: { queries: { retry: false } },
  });
  render(
    <QueryClientProvider client={client}>
      <AdminSessionProvider>
        <IdentityPanel section={PRODUCTS} />
      </AdminSessionProvider>
    </QueryClientProvider>,
  );
  fireEvent.click(await screen.findByRole("button", { name: "New category" }));
  fireEvent.change(await screen.findByLabelText("English name"), {
    target: { value: "Old pending" },
  });
  fireEvent.change(screen.getByLabelText("Arabic name"), {
    target: { value: "فئة" },
  });
  fireEvent.click(screen.getByRole("button", { name: "Save category" }));
  await started;
  fireEvent.click(screen.getByRole("button", { name: "Sign out" }));
  await screen.findByLabelText("Username");
  fireEvent.change(screen.getByLabelText("Username"), {
    target: { value: "owner" },
  });
  fireEvent.change(screen.getByLabelText("Password"), {
    target: { value: "synthetic-password" },
  });
  fireEvent.click(screen.getByRole("button", { name: "Continue" }));
  fireEvent.click(await screen.findByRole("button", { name: "New category" }));
  fireEvent.change(await screen.findByLabelText("English name"), {
    target: { value: "New pending" },
  });
  fireEvent.change(screen.getByLabelText("Arabic name"), {
    target: { value: "فئة" },
  });
  fireEvent.click(screen.getByRole("button", { name: "Save category" }));
  expect(
    await screen.findByRole("button", { name: "Retry exact create" }),
  ).toBeTruthy();
  const currentKey = keys[1];
  releaseOld();
  await waitFor(() =>
    expect(
      screen.getByRole("button", { name: "Retry exact create" }),
    ).toBeTruthy(),
  );
  fireEvent.click(screen.getByRole("button", { name: "Retry exact create" }));
  await screen.findByText("Created.");
  expect(postCount).toBe(3);
  expect(keys[2]).toBe(currentKey);
  expect(keys[2]).not.toBe(keys[0]);
  expect(bodies[2]).toEqual(bodies[1]);
});

it("edits a display name and reads roles only with their grants", async () => {
  await localization.changeLanguage("en");
  cleanup();
  const directorySession = (access: {
    staff_name_edit: boolean;
    role_list: boolean;
  }) => ({
    stage: "active",
    mfa_required: true,
    mfa_verified: true,
    session_context: "a".repeat(64),
    expires_at: "2099-01-01T00:00:00Z",
    mfa_expires_at: "2098-12-31T00:00:00Z",
    fresh_mfa_expires_at: "2098-12-31T00:00:00Z",
    owner_security_access: {
      staff_onboarding: true,
      staff_recovery: false,
      staff_security_management: false,
      ...access,
    },
    catalog_draft_access: { read_operations: [], write_operations: [] },
    purchasing_access: { read_operations: [], write_operations: [] },
    user: {
      id: "8801",
      username: "owner",
      display_name: "Synthetic owner",
      status: "active",
      version: 1,
      role_codes: ["owner"],
    },
  });
  const row = {
    id: "9901",
    username: "staff-one",
    display_name: "Old name",
    status: "active",
    version: 1,
    role_codes: [],
    activation_pending: false,
    activation_code_issued: false,
    recovery_authorization_issued: false,
  };
  const pagination = {
    current_page: 1,
    per_page: 20,
    last_page: 1,
    total: 1,
    has_more: false,
  };
  const patches: unknown[] = [];
  let meCount = 0;
  server.use(
    http.get("*/api/v1/admin/me", () =>
      HttpResponse.json({
        status: true,
        message: "",
        data:
          meCount++ === 0
            ? directorySession({ staff_name_edit: true, role_list: true })
            : directorySession({ staff_name_edit: false, role_list: false }),
      }),
    ),
    http.get("*/api/v1/admin/users", () =>
      HttpResponse.json({ status: true, message: "", data: [row], pagination }),
    ),
    http.get("*/api/v1/admin/users/9901", () =>
      HttpResponse.json(
        { status: true, message: "", data: row },
        { headers: { ETag: '"v1-directory"' } },
      ),
    ),
    http.patch("*/api/v1/admin/users/9901", async ({ request }) => {
      patches.push(await request.json());
      return HttpResponse.json(
        {
          status: true,
          message: "",
          data: { ...row, display_name: "New name", version: 2 },
        },
        { headers: { ETag: '"v2-directory"' } },
      );
    }),
    http.get("*/api/v1/admin/roles", () =>
      HttpResponse.json({
        status: true,
        message: "",
        data: [
          {
            id: "1",
            code: "owner",
            name: "Owner",
            permission_codes: ["PERM-21", "F14-API-012"],
            version: 3,
          },
        ],
        pagination,
      }),
    ),
    http.get(
      "*/sanctum/admin/csrf-cookie",
      () => new HttpResponse(null, { status: 204 }),
    ),
  );
  renderIdentity();
  fireEvent.click(await screen.findByRole("button", { name: "List staff" }));
  fireEvent.click(await screen.findByRole("button", { name: "Old name" }));
  const renameForm = (
    await screen.findByRole("button", { name: "Save display name" })
  ).closest("form");
  if (!renameForm) throw new Error("The rename form must render");
  fireEvent.change(within(renameForm).getByLabelText("Display name"), {
    target: { value: "New name" },
  });
  fireEvent.click(
    within(renameForm).getByRole("button", { name: "Save display name" }),
  );
  await screen.findByRole("button", { name: "New name" });
  expect(patches).toEqual([{ display_name: "New name" }]);
  fireEvent.click(screen.getByRole("button", { name: "List roles" }));
  await screen.findByText(/PERM-21, F14-API-012/);
});

it("hides the display-name form and the role list without their grants", async () => {
  await localization.changeLanguage("en");
  cleanup();
  const row = {
    id: "9901",
    username: "staff-one",
    display_name: "Old name",
    status: "active",
    version: 1,
    role_codes: [],
    activation_pending: false,
    activation_code_issued: false,
    recovery_authorization_issued: false,
  };
  server.use(
    http.get("*/api/v1/admin/me", () =>
      HttpResponse.json({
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
            staff_onboarding: true,
            staff_recovery: false,
            staff_security_management: false,
            staff_name_edit: false,
            role_list: false,
          },
          catalog_draft_access: { read_operations: [], write_operations: [] },
          purchasing_access: { read_operations: [], write_operations: [] },
          user: {
            id: "8801",
            username: "owner",
            display_name: "Synthetic owner",
            status: "active",
            version: 1,
            role_codes: ["owner"],
          },
        },
      }),
    ),
    http.get("*/api/v1/admin/users", () =>
      HttpResponse.json({
        status: true,
        message: "",
        data: [row],
        pagination: {
          current_page: 1,
          per_page: 20,
          last_page: 1,
          total: 1,
          has_more: false,
        },
      }),
    ),
    http.get("*/api/v1/admin/users/9901", () =>
      HttpResponse.json(
        { status: true, message: "", data: row },
        { headers: { ETag: '"v1-directory"' } },
      ),
    ),
    http.get(
      "*/sanctum/admin/csrf-cookie",
      () => new HttpResponse(null, { status: 204 }),
    ),
  );
  renderIdentity();
  fireEvent.click(await screen.findByRole("button", { name: "List staff" }));
  fireEvent.click(await screen.findByRole("button", { name: "Old name" }));
  await screen.findByRole("button", { name: "Refresh access" });
  expect(
    screen.queryByRole("button", { name: "Save display name" }),
  ).toBeNull();
  expect(screen.queryByRole("button", { name: "List roles" })).toBeNull();
});
const staleFreshProofSession = () => {
  const base = catalogSession();
  return {
    ...base,
    // The fresh proof is the one that expires on a timer; the MFA itself is still good.
    fresh_mfa_expires_at: "2020-01-01T00:00:00Z",
    catalog_draft_access: {
      ...base.catalog_draft_access,
      // The price form is behind its own grant, so it has to be in the fixture for the disabled state to show.
      write_operations: [
        ...base.catalog_draft_access.write_operations,
        "F02-API-031",
      ],
    },
  };
};

const expiredMfaSession = () => ({
  ...catalogSession(),
  mfa_expires_at: "2020-01-01T00:00:00Z",
  fresh_mfa_expires_at: "2020-01-01T00:00:00Z",
});

function draftHandlers() {
  return [
    ...catalogListHandlers(() =>
      HttpResponse.json({
        status: true,
        message: "",
        data: [catalogSku],
        pagination: catalogPagination,
      }),
    ),
    http.get(`*/api/v1/admin/skus/${catalogSku.id}`, () =>
      HttpResponse.json(
        { status: true, message: "", data: catalogSku },
        { headers: { ETag: `"sku-${catalogSku.id}-v1"` } },
      ),
    ),
  ];
}

it("keeps the draft's write grants and names what waiting costs when only the fresh proof expired", async () => {
  cleanup();
  await localization.changeLanguage("en");
  Object.defineProperty(document, "cookie", {
    configurable: true,
    value: "__Host-dental-admin-csrf=csrf-fixture",
  });
  server.use(
    http.get("*/api/v1/admin/me", () =>
      catalogSuccess(staleFreshProofSession()),
    ),
    ...draftHandlers(),
  );
  renderCatalogIdentity();
  await screen.findByText("Owner 8801");
  await screen.findByText(/IDENTITY-STAGE-B/);
  // The grant is still there, so the row still offers its way in, but it opens a read-only panel and says so.
  expect(screen.getByRole("button", { name: "View" })).toBeTruthy();
  expect(screen.queryByRole("button", { name: "Edit" })).toBeNull();
  const banner = await screen.findByRole("status");
  expect(banner.textContent).toContain("read-only");
  expect(banner.textContent).toContain("wait");
  expect(
    within(banner).getByRole("button", { name: "Verify again" }),
  ).toBeTruthy();
});

it("closes the catalogue to the verification stage when the MFA itself expired", async () => {
  cleanup();
  await localization.changeLanguage("en");
  Object.defineProperty(document, "cookie", {
    configurable: true,
    value: "__Host-dental-admin-csrf=csrf-fixture",
  });
  server.use(
    http.get("*/api/v1/admin/me", () => catalogSuccess(expiredMfaSession())),
    ...draftHandlers(),
  );
  renderCatalogIdentity();
  await screen.findByText("Owner 8801");
  // An expired MFA is not the read-only state: the session drops back to the verification stage, so the
  // catalogue is gone rather than disabled, and the banner has nothing to explain.
  await screen.findByRole("button", { name: /verification/i });
  expect(screen.queryByRole("button", { name: "Edit" })).toBeNull();
  expect(screen.queryByRole("status")).toBeNull();
  expect(screen.queryByText(/IDENTITY-STAGE-B/)).toBeNull();
});

it("disables a write under a stale proof instead of fencing it", async () => {
  cleanup();
  await localization.changeLanguage("en");
  Object.defineProperty(document, "cookie", {
    configurable: true,
    value: "__Host-dental-admin-csrf=csrf-fixture",
  });
  server.use(
    http.get("*/api/v1/admin/me", () =>
      catalogSuccess(staleFreshProofSession()),
    ),
    ...draftHandlers(),
  );
  renderCatalogIdentity();
  await screen.findByText("Owner 8801");
  await screen.findByText(/IDENTITY-STAGE-B/);
  fireEvent.click(screen.getByRole("button", { name: "View" }));
  const upload = await screen.findByRole("button", { name: "Upload image" });
  expect((upload as HTMLButtonElement).disabled).toBe(true);
  // The price form is a write too, and it is the one the reader is most likely to reach for first. A valid
  // price is typed in so the only thing that can still disable the save is the stale proof.
  fireEvent.change(screen.getByLabelText("New price"), {
    target: { value: "100.00" },
  });
  expect(
    (screen.getByRole("button", { name: "Save price" }) as HTMLButtonElement)
      .disabled,
  ).toBe(true);
  // The reason sits next to the controls it disables, not only in the banner a screen away.
  expect(screen.getByText(/Verification expired, so this price/)).toBeTruthy();
  // The axes panel is the third write surface; it gets the same flag and the same guard as the price form.
  fireEvent.click(screen.getByRole("button", { name: "Add an axis" }));
  for (const [label, value] of [
    ["option_code 0", "SHADE"],
    ["option_name_ar 0", "الدرجة"],
    ["option_name_en 0", "Shade"],
    ["value_ar 0", "A2"],
    ["value_en 0", "A2"],
  ] as const) {
    fireEvent.change(screen.getByLabelText(label), { target: { value } });
  }
  expect(
    (screen.getByRole("button", { name: "Save axes" }) as HTMLButtonElement)
      .disabled,
  ).toBe(true);
  expect(screen.getByText(/axes cannot be saved/)).toBeTruthy();
  const saveSku = screen.getAllByRole("button", { name: /^Save SKU/ });
  expect(saveSku.length).toBeGreaterThan(0);
  expect(
    saveSku.every((button) => (button as HTMLButtonElement).disabled),
  ).toBe(true);
  expect(screen.getByText(/this draft cannot be saved/)).toBeTruthy();
  expect(screen.queryByText(/revalidated/i)).toBeNull();
});

it("answers a write the server calls MFA_REQUIRED with a stale-proof message, not a revalidation fence", async () => {
  cleanup();
  await localization.changeLanguage("en");
  Object.defineProperty(document, "cookie", {
    configurable: true,
    value: "__Host-dental-admin-csrf=csrf-fixture",
  });
  let uploadCalls = 0;
  let meCalls = 0;
  server.use(
    // The client's clock still reads the proof as fresh; the server is the one that decides it is not.
    http.get("*/api/v1/admin/me", () => {
      meCalls++;
      return catalogSuccess(catalogSession());
    }),
    ...catalogListHandlers(() =>
      HttpResponse.json({
        status: true,
        message: "",
        data: [catalogSku],
        pagination: catalogPagination,
      }),
    ),
    http.get(`*/api/v1/admin/skus/${catalogSku.id}`, () =>
      HttpResponse.json(
        { status: true, message: "", data: catalogSku },
        { headers: { ETag: `"sku-${catalogSku.id}-v1"` } },
      ),
    ),
    http.post(`*/api/v1/admin/skus/${catalogSku.id}/media`, () => {
      uploadCalls++;
      return HttpResponse.json(
        {
          status: false,
          message: "Verification required",
          code: "MFA_REQUIRED",
          data: null,
        },
        { status: 403 },
      );
    }),
  );
  renderCatalogIdentity();
  await screen.findByText("Owner 8801");
  await screen.findByText(/IDENTITY-STAGE-B/);
  fireEvent.click(await screen.findByRole("button", { name: "Edit" }));
  fireEvent.change(await screen.findByLabelText("Image file"), {
    target: {
      files: [
        new File(["synthetic image bytes"], "stale.png", { type: "image/png" }),
      ],
    },
  });
  fireEvent.change(screen.getByLabelText("English alternative text"), {
    target: { value: "Image" },
  });
  fireEvent.click(screen.getByRole("button", { name: "Upload image" }));
  await waitFor(() => expect(uploadCalls).toBe(1));
  // A fence would tear the catalogue down and revalidate the session; a stale proof keeps the reader here.
  await waitFor(() =>
    expect(screen.queryByText(/Access needs to be revalidated/i)).toBeNull(),
  );
  expect(screen.getByRole("button", { name: "Upload image" })).toBeTruthy();
  // The panel does not reconcile this itself: it asks the shell to re-read the session, which is what turns the
  // flag off and shows the banner. The message says verify again rather than nothing.
  await waitFor(() => expect(meCalls).toBe(2));
  expect(screen.getByText(/Verification expired. Verify again/)).toBeTruthy();
});
