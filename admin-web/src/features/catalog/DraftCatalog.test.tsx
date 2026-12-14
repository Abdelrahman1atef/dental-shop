import {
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
import { localization } from "@/core/localization";
import { server } from "@/test/setup";
import { catalogApi } from "./catalogApi";
import { clearDraftCatalogIntents, DraftCatalog } from "./DraftCatalog";

// jsdom has no layout, so a test says where the inline save pair sits instead of measuring it.
let restoreObserver: (() => void) | undefined;
type PairPlacement = "in-view" | "below" | "above";
function stubInlineSaveAt(placement: PairPlacement) {
  const original = globalThis.IntersectionObserver;
  class Stub {
    root = null;
    rootMargin = "";
    thresholds = [];
    constructor(private readonly callback: IntersectionObserverCallback) {}
    observe(target: Element) {
      const bottom =
        placement === "above" ? -10 : placement === "in-view" ? 400 : 900;
      this.callback(
        [
          {
            isIntersecting: placement === "in-view",
            boundingClientRect: { bottom } as DOMRectReadOnly,
            target,
          } as IntersectionObserverEntry,
        ],
        this as unknown as IntersectionObserver,
      );
    }
    unobserve() {}
    disconnect() {}
    takeRecords() {
      return [];
    }
  }
  globalThis.IntersectionObserver =
    Stub as unknown as typeof IntersectionObserver;
  restoreObserver = () => {
    globalThis.IntersectionObserver = original;
  };
}

// A spy or a stubbed observer left installed by a failing assertion would leak into every later test in this file.
afterEach(() => {
  vi.restoreAllMocks();
  restoreObserver?.();
  restoreObserver = undefined;
});
import {
  CatalogEvidencePanel,
  clearCatalogEvidenceIntents,
} from "./CatalogEvidencePanel";

// The create forms open on request now, so a test that fills one says so first. A test that opened an existing row
// has no create button to press, and this is a no-op there.
async function openCreateForm(name: "New category" | "New draft SKU") {
  const button = screen.queryByRole("button", { name });
  if (button) fireEvent.click(button);
}

const pagination = {
  current_page: 1,
  per_page: 20,
  last_page: 1,
  total: 1,
  has_more: false,
};

it("keeps one exact media intent across grant loss and hides retry until the grant returns", async () => {
  cleanup();
  await localization.changeLanguage("en");
  Object.defineProperty(document, "cookie", {
    configurable: true,
    value: "__Host-dental-admin-csrf=csrf-fixture",
  });
  const id = "01ARZ3NDEKTSV4RRFFQ69G5FAV";
  const scope = `stageb-grant-${crypto.randomUUID()}:session-a`;
  const sku = {
    id,
    sku_code: "MEDIA-GRANT",
    category_id: "1",
    product_group_id: null,
    option_values: [],
    name_ar: "صنف",
    name_en: "SKU",
    description_ar: null,
    description_en: null,
    brand: null,
    shade: null,
    pack_variant: "Single",
    pack_units: null,
    tracking_mode: "batch" as const,
    expiry_required: true,
    min_remaining_days: null,
    low_stock_threshold: null,
    near_expiry_days: null,
    publication_status: "draft" as const,
    current_price: null,
    currency: "EGP" as const,
    version: 1,
    images: [
      {
        id: "92",
        alt_ar: null,
        alt_en: "Existing",
        sort_order: 0,
        url: "private",
      },
    ],
    documents: [],
  };
  const fullAccess = {
    read_operations: ["F02-API-026", "F14-API-023"],
    write_operations: ["F02-API-020", "F02-API-021"],
  };
  const noMediaWrite = {
    read_operations: fullAccess.read_operations,
    write_operations: [],
  };
  const requests: Array<{
    key: string | null;
    etag: string | null;
    body: string;
  }> = [];
  let releaseRefresh!: () => void;
  let refreshStarted!: () => void;
  const refreshGate = new Promise<void>(
    (resolve) => (releaseRefresh = resolve),
  );
  const refreshSignal = new Promise<void>(
    (resolve) => (refreshStarted = resolve),
  );
  let unlinkRequests = 0;
  server.use(
    http.post(`*/api/v1/admin/skus/${id}/media`, ({ request }) => {
      requests.push({
        key: request.headers.get("Idempotency-Key"),
        etag: request.headers.get("If-Match"),
        body: (request.headers.get("Content-Type") ?? "").split(";", 1)[0],
      });
      if (requests.length === 1) return HttpResponse.error();
      return HttpResponse.json(
        {
          status: true,
          message: "",
          data: {
            id: "91",
            alt_ar: "صورة",
            alt_en: "Image",
            sort_order: 0,
            url: `/api/v1/admin/skus/${id}/media/91/preview`,
          },
        },
        { status: 201, headers: { ETag: `"sku-${id}-v2"` } },
      );
    }),
    http.delete(`*/api/v1/admin/skus/${id}/media/92`, () => {
      unlinkRequests++;
      return HttpResponse.json(
        { status: true, message: "", data: null },
        { headers: { ETag: `"sku-${id}-v2"` } },
      );
    }),
  );
  const renderPanel = (access: typeof fullAccess) => (
    <CatalogEvidencePanel
      key={access.write_operations.join(",")}
      sku={sku}
      etag={`"sku-${id}-v1"`}
      access={access}
      scope={scope}
      onUpdated={async () => {
        if (requests.length > 1) {
          refreshStarted();
          await refreshGate;
        }
      }}
    />
  );
  const view = render(renderPanel(fullAccess));
  fireEvent.change(screen.getByLabelText("Image file"), {
    target: {
      files: [new File(["exact-media"], "media.png", { type: "image/png" })],
    },
  });
  fireEvent.change(screen.getByLabelText("English alternative text"), {
    target: { value: "Image" },
  });
  fireEvent.click(screen.getByRole("button", { name: "Upload image" }));
  await waitFor(() =>
    expect(
      (
        screen.getByRole("button", {
          name: "Retry exact upload",
        }) as HTMLButtonElement
      ).disabled,
    ).toBe(false),
  );
  const original = requests[0];
  expect(original.key).toMatch(/^[0-9a-f-]{36}$/i);
  expect(original.etag).toBe(`"sku-${id}-v1"`);

  view.rerender(renderPanel(noMediaWrite));
  expect(
    screen.queryByRole("button", { name: "Retry exact upload" }),
  ).toBeNull();
  expect(screen.queryByRole("button", { name: "Upload image" })).toBeNull();
  expect(requests).toHaveLength(1);

  view.rerender(renderPanel(fullAccess));
  fireEvent.click(screen.getByRole("button", { name: "Retry exact upload" }));
  await refreshSignal;
  expect(
    (screen.getByRole("button", { name: "Remove" }) as HTMLButtonElement)
      .disabled,
  ).toBe(true);
  // Disabled while the upload's outcome is unknown, so the click opens no confirmation and nothing is unlinked.
  fireEvent.click(screen.getByRole("button", { name: "Remove" }));
  expect(screen.queryByRole("button", { name: "Remove it" })).toBeNull();
  expect(unlinkRequests).toBe(0);
  releaseRefresh();
  await screen.findByText("Saved.");
  expect(requests).toHaveLength(2);
  expect(requests[1]).toEqual(original);
  clearCatalogEvidenceIntents(scope.split(":", 1)[0]);
});

it("retries an unknown unlink with its original key and ETag before allowing a new unlink", async () => {
  cleanup();
  await localization.changeLanguage("en");
  Object.defineProperty(document, "cookie", {
    configurable: true,
    value: "__Host-dental-admin-csrf=csrf-fixture",
  });
  const id = "01ARZ3NDEKTSV4RRFFQ69G5FAV";
  const scope = `stageb-unlink-${crypto.randomUUID()}:session-a`;
  const sku = {
    id,
    sku_code: "MEDIA-UNLINK",
    category_id: "1",
    product_group_id: null,
    option_values: [],
    name_ar: "صنف",
    name_en: "SKU",
    description_ar: null,
    description_en: null,
    brand: null,
    shade: null,
    pack_variant: "Single",
    pack_units: null,
    tracking_mode: "batch" as const,
    expiry_required: true,
    min_remaining_days: null,
    low_stock_threshold: null,
    near_expiry_days: null,
    publication_status: "draft" as const,
    current_price: null,
    currency: "EGP" as const,
    version: 1,
    images: [
      {
        id: "92",
        alt_ar: null,
        alt_en: "Existing",
        sort_order: 0,
        url: "private",
      },
    ],
    documents: [],
  };
  const access = {
    read_operations: ["F02-API-026"],
    write_operations: ["F02-API-021"],
  };
  const requests: Array<{ key: string | null; etag: string | null }> = [];
  server.use(
    http.delete(`*/api/v1/admin/skus/${id}/media/92`, ({ request }) => {
      requests.push({
        key: request.headers.get("Idempotency-Key"),
        etag: request.headers.get("If-Match"),
      });
      if (requests.length === 1) return HttpResponse.error();
      return HttpResponse.json(
        { status: true, message: "", data: null },
        { headers: { ETag: `"sku-${id}-v2"` } },
      );
    }),
  );
  const renderPanel = (etag: string) => (
    <CatalogEvidencePanel
      sku={sku}
      etag={etag}
      access={access}
      scope={scope}
      onUpdated={async () => undefined}
    />
  );
  const view = render(renderPanel(`"sku-${id}-v1"`));
  fireEvent.click(screen.getByRole("button", { name: "Remove" }));
  fireEvent.click(screen.getByRole("button", { name: "Remove it" }));
  const retry = await screen.findByRole("button", {
    name: "Retry exact request",
  });
  const original = requests[0];
  expect(original.key).toMatch(/^[0-9a-f-]{36}$/i);
  expect(original.etag).toBe(`"sku-${id}-v1"`);
  fireEvent.click(retry);
  await screen.findByText("Saved.");
  expect(requests).toHaveLength(2);
  expect(requests[1]).toEqual(original);

  view.rerender(renderPanel(`"sku-${id}-v2"`));
  fireEvent.click(screen.getByRole("button", { name: "Remove" }));
  fireEvent.click(screen.getByRole("button", { name: "Remove it" }));
  await waitFor(() => expect(requests).toHaveLength(3));
  expect(requests[2].key).not.toBe(original.key);
  expect(requests[2].etag).toBe(`"sku-${id}-v2"`);
  clearCatalogEvidenceIntents(scope.split(":", 1)[0]);
});

it("discards delayed preview and download responses after principal or grant changes", async () => {
  cleanup();
  await localization.changeLanguage("en");
  const id = "01ARZ3NDEKTSV4RRFFQ69G5FAV";
  const scope = `stageb-preview-${crypto.randomUUID()}:session-a`;
  const sku = {
    id,
    sku_code: "MEDIA-STALE",
    category_id: "1",
    product_group_id: null,
    option_values: [],
    name_ar: "صنف",
    name_en: "SKU",
    description_ar: null,
    description_en: null,
    brand: null,
    shade: null,
    pack_variant: "Single",
    pack_units: null,
    tracking_mode: "batch" as const,
    expiry_required: true,
    min_remaining_days: null,
    low_stock_threshold: null,
    near_expiry_days: null,
    publication_status: "draft" as const,
    current_price: null,
    currency: "EGP" as const,
    version: 1,
    images: [
      {
        id: "92",
        alt_ar: null,
        alt_en: "Existing",
        sort_order: 0,
        url: "private",
      },
    ],
    documents: [
      {
        id: "51",
        sku_id: id,
        document_id: "41",
        approval_state: "pending" as const,
        reviewed_at: null,
      },
    ],
  };
  const access = {
    read_operations: ["F02-API-026", "F14-API-023", "F14-API-024"],
    write_operations: [],
  };
  const noAccess = { read_operations: [], write_operations: [] };
  let previewRelease!: () => void;
  let downloadRelease!: () => void;
  const previewGate = new Promise<void>(
    (resolve) => (previewRelease = resolve),
  );
  const downloadGate = new Promise<void>(
    (resolve) => (downloadRelease = resolve),
  );
  // The transport refuses a mocked body it cannot turn into a Blob, so the read itself is spied: the gate then holds
  // the answer the reader is waiting for, which is the only way this test can reach the fence it is about.
  let previewCalls = 0;
  let downloadCalls = 0;
  vi.spyOn(catalogApi, "previewMedia").mockImplementation(async () => {
    previewCalls++;
    // The row's own thumbnail asks first and is answered at once; the delayed answer is the Preview button's.
    if (previewCalls === 1)
      return {
        body: new Blob(["thumb"], { type: "image/png" }),
        mimeType: "image/png",
        requestId: "thumb",
      } as never;
    await previewGate;
    return {
      body: new Blob(["preview"], { type: "image/png" }),
      mimeType: "image/png",
      requestId: "preview",
    } as never;
  });
  vi.spyOn(catalogApi, "downloadEvidence").mockImplementation(async () => {
    downloadCalls++;
    await downloadGate;
    return {
      body: new Blob(["%PDF"], { type: "application/pdf" }),
      mimeType: "application/pdf",
      requestId: "download",
    } as never;
  });
  const originalCreate = URL.createObjectURL;
  const originalRevoke = URL.revokeObjectURL;
  const originalClick = HTMLAnchorElement.prototype.click;
  const createObjectURL = vi.fn(() => "blob:stale-catalog-response");
  const anchorClick = vi.fn();
  Object.defineProperty(URL, "createObjectURL", {
    configurable: true,
    value: createObjectURL,
  });
  Object.defineProperty(URL, "revokeObjectURL", {
    configurable: true,
    value: vi.fn(),
  });
  Object.defineProperty(HTMLAnchorElement.prototype, "click", {
    configurable: true,
    value: anchorClick,
  });
  const renderPanel = (currentScope: string, currentAccess: typeof access) => (
    <CatalogEvidencePanel
      sku={sku}
      etag={`"sku-${id}-v1"`}
      access={currentAccess}
      scope={currentScope}
      onUpdated={async () => undefined}
    />
  );
  try {
    const view = render(renderPanel(scope, access));
    fireEvent.click(screen.getByRole("button", { name: "Preview" }));
    // Two: the row's own thumbnail asks on mount, then the Preview button asks for the delayed one.
    await waitFor(() => expect(previewCalls).toBe(2));
    view.rerender(
      renderPanel(`different-principal:${crypto.randomUUID()}`, noAccess),
    );
    // The thumbnail has already made one object URL of its own; what must not grow is the count after the release.
    const beforePreview = createObjectURL.mock.calls.length;
    previewRelease();
    await new Promise((resolve) => setTimeout(resolve, 25));
    expect(createObjectURL.mock.calls.length).toBe(beforePreview);

    view.rerender(renderPanel(scope, access));
    fireEvent.click(screen.getByRole("button", { name: "Download" }));
    await waitFor(() => expect(downloadCalls).toBe(1));
    view.rerender(renderPanel(scope, noAccess));
    const beforeDownload = createObjectURL.mock.calls.length;
    downloadRelease();
    await new Promise((resolve) => setTimeout(resolve, 25));
    expect(createObjectURL.mock.calls.length).toBe(beforeDownload);
    expect(anchorClick).not.toHaveBeenCalled();
  } finally {
    Object.defineProperty(URL, "createObjectURL", {
      configurable: true,
      value: originalCreate,
    });
    Object.defineProperty(URL, "revokeObjectURL", {
      configurable: true,
      value: originalRevoke,
    });
    Object.defineProperty(HTMLAnchorElement.prototype, "click", {
      configurable: true,
      value: originalClick,
    });
  }
});

it("blocks evidence projections synchronously on preview denial until one shared revalidation completes", async () => {
  cleanup();
  await localization.changeLanguage("en");
  const id = "01ARZ3NDEKTSV4RRFFQ69G5FAV";
  const scope = `stageb-denial-${crypto.randomUUID()}:session-a`;
  const sku = {
    id,
    sku_code: "MEDIA-DENIED",
    category_id: "1",
    product_group_id: null,
    option_values: [],
    name_ar: "صنف",
    name_en: "SKU",
    description_ar: null,
    description_en: null,
    brand: null,
    shade: null,
    pack_variant: "Single",
    pack_units: null,
    tracking_mode: "batch" as const,
    expiry_required: true,
    min_remaining_days: null,
    low_stock_threshold: null,
    near_expiry_days: null,
    publication_status: "draft" as const,
    current_price: null,
    currency: "EGP" as const,
    version: 1,
    images: [
      {
        id: "92",
        alt_ar: null,
        alt_en: "Existing",
        sort_order: 0,
        url: "private",
      },
    ],
    documents: [],
  };
  const access = { read_operations: ["F02-API-026"], write_operations: [] };
  let releaseRevalidation!: (value: boolean) => void;
  const revalidation = new Promise<boolean>(
    (resolve) => (releaseRevalidation = resolve),
  );
  let revalidations = 0;
  let requests = 0;
  server.use(
    http.get(`*/api/v1/admin/skus/${id}/media/92/preview`, () => {
      requests++;
      // The row's own thumbnail takes the first request on mount; the denial this test is about is the Preview
      // button's, which is the second.
      if (requests === 2) {
        return HttpResponse.json(
          { status: false, message: "Denied", code: "FORBIDDEN", data: null },
          { status: 403 },
        );
      }
      return new HttpResponse(new Uint8Array([137, 80, 78, 71]), {
        headers: { "Content-Type": "image/png" },
      });
    }),
  );
  const originalCreate = URL.createObjectURL;
  Object.defineProperty(URL, "createObjectURL", {
    configurable: true,
    value: () => "blob:revalidated-catalog-preview",
  });
  try {
    render(
      <CatalogEvidencePanel
        sku={sku}
        etag={`"sku-${id}-v1"`}
        access={access}
        scope={scope}
        onUpdated={async () => undefined}
        onAuthorizationFailure={async (error) => {
          revalidations++;
          expect(error.status).toBe(403);
          return revalidation;
        }}
      />,
    );
    fireEvent.click(screen.getByRole("button", { name: "Preview" }));
    await screen.findByText("Catalog access is being revalidated.");
    expect(
      screen.queryByRole("img", { name: "Private catalog image preview" }),
    ).toBeNull();
    expect(revalidations).toBe(1);
    await new Promise((resolve) => setTimeout(resolve, 25));
    // The denied click was the last request: the fence stops the panel asking again while it revalidates.
    expect(requests).toBe(2);

    releaseRevalidation(true);
    await waitFor(() =>
      expect(
        screen.queryByText("Catalog access is being revalidated."),
      ).toBeNull(),
    );
    fireEvent.click(screen.getByRole("button", { name: "Preview" }));
    await screen.findByRole("img", { name: "Private catalog image preview" });
    // Four: the row's thumbnail on mount, the denied click, the row asking again when the panel comes back, and
    // this click.
    expect(requests).toBe(4);
    expect(revalidations).toBe(1);
  } finally {
    Object.defineProperty(URL, "createObjectURL", {
      configurable: true,
      value: originalCreate,
    });
  }
});

it("fences the panel once when several rows' own thumbnails are denied", async () => {
  cleanup();
  await localization.changeLanguage("en");
  const id = "01ARZ3NDEKTSV4RRFFQ69G5FAV";
  const scope = `stageb-thumb-${crypto.randomUUID()}:session-a`;
  const image = (mediaId: string, order: number) => ({
    id: mediaId,
    alt_ar: null,
    alt_en: `Existing ${order}`,
    sort_order: order,
    url: "private",
  });
  const sku = {
    id,
    sku_code: "MEDIA-THUMB-DENIED",
    category_id: "1",
    product_group_id: null,
    option_values: [],
    name_ar: "صنف",
    name_en: "SKU",
    description_ar: null,
    description_en: null,
    brand: null,
    shade: null,
    pack_variant: "Single",
    pack_units: null,
    tracking_mode: "batch" as const,
    expiry_required: true,
    min_remaining_days: null,
    low_stock_threshold: null,
    near_expiry_days: null,
    publication_status: "draft" as const,
    current_price: null,
    currency: "EGP" as const,
    version: 1,
    images: [image("92", 0), image("93", 1), image("94", 2)],
    documents: [
      {
        id: "51",
        sku_id: id,
        document_id: "41",
        approval_state: "pending" as const,
        reviewed_at: null,
      },
    ],
  };
  let releaseRevalidation!: (value: boolean) => void;
  const revalidation = new Promise<boolean>(
    (resolve) => (releaseRevalidation = resolve),
  );
  let revalidations = 0;
  let requests = 0;
  server.use(
    http.get(`*/api/v1/admin/skus/${id}/media/:mediaId/preview`, () => {
      requests++;
      // Every row asks on mount and is denied; once the grant is revalidated the rows are answered.
      if (requests <= 3)
        return HttpResponse.json(
          { status: false, message: "Denied", code: "FORBIDDEN", data: null },
          { status: 403 },
        );
      return new HttpResponse(new Uint8Array([137, 80, 78, 71]), {
        headers: { "Content-Type": "image/png" },
      });
    }),
  );
  render(
    <CatalogEvidencePanel
      sku={sku}
      etag={`"sku-${id}-v1"`}
      access={{
        read_operations: ["F02-API-026", "F14-API-023", "F14-API-024"],
        write_operations: [],
      }}
      scope={scope}
      onUpdated={async () => undefined}
      onAuthorizationFailure={async (error) => {
        revalidations++;
        expect(error.status).toBe(403);
        return revalidation;
      }}
    />,
  );
  await waitFor(() => expect(requests).toBe(3));
  await screen.findByText("Catalog access is being revalidated.");
  // Three rows denied, one revalidation for all of them.
  expect(revalidations).toBe(1);
  // Nothing is projected while it revalidates: no rows, no preview, no download.
  expect(screen.queryByText("Image 1")).toBeNull();
  expect(screen.queryByRole("button", { name: "Preview" })).toBeNull();
  expect(screen.queryByRole("button", { name: "Download" })).toBeNull();
  await new Promise((resolve) => setTimeout(resolve, 25));
  expect(requests).toBe(3);

  releaseRevalidation(true);
  await waitFor(() =>
    expect(
      screen.queryByText("Catalog access is being revalidated."),
    ).toBeNull(),
  );
  // The rows come back and each asks again, and a revalidation that says the grant is good is not asked twice.
  await waitFor(() => expect(requests).toBe(6));
  expect(revalidations).toBe(1);
  // And the notice the blocked view was hiding goes with it.
  expect(screen.queryByText("Access needs to be revalidated.")).toBeNull();
});

it("releases the fence when a revalidation throws, so a later denial asks again", async () => {
  cleanup();
  await localization.changeLanguage("en");
  const id = "01ARZ3NDEKTSV4RRFFQ69G5FAV";
  const scope = `stageb-thumb-reject-${crypto.randomUUID()}:session-a`;
  const image = (mediaId: string, order: number) => ({
    id: mediaId,
    alt_ar: null,
    alt_en: `Existing ${order}`,
    sort_order: order,
    url: "private",
  });
  const sku = {
    id,
    sku_code: "MEDIA-THUMB-REJECTED",
    category_id: "1",
    product_group_id: null,
    option_values: [],
    name_ar: "صنف",
    name_en: "SKU",
    description_ar: null,
    description_en: null,
    brand: null,
    shade: null,
    pack_variant: "Single",
    pack_units: null,
    tracking_mode: "batch" as const,
    expiry_required: true,
    min_remaining_days: null,
    low_stock_threshold: null,
    near_expiry_days: null,
    publication_status: "draft" as const,
    current_price: null,
    currency: "EGP" as const,
    version: 1,
    images: [image("92", 0), image("93", 1)],
    documents: [],
  };
  let revalidations = 0;
  let requests = 0;
  server.use(
    http.get(
      `*/api/v1/admin/skus/${id}/media/:mediaId/preview`,
      async ({ params }) => {
        requests++;
        // The first row's denial lands at once; the second lands after the thrown revalidation has settled. Once the
        // grant is back, both rows are answered.
        if (params.mediaId === "93" && requests < 3)
          await new Promise((resolve) => setTimeout(resolve, 75));
        if (requests > 2)
          return new HttpResponse(new Uint8Array([137, 80, 78, 71]), {
            headers: { "Content-Type": "image/png" },
          });
        return HttpResponse.json(
          { status: false, message: "Denied", code: "FORBIDDEN", data: null },
          { status: 403 },
        );
      },
    ),
  );
  render(
    <CatalogEvidencePanel
      sku={sku}
      etag={`"sku-${id}-v1"`}
      access={{ read_operations: ["F02-API-026"], write_operations: [] }}
      scope={scope}
      onUpdated={async () => undefined}
      onAuthorizationFailure={async () => {
        revalidations++;
        if (revalidations === 1)
          throw new Error("revalidation transport failed");
        return true;
      }}
    />,
  );
  // The first revalidation throws. The second denial is only asked at all if that throw released the fence.
  await waitFor(() => expect(revalidations).toBe(2));
  // The second attempt restored the grant, so the panel is back with the rows.
  await screen.findByText("Image 1");
  expect(revalidations).toBe(2);
  expect(screen.queryByText("Revalidating access failed.")).toBeNull();
});

it("says the revalidation failed when it throws, and asks again on request", async () => {
  cleanup();
  await localization.changeLanguage("en");
  const id = "01ARZ3NDEKTSV4RRFFQ69G5FAV";
  const scope = `stageb-revalidate-failed-${crypto.randomUUID()}:session-a`;
  const sku = {
    id,
    sku_code: "MEDIA-REVALIDATION-FAILED",
    category_id: "1",
    product_group_id: null,
    option_values: [],
    name_ar: "صنف",
    name_en: "SKU",
    description_ar: null,
    description_en: null,
    brand: null,
    shade: null,
    pack_variant: "Single",
    pack_units: null,
    tracking_mode: "batch" as const,
    expiry_required: true,
    min_remaining_days: null,
    low_stock_threshold: null,
    near_expiry_days: null,
    publication_status: "draft" as const,
    current_price: null,
    currency: "EGP" as const,
    version: 1,
    images: [
      {
        id: "92",
        alt_ar: null,
        alt_en: "Existing",
        sort_order: 0,
        url: "private",
      },
    ],
    documents: [],
  };
  let revalidations = 0;
  let requests = 0;
  server.use(
    http.get(`*/api/v1/admin/skus/${id}/media/:mediaId/preview`, () => {
      requests++;
      if (requests === 1)
        return HttpResponse.json(
          { status: false, message: "Denied", code: "FORBIDDEN", data: null },
          { status: 403 },
        );
      return new HttpResponse(new Uint8Array([137, 80, 78, 71]), {
        headers: { "Content-Type": "image/png" },
      });
    }),
  );
  render(
    <CatalogEvidencePanel
      sku={sku}
      etag={`"sku-${id}-v1"`}
      access={{ read_operations: ["F02-API-026"], write_operations: [] }}
      scope={scope}
      onUpdated={async () => undefined}
      onAuthorizationFailure={async () => {
        revalidations++;
        if (revalidations === 1)
          throw new Error("revalidation transport failed");
        return true;
      }}
    />,
  );
  // Nothing else is in flight, so this string can only come from the throw being reported.
  await screen.findByText("Revalidating access failed.");
  expect(screen.queryByText("Catalog access is being revalidated.")).toBeNull();
  // The failed state holds one control, and it takes focus rather than leaving the reader on the body.
  expect(document.activeElement).toBe(
    screen.getByRole("button", { name: "Try again" }),
  );
  // The failed state offers the way back, and taking it asks once more.
  fireEvent.click(screen.getByRole("button", { name: "Try again" }));
  await waitFor(() => expect(revalidations).toBe(2));
  await screen.findByText("Image 1");
  expect(screen.queryByText("Revalidating access failed.")).toBeNull();
});

it("takes focus into the remove question, and puts it back on the row when the reader keeps it", async () => {
  cleanup();
  await localization.changeLanguage("en");
  const id = "01ARZ3NDEKTSV4RRFFQ69G5FAV";
  const scope = `stageb-confirm-focus-${crypto.randomUUID()}:session-a`;
  const sku = {
    id,
    sku_code: "MEDIA-CONFIRM-FOCUS",
    category_id: "1",
    product_group_id: null,
    option_values: [],
    name_ar: "صنف",
    name_en: "SKU",
    description_ar: null,
    description_en: null,
    brand: null,
    shade: null,
    pack_variant: "Single",
    pack_units: null,
    tracking_mode: "batch" as const,
    expiry_required: true,
    min_remaining_days: null,
    low_stock_threshold: null,
    near_expiry_days: null,
    publication_status: "draft" as const,
    current_price: null,
    currency: "EGP" as const,
    version: 1,
    images: [
      {
        id: "92",
        alt_ar: null,
        alt_en: "Existing",
        sort_order: 0,
        url: "private",
      },
    ],
    documents: [],
  };
  render(
    <CatalogEvidencePanel
      sku={sku}
      etag={`"sku-${id}-v1"`}
      access={{ read_operations: [], write_operations: ["F02-API-021"] }}
      scope={scope}
      onUpdated={async () => undefined}
    />,
  );
  fireEvent.click(screen.getByRole("button", { name: "Remove" }));
  // The question is the only thing to answer, so it takes focus rather than leaving it on the body.
  expect(document.activeElement).toBe(
    await screen.findByRole("button", { name: "Remove it" }),
  );
  fireEvent.click(screen.getByRole("button", { name: "Keep it" }));
  // Answering it puts the reader back on the control they answered, not at the top of the card.
  expect(document.activeElement).toBe(
    await screen.findByRole("button", { name: "Remove" }),
  );
});

it("uses shared transport for private evidence, pending attachment, media upload and scoped preview", async () => {
  cleanup();
  await localization.changeLanguage("en");
  Object.defineProperty(document, "cookie", {
    configurable: true,
    value: "__Host-dental-admin-csrf=csrf-fixture",
  });
  const opaque = "01ARZ3NDEKTSV4RRFFQ69G5FAV";
  const received: Array<{
    method: string;
    path: string;
    key: string | null;
    csrf: string | null;
    etag: string | null;
    body?: unknown;
  }> = [];
  let evidenceRequests = 0;
  let committedEvidence = 0;
  let attachRequests = 0;
  server.use(
    http.post("*/api/v1/admin/documents", async ({ request }) => {
      const entry = {
        method: request.method,
        path: new URL(request.url).pathname,
        key: request.headers.get("Idempotency-Key"),
        csrf: request.headers.get("X-Admin-CSRF"),
        etag: request.headers.get("If-Match"),
        body: undefined as unknown,
      };
      received.push(entry);
      entry.body = request.headers.get("Content-Type");
      evidenceRequests++;
      if (evidenceRequests === 1) {
        committedEvidence++;
        return HttpResponse.error();
      }
      return HttpResponse.json(
        {
          status: true,
          message: "",
          data: {
            id: "41",
            mime_type: "application/pdf",
            byte_size: "128",
            document_type: "catalog_product_evidence",
            original_name: "proof.pdf",
            created_at: "2026-12-07T12:00:00.000Z",
          },
        },
        { status: 201, headers: { Location: "/api/v1/admin/documents/41" } },
      );
    }),
    http.post(
      `*/api/v1/admin/skus/${opaque}/documents`,
      async ({ request }) => {
        attachRequests++;
        received.push({
          method: request.method,
          path: new URL(request.url).pathname,
          key: request.headers.get("Idempotency-Key"),
          csrf: request.headers.get("X-Admin-CSRF"),
          etag: request.headers.get("If-Match"),
          body: await request.json(),
        });
        if (attachRequests === 1) return HttpResponse.error();
        return HttpResponse.json(
          {
            status: true,
            message: "",
            data: {
              id: "51",
              sku_id: opaque,
              document_id: "41",
              approval_state: "pending",
              reviewed_at: null,
            },
          },
          { status: 201, headers: { ETag: `"sku-${opaque}-v2"` } },
        );
      },
    ),
    http.post(`*/api/v1/admin/skus/${opaque}/media`, async ({ request }) => {
      received.push({
        method: request.method,
        path: new URL(request.url).pathname,
        key: request.headers.get("Idempotency-Key"),
        csrf: request.headers.get("X-Admin-CSRF"),
        etag: request.headers.get("If-Match"),
        body: request.headers.get("Content-Type"),
      });
      return HttpResponse.json(
        {
          status: true,
          message: "",
          data: {
            id: "61",
            alt_ar: null,
            alt_en: "Image",
            sort_order: 0,
            url: `/api/v1/admin/skus/${opaque}/media/61/preview`,
          },
        },
        { status: 201, headers: { ETag: `"sku-${opaque}-v2"` } },
      );
    }),
    http.get(
      `*/api/v1/admin/skus/${opaque}/media/62/preview`,
      ({ request }) => {
        received.push({
          method: request.method,
          path: new URL(request.url).pathname,
          key: request.headers.get("Idempotency-Key"),
          csrf: request.headers.get("X-Admin-CSRF"),
          etag: request.headers.get("If-Match"),
        });
        return new HttpResponse(new Uint8Array([137, 80, 78, 71]), {
          headers: {
            "Content-Type": "image/png",
            "Cache-Control": "private, no-store",
            "X-Content-Type-Options": "nosniff",
          },
        });
      },
    ),
  );
  const originalCreate = URL.createObjectURL;
  const originalRevoke = URL.revokeObjectURL;
  Object.defineProperty(URL, "createObjectURL", {
    configurable: true,
    value: () => "blob:catalog-fixture",
  });
  Object.defineProperty(URL, "revokeObjectURL", {
    configurable: true,
    value: () => undefined,
  });
  const sku = {
    id: opaque,
    sku_code: "MEDIA-1",
    category_id: "1",
    product_group_id: null,
    option_values: [],
    name_ar: "صنف",
    name_en: "SKU",
    description_ar: null,
    description_en: null,
    brand: null,
    shade: null,
    pack_variant: "Single",
    pack_units: null,
    tracking_mode: "batch" as const,
    expiry_required: true,
    min_remaining_days: null,
    low_stock_threshold: null,
    near_expiry_days: null,
    publication_status: "draft" as const,
    current_price: null,
    currency: "EGP" as const,
    version: 1,
    images: [
      {
        id: "62",
        alt_ar: null,
        alt_en: "Existing image",
        sort_order: 0,
        url: `/api/v1/admin/skus/${opaque}/media/62/preview`,
      },
    ],
    documents: [
      {
        id: "52",
        sku_id: opaque,
        document_id: "41",
        approval_state: "pending" as const,
        reviewed_at: null,
      },
    ],
  };
  const scope = `owner-${crypto.randomUUID()}:catalog-evidence`;
  const access = {
    read_operations: ["F14-API-023", "F14-API-024", "F02-API-026"],
    write_operations: [
      "F14-API-022",
      "F02-API-018",
      "F02-API-020",
      "F02-API-021",
    ],
  };
  let version = 1;
  let advanceOnRefresh = false;
  let updateView: () => void = () => {};
  const renderPanel = () => (
    <CatalogEvidencePanel
      sku={{ ...sku, version }}
      etag={`"sku-${opaque}-v${version}"`}
      scope={scope}
      onUpdated={async () => {
        if (advanceOnRefresh) version++;
        updateView();
      }}
      access={access}
    />
  );
  const view = render(renderPanel());
  updateView = () => view.rerender(renderPanel());
  fireEvent.change(screen.getByLabelText("Evidence file"), {
    target: {
      files: [new File(["%PDF-1.4"], "proof.pdf", { type: "application/pdf" })],
    },
  });
  fireEvent.change(screen.getByLabelText("Source label"), {
    target: { value: "Synthetic vendor" },
  });
  fireEvent.click(
    screen.getByRole("button", { name: "Upload private evidence" }),
  );
  expect(
    await screen.findByText("Outcome unknown. Retry the exact saved upload."),
  ).toBeTruthy();
  fireEvent.change(screen.getByLabelText("Source label"), {
    target: { value: "Changed after dispatch" },
  });
  fireEvent.click(screen.getByRole("button", { name: "Retry exact upload" }));
  await waitFor(() =>
    expect(
      received.some((request) => request.path === "/api/v1/admin/documents"),
    ).toBe(true),
  );
  expect(
    await screen.findByText(
      "Evidence uploaded privately. Attach it to this SKU when ready.",
    ),
  ).toBeTruthy();
  expect(evidenceRequests).toBe(2);
  expect(committedEvidence).toBe(1);
  fireEvent.click(
    screen.getByRole("button", { name: "Attach pending evidence" }),
  );
  expect(
    await screen.findByText("Outcome unknown. Retry the exact saved request."),
  ).toBeTruthy();
  const firstAttach = received.find((request) =>
    request.path.endsWith(`/skus/${opaque}/documents`),
  );
  expect(firstAttach?.key).toMatch(/^[0-9a-f-]{36}$/i);
  fireEvent.click(screen.getByRole("button", { name: "Retry exact request" }));
  await waitFor(() =>
    expect(
      received.some(
        (request) =>
          request.path.endsWith("/documents") &&
          request.method === "POST" &&
          request.body &&
          JSON.stringify(request.body).includes('"document_id":"41"'),
      ),
    ).toBe(true),
  );
  expect(attachRequests).toBe(2);
  const attachRequestsCaptured = received.filter((request) =>
    request.path.endsWith(`/skus/${opaque}/documents`),
  );
  expect(attachRequestsCaptured[1]?.key).toBe(attachRequestsCaptured[0]?.key);
  expect(attachRequestsCaptured[1]?.etag).toBe(attachRequestsCaptured[0]?.etag);
  advanceOnRefresh = true;
  fireEvent.change(screen.getByLabelText("Image file"), {
    target: {
      files: [
        new File([new Uint8Array([1, 2])], "image.png", { type: "image/png" }),
      ],
    },
  });
  fireEvent.change(screen.getByLabelText("English alternative text"), {
    target: { value: "Image" },
  });
  fireEvent.click(screen.getByRole("button", { name: "Upload image" }));
  await waitFor(() =>
    expect(
      received.some((request) =>
        request.path.endsWith(`/skus/${opaque}/media`),
      ),
    ).toBe(true),
  );
  expect(await screen.findByText("Saved.")).toBeTruthy();
  fireEvent.click(screen.getByRole("button", { name: "Preview" }));
  expect(
    await screen.findByRole("img", { name: "Private catalog image preview" }),
  ).toBeTruthy();
  const upload = received.find(
    (request) => request.path === "/api/v1/admin/documents",
  );
  const evidenceRetries = received.filter(
    (request) => request.path === "/api/v1/admin/documents",
  );
  const attach = attachRequestsCaptured[0];
  const media = received.find((request) =>
    request.path.endsWith(`/skus/${opaque}/media`),
  );
  expect(upload?.csrf).toBe("csrf-fixture");
  expect(upload?.key).toMatch(/^[0-9a-f-]{36}$/i);
  expect(evidenceRetries[1]?.key).toBe(evidenceRetries[0]?.key);
  expect(String(upload?.body)).toMatch(/^multipart\/form-data; boundary=/);
  expect(attach).toMatchObject({
    csrf: "csrf-fixture",
    etag: `"sku-${opaque}-v1"`,
    body: { document_id: "41" },
  });
  expect(attach?.key).toMatch(/^[0-9a-f-]{36}$/i);
  expect(media).toMatchObject({
    csrf: "csrf-fixture",
    etag: `"sku-${opaque}-v1"`,
  });
  expect(String(media?.body)).toMatch(/^multipart\/form-data; boundary=/);
  expect(media?.key).toMatch(/^[0-9a-f-]{36}$/i);
  expect(
    received.some(
      (request) =>
        request.path.endsWith("/media/62/preview") && request.method === "GET",
    ),
  ).toBe(true);
  Object.defineProperty(URL, "createObjectURL", {
    configurable: true,
    value: originalCreate,
  });
  Object.defineProperty(URL, "revokeObjectURL", {
    configurable: true,
    value: originalRevoke,
  });
});

it("loads authorized catalog projections through the real API transport", async () => {
  cleanup();
  await localization.changeLanguage("en");
  server.use(
    http.get("*/api/v1/admin/categories", () =>
      HttpResponse.json({
        status: true,
        message: "",
        data: [
          {
            id: "1",
            parent_id: null,
            name_ar: "فئة",
            name_en: "Category",
            regulatory_class: null,
            active: false,
            version: 1,
          },
        ],
        pagination,
      }),
    ),
    http.get("*/api/v1/admin/skus", () =>
      HttpResponse.json({
        status: true,
        message: "",
        data: [],
        pagination: { ...pagination, total: 0 },
      }),
    ),
  );

  const client = new QueryClient({
    defaultOptions: { queries: { retry: false } },
  });
  render(
    <QueryClientProvider client={client}>
      <DraftCatalog
        access={{
          read_operations: ["F02-API-007", "F02-API-011"],
          write_operations: [],
        }}
      />
    </QueryClientProvider>,
  );

  expect(await screen.findByText("Category")).toBeTruthy();
  expect(screen.getByText("No SKUs found.")).toBeTruthy();
  expect(screen.queryByRole("button", { name: "Save category" })).toBeNull();
});

it("fails closed when no catalog read operation is granted", () => {
  cleanup();
  const client = new QueryClient();
  render(
    <QueryClientProvider client={client}>
      <DraftCatalog
        access={{ read_operations: [], write_operations: ["F02-API-009"] }}
      />
    </QueryClientProvider>,
  );
  expect(screen.queryByRole("region", { name: "Draft catalog" })).toBeNull();
});

it("revalidates once and clears protected list state after an authorization failure", async () => {
  cleanup();
  await localization.changeLanguage("en");
  let calls = 0;
  let revalidations = 0;
  server.use(
    http.get("*/api/v1/admin/categories", () => {
      calls++;
      return HttpResponse.json(
        {
          status: false,
          message: "Denied",
          code: "UNAUTHENTICATED",
          data: null,
        },
        { status: 401 },
      );
    }),
  );
  const client = new QueryClient({
    defaultOptions: { queries: { retry: false } },
  });
  render(
    <QueryClientProvider client={client}>
      <DraftCatalog
        access={{ read_operations: ["F02-API-007"], write_operations: [] }}
        scope="denied:session"
        onAuthorizationFailure={async () => {
          revalidations++;
          return true;
        }}
      />
    </QueryClientProvider>,
  );
  expect(
    await screen.findByText("Your session is no longer valid. Sign in again."),
  ).toBeTruthy();
  await new Promise((resolve) => setTimeout(resolve, 30));
  expect(revalidations).toBe(1);
  expect(calls).toBe(2);
  expect(screen.queryByText("Category details")).toBeNull();
});

it("releases the old pending UI operation on pagehide and ignores its late success feedback", async () => {
  cleanup();
  await localization.changeLanguage("en");
  let release!: () => void;
  let started!: () => void;
  const gate = new Promise<void>((resolve) => (release = resolve));
  const requestStarted = new Promise<void>((resolve) => (started = resolve));
  const keys: string[] = [];
  let creates = 0;
  server.use(
    http.get("*/api/v1/admin/categories", () =>
      HttpResponse.json({
        status: true,
        message: "",
        data: [],
        pagination: { ...pagination, total: 0 },
      }),
    ),
    http.post("*/api/v1/admin/categories", async ({ request }) => {
      creates++;
      keys.push(request.headers.get("Idempotency-Key") ?? "");
      if (creates === 1) {
        started();
        await gate;
      }
      return HttpResponse.json(
        {
          status: true,
          message: "",
          data: {
            id: String(9900 + creates),
            parent_id: null,
            name_ar: "فئة",
            name_en: creates === 1 ? "Hidden success" : "Visible success",
            regulatory_class: null,
            active: false,
            version: 1,
          },
        },
        {
          status: 201,
          headers: {
            ETag: `"category-${9900 + creates}-v1"`,
            Location: `/api/v1/admin/categories/${9900 + creates}`,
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
      <DraftCatalog
        access={{
          read_operations: ["F02-API-007"],
          write_operations: ["F02-API-009"],
        }}
        scope="pagehide-user:session"
      />
    </QueryClientProvider>,
  );
  await openCreateForm("New category");
  fireEvent.change(await screen.findByLabelText("Arabic name"), {
    target: { value: "فئة" },
  });
  fireEvent.change(screen.getByLabelText("English name"), {
    target: { value: "Hidden success" },
  });
  fireEvent.click(screen.getByRole("button", { name: "Save category" }));
  await requestStarted;
  window.dispatchEvent(new Event("pagehide"));
  expect(
    (screen.getByLabelText("English name") as HTMLInputElement).value,
  ).toBe("");
  release();
  await waitFor(() =>
    expect(
      (
        screen.getByRole("button", {
          name: "Save category",
        }) as HTMLButtonElement
      ).disabled,
    ).toBe(false),
  );
  await openCreateForm("New category");
  fireEvent.change(screen.getByLabelText("Arabic name"), {
    target: { value: "فئة" },
  });
  fireEvent.change(screen.getByLabelText("English name"), {
    target: { value: "Visible success" },
  });
  fireEvent.click(screen.getByRole("button", { name: "Save category" }));
  await screen.findByText("Saved.");
  expect(creates).toBe(2);
  expect(keys[1]).not.toBe(keys[0]);
  expect(screen.queryByText("Hidden success")).toBeNull();
});

it("omits empty initial and cleared search values on list and parent-option transport requests", async () => {
  cleanup();
  await localization.changeLanguage("en");
  const categoryQueries: URLSearchParams[] = [];
  const skuQueries: URLSearchParams[] = [];
  server.use(
    http.get("*/api/v1/admin/categories", ({ request }) => {
      const params = new URL(request.url).searchParams;
      categoryQueries.push(params);
      if (params.has("search") && params.get("search") === "")
        return HttpResponse.json(
          {
            status: false,
            message: "Invalid",
            code: "VALIDATION_ERROR",
            data: null,
            errors: { search: ["Required"] },
          },
          { status: 422 },
        );
      const current = Number(params.get("page") ?? 1);
      const perPage = Number(params.get("per_page") ?? 20);
      const total = perPage === 100 ? 100 : 21;
      const last = Math.ceil(total / perPage);
      return HttpResponse.json({
        status: true,
        message: "",
        data: [],
        pagination: {
          current_page: current,
          per_page: perPage,
          last_page: last,
          total,
          has_more: current < last,
        },
      });
    }),
    http.get("*/api/v1/admin/skus", ({ request }) => {
      const params = new URL(request.url).searchParams;
      skuQueries.push(params);
      if (params.has("search") && params.get("search") === "")
        return HttpResponse.json(
          {
            status: false,
            message: "Invalid",
            code: "VALIDATION_ERROR",
            data: null,
            errors: { search: ["Required"] },
          },
          { status: 422 },
        );
      return HttpResponse.json({
        status: true,
        message: "",
        data: [],
        pagination: { ...pagination, total: 0 },
      });
    }),
  );
  const client = new QueryClient({
    defaultOptions: { queries: { retry: false } },
  });
  render(
    <QueryClientProvider client={client}>
      <DraftCatalog
        access={{
          read_operations: ["F02-API-007", "F02-API-011"],
          write_operations: ["F02-API-009", "F02-API-013"],
        }}
      />
    </QueryClientProvider>,
  );
  await waitFor(() => expect(categoryQueries.length).toBeGreaterThanOrEqual(2));
  await waitFor(() => expect(skuQueries.length).toBeGreaterThanOrEqual(1));
  expect(categoryQueries.every((query) => !query.has("search"))).toBe(true);
  expect(skuQueries.every((query) => !query.has("search"))).toBe(true);
  const categorySearch = screen.getByRole("textbox", {
    name: "Search categories",
  });
  fireEvent.change(categorySearch, { target: { value: "alpha" } });
  await waitFor(() =>
    expect(
      categoryQueries.some((query) => query.get("search") === "alpha"),
    ).toBe(true),
  );
  fireEvent.change(categorySearch, { target: { value: "" } });
  await waitFor(() =>
    expect(
      categoryQueries.filter((query) => !query.has("search")).length,
    ).toBeGreaterThanOrEqual(3),
  );
  await openCreateForm("New category");
  const optionSearch = screen.getByRole("textbox", {
    name: "Search parent categories",
  });
  fireEvent.change(optionSearch, { target: { value: "" } });
  await waitFor(() =>
    expect(
      categoryQueries.every(
        (query) => !query.has("search") || query.get("search") === "alpha",
      ),
    ).toBe(true),
  );
  fireEvent.change(
    screen.getByRole("combobox", { name: "Category active filter" }),
    { target: { value: "true" } },
  );
  await waitFor(() =>
    expect(
      categoryQueries.some((query) => query.get("active") === "true"),
    ).toBe(true),
  );
  fireEvent.click(screen.getAllByRole("button", { name: "Next" })[0]);
  await waitFor(() =>
    expect(categoryQueries.some((query) => query.get("page") === "2")).toBe(
      true,
    ),
  );
  await openCreateForm("New category");
  fireEvent.change(screen.getByLabelText("Search parent categories"), {
    target: { value: "legacy" },
  });
  await waitFor(() =>
    expect(
      categoryQueries.some(
        (query) =>
          query.get("per_page") === "100" && query.get("search") === "legacy",
      ),
    ).toBe(true),
  );
  fireEvent.change(
    screen.getByRole("combobox", { name: "Filter by publication status" }),
    { target: { value: "review" } },
  );
  await waitFor(() =>
    expect(
      skuQueries.some((query) => query.get("publication_status") === "review"),
    ).toBe(true),
  );
});

it("recovers an ambiguous create using the frozen body and same idempotency key", async () => {
  cleanup();
  await localization.changeLanguage("en");
  const received: Array<{ key: string | null; body: unknown }> = [];
  let postCount = 0;
  let allowReadRetry = false;
  server.use(
    http.get("*/api/v1/admin/categories", () => {
      if (postCount > 1 && !allowReadRetry) return HttpResponse.error();
      if (postCount > 1) allowReadRetry = false;
      return HttpResponse.json({
        status: true,
        message: "",
        data: [],
        pagination: { ...pagination, total: 0 },
      });
    }),
    http.get("*/api/v1/admin/skus", () =>
      HttpResponse.json({
        status: true,
        message: "",
        data: [],
        pagination: { ...pagination, total: 0 },
      }),
    ),
    http.post("*/api/v1/admin/categories", async ({ request }) => {
      received.push({
        key: request.headers.get("Idempotency-Key"),
        body: await request.json(),
      });
      postCount++;
      if (postCount === 1) return HttpResponse.error();
      return HttpResponse.json(
        {
          status: true,
          message: "",
          data: {
            id: "9001",
            parent_id: null,
            name_ar: "فئة",
            name_en: "Frozen category",
            regulatory_class: null,
            active: false,
            version: 1,
          },
        },
        {
          status: 201,
          headers: {
            ETag: '"category-9001-v1"',
            Location: "/api/v1/admin/skus/9001",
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
      <DraftCatalog
        access={{
          read_operations: ["F02-API-007"],
          write_operations: ["F02-API-009"],
        }}
        scope="recovery-test:session-one"
      />
    </QueryClientProvider>,
  );
  await openCreateForm("New category");
  fireEvent.change(screen.getByLabelText("Arabic name"), {
    target: { value: "فئة" },
  });
  fireEvent.change(screen.getByLabelText("English name"), {
    target: { value: "Frozen category" },
  });
  fireEvent.click(screen.getByRole("button", { name: "Save category" }));
  expect(await screen.findByText(/outcome is unknown/i)).toBeTruthy();
  fireEvent.change(screen.getByLabelText("English name"), {
    target: { value: "Changed after timeout" },
  });
  fireEvent.click(screen.getByRole("button", { name: "Retry exact create" }));
  await waitFor(() => expect(postCount).toBe(2));
  expect(received[1]).toEqual(received[0]);
  expect(received[0].key).toMatch(
    /^[0-9a-f]{8}-[0-9a-f]{4}-4[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/i,
  );
  expect(received[0].body).toEqual({
    name_ar: "فئة",
    name_en: "Frozen category",
    regulatory_class: null,
    parent_id: null,
  });
  expect(
    await screen.findByText(/Created, but the list could not refresh/i),
  ).toBeTruthy();
  // The form closed on the save, so the field it was typed into is gone rather than blank.
  expect(screen.queryByLabelText("English name")).toBeNull();
  expect(screen.getByRole("button", { name: "New category" })).toBeTruthy();
  allowReadRetry = true;
  fireEvent.click(screen.getByRole("button", { name: "Retry" }));
  await waitFor(() => expect(screen.queryByRole("alert")).toBeNull());
  expect(postCount).toBe(2);
});

it("releases a definitive validation rejection so corrected fields can start a new intent", async () => {
  cleanup();
  await localization.changeLanguage("en");
  const keys: Array<string | null> = [];
  let count = 0;
  server.use(
    http.get("*/api/v1/admin/categories", () =>
      HttpResponse.json({
        status: true,
        message: "",
        data: [],
        pagination: { ...pagination, total: 0 },
      }),
    ),
    http.post("*/api/v1/admin/categories", ({ request }) => {
      keys.push(request.headers.get("Idempotency-Key"));
      count++;
      if (count === 1)
        return HttpResponse.json(
          {
            status: false,
            message: "Invalid",
            code: "VALIDATION_ERROR",
            data: null,
            errors: { name_en: ["Required"] },
          },
          { status: 422 },
        );
      return HttpResponse.json(
        {
          status: true,
          message: "",
          data: {
            id: "9002",
            parent_id: null,
            name_ar: "فئة",
            name_en: "Corrected",
            regulatory_class: null,
            active: false,
            version: 1,
          },
        },
        {
          status: 201,
          headers: {
            ETag: '"category-9002-v1"',
            Location: "/api/v1/admin/categories/9002",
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
      <DraftCatalog
        access={{
          read_operations: ["F02-API-007"],
          write_operations: ["F02-API-009"],
        }}
        scope="correctable-test:session-one"
      />
    </QueryClientProvider>,
  );
  await openCreateForm("New category");
  fireEvent.change(screen.getByLabelText("Arabic name"), {
    target: { value: "فئة" },
  });
  fireEvent.change(screen.getByLabelText("English name"), {
    target: { value: "Initial" },
  });
  fireEvent.click(screen.getByRole("button", { name: "Save category" }));
  expect(await screen.findByText(/name_en: Required/i)).toBeTruthy();
  expect(
    screen.queryByRole("button", { name: "Retry exact create" }),
  ).toBeNull();
  fireEvent.change(screen.getByLabelText("English name"), {
    target: { value: "Corrected" },
  });
  fireEvent.click(screen.getByRole("button", { name: "Save category" }));
  await waitFor(() => expect(count).toBe(2));
  expect(keys[0]).not.toBe(keys[1]);
  expect(await screen.findByText("Saved.")).toBeTruthy();
});

it("does not let a late pre-logout create response delete the new same-principal intent", async () => {
  cleanup();
  await localization.changeLanguage("en");
  let releaseOld!: () => void;
  let oldStarted!: () => void;
  const oldGate = new Promise<void>((resolve) => (releaseOld = resolve));
  const started = new Promise<void>((resolve) => (oldStarted = resolve));
  const keys: string[] = [];
  let posts = 0;
  server.use(
    http.get("*/api/v1/admin/categories", () =>
      HttpResponse.json({
        status: true,
        message: "",
        data: [],
        pagination: { ...pagination, total: 0 },
      }),
    ),
    http.post("*/api/v1/admin/categories", async ({ request }) => {
      posts++;
      keys.push(request.headers.get("Idempotency-Key") ?? "");
      if (posts === 1) {
        oldStarted();
        await oldGate;
        return HttpResponse.json(
          {
            status: true,
            message: "",
            data: {
              id: "9001",
              parent_id: null,
              name_ar: "فئة",
              name_en: "Old",
              regulatory_class: null,
              active: false,
              version: 1,
            },
          },
          {
            status: 201,
            headers: {
              ETag: '"category-9001-v1"',
              Location: "/api/v1/admin/categories/9001",
            },
          },
        );
      }
      if (posts === 2) return HttpResponse.error();
      return HttpResponse.json(
        {
          status: true,
          message: "",
          data: {
            id: "9002",
            parent_id: null,
            name_ar: "فئة",
            name_en: "New",
            regulatory_class: null,
            active: false,
            version: 1,
          },
        },
        {
          status: 201,
          headers: {
            ETag: '"category-9002-v1"',
            Location: "/api/v1/admin/categories/9002",
          },
        },
      );
    }),
  );
  const client = new QueryClient({
    defaultOptions: { queries: { retry: false } },
  });
  const access = {
    read_operations: ["F02-API-007"],
    write_operations: ["F02-API-009"],
  };
  const view = render(
    <QueryClientProvider client={client}>
      <DraftCatalog access={access} scope="late-owner:session-a" />
    </QueryClientProvider>,
  );
  await openCreateForm("New category");
  fireEvent.change(screen.getByLabelText("Arabic name"), {
    target: { value: "فئة" },
  });
  fireEvent.change(screen.getByLabelText("English name"), {
    target: { value: "Old" },
  });
  fireEvent.click(screen.getByRole("button", { name: "Save category" }));
  await started;
  clearDraftCatalogIntents("late-owner"); // IdentityPanel's explicit logout discard.
  view.rerender(
    <QueryClientProvider client={client}>
      <DraftCatalog access={access} scope="late-owner:session-b" />
    </QueryClientProvider>,
  );
  await openCreateForm("New category");
  fireEvent.change(screen.getByLabelText("Arabic name"), {
    target: { value: "فئة" },
  });
  fireEvent.change(screen.getByLabelText("English name"), {
    target: { value: "New" },
  });
  fireEvent.click(screen.getByRole("button", { name: "Save category" }));
  expect(
    await screen.findByRole("button", { name: "Retry exact create" }),
  ).toBeTruthy();
  const newKey = keys[1];
  releaseOld();
  await waitFor(() =>
    expect(
      screen.getByRole("button", { name: "Retry exact create" }),
    ).toBeTruthy(),
  );
  fireEvent.click(screen.getByRole("button", { name: "Retry exact create" }));
  await screen.findByText("Created.");
  expect(posts).toBe(3);
  expect(keys[2]).toBe(newKey);
  expect(keys[0]).not.toBe(newKey);
});

it("keeps dirty category edits on 412 and explicitly reloads a fresh ETag before reapplying", async () => {
  cleanup();
  await localization.changeLanguage("en");
  let detailReads = 0;
  const patchRequests: Array<{ etag: string | null; body: unknown }> = [];
  const detail = (name: string, version: number) => ({
    status: true,
    message: "",
    data: {
      id: "1",
      parent_id: null,
      name_ar: "الفئة",
      name_en: name,
      regulatory_class: null,
      active: false,
      version,
    },
  });
  server.use(
    http.get("*/api/v1/admin/categories", () =>
      HttpResponse.json({
        status: true,
        message: "",
        data: [
          {
            id: "1",
            parent_id: null,
            name_ar: "الفئة",
            name_en: "Original",
            regulatory_class: null,
            active: false,
            version: 1,
          },
        ],
        pagination,
      }),
    ),
    http.get("*/api/v1/admin/categories/1", () => {
      detailReads++;
      return HttpResponse.json(
        detail(
          detailReads === 1 ? "Original" : "Changed elsewhere",
          detailReads === 1 ? 1 : 2,
        ),
        { headers: { ETag: `"category-1-v${detailReads}"` } },
      );
    }),
    http.patch("*/api/v1/admin/categories/1", async ({ request }) => {
      patchRequests.push({
        etag: request.headers.get("If-Match"),
        body: await request.json(),
      });
      if (patchRequests.length === 1)
        return HttpResponse.json(
          {
            status: false,
            message: "Conflict",
            code: "VERSION_CONFLICT",
            data: null,
          },
          { status: 412 },
        );
      return HttpResponse.json(detail("Unsaved draft reapply", 3), {
        headers: { ETag: '"category-1-v3"' },
      });
    }),
    http.get("*/api/v1/admin/skus", () =>
      HttpResponse.json({
        status: true,
        message: "",
        data: [],
        pagination: { ...pagination, total: 0 },
      }),
    ),
  );
  const client = new QueryClient({
    defaultOptions: { queries: { retry: false } },
  });
  render(
    <QueryClientProvider client={client}>
      <DraftCatalog
        access={{
          read_operations: ["F02-API-007", "F02-API-008"],
          write_operations: ["F02-API-010"],
        }}
        scope="conflict-test:session"
      />
    </QueryClientProvider>,
  );
  fireEvent.click(await screen.findByRole("button", { name: "Edit" }));
  const name = await screen.findByLabelText("English name");
  fireEvent.change(name, { target: { value: "Unsaved draft reapply" } });
  fireEvent.click(screen.getByRole("button", { name: "Save category" }));
  expect(await screen.findByText(/record changed/i)).toBeTruthy();
  expect(
    (screen.getByLabelText("English name") as HTMLInputElement).value,
  ).toBe("Unsaved draft reapply");
  fireEvent.click(
    screen.getByRole("button", { name: "Reload latest version" }),
  );
  await waitFor(() => expect(detailReads).toBe(2));
  expect(
    (screen.getByLabelText("English name") as HTMLInputElement).value,
  ).toBe("Unsaved draft reapply");
  fireEvent.click(screen.getByRole("button", { name: "Save category" }));
  await waitFor(() => expect(patchRequests.length).toBe(2));
  expect(patchRequests.map((request) => request.etag)).toEqual([
    '"category-1-v1"',
    '"category-1-v2"',
  ]);
  expect(patchRequests[1].body).toMatchObject({
    name_en: "Unsaved draft reapply",
  });
  expect(await screen.findByText("Saved.")).toBeTruthy();
});

it("ignores an older category detail response after a faster selection", async () => {
  cleanup();
  await localization.changeLanguage("en");
  let finishOlder!: () => void;
  let olderStarted = false;
  const older = new Promise<void>((resolve) => {
    finishOlder = resolve;
  });
  const item = (id: string, name: string) => ({
    status: true,
    message: "",
    data: {
      id,
      parent_id: null,
      name_ar: "الفئة",
      name_en: name,
      regulatory_class: null,
      active: false,
      version: 1,
    },
  });
  server.use(
    http.get("*/api/v1/admin/categories", () =>
      HttpResponse.json({
        status: true,
        message: "",
        data: [
          {
            id: "1",
            parent_id: null,
            name_ar: "الأولى",
            name_en: "First",
            regulatory_class: null,
            active: false,
            version: 1,
          },
          {
            id: "2",
            parent_id: null,
            name_ar: "الثانية",
            name_en: "Second",
            regulatory_class: null,
            active: false,
            version: 1,
          },
        ],
        pagination: { ...pagination, total: 2 },
      }),
    ),
    http.get("*/api/v1/admin/categories/1", async () => {
      olderStarted = true;
      await older;
      return HttpResponse.json(item("1", "Older detail"), {
        headers: { ETag: '"category-1-v1"' },
      });
    }),
    http.get("*/api/v1/admin/categories/2", () =>
      HttpResponse.json(item("2", "Newer detail"), {
        headers: { ETag: '"category-2-v1"' },
      }),
    ),
    http.get("*/api/v1/admin/skus", () =>
      HttpResponse.json({
        status: true,
        message: "",
        data: [],
        pagination: { ...pagination, total: 0 },
      }),
    ),
  );
  const client = new QueryClient({
    defaultOptions: { queries: { retry: false } },
  });
  render(
    <QueryClientProvider client={client}>
      <DraftCatalog
        access={{
          read_operations: ["F02-API-007", "F02-API-008"],
          write_operations: ["F02-API-010"],
        }}
        scope="ordering-test:session"
      />
    </QueryClientProvider>,
  );
  await screen.findByText("First", { selector: "tbody td" });
  const editButtons = screen.getAllByRole("button", { name: "Edit" });
  fireEvent.click(editButtons[0]);
  await waitFor(() => expect(olderStarted).toBe(true));
  fireEvent.click(editButtons[1]);
  expect(
    ((await screen.findByLabelText("English name")) as HTMLInputElement).value,
  ).toBe("Newer detail");
  finishOlder();
  await new Promise((resolve) => setTimeout(resolve, 0));
  expect(
    (screen.getByLabelText("English name") as HTMLInputElement).value,
  ).toBe("Newer detail");
});

it("fences a pending detail when the authenticated session scope changes", async () => {
  cleanup();
  await localization.changeLanguage("en");
  let releaseDetail!: () => void;
  let announceDetail!: () => void;
  const detailStarted = new Promise<void>((resolve) => {
    announceDetail = resolve;
  });
  const detailHeld = new Promise<void>((resolve) => {
    releaseDetail = resolve;
  });
  server.use(
    http.get("*/api/v1/admin/categories", () =>
      HttpResponse.json({
        status: true,
        message: "",
        data: [
          {
            id: "1",
            parent_id: null,
            name_ar: "فئة",
            name_en: "Category",
            regulatory_class: null,
            active: false,
            version: 1,
          },
        ],
        pagination,
      }),
    ),
    http.get("*/api/v1/admin/skus", () =>
      HttpResponse.json({
        status: true,
        message: "",
        data: [],
        pagination: { ...pagination, total: 0 },
      }),
    ),
    http.get("*/api/v1/admin/categories/1", async () => {
      announceDetail();
      await detailHeld;
      return HttpResponse.json(
        {
          status: true,
          message: "",
          data: {
            id: "1",
            parent_id: null,
            name_ar: "فئة",
            name_en: "Category from old session",
            regulatory_class: null,
            active: false,
            version: 1,
          },
        },
        { headers: { ETag: '"category-1-v1"' } },
      );
    }),
  );
  const client = new QueryClient({
    defaultOptions: { queries: { retry: false } },
  });
  const renderCatalog = (scope: string) => (
    <QueryClientProvider client={client}>
      <DraftCatalog
        access={{
          read_operations: ["F02-API-007", "F02-API-008"],
          write_operations: [],
        }}
        scope={scope}
      />
    </QueryClientProvider>
  );
  const view = render(renderCatalog("principal-a:session-a"));
  fireEvent.click(await screen.findByRole("button", { name: "View" }));
  await detailStarted;
  view.rerender(renderCatalog("principal-b:session-b"));
  releaseDetail();
  await screen.findByRole("button", { name: "View" });
  expect(screen.queryByText("Category from old session")).toBeNull();
  expect(screen.queryByText("Category details")).toBeNull();
});

it("clears a pending edit when write capability drops while retaining normal-MFA read access", async () => {
  cleanup();
  await localization.changeLanguage("en");
  let finishDetail!: () => void;
  const delayed = new Promise<void>((resolve) => {
    finishDetail = resolve;
  });
  let detailStarted = false;
  server.use(
    http.get("*/api/v1/admin/categories", () =>
      HttpResponse.json({
        status: true,
        message: "",
        data: [
          {
            id: "1",
            parent_id: null,
            name_ar: "فئة",
            name_en: "Readable",
            regulatory_class: null,
            active: false,
            version: 1,
          },
        ],
        pagination,
      }),
    ),
    http.get("*/api/v1/admin/categories/1", async () => {
      detailStarted = true;
      await delayed;
      return HttpResponse.json(
        {
          status: true,
          message: "",
          data: {
            id: "1",
            parent_id: null,
            name_ar: "فئة",
            name_en: "Late protected detail",
            regulatory_class: null,
            active: false,
            version: 1,
          },
        },
        { headers: { ETag: '"category-1-v1"' } },
      );
    }),
    http.get("*/api/v1/admin/skus", () =>
      HttpResponse.json({
        status: true,
        message: "",
        data: [],
        pagination: { ...pagination, total: 0 },
      }),
    ),
  );
  const client = new QueryClient({
    defaultOptions: { queries: { retry: false } },
  });
  const initialAccess = {
    read_operations: ["F02-API-007", "F02-API-008"],
    write_operations: ["F02-API-010"],
  };
  const view = render(
    <QueryClientProvider client={client}>
      <DraftCatalog access={initialAccess} scope="mfa-test:session" />
    </QueryClientProvider>,
  );
  await screen.findByText("Readable", { selector: "tbody td" });
  fireEvent.click(screen.getByRole("button", { name: "Edit" }));
  await waitFor(() => expect(detailStarted).toBe(true));
  view.rerender(
    <QueryClientProvider client={client}>
      <DraftCatalog
        access={{
          read_operations: ["F02-API-007", "F02-API-008"],
          write_operations: [],
        }}
        scope="mfa-test:session"
      />
    </QueryClientProvider>,
  );
  finishDetail();
  await screen.findByRole("button", { name: "View" });
  expect(screen.queryByLabelText("English name")).toBeNull();
  fireEvent.click(screen.getByRole("button", { name: "View" }));
  expect(await screen.findByText(/Category details/i)).toBeTruthy();
  expect(screen.queryByRole("button", { name: "Save category" })).toBeNull();
});

it("creates an SKU once through the shared transport with a strict normalized body and idempotency headers", async () => {
  cleanup();
  await localization.changeLanguage("en");
  const opaque = "01ARZ3NDEKTSV4RRFFQ69G5FAV";
  let postCount = 0;
  let received:
    { key: string | null; body: unknown; method: string } | undefined;
  let responseHeaders: Headers | undefined;
  server.use(
    http.get("*/api/v1/admin/categories", () =>
      HttpResponse.json({
        status: true,
        message: "",
        data: [
          {
            id: "1",
            parent_id: null,
            name_ar: "فئة",
            name_en: "Category",
            regulatory_class: null,
            active: false,
            version: 1,
          },
        ],
        pagination,
      }),
    ),
    http.get("*/api/v1/admin/categories/1", () =>
      HttpResponse.json(
        {
          status: true,
          message: "",
          data: {
            id: "1",
            parent_id: null,
            name_ar: "فئة",
            name_en: "Category",
            regulatory_class: null,
            active: false,
            version: 1,
          },
        },
        { headers: { ETag: '"category-1-v1"' } },
      ),
    ),
    http.get("*/api/v1/admin/skus", () =>
      HttpResponse.json({
        status: true,
        message: "",
        data: [],
        pagination: { ...pagination, total: 0 },
      }),
    ),
    http.post("*/api/v1/admin/skus", async ({ request }) => {
      postCount++;
      received = {
        key: request.headers.get("Idempotency-Key"),
        body: await request.json(),
        method: request.method,
      };
      await new Promise((resolve) => setTimeout(resolve, 20));
      responseHeaders = new Headers({
        Location: `/api/v1/admin/skus/${opaque}`,
        ETag: `"sku-${opaque}-v1"`,
      });
      return HttpResponse.json(
        {
          status: true,
          message: "",
          data: {
            id: opaque,
            sku_code: "DNT-NEW",
            category_id: "1",
            product_group_id: null,
            option_values: [],
            name_ar: "أداة",
            name_en: "New tool",
            description_ar: null,
            description_en: null,
            brand: null,
            shade: null,
            pack_variant: "Single",
            pack_units: null,
            tracking_mode: "batch",
            expiry_required: true,
            min_remaining_days: null,
            low_stock_threshold: null,
            near_expiry_days: null,
            publication_status: "draft",
            current_price: null,
            currency: "EGP",
            version: 1,
            images: [],
            documents: [],
          },
        },
        { status: 201, headers: responseHeaders },
      );
    }),
  );
  const client = new QueryClient({
    defaultOptions: { queries: { retry: false } },
  });
  render(
    <QueryClientProvider client={client}>
      <DraftCatalog
        access={{
          read_operations: ["F02-API-007", "F02-API-011"],
          write_operations: ["F02-API-013"],
        }}
        scope="sku-create-test:session"
      />
    </QueryClientProvider>,
  );
  await openCreateForm("New draft SKU");
  await waitFor(() =>
    expect(
      screen.getByLabelText("SKU category").querySelector('option[value="1"]'),
    ).not.toBeNull(),
  );
  fireEvent.change(screen.getByLabelText("SKU code"), {
    target: { value: "DNT-NEW" },
  });
  fireEvent.change(screen.getByRole("combobox", { name: "SKU category" }), {
    target: { value: "1" },
  });
  await openCreateForm("New category");
  fireEvent.change(screen.getByLabelText("Arabic name"), {
    target: { value: "أداة" },
  });
  fireEvent.change(screen.getByLabelText("English name"), {
    target: { value: "New tool" },
  });
  fireEvent.change(screen.getByLabelText("Pack variant"), {
    target: { value: "Single" },
  });
  // The group is a field the schema always had and the form never exposed; it goes out as an id, and an empty
  // box goes out as null rather than being left out.
  fireEvent.change(screen.getByLabelText("Product group id"), {
    target: { value: "12" },
  });
  const submit = screen.getByRole("button", { name: "Save SKU" });
  fireEvent.click(submit);
  fireEvent.click(submit);
  await waitFor(() => expect(postCount).toBe(1));
  expect(received?.method).toBe("POST");
  expect(received?.key).toMatch(
    /^[0-9a-f]{8}-[0-9a-f]{4}-4[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/i,
  );
  expect(received?.body).toEqual({
    sku_code: "DNT-NEW",
    category_id: "1",
    name_ar: "أداة",
    name_en: "New tool",
    description_ar: null,
    description_en: null,
    brand: null,
    shade: null,
    product_group_id: "12",
    pack_variant: "Single",
    pack_units: null,
    tracking_mode: "batch",
    expiry_required: true,
    min_remaining_days: null,
    low_stock_threshold: null,
    near_expiry_days: null,
  });
  expect(responseHeaders?.get("Location")).toBe(`/api/v1/admin/skus/${opaque}`);
  expect(responseHeaders?.get("ETag")).toBe(`"sku-${opaque}-v1"`);
  expect(await screen.findByText("Saved.")).toBeTruthy();
});

it("edits only a draft SKU with the detail ETag through the shared PATCH transport", async () => {
  cleanup();
  await localization.changeLanguage("en");
  const opaque = "01ARZ3NDEKTSV4RRFFQ69G5FAV";
  const sku = {
    id: opaque,
    sku_code: "DNT-EDIT",
    category_id: "1",
    product_group_id: null,
    option_values: [],
    name_ar: "أداة",
    name_en: "Original tool",
    description_ar: null,
    description_en: null,
    brand: null,
    shade: null,
    pack_variant: "Single",
    pack_units: null,
    tracking_mode: "batch",
    expiry_required: true,
    min_remaining_days: null,
    low_stock_threshold: 0,
    near_expiry_days: null,
    publication_status: "draft",
    current_price: null,
    currency: "EGP",
    version: 1,
    images: [],
    documents: [],
  };
  let patchRequest:
    { etag: string | null; body: Record<string, unknown> } | undefined;
  let detailRequestCount = 0;
  server.use(
    http.get("*/api/v1/admin/categories", ({ request }) =>
      HttpResponse.json({
        status: true,
        message: "",
        data:
          new URL(request.url).searchParams.get("per_page") === "100"
            ? []
            : [
                {
                  id: "1",
                  parent_id: null,
                  name_ar: "فئة",
                  name_en: "Category",
                  regulatory_class: null,
                  active: false,
                  version: 1,
                },
              ],
        pagination,
      }),
    ),
    http.get("*/api/v1/admin/categories/1", () =>
      HttpResponse.json(
        {
          status: true,
          message: "",
          data: {
            id: "1",
            parent_id: null,
            name_ar: "فئة",
            name_en: "Category",
            regulatory_class: null,
            active: false,
            version: 1,
          },
        },
        { headers: { ETag: '"category-1-v1"' } },
      ),
    ),
    http.get("*/api/v1/admin/skus", () =>
      HttpResponse.json({
        status: true,
        message: "",
        data: [sku],
        pagination,
      }),
    ),
    http.get(/\/api\/v1\/admin\/skus\/[^/]+$/, () => {
      detailRequestCount++;
      return HttpResponse.json(
        { status: true, message: "", data: sku },
        { headers: { ETag: '"sku-01ARZ3NDEKTSV4RRFFQ69G5FAV-v1"' } },
      );
    }),
    http.patch(/\/api\/v1\/admin\/skus\/[^/]+$/, async ({ request }) => {
      patchRequest = {
        etag: request.headers.get("If-Match"),
        body: (await request.json()) as Record<string, unknown>,
      };
      return HttpResponse.json(
        {
          status: true,
          message: "",
          data: { ...sku, name_en: "Updated tool", version: 2 },
        },
        { headers: { ETag: '"sku-01ARZ3NDEKTSV4RRFFQ69G5FAV-v2"' } },
      );
    }),
  );
  const client = new QueryClient({
    defaultOptions: { queries: { retry: false } },
  });
  render(
    <QueryClientProvider client={client}>
      <DraftCatalog
        access={{
          read_operations: [
            "F02-API-007",
            "F02-API-008",
            "F02-API-011",
            "F02-API-012",
          ],
          write_operations: ["F02-API-014"],
        }}
        scope="sku-edit-test:session"
      />
    </QueryClientProvider>,
  );
  fireEvent.click(await screen.findByRole("button", { name: "Edit" }));
  await waitFor(() => expect(detailRequestCount).toBe(1));
  expect(await screen.findByText("Edit draft SKU")).toBeTruthy();
  await openCreateForm("New draft SKU");
  await waitFor(() =>
    expect(
      (screen.getByLabelText("SKU category") as HTMLSelectElement).value,
    ).toBe("1"),
  );
  expect(
    screen.getByLabelText("SKU category").querySelector('option[value="1"]')
      ?.textContent,
  ).toBe("Category");
  fireEvent.change(screen.getByLabelText("English name"), {
    target: { value: "Updated tool" },
  });
  fireEvent.click(screen.getByRole("button", { name: "Save SKU" }));
  await waitFor(() => expect(patchRequest).toBeDefined());
  expect(patchRequest?.etag).toBe('"sku-01ARZ3NDEKTSV4RRFFQ69G5FAV-v1"');
  expect(patchRequest?.body).toEqual({ name_en: "Updated tool" });
  expect(await screen.findByText("Saved.")).toBeTruthy();
});

it("renders the catalog's Arabic search, empty and keyboard-accessible controls", async () => {
  cleanup();
  await localization.changeLanguage("ar");
  server.use(
    http.get("*/api/v1/admin/categories", () =>
      HttpResponse.json({
        status: true,
        message: "",
        data: [],
        pagination: { ...pagination, total: 0 },
      }),
    ),
  );
  const client = new QueryClient({
    defaultOptions: { queries: { retry: false } },
  });
  render(
    <QueryClientProvider client={client}>
      <DraftCatalog
        access={{ read_operations: ["F02-API-007"], write_operations: [] }}
        scope="arabic-view:session"
      />
    </QueryClientProvider>,
  );
  expect(await screen.findByRole("heading", { name: "الفئات" })).toBeTruthy();
  const search = screen.getByLabelText("البحث في الفئات");
  expect(search.getAttribute("aria-label")).toBe("البحث في الفئات");
  expect(await screen.findByText("لا توجد فئات.")).toBeTruthy();
});

it("rebases category dirty fields and controlled parent after 412 without overwriting untouched server fields", async () => {
  cleanup();
  await localization.changeLanguage("en");
  const category = (
    version: number,
    values: Partial<Record<string, unknown>> = {},
  ) => ({
    id: "1",
    parent_id: null,
    name_ar: "Original Arabic",
    name_en: "Original English",
    regulatory_class: null,
    active: false,
    version,
    ...values,
  });
  const options = [
    category(1),
    category(1, { id: "2", parent_id: null, name_en: "Server parent" }),
    category(1, { id: "3", parent_id: null, name_en: "User parent" }),
  ];
  let detailReads = 0;
  const patches: Array<{ etag: string | null; body: unknown }> = [];
  server.use(
    http.get("*/api/v1/admin/categories", ({ request }) => {
      const all = new URL(request.url).searchParams.get("per_page") === "100";
      return HttpResponse.json({
        status: true,
        message: "",
        data: all ? options : [category(1)],
        pagination: {
          ...pagination,
          total: all ? 3 : 1,
          per_page: all ? 100 : 20,
        },
      });
    }),
    http.get("*/api/v1/admin/categories/2", () =>
      HttpResponse.json(
        { status: true, message: "", data: options[1] },
        { headers: { ETag: '"category-2-v1"' } },
      ),
    ),
    http.get("*/api/v1/admin/categories/3", () =>
      HttpResponse.json(
        { status: true, message: "", data: options[2] },
        { headers: { ETag: '"category-3-v1"' } },
      ),
    ),
    http.get("*/api/v1/admin/categories/1", () => {
      detailReads++;
      return HttpResponse.json(
        {
          status: true,
          message: "",
          data:
            detailReads === 1
              ? category(1)
              : category(2, {
                  parent_id: "2",
                  name_ar: "Latest Arabic",
                  name_en: "Original English",
                  active: true,
                }),
        },
        { headers: { ETag: `"category-1-v${detailReads}"` } },
      );
    }),
    http.get("*/api/v1/admin/skus", () =>
      HttpResponse.json({
        status: true,
        message: "",
        data: [],
        pagination: { ...pagination, total: 0 },
      }),
    ),
    http.patch("*/api/v1/admin/categories/1", async ({ request }) => {
      patches.push({
        etag: request.headers.get("If-Match"),
        body: await request.json(),
      });
      if (patches.length === 1)
        return HttpResponse.json(
          {
            status: false,
            message: "Conflict",
            code: "VERSION_CONFLICT",
            data: null,
          },
          { status: 412 },
        );
      return HttpResponse.json(
        { status: true, message: "", data: category(3) },
        { headers: { ETag: '"category-1-v3"' } },
      );
    }),
  );
  render(
    <QueryClientProvider
      client={
        new QueryClient({ defaultOptions: { queries: { retry: false } } })
      }
    >
      <DraftCatalog
        access={{
          read_operations: ["F02-API-007", "F02-API-008"],
          write_operations: ["F02-API-010"],
        }}
        scope="category-rebase:session"
      />
    </QueryClientProvider>,
  );
  fireEvent.click(await screen.findByRole("button", { name: "Edit" }));
  fireEvent.change(await screen.findByLabelText("English name"), {
    target: { value: "User edit" },
  });
  fireEvent.change(screen.getByLabelText("Parent category"), {
    target: { value: "3" },
  });
  const saveCategory = screen.getByRole("button", {
    name: "Save category",
  }) as HTMLButtonElement;
  await waitFor(() => expect(saveCategory.disabled).toBe(false));
  fireEvent.click(saveCategory);
  expect(await screen.findByText(/record changed/i)).toBeTruthy();
  expect(patches).toEqual([
    { etag: '"category-1-v1"', body: { name_en: "User edit", parent_id: "3" } },
  ]);
  fireEvent.click(
    screen.getByRole("button", { name: "Reload latest version" }),
  );
  await waitFor(() => expect(detailReads).toBe(2));
  expect(
    (screen.getByLabelText("English name") as HTMLInputElement).value,
  ).toBe("User edit");
  expect((screen.getByLabelText("Arabic name") as HTMLInputElement).value).toBe(
    "Latest Arabic",
  );
  expect(
    (screen.getByLabelText("Parent category") as HTMLSelectElement).value,
  ).toBe("3");
  expect(
    (screen.getByLabelText("Internal active") as HTMLInputElement).checked,
  ).toBe(true);
  expect(patches).toHaveLength(1);
  const rebasedSaveCategory = screen.getByRole("button", {
    name: "Save category",
  }) as HTMLButtonElement;
  await waitFor(() => expect(rebasedSaveCategory.disabled).toBe(false));
  fireEvent.click(rebasedSaveCategory);
  await waitFor(() => expect(patches).toHaveLength(2));
  expect(patches[1]).toEqual({
    etag: '"category-1-v2"',
    body: { name_en: "User edit", parent_id: "3" },
  });
});

it("rebases SKU dirty category and text edits over the latest draft and sends only those fields with fresh ETag", async () => {
  cleanup();
  await localization.changeLanguage("en");
  const opaque = "01ARZ3NDEKTSV4RRFFQ69G5FAV";
  const categoryRow = (id: string, name: string) => ({
    id,
    parent_id: null,
    name_ar: name,
    name_en: name,
    regulatory_class: null,
    active: true,
    version: 1,
  });
  const sku = (
    version: number,
    values: Partial<Record<string, unknown>> = {},
  ) => ({
    id: opaque,
    sku_code: "REBASE-1",
    category_id: "1",
    product_group_id: null,
    option_values: [],
    name_ar: "Original Arabic",
    name_en: "Original English",
    description_ar: null,
    description_en: null,
    brand: "Original brand",
    shade: null,
    pack_variant: "Single",
    pack_units: null,
    tracking_mode: "untracked",
    expiry_required: false,
    min_remaining_days: null,
    low_stock_threshold: null,
    near_expiry_days: null,
    publication_status: "draft",
    current_price: null,
    currency: "EGP",
    version,
    images: [],
    documents: [],
    ...values,
  });
  let detailReads = 0;
  const patches: Array<{ etag: string | null; body: unknown }> = [];
  server.use(
    http.get("*/api/v1/admin/categories", ({ request }) => {
      const all = new URL(request.url).searchParams.get("per_page") === "100";
      return HttpResponse.json({
        status: true,
        message: "",
        data: all
          ? [
              categoryRow("1", "One"),
              categoryRow("2", "Two"),
              categoryRow("3", "Three"),
            ]
          : [],
        pagination: {
          ...pagination,
          total: all ? 3 : 0,
          per_page: all ? 100 : 20,
        },
      });
    }),
    http.get("*/api/v1/admin/categories/1", () =>
      HttpResponse.json(
        {
          status: true,
          message: "",
          data: categoryRow("1", "One"),
        },
        { headers: { ETag: '"category-1-v1"' } },
      ),
    ),
    http.get("*/api/v1/admin/categories/3", () =>
      HttpResponse.json(
        {
          status: true,
          message: "",
          data: categoryRow("3", "Three"),
        },
        { headers: { ETag: '"category-3-v1"' } },
      ),
    ),
    http.get("*/api/v1/admin/skus", () =>
      HttpResponse.json({
        status: true,
        message: "",
        data: [sku(1)],
        pagination,
      }),
    ),
    http.get(new RegExp(`/api/v1/admin/skus/${opaque}$`), () => {
      detailReads++;
      return HttpResponse.json(
        {
          status: true,
          message: "",
          data:
            detailReads === 1
              ? sku(1)
              : sku(2, {
                  category_id: "3",
                  name_ar: "Latest Arabic",
                  name_en: "Original English",
                  brand: "Latest brand",
                }),
        },
        { headers: { ETag: `"sku-${opaque}-v${detailReads}"` } },
      );
    }),
    http.patch(
      new RegExp(`/api/v1/admin/skus/${opaque}$`),
      async ({ request }) => {
        patches.push({
          etag: request.headers.get("If-Match"),
          body: await request.json(),
        });
        if (patches.length === 1)
          return HttpResponse.json(
            {
              status: false,
              message: "Conflict",
              code: "VERSION_CONFLICT",
              data: null,
            },
            { status: 412 },
          );
        return HttpResponse.json(
          {
            status: true,
            message: "",
            data: sku(3, { name_en: "User edit", category_id: "2" }),
          },
          { headers: { ETag: `"sku-${opaque}-v3"` } },
        );
      },
    ),
  );
  render(
    <QueryClientProvider
      client={
        new QueryClient({ defaultOptions: { queries: { retry: false } } })
      }
    >
      <DraftCatalog
        access={{
          read_operations: [
            "F02-API-007",
            "F02-API-008",
            "F02-API-011",
            "F02-API-012",
          ],
          write_operations: ["F02-API-014"],
        }}
        scope="sku-rebase:session"
      />
    </QueryClientProvider>,
  );
  fireEvent.click(await screen.findByRole("button", { name: "Edit" }));
  await screen.findByText("Edit draft SKU");
  fireEvent.change(await screen.findByLabelText("English name"), {
    target: { value: "User edit" },
  });
  await openCreateForm("New draft SKU");
  fireEvent.change(screen.getByLabelText("SKU category"), {
    target: { value: "2" },
  });
  fireEvent.click(screen.getByRole("button", { name: "Save SKU" }));
  expect(await screen.findByText(/record changed/i)).toBeTruthy();
  expect(patches).toEqual([
    {
      etag: `"sku-${opaque}-v1"`,
      body: { category_id: "2", name_en: "User edit" },
    },
  ]);
  fireEvent.click(
    screen.getByRole("button", { name: "Reload latest version" }),
  );
  await waitFor(() => expect(detailReads).toBe(2));
  expect(
    (screen.getByLabelText("English name") as HTMLInputElement).value,
  ).toBe("User edit");
  expect((screen.getByLabelText("Arabic name") as HTMLInputElement).value).toBe(
    "Latest Arabic",
  );
  expect((screen.getByLabelText("Brand") as HTMLInputElement).value).toBe(
    "Latest brand",
  );
  expect(
    (screen.getByLabelText("SKU category") as HTMLSelectElement).value,
  ).toBe("2");
  expect(patches).toHaveLength(1);
  const saveSku = screen.getByRole("button", {
    name: "Save SKU",
  }) as HTMLButtonElement;
  await waitFor(() => expect(saveSku.disabled).toBe(false));
  fireEvent.click(saveSku);
  await waitFor(() => expect(patches).toHaveLength(2));
  expect(patches[1]).toEqual({
    etag: `"sku-${opaque}-v2"`,
    body: { category_id: "2", name_en: "User edit" },
  });
});

it("preserves edits made while the post-media SKU refresh is pending", async () => {
  cleanup();
  await localization.changeLanguage("en");
  Object.defineProperty(document, "cookie", {
    configurable: true,
    value: "__Host-dental-admin-csrf=csrf-fixture",
  });
  const id = "01ARZ3NDEKTSV4RRFFQ69G5FAV";
  const categoryId = "70";
  const row = (
    version: number,
    brand: string | null,
    images: unknown[] = [],
  ) => ({
    id,
    sku_code: "ASYNC-REBASE",
    category_id: categoryId,
    product_group_id: null,
    option_values: [],
    name_ar: "صنف",
    name_en: "SKU",
    description_ar: null,
    description_en: null,
    brand,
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
    version,
    images,
    documents: [],
  });
  const category = {
    id: categoryId,
    parent_id: null,
    name_ar: "فئة",
    name_en: "Category",
    regulatory_class: null,
    active: false,
    version: 1,
  };
  let detailReads = 0;
  let releaseDetail!: () => void;
  let detailStarted!: () => void;
  const detailGate = new Promise<void>((resolve) => (releaseDetail = resolve));
  const detailSignal = new Promise<void>(
    (resolve) => (detailStarted = resolve),
  );
  const mutations: Array<{
    method: string;
    etag: string | null;
    body: unknown;
  }> = [];
  server.use(
    http.get("*/api/v1/admin/categories", () =>
      HttpResponse.json({
        status: true,
        message: "",
        data: [category],
        pagination,
      }),
    ),
    http.get(`*/api/v1/admin/categories/${categoryId}`, () =>
      HttpResponse.json(
        { status: true, message: "", data: category },
        { headers: { ETag: `"category-${categoryId}-v1"` } },
      ),
    ),
    http.get("*/api/v1/admin/skus", () =>
      HttpResponse.json({
        status: true,
        message: "",
        data: [row(1, null)],
        pagination,
      }),
    ),
    http.get(`*/api/v1/admin/skus/${id}`, async () => {
      detailReads++;
      if (detailReads > 1) {
        detailStarted();
        await detailGate;
        return HttpResponse.json(
          {
            status: true,
            message: "",
            data: row(2, "Remote edit", [
              {
                id: "93",
                alt_ar: null,
                alt_en: "Image",
                sort_order: 0,
                url: `/api/v1/admin/skus/${id}/media/93/preview`,
              },
            ]),
          },
          { headers: { ETag: `"sku-${id}-v2"` } },
        );
      }
      return HttpResponse.json(
        { status: true, message: "", data: row(1, null) },
        { headers: { ETag: `"sku-${id}-v1"` } },
      );
    }),
    http.post(`*/api/v1/admin/skus/${id}/media`, ({ request }) => {
      mutations.push({
        method: request.method,
        etag: request.headers.get("If-Match"),
        body: request.headers.get("Content-Type"),
      });
      return HttpResponse.json(
        {
          status: true,
          message: "",
          data: {
            id: "93",
            alt_ar: null,
            alt_en: "Image",
            sort_order: 0,
            url: `/api/v1/admin/skus/${id}/media/93/preview`,
          },
        },
        { status: 201, headers: { ETag: `"sku-${id}-v2"` } },
      );
    }),
    http.patch(`*/api/v1/admin/skus/${id}`, async ({ request }) => {
      mutations.push({
        method: request.method,
        etag: request.headers.get("If-Match"),
        body: await request.json(),
      });
      return HttpResponse.json(
        {
          status: true,
          message: "",
          data: row(3, "My edit", [
            {
              id: "93",
              alt_ar: null,
              alt_en: "Image",
              sort_order: 0,
              url: `/api/v1/admin/skus/${id}/media/93/preview`,
            },
          ]),
        },
        { headers: { ETag: `"sku-${id}-v3"` } },
      );
    }),
  );
  const client = new QueryClient({
    defaultOptions: { queries: { retry: false } },
  });
  render(
    <QueryClientProvider client={client}>
      <DraftCatalog
        scope="stageb-rebase:session"
        access={{
          read_operations: [
            "F02-API-007",
            "F02-API-008",
            "F02-API-011",
            "F02-API-012",
            "F02-API-026",
          ],
          write_operations: ["F02-API-014", "F02-API-020"],
        }}
      />
    </QueryClientProvider>,
  );
  fireEvent.click(await screen.findByRole("button", { name: "Edit" }));
  expect(await screen.findByLabelText("Brand")).toBeTruthy();
  fireEvent.change(screen.getByLabelText("Image file"), {
    target: {
      files: [new File(["media"], "image.png", { type: "image/png" })],
    },
  });
  fireEvent.click(screen.getByRole("button", { name: "Upload image" }));
  await detailSignal;
  fireEvent.change(screen.getByLabelText("Brand"), {
    target: { value: "My edit" },
  });
  releaseDetail();
  await waitFor(() =>
    expect((screen.getByLabelText("Brand") as HTMLInputElement).value).toBe(
      "My edit",
    ),
  );
  expect(detailReads).toBe(2);
  expect(mutations[0].etag).toBe(`"sku-${id}-v1"`);
  fireEvent.click(screen.getByRole("button", { name: "Save SKU" }));
  await screen.findByText("Saved.");
  expect(mutations[1]).toEqual({
    method: "PATCH",
    etag: `"sku-${id}-v2"`,
    body: { brand: "My edit" },
  });
});

it("does not send an empty category PATCH when edits are reverted", async () => {
  cleanup();
  await localization.changeLanguage("en");
  let patches = 0;
  server.use(
    http.get("*/api/v1/admin/categories", () =>
      HttpResponse.json({
        status: true,
        message: "",
        data: [
          {
            id: "1",
            parent_id: null,
            name_ar: "فئة",
            name_en: "Original",
            regulatory_class: null,
            active: false,
            version: 1,
          },
        ],
        pagination,
      }),
    ),
    http.get("*/api/v1/admin/categories/1", () =>
      HttpResponse.json(
        {
          status: true,
          message: "",
          data: {
            id: "1",
            parent_id: null,
            name_ar: "فئة",
            name_en: "Original",
            regulatory_class: null,
            active: false,
            version: 1,
          },
        },
        { headers: { ETag: '"category-1-v1"' } },
      ),
    ),
    http.get("*/api/v1/admin/skus", () =>
      HttpResponse.json({
        status: true,
        message: "",
        data: [],
        pagination: { ...pagination, total: 0 },
      }),
    ),
    http.patch("*/api/v1/admin/categories/1", () => {
      patches++;
      return HttpResponse.json({});
    }),
  );
  render(
    <QueryClientProvider
      client={
        new QueryClient({ defaultOptions: { queries: { retry: false } } })
      }
    >
      <DraftCatalog
        access={{
          read_operations: ["F02-API-007", "F02-API-008"],
          write_operations: ["F02-API-010"],
        }}
        scope="category-noop:session"
      />
    </QueryClientProvider>,
  );
  fireEvent.click(await screen.findByRole("button", { name: "Edit" }));
  const name = await screen.findByLabelText("English name");
  fireEvent.change(name, { target: { value: "Temporary" } });
  fireEvent.change(name, { target: { value: "Original" } });
  fireEvent.click(screen.getByRole("button", { name: "Save category" }));
  expect(await screen.findByText("No changes to save.")).toBeTruthy();
  expect(patches).toBe(0);
});

it("fences a committed create after list denial until revalidation, then isolates the new session", async () => {
  cleanup();
  await localization.changeLanguage("en");
  let categoryReads = 0;
  let releaseCreate!: () => void;
  let createStarted!: () => void;
  let releaseRevalidation!: (verified: boolean) => void;
  const createGate = new Promise<void>((resolve) => (releaseCreate = resolve));
  const revalidation = new Promise<boolean>(
    (resolve) => (releaseRevalidation = resolve),
  );
  const createStartedGate = new Promise<void>(
    (resolve) => (createStarted = resolve),
  );
  let posts = 0;
  let revalidations = 0;
  server.use(
    http.get("*/api/v1/admin/categories", ({ request }) => {
      if (new URL(request.url).searchParams.get("per_page") === "100")
        return HttpResponse.json({
          status: true,
          message: "",
          data: [],
          pagination: { ...pagination, total: 0, per_page: 100 },
        });
      categoryReads++;
      if (categoryReads === 2)
        return HttpResponse.json(
          { status: false, message: "Denied", code: "FORBIDDEN", data: null },
          { status: 403 },
        );
      return HttpResponse.json({
        status: true,
        message: "",
        data:
          categoryReads > 2
            ? [
                {
                  id: "88",
                  parent_id: null,
                  name_ar: "حفظ",
                  name_en: "Recovered session",
                  regulatory_class: null,
                  active: false,
                  version: 1,
                },
              ]
            : [],
        pagination: { ...pagination, total: categoryReads > 2 ? 1 : 0 },
      });
    }),
    http.get("*/api/v1/admin/skus", () =>
      HttpResponse.json({
        status: true,
        message: "",
        data: [],
        pagination: { ...pagination, total: 0 },
      }),
    ),
    http.post("*/api/v1/admin/categories", async ({ request }) => {
      posts++;
      await request.json();
      createStarted();
      await createGate;
      return HttpResponse.json(
        {
          status: true,
          message: "",
          data: {
            id: "99",
            parent_id: null,
            name_ar: "فئة",
            name_en: "Committed late",
            regulatory_class: null,
            active: false,
            version: 1,
          },
        },
        {
          status: 201,
          headers: {
            Location: "/api/v1/admin/categories/99",
            ETag: '"category-99-v1"',
          },
        },
      );
    }),
  );
  const client = new QueryClient({
    defaultOptions: { queries: { retry: false } },
  });
  const access = {
    read_operations: ["F02-API-007"],
    write_operations: ["F02-API-009"],
  };
  const view = render(
    <QueryClientProvider client={client}>
      <DraftCatalog
        access={access}
        scope="r14-owner:session-a"
        onAuthorizationFailure={() => {
          revalidations++;
          return revalidation;
        }}
      />
    </QueryClientProvider>,
  );
  await openCreateForm("New category");
  fireEvent.change(await screen.findByLabelText("Arabic name"), {
    target: { value: "فئة" },
  });
  fireEvent.change(screen.getByLabelText("English name"), {
    target: { value: "Committed late" },
  });
  fireEvent.click(screen.getByRole("button", { name: "Save category" }));
  await createStartedGate;
  await client.invalidateQueries({
    queryKey: ["catalog", "r14-owner:session-a"],
  });
  expect(
    await screen.findByText(
      "This action is not permitted for your current access.",
    ),
  ).toBeTruthy();
  expect(revalidations).toBe(1);
  expect(screen.queryByRole("button", { name: "Save category" })).toBeNull();
  releaseCreate();
  await waitFor(() => expect(posts).toBe(1));
  expect(screen.queryByText("Saved.")).toBeNull();
  expect(screen.queryByText("Created.")).toBeNull();
  expect(screen.queryByText("Committed late")).toBeNull();
  releaseRevalidation(false);
  view.rerender(
    <QueryClientProvider client={client}>
      <DraftCatalog
        access={access}
        scope="r14-owner:session-b"
        onAuthorizationFailure={async () => true}
      />
    </QueryClientProvider>,
  );
  await waitFor(() =>
    expect(screen.getAllByText("Recovered session").length).toBeGreaterThan(0),
  );
  expect(posts).toBe(1);
});

it("lists products as rows with a status badge, a price and an action, and opens the create form on request", async () => {
  cleanup();
  await localization.changeLanguage("en");
  const longName =
    "قفازات نيترا مقاس متوسط معقمة للاستخدام مرة واحدة في العيادات";
  const products = [
    {
      id: "01M9SEPKPFFJH6S75693X2BAAA",
      sku_code: "GLV-NIT-M-100",
      category_id: "1",
      product_group_id: null,
      option_values: [],
      name_ar: longName,
      name_en: "Nitrile gloves, medium",
      description_ar: null,
      description_en: null,
      brand: null,
      shade: null,
      pack_variant: "100 glove box",
      pack_units: 1,
      tracking_mode: "batch",
      expiry_required: true,
      min_remaining_days: 90,
      low_stock_threshold: 3,
      near_expiry_days: 2,
      publication_status: "draft",
      current_price: "185.00",
      currency: "EGP",
      version: 1,
      images: [],
      documents: [],
    },
    {
      id: "01M9SEPKPFFJH6S75693X2BAAB",
      sku_code: "SEALER-2ML",
      category_id: "1",
      product_group_id: null,
      option_values: [],
      name_ar: "سيلر قنوات",
      name_en: "Root canal sealer",
      description_ar: null,
      description_en: null,
      brand: null,
      shade: null,
      pack_variant: "2 ml tube",
      pack_units: 1,
      tracking_mode: "untracked",
      expiry_required: false,
      min_remaining_days: null,
      low_stock_threshold: null,
      near_expiry_days: null,
      publication_status: "published",
      current_price: null,
      currency: "EGP",
      version: 1,
      images: [],
      documents: [],
    },
  ];
  let detailReads = 0;
  server.use(
    http.get("*/api/v1/admin/categories", () =>
      HttpResponse.json({
        status: true,
        message: "",
        data: [
          {
            id: "1",
            parent_id: null,
            name_ar: "مستهلكات",
            name_en: "Consumables",
            regulatory_class: null,
            active: true,
            version: 1,
          },
        ],
        pagination: { ...pagination, total: 1 },
      }),
    ),
    http.get("*/api/v1/admin/skus", ({ request }) => {
      const params = new URL(request.url).searchParams;
      const status = params.get("publication_status");
      const rows = status
        ? products.filter((row) => row.publication_status === status)
        : products;
      return HttpResponse.json({
        status: true,
        message: "",
        data: rows,
        pagination: { ...pagination, total: rows.length },
      });
    }),
    // Each read carries its own ETag, so a second open is a read and not a 304 the counter never sees.
    http.get(`*/api/v1/admin/skus/${products[0].id}`, () => {
      detailReads++;
      return HttpResponse.json(
        { status: true, message: "", data: products[0] },
        { headers: { ETag: `"sku-rows-${detailReads}"` } },
      );
    }),
  );
  const client = new QueryClient({
    defaultOptions: { queries: { retry: false } },
  });
  const loadAvailability = vi.fn(async () => new Map<string, number>());
  render(
    <QueryClientProvider client={client}>
      <DraftCatalog
        access={{
          read_operations: ["F02-API-007", "F02-API-011", "F02-API-012"],
          write_operations: ["F02-API-009", "F02-API-013"],
        }}
        scope="rows:session"
        loadAvailability={loadAvailability}
      />
    </QueryClientProvider>,
  );

  await screen.findByText("GLV-NIT-M-100");
  // The three counts, from three counting reads rather than from the page of rows.
  await waitFor(() =>
    expect(document.querySelector(".admin-summary")?.textContent).toContain(
      "Drafts",
    ),
  );
  const summary = document.querySelector(".admin-summary") as HTMLElement;
  expect(summary.textContent).toContain("Drafts: 1");
  expect(summary.textContent).toContain("In review: 0");
  expect(summary.textContent).toContain("Published: 1");

  // A row carries the code, the name, a badge, the price and an action.
  const row = (await screen.findByText("GLV-NIT-M-100")).closest(
    "tr",
  ) as HTMLElement;
  expect(row.querySelectorAll("td")).toHaveLength(6);
  expect(row.textContent).toContain("Nitrile gloves, medium");
  expect(row.textContent).toContain("Draft");
  expect(row.textContent).toContain("185.00 EGP");
  expect(row.innerHTML).toContain("admin-badge-draft");
  expect(row.innerHTML).toContain("admin-table-action");
  // No stock read was granted here, so the quantity says nothing rather than zero, and the read never ran: a dash
  // that only means the loader returned nothing would look the same with the grant in place.
  expect(row.textContent).toContain("—");
  expect(loadAvailability).not.toHaveBeenCalled();

  const noPrice = (await screen.findByText("SEALER-2ML")).closest(
    "tr",
  ) as HTMLElement;
  expect(noPrice.textContent).toContain("No price");

  // The same row in Arabic, which is the language a long name has to fit in.
  await localization.changeLanguage("ar");
  const arabicRow = (await screen.findByText(longName)).closest(
    "tr",
  ) as HTMLElement;
  expect(arabicRow.querySelectorAll("td")).toHaveLength(6);
  expect(arabicRow.textContent).toContain("مسودة");
  await localization.changeLanguage("en");

  // The create form is behind a button, and the button comes back when it closes.
  expect(screen.queryByLabelText("SKU code")).toBeNull();
  fireEvent.click(screen.getByRole("button", { name: "New draft SKU" }));
  expect(await screen.findByLabelText("SKU code")).toBeTruthy();
  fireEvent.click(screen.getByRole("button", { name: "Cancel" }));
  await waitFor(() => expect(screen.queryByLabelText("SKU code")).toBeNull());
  expect(screen.getByRole("button", { name: "New draft SKU" })).toBeTruthy();

  // The row itself opens the product, because on a phone the action column is a scroll away. The spy is on the read
  // rather than on the requests reaching msw: without the guard the row's second read aborts the button's request
  // before it dispatches, so a request counter still sees one and the test could not fail.
  const skuReads = vi.spyOn(catalogApi, "sku");
  fireEvent.click(
    (await screen.findByText("GLV-NIT-M-100")).closest("tr") as HTMLElement,
  );
  await waitFor(() => expect(skuReads).toHaveBeenCalledTimes(1));
  // This grant reads details without editing them, so the product opens read-only.
  expect(await screen.findByText("SKU details")).toBeTruthy();
  fireEvent.click(screen.getByRole("button", { name: "Close details" }));
  await waitFor(() => expect(screen.queryByText("SKU details")).toBeNull());
  // Settled: a second read from the row would have been called by now.
  await new Promise((resolve) => setTimeout(resolve, 150));
  expect(skuReads).toHaveBeenCalledTimes(1);

  // The action button still opens it, and the row under it does not open it a second time.
  fireEvent.click(screen.getAllByRole("button", { name: "View" })[0]);
  await waitFor(() => expect(skuReads).toHaveBeenCalledTimes(2));
  await new Promise((resolve) => setTimeout(resolve, 150));
  expect(skuReads).toHaveBeenCalledTimes(2);
  skuReads.mockRestore();
});

const rowProduct = {
  id: "01M9SEPKPFFJH6S75693X2BAAA",
  sku_code: "GLV-NIT-M-100",
  category_id: "1",
  product_group_id: null,
  option_values: [],
  name_ar: "قفازات نيترا مقاس M",
  name_en: "Nitrile gloves, medium",
  description_ar: null,
  description_en: null,
  brand: null,
  shade: null,
  pack_variant: "100 glove box",
  pack_units: 1,
  tracking_mode: "batch" as const,
  expiry_required: true,
  min_remaining_days: 90,
  low_stock_threshold: 3,
  near_expiry_days: 2,
  publication_status: "draft",
  current_price: "185.00",
  currency: "EGP",
  version: 1,
  images: [],
  documents: [],
};

it("shows the quantity the server reports when the stock read is granted, and reads it once", async () => {
  cleanup();
  await localization.changeLanguage("en");
  const product = rowProduct;
  server.use(
    http.get("*/api/v1/admin/categories", () =>
      HttpResponse.json({
        status: true,
        message: "",
        data: [],
        pagination: { ...pagination, total: 0 },
      }),
    ),
    http.get("*/api/v1/admin/skus", ({ request }) => {
      const status = new URL(request.url).searchParams.get(
        "publication_status",
      );
      const rows =
        status === null || status === product.publication_status
          ? [product]
          : [];
      return HttpResponse.json({
        status: true,
        message: "",
        data: rows,
        pagination: { ...pagination, total: rows.length },
      });
    }),
  );
  const loadAvailability = vi.fn(async () => new Map([[product.id, 8]]));
  const client = new QueryClient({
    defaultOptions: { queries: { retry: false } },
  });
  render(
    <QueryClientProvider client={client}>
      <DraftCatalog
        access={{
          read_operations: ["F02-API-007", "F02-API-011", "F02-API-012"],
          write_operations: [],
        }}
        scope="rows:stock"
        stockRead
        loadAvailability={loadAvailability}
      />
    </QueryClientProvider>,
  );

  const row = (await screen.findByText("GLV-NIT-M-100")).closest(
    "tr",
  ) as HTMLElement;
  // The quantity column is the fifth cell, and it carries the server's number rather than a dash.
  await waitFor(() =>
    expect(row.querySelectorAll("td")[4].textContent).toBe("8"),
  );
  expect(loadAvailability).toHaveBeenCalledTimes(1);
  expect(row.textContent).not.toContain("—");
});

it("does not offer a click on a row the session cannot open", async () => {
  cleanup();
  await localization.changeLanguage("en");
  server.use(
    http.get("*/api/v1/admin/categories", () =>
      HttpResponse.json({
        status: true,
        message: "",
        data: [],
        pagination: { ...pagination, total: 0 },
      }),
    ),
    http.get("*/api/v1/admin/skus", ({ request }) => {
      const status = new URL(request.url).searchParams.get(
        "publication_status",
      );
      const rows =
        status === null || status === rowProduct.publication_status
          ? [rowProduct]
          : [];
      return HttpResponse.json({
        status: true,
        message: "",
        data: rows,
        pagination: { ...pagination, total: rows.length },
      });
    }),
  );
  const client = new QueryClient({
    defaultOptions: { queries: { retry: false } },
  });
  render(
    <QueryClientProvider client={client}>
      <DraftCatalog
        // The list read without the detail read: the rows are readable and cannot be opened.
        access={{
          read_operations: ["F02-API-007", "F02-API-011"],
          write_operations: [],
        }}
        scope="rows:no-detail"
      />
    </QueryClientProvider>,
  );

  const row = (await screen.findByText("GLV-NIT-M-100")).closest(
    "tr",
  ) as HTMLElement;
  // A pointer over a row whose click does nothing promises something that is not there.
  expect(row.className).not.toContain("admin-table-row-open");
  expect(row.querySelector(".admin-table-action")).toBeNull();
});

it("keeps the product save bar with the reader and says whether the form has unsaved changes", async () => {
  cleanup();
  await localization.changeLanguage("en");
  server.use(
    http.get("*/api/v1/admin/categories", () =>
      HttpResponse.json({
        status: true,
        message: "",
        data: [],
        pagination: { ...pagination, total: 0 },
      }),
    ),
    http.get("*/api/v1/admin/skus", ({ request }) => {
      const status = new URL(request.url).searchParams.get(
        "publication_status",
      );
      const rows =
        status === null || status === rowProduct.publication_status
          ? [rowProduct]
          : [];
      return HttpResponse.json({
        status: true,
        message: "",
        data: rows,
        pagination: { ...pagination, total: rows.length },
      });
    }),
    http.get(`*/api/v1/admin/skus/${rowProduct.id}`, () =>
      HttpResponse.json(
        { status: true, message: "", data: rowProduct },
        { headers: { ETag: '"sku-bar-1"' } },
      ),
    ),
  );
  const client = new QueryClient({
    defaultOptions: { queries: { retry: false } },
  });
  render(
    <QueryClientProvider client={client}>
      <DraftCatalog
        access={{
          read_operations: ["F02-API-007", "F02-API-011", "F02-API-012"],
          write_operations: ["F02-API-013", "F02-API-014"],
        }}
        scope="rows:bar"
      />
    </QueryClientProvider>,
  );

  stubInlineSaveAt("above");
  fireEvent.click(await screen.findByRole("button", { name: "Edit" }));
  const bar = await screen.findByRole("group", { name: "Product save bar" });
  // The bar commits the product fields and says so, so a reader never assumes it saved the sections below it.
  expect(bar.textContent).toContain("Every change in this form is saved");
  expect(bar.textContent).toContain(
    "Saves the product fields only. The axes, documents and images sections save with their own buttons.",
  );
  expect(bar.querySelector('button[type="submit"]')).not.toBeNull();

  fireEvent.change(screen.getByLabelText("SKU code"), {
    target: { value: "GLV-NIT-M-200" },
  });
  await waitFor(() =>
    expect(bar.textContent).toContain("Unsaved changes in this form"),
  );
});

it("shows no save bar while the form's own save pair is on screen", async () => {
  cleanup();
  await localization.changeLanguage("en");
  server.use(
    http.get("*/api/v1/admin/categories", () =>
      HttpResponse.json({
        status: true,
        message: "",
        data: [],
        pagination: { ...pagination, total: 0 },
      }),
    ),
    http.get("*/api/v1/admin/skus", ({ request }) => {
      const status = new URL(request.url).searchParams.get(
        "publication_status",
      );
      const rows =
        status === null || status === rowProduct.publication_status
          ? [rowProduct]
          : [];
      return HttpResponse.json({
        status: true,
        message: "",
        data: rows,
        pagination: { ...pagination, total: rows.length },
      });
    }),
    http.get(`*/api/v1/admin/skus/${rowProduct.id}`, () =>
      HttpResponse.json(
        { status: true, message: "", data: rowProduct },
        { headers: { ETag: '"sku-bar-2"' } },
      ),
    ),
  );
  const client = new QueryClient({
    defaultOptions: { queries: { retry: false } },
  });
  render(
    <QueryClientProvider client={client}>
      <DraftCatalog
        access={{
          read_operations: ["F02-API-007", "F02-API-011", "F02-API-012"],
          write_operations: ["F02-API-013", "F02-API-014"],
        }}
        scope="rows:bar-onscreen"
      />
    </QueryClientProvider>,
  );

  stubInlineSaveAt("in-view");
  fireEvent.click(await screen.findByRole("button", { name: "Edit" }));
  // Two identical save pairs on one screen is the ambiguity the bar exists to remove, so the pair in view wins.
  await screen.findByRole("button", { name: "Save SKU" });
  expect(screen.queryByRole("group", { name: "Product save bar" })).toBeNull();
});

it("shows no save bar before the reader has scrolled past the form's save pair", async () => {
  cleanup();
  await localization.changeLanguage("en");
  server.use(
    http.get("*/api/v1/admin/categories", () =>
      HttpResponse.json({
        status: true,
        message: "",
        data: [],
        pagination: { ...pagination, total: 0 },
      }),
    ),
    http.get("*/api/v1/admin/skus", ({ request }) => {
      const status = new URL(request.url).searchParams.get(
        "publication_status",
      );
      const rows =
        status === null || status === rowProduct.publication_status
          ? [rowProduct]
          : [];
      return HttpResponse.json({
        status: true,
        message: "",
        data: rows,
        pagination: { ...pagination, total: rows.length },
      });
    }),
    http.get(`*/api/v1/admin/skus/${rowProduct.id}`, () =>
      HttpResponse.json(
        { status: true, message: "", data: rowProduct },
        { headers: { ETag: '"sku-bar-3"' } },
      ),
    ),
  );
  const client = new QueryClient({
    defaultOptions: { queries: { retry: false } },
  });
  render(
    <QueryClientProvider client={client}>
      <DraftCatalog
        access={{
          read_operations: ["F02-API-007", "F02-API-011", "F02-API-012"],
          write_operations: ["F02-API-013", "F02-API-014"],
        }}
        scope="rows:bar-below"
      />
    </QueryClientProvider>,
  );

  stubInlineSaveAt("below");
  fireEvent.click(await screen.findByRole("button", { name: "Edit" }));
  await screen.findByRole("button", { name: "Save SKU" });
  // The action is still below the reader, so the form opens exactly as it did before this bar existed.
  expect(screen.queryByRole("group", { name: "Product save bar" })).toBeNull();
});

it("saves the form from the bar's own button, with one PATCH carrying the edit", async () => {
  cleanup();
  await localization.changeLanguage("en");
  const patches: { body: unknown; ifMatch: string | null }[] = [];
  server.use(
    http.get("*/api/v1/admin/categories", () =>
      HttpResponse.json({
        status: true,
        message: "",
        data: [],
        pagination: { ...pagination, total: 0 },
      }),
    ),
    http.get("*/api/v1/admin/skus", ({ request }) => {
      const status = new URL(request.url).searchParams.get(
        "publication_status",
      );
      const rows =
        status === null || status === rowProduct.publication_status
          ? [rowProduct]
          : [];
      return HttpResponse.json({
        status: true,
        message: "",
        data: rows,
        pagination: { ...pagination, total: rows.length },
      });
    }),
    http.get(`*/api/v1/admin/skus/${rowProduct.id}`, () =>
      HttpResponse.json(
        { status: true, message: "", data: rowProduct },
        { headers: { ETag: '"sku-bar-save-1"' } },
      ),
    ),
    http.patch(`*/api/v1/admin/skus/${rowProduct.id}`, async ({ request }) => {
      patches.push({
        body: await request.json(),
        ifMatch: request.headers.get("If-Match"),
      });
      return HttpResponse.json(
        {
          status: true,
          message: "",
          data: { ...rowProduct, sku_code: "GLV-NIT-M-200", version: 2 },
        },
        { headers: { ETag: '"sku-bar-save-2"' } },
      );
    }),
  );
  const client = new QueryClient({
    defaultOptions: { queries: { retry: false } },
  });
  render(
    <QueryClientProvider client={client}>
      <DraftCatalog
        access={{
          read_operations: ["F02-API-007", "F02-API-011", "F02-API-012"],
          write_operations: ["F02-API-013", "F02-API-014"],
        }}
        scope="rows:bar-save"
      />
    </QueryClientProvider>,
  );

  stubInlineSaveAt("above");
  fireEvent.click(await screen.findByRole("button", { name: "Edit" }));
  const bar = await screen.findByRole("group", { name: "Product save bar" });
  fireEvent.change(screen.getByLabelText("SKU code"), {
    target: { value: "GLV-NIT-M-200" },
  });
  await waitFor(() =>
    expect(bar.textContent).toContain("Unsaved changes in this form"),
  );

  // The bar stands outside the form, so this only works because the button names the form it submits.
  fireEvent.click(
    within(bar).getByRole("button", { name: "Save SKU from the bar" }),
  );
  await waitFor(() => expect(patches).toHaveLength(1));
  expect(patches[0].body).toEqual({ sku_code: "GLV-NIT-M-200" });
  expect(patches[0].ifMatch).toBe('"sku-bar-save-1"');
});

it("takes the bar away with the form it belonged to", async () => {
  cleanup();
  await localization.changeLanguage("en");
  server.use(
    http.get("*/api/v1/admin/categories", () =>
      HttpResponse.json({
        status: true,
        message: "",
        data: [],
        pagination: { ...pagination, total: 0 },
      }),
    ),
    http.get("*/api/v1/admin/skus", ({ request }) => {
      const status = new URL(request.url).searchParams.get(
        "publication_status",
      );
      const rows =
        status === null || status === rowProduct.publication_status
          ? [rowProduct]
          : [];
      return HttpResponse.json({
        status: true,
        message: "",
        data: rows,
        pagination: { ...pagination, total: rows.length },
      });
    }),
    http.get(`*/api/v1/admin/skus/${rowProduct.id}`, () =>
      HttpResponse.json(
        { status: true, message: "", data: rowProduct },
        { headers: { ETag: '"sku-bar-close-1"' } },
      ),
    ),
  );
  const client = new QueryClient({
    defaultOptions: { queries: { retry: false } },
  });
  render(
    <QueryClientProvider client={client}>
      <DraftCatalog
        access={{
          read_operations: ["F02-API-007", "F02-API-011", "F02-API-012"],
          write_operations: ["F02-API-013", "F02-API-014"],
        }}
        scope="rows:bar-close"
      />
    </QueryClientProvider>,
  );

  stubInlineSaveAt("above");
  fireEvent.click(await screen.findByRole("button", { name: "Edit" }));
  const bar = await screen.findByRole("group", { name: "Product save bar" });
  fireEvent.click(
    within(bar).getByRole("button", { name: "Cancel from the bar" }),
  );
  // The form is gone, so a bar offering to save it would be offering nothing.
  await waitFor(() =>
    expect(
      screen.queryByRole("group", { name: "Product save bar" }),
    ).toBeNull(),
  );
});

it("numbers each image, asks before a remove costs an upload, and states a document's review in Arabic", async () => {
  cleanup();
  await localization.changeLanguage("ar");
  const image = {
    id: "100",
    alt_ar: "سرنجة الكومبوزيت",
    alt_en: "Composite syringe",
    sort_order: 0,
    url: "/media/synthetic-0.png",
  };
  const withCard = {
    ...rowProduct,
    images: [image, { ...image, id: "101", alt_ar: "العلبة", sort_order: 1 }],
    documents: [
      {
        id: "200",
        sku_id: rowProduct.id,
        document_id: "77",
        approval_state: "pending" as const,
        reviewed_at: null,
      },
    ],
  };
  server.use(
    http.get(`*/api/v1/admin/skus/${rowProduct.id}`, () =>
      HttpResponse.json(
        { status: true, message: "", data: withCard },
        { headers: { ETag: '"sku-card-1"' } },
      ),
    ),
  );
  const client = new QueryClient({
    defaultOptions: { queries: { retry: false } },
  });
  render(
    <QueryClientProvider client={client}>
      <CatalogEvidencePanel
        sku={
          withCard as unknown as Parameters<
            typeof CatalogEvidencePanel
          >[0]["sku"]
        }
        etag={'"sku-card-1"'}
        access={{
          read_operations: ["F02-API-026", "F14-API-023"],
          write_operations: ["F02-API-021"],
        }}
        scope="rows:card"
        onAuthorizationFailure={async () => false}
        onUpdated={async () => {}}
      />
    </QueryClientProvider>,
  );

  // The place in the order is on the row, because delete-and-upload is the only way to change it.
  expect(await screen.findByText("الصورة 1")).toBeTruthy();
  expect(screen.getByText("الصورة 2")).toBeTruthy();
  // The state of a document is Arabic, not the raw enum.
  expect(screen.getByText("قيد المراجعة")).toBeTruthy();

  // A remove says what it costs before it does it.
  fireEvent.click(screen.getAllByRole("button", { name: "حذف" })[0]);
  expect(
    screen.getByText(
      "تُحذف هذه الصورة، والطريقة الوحيدة لإرجاعها هي رفعها من جديد.",
    ),
  ).toBeTruthy();
  fireEvent.click(screen.getByRole("button", { name: "أبقها" }));
  expect(
    screen.queryByText(
      "تُحذف هذه الصورة، والطريقة الوحيدة لإرجاعها هي رفعها من جديد.",
    ),
  ).toBeNull();
});

it("says a remove did not happen when the product moved, and says so differently if the reload fails", async () => {
  cleanup();
  await localization.changeLanguage("en");
  let deletes = 0;
  const image = {
    id: "100",
    alt_ar: "سرنجة الكومبوزيت",
    alt_en: "Composite syringe",
    sort_order: 0,
    url: "/media/synthetic-0.png",
  };
  const card = { ...rowProduct, images: [image], documents: [] };
  server.use(
    http.delete(
      `*/api/v1/admin/skus/${rowProduct.id}/media/${image.id}`,
      () => {
        deletes++;
        return HttpResponse.json(
          {
            status: false,
            message: "Stale",
            code: "VERSION_CONFLICT",
            data: null,
          },
          { status: 412 },
        );
      },
    ),
  );
  const reloads: (() => void)[] = [];
  const client = new QueryClient({
    defaultOptions: { queries: { retry: false } },
  });
  const view = render(
    <QueryClientProvider client={client}>
      <CatalogEvidencePanel
        sku={
          card as unknown as Parameters<typeof CatalogEvidencePanel>[0]["sku"]
        }
        etag={'"sku-412-1"'}
        access={{
          read_operations: ["F02-API-026", "F14-API-023"],
          write_operations: ["F02-API-021"],
        }}
        scope="rows:412"
        onAuthorizationFailure={async () => false}
        onUpdated={async () => {
          reloads.push(() => undefined);
          throw new Error("reload failed");
        }}
      />
    </QueryClientProvider>,
  );

  fireEvent.click(await screen.findByRole("button", { name: "Remove" }));
  fireEvent.click(screen.getByRole("button", { name: "Remove it" }));
  await waitFor(() => expect(deletes).toBe(1));
  // The remove did not happen, and the reload that would have refreshed the row did not either: the message has to
  // say both, because "Saved." here would be a lie and "the latest version is loaded" would be a second one.
  expect(
    await screen.findByText(
      "The product changed while you were working and the latest version could not be loaded. What you see may be stale; reload the product.",
    ),
  ).toBeTruthy();
  expect(screen.queryByText("Saved.")).toBeNull();
  view.unmount();
});
