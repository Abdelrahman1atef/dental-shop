import { http, HttpResponse } from "msw";
import { expect, it } from "vitest";
import { z } from "zod";
import {
  api,
  ApiError,
  isBlob,
  paginated,
  shouldRetryRead,
  success,
} from "@/core/api/client";
import { server } from "@/test/setup";
import { catalogApi } from "@/features/catalog/catalogApi";

const schema = success(z.string().nullable());
const correlation = "123e4567-e89b-42d3-a456-426614174000";

it("normalizes a localized validation failure", async () => {
  server.use(
    http.post("*/api/v1/fixture", ({ request }) => {
      expect(request.headers.get("Accept-Language")).toBe("ar");
      return HttpResponse.json(
        {
          status: false,
          message: "خطأ",
          code: "VALIDATION_ERROR",
          data: null,
          errors: { name: ["مطلوب"] },
        },
        { status: 422, headers: { "X-Request-ID": correlation } },
      );
    }),
  );
  await expect(api.mutate("POST", "/fixture", schema)).rejects.toMatchObject({
    kind: "http",
    status: 422,
    code: "VALIDATION_ERROR",
    method: "POST",
    requestId: correlation,
    fieldErrors: { name: ["مطلوب"] },
  });
});

it("validates paginated and nullable successes at runtime", async () => {
  server.use(
    http.get("*/api/v1/list", () =>
      HttpResponse.json({
        status: true,
        message: "",
        data: [],
        pagination: {
          current_page: 2,
          per_page: 20,
          last_page: 1,
          total: 0,
          has_more: false,
        },
      }),
    ),
    http.get("*/api/v1/empty", () =>
      HttpResponse.json(
        { status: true, message: "", data: null },
        {
          headers: { "X-Request-ID": correlation, ETag: '"v1"' },
        },
      ),
    ),
    http.get("*/api/v1/malformed", () =>
      HttpResponse.json({ status: true, message: "", data: 1 }),
    ),
  );
  await expect(api.list("/list", paginated(z.string()))).resolves.toMatchObject(
    { status: 200, body: { data: [], pagination: { total: 0 } } },
  );
  await expect(api.get("/empty", schema)).resolves.toMatchObject({
    body: { data: null },
    requestId: correlation,
    etag: '"v1"',
  });
  await expect(api.get("/malformed", schema)).rejects.toMatchObject({
    kind: "contract",
  });
});

it("rejects untrusted paths and bootstraps CSRF separately", async () => {
  server.use(
    http.get(
      "*/sanctum/admin/csrf-cookie",
      () => new HttpResponse(null, { status: 204 }),
    ),
  );
  await expect(api.bootstrapCsrf()).resolves.toBeUndefined();
  for (const path of [
    "https://evil.example/test",
    "//evil.example/test",
    "/%2e%2e/test",
    "/../test",
    "/fixture?next=foo",
  ]) {
    await expect(api.get(path, schema)).rejects.toMatchObject({
      kind: "contract",
    });
  }
});

it("bounds retries to eligible reads within the interactive wait budget", () => {
  expect(shouldRetryRead(1, new ApiError("network", "GET"))).toBe(true);
  expect(shouldRetryRead(2, new ApiError("timeout", "GET"))).toBe(false);
  expect(
    shouldRetryRead(0, new ApiError("http", "GET", 429, undefined, 2000)),
  ).toBe(true);
  expect(
    shouldRetryRead(0, new ApiError("http", "GET", 429, undefined, 30000)),
  ).toBe(false);
  expect(shouldRetryRead(0, new ApiError("http", "GET", 500))).toBe(false);
  expect(shouldRetryRead(0, new ApiError("http", "POST", 503))).toBe(false);
  expect(shouldRetryRead(0, new ApiError("cancelled", "GET"))).toBe(false);
});

it("projects only known envelope, item, and pagination fields", async () => {
  server.use(
    http.get("*/api/v1/compatible", () =>
      HttpResponse.json({
        status: true,
        message: "",
        data: [{ id: "customer-id", addedItemField: true }],
        addedEnvelopeField: "ignore",
        pagination: {
          current_page: 1,
          per_page: 20,
          last_page: 1,
          total: 1,
          has_more: false,
          addedPaginationField: "ignore",
        },
      }),
    ),
  );

  const result = await api.list(
    "/compatible",
    paginated(z.object({ id: z.string() })),
  );
  expect(result.body).toEqual({
    status: true,
    message: "",
    data: [{ id: "customer-id" }],
    pagination: {
      current_page: 1,
      per_page: 20,
      last_page: 1,
      total: 1,
      has_more: false,
    },
  });
});

it.each([
  ["missing message", { status: true, data: "id" }],
  ["missing data", { status: true, message: "" }],
  ["incorrect message type", { status: true, message: 1, data: "id" }],
])(
  "rejects %s even when the HTTP status is successful",
  async (_label, body) => {
    server.use(http.get("*/api/v1/invalid", () => HttpResponse.json(body)));

    await expect(api.get("/invalid", schema)).rejects.toMatchObject({
      kind: "contract",
    });
  },
);

it.each([
  { page: 1, per_page: 20, last_page: 1, total: 0, has_more: false },
  { current_page: 1, per_page: 101, last_page: 1, total: 0, has_more: false },
  { current_page: 1, per_page: 20, last_page: 1, total: 21, has_more: false },
  { current_page: 1, per_page: 20, last_page: 1, total: 0, has_more: true },
])("rejects invalid pagination %j", async (pagination) => {
  server.use(
    http.get("*/api/v1/invalid-list", () =>
      HttpResponse.json({ status: true, message: "", data: [], pagination }),
    ),
  );

  await expect(
    api.list("/invalid-list", paginated(z.string())),
  ).rejects.toMatchObject({
    kind: "contract",
  });
});

it("treats a Blob from another realm as a Blob, at both call sites", () => {
  // A value whose tag says Blob but whose constructor is not this realm's: the shape axios produces under jsdom, and
  // what a worker or an iframe would hand back. `instanceof` is false for it and it is still a Blob.
  const foreign = { [Symbol.toStringTag]: "Blob", type: "image/png" };
  expect(foreign instanceof Blob).toBe(false);
  expect(isBlob(foreign)).toBe(true);
  expect(isBlob(new Blob(["x"], { type: "image/png" }))).toBe(true);
  expect(isBlob({ type: "image/png" })).toBe(false);
  expect(isBlob(null)).toBe(false);
});

it("keeps the server's own code when a binary read fails with a Blob body", async () => {
  // The branch that decides this is the error-body check in `api.binary`: if it does not recognise the failure Blob,
  // the server's reason is replaced by a generic failure and the panel cannot say why the picture is missing.
  const skuId = "01ARZ3NDEKTSV4RRFFQ69G5FAV";
  server.use(
    http.get(`*/api/v1/admin/skus/${skuId}/media/92/preview`, () =>
      HttpResponse.json(
        {
          status: false,
          message: "Denied",
          code: "PREVIEW_DENIED",
          data: null,
        },
        { status: 403 },
      ),
    ),
  );
  await expect(catalogApi.previewMedia(skuId, "92")).rejects.toMatchObject({
    kind: "http",
    status: 403,
    code: "PREVIEW_DENIED",
  });
});
