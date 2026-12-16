import { http, HttpResponse } from "msw";
import { expect, it } from "vitest";
import { z } from "zod";
import {
  api,
  ApiError,
  canReadAsText,
  isBlob,
  paginated,
  shouldRetryRead,
  success,
} from "@/core/api/client";
import { server } from "@/test/setup";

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

/**
 * The failed-binary branch asks whether the body can be read as text, not whether it is a Blob.
 *
 * This is the test that fails on the rule it replaces. A body that carries a `text` method and is not tagged
 * `[object Blob]` is exactly what CI hands back, and `instanceof Blob` answers false for it - so the old predicate
 * skipped the parse and the server's own `code` was replaced by a contract rejection. It is asserted here on values
 * rather than through the transport, because the two environments disagree about what the transport hands back and a
 * test that only runs in one of them cannot settle the question. #298
 */
it("asks a failure body whether it can be read as text, not whether it is a Blob", () => {
  const readable = { text: async () => '{"status":false}' };
  expect(readable instanceof Blob).toBe(false);
  expect(Object.prototype.toString.call(readable)).toBe("[object Object]");
  expect(canReadAsText(readable)).toBe(true);

  // A `Response` can be read as text and is not a Blob: another shape the identity question gets wrong.
  const response = new Response('{"status":false}');
  expect(response instanceof Blob).toBe(false);
  expect(canReadAsText(response)).toBe(true);

  // jsdom's `Blob` has no `text` method, and Node's does - so this predicate answers differently for a Blob in the two
  // environments, and both answers are right: the branch can only parse what it can read. That is the point of asking
  // about the method instead of the tag.
  expect(canReadAsText(new Blob(["x"]))).toBe(
    typeof (new Blob(["x"]) as unknown as { text?: unknown }).text ===
      "function",
  );

  // Everything that cannot answer `text()` is refused, including the shapes a success body takes.
  expect(canReadAsText(null)).toBe(false);
  expect(canReadAsText(undefined)).toBe(false);
  expect(canReadAsText("a string body")).toBe(false);
  expect(canReadAsText({ type: "image/png" })).toBe(false);
  expect(canReadAsText({ text: "not a function" })).toBe(false);
  expect(canReadAsText({ text: async () => "x" })).toBe(true);
});

it("keeps the server's own code when a binary read fails with a body it can read", async () => {
  server.use(
    http.get("*/api/v1/admin/orders/7/payment-proof/content", () =>
      HttpResponse.json(
        {
          status: false,
          message: "لا تملك صلاحية قراءة إثبات الدفع",
          code: "FORBIDDEN",
          data: null,
          errors: { order: ["الطلب خارج نطاق صلاحيتك"] },
        },
        { status: 403, headers: { "X-Request-ID": correlation } },
      ),
    ),
  );

  await expect(
    api.binary("/admin/orders/7/payment-proof/content", {
      allowedMimeTypes: ["image/png"],
    }),
  ).rejects.toMatchObject({
    kind: "http",
    status: 403,
    code: "FORBIDDEN",
    method: "GET",
    requestId: correlation,
    fieldErrors: { order: ["الطلب خارج نطاق صلاحيتك"] },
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
