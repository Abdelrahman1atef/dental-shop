import { http, HttpResponse } from "msw";
import { expect, it } from "vitest";
import { z } from "zod";
import {
  api,
  ApiError,
  readFailureBody,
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
 * The failed-binary branch reads the failure body out of whatever shape the transport hands back.
 *
 * This is the test that fails on the rule it replaces. `instanceof Blob` asked what the value was built by, and the
 * two environments answer differently: jsdom's `Blob` has no `text` method, CI hands back something that is neither
 * tagged `[object Blob]` nor carries `text`, and a `Response` carries both. Every shape below is read here in this
 * environment, and the reader falls back to `Response`, which accepts every binary body axios can produce. #298
 */
it("reads a failure body out of every shape the transport hands back", async () => {
  expect(await readFailureBody('{"status":false}')).toBe('{"status":false}');
  expect(await readFailureBody({ text: async () => "from text()" })).toBe(
    "from text()",
  );
  // jsdom's Blob has no `text` method and Node's does; the reader answers the same in both, which is the point.
  expect(await readFailureBody(new Blob(['{"from":"blob"}']))).toBe(
    '{"from":"blob"}',
  );
  expect(
    await readFailureBody({
      arrayBuffer: async () =>
        new TextEncoder().encode('{"from":"buffer"}').buffer,
    }),
  ).toBe('{"from":"buffer"}');
  // A typed array takes the view branch and a raw `ArrayBuffer` takes the other; both are shapes a Node transport
  // produces, and neither is the same code path as the other.
  expect(await readFailureBody(new TextEncoder().encode('{"a":1}'))).toBe(
    '{"a":1}',
  );
  expect(
    await readFailureBody(new TextEncoder().encode('{"raw":true}').buffer),
  ).toBe('{"raw":true}');
  expect(await readFailureBody(new Response('{"from":"response"}'))).toBe(
    '{"from":"response"}',
  );

  // Nothing readable answers null rather than throwing, so the branch falls through to normalize.
  expect(await readFailureBody(null)).toBeNull();
  expect(await readFailureBody(undefined)).toBeNull();
  expect(await readFailureBody(42)).toBeNull();
  // A reader that throws is a body that cannot be read, not an error the caller inherits: this is the promise the
  // docblock makes and the reason the caller may await it outside its own try.
  expect(
    await readFailureBody({
      text: async () => {
        throw new Error("the body stream already failed");
      },
    }),
  ).toBeNull();
  expect(
    await readFailureBody({
      arrayBuffer: async () => {
        throw new Error("the body stream already failed");
      },
    }),
  ).toBeNull();
  // The last step's own catch: a stream is the one shape that reaches `Response` and can still fail while it is being
  // read, and this is the only test that executes that line.
  expect(
    await readFailureBody(
      new ReadableStream({
        start(controller) {
          controller.error(new Error("the stream failed before it was read"));
        },
      }),
    ),
  ).toBeNull();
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
