import { http, HttpResponse } from "msw";
import { expect, it } from "vitest";
import { z } from "zod";
import {
  api,
  ApiError,
  exchangeIdentity,
  paginated,
  runCustomerCookieMutation,
  shouldRetryRead,
  success,
} from "@/core/api/client";
import { server } from "@/test/setup";

const schema = success(z.string().nullable());
const correlation = "123e4567-e89b-42d3-a456-426614174000";
const identityResponse = success(z.object({ id: z.string() }));

it.each(["/auth/session", "/auth/identity-sync"])(
  "%s sends an explicit empty JSON object with identity and CSRF headers",
  async (path) => {
    let requestBody: unknown;
    server.use(
      http.post(`*/api/v1${path}`, async ({ request }) => {
        requestBody = await request.json();
        expect(request.headers.get("content-type")).toMatch(
          /application\/json/i,
        );
        expect(request.headers.get("authorization")).toBe(
          "Bearer synthetic-id-token",
        );
        expect(request.headers.get("x-customer-csrf")).toBe("synthetic-csrf");
        return HttpResponse.json({
          status: true,
          message: "Success",
          data: { id: "customer-1" },
        });
      }),
    );

    await exchangeIdentity(path, identityResponse, "synthetic-id-token", {
      customerCsrf: "synthetic-csrf",
    });
    expect(requestBody).toEqual({});
  },
);

it("preserves registration JSON payload and its auth, CSRF, and idempotency headers", async () => {
  const registration = {
    mobile: "+201012345678",
    display_name: "Synthetic",
    locale: "ar",
  };
  let requestBody: unknown;
  server.use(
    http.post("*/api/v1/auth/register", async ({ request }) => {
      requestBody = await request.json();
      expect(request.headers.get("content-type")).toMatch(/application\/json/i);
      expect(request.headers.get("authorization")).toBe(
        "Bearer synthetic-id-token",
      );
      expect(request.headers.get("x-customer-csrf")).toBe("synthetic-csrf");
      expect(request.headers.get("idempotency-key")).toBe("synthetic-key");
      return HttpResponse.json(
        { status: true, message: "Success", data: { id: "customer-1" } },
        { status: 201 },
      );
    }),
  );

  await exchangeIdentity(
    "/auth/register",
    identityResponse,
    "synthetic-id-token",
    {
      customerCsrf: "synthetic-csrf",
      idempotencyKey: "synthetic-key",
      body: registration,
    },
  );
  expect(requestBody).toEqual(registration);
});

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
      "*/sanctum/customer/csrf-cookie",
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

it("orders cookie mutations and suppresses an obsolete queued operation", async () => {
  const events: string[] = [];
  let current = true;
  let releaseFirst!: () => void;
  let notifyFirstStarted!: () => void;
  const firstStarted = new Promise<void>((resolve) => {
    notifyFirstStarted = resolve;
  });
  const firstGate = new Promise<void>((resolve) => {
    releaseFirst = resolve;
  });
  const first = runCustomerCookieMutation(
    () => current,
    async () => {
      events.push("first-start");
      notifyFirstStarted();
      await firstGate;
      events.push("first-cookie");
      return "old-session";
    },
  );
  const obsolete = runCustomerCookieMutation(
    () => current,
    async () => {
      events.push("obsolete-cookie");
      return "obsolete-session";
    },
  );
  await firstStarted;
  current = false;
  const next = runCustomerCookieMutation(
    () => true,
    async () => {
      events.push("next-cookie");
      return "new-session";
    },
  );
  releaseFirst();

  await expect(first).resolves.toBe("old-session");
  await expect(obsolete).resolves.toBeUndefined();
  await expect(next).resolves.toBe("new-session");
  expect(events).toEqual(["first-start", "first-cookie", "next-cookie"]);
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
