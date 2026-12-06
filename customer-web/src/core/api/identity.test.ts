import { http, HttpResponse } from "msw";
import { expect, it } from "vitest";
import { z } from "zod";
import { api, success } from "@/core/api/client";
import { server } from "@/test/setup";

const path = "/me";
const requestId = "123e4567-e89b-42d3-a456-426614174000";
const headers = { "X-Request-ID": requestId };
const schema = success(
  z.object({
    id: z.string().length(26),
    mobile: z.string().regex(/^\+201[0125][0-9]{8}$/),
    email: z.email().nullable(),
    display_name: z.string().min(1).max(150).nullable(),
    locale: z.enum(["ar", "en"]).nullable(),
    status: z.enum(["active", "disabled"]),
    version: z.int().min(1).max(4294967295),
  }),
);
const identity = {
  id: "00000000000000000000000001",
  mobile: "+201000000000",
  email: null,
  display_name: null,
  locale: null,
  status: "active",
  version: 1,
};

function serve(body: Parameters<typeof HttpResponse.json>[0], status = 200) {
  server.use(
    http.get(`*/api/v1${path}`, () =>
      HttpResponse.json(body, {
        status,
        headers:
          status === 200
            ? { ...headers, ETag: '"v1-synthetic-representation"' }
            : headers,
      }),
    ),
  );
}

it("decodes the current identity through the API client", async () => {
  serve({ status: true, message: "تم", data: identity });
  await expect(api.get(path, schema)).resolves.toMatchObject({
    status: 200,
    requestId,
    etag: '"v1-synthetic-representation"',
    body: { status: true, message: "تم", data: identity },
  });
});

it("discards additive and unexpected sensitive response fields", async () => {
  serve({
    status: true,
    message: "",
    metadata: "fixture",
    data: { ...identity, future_label: "Fixture", password_hash: "fixture" },
  });
  const result = await api.get(path, schema);
  expect(result.body).toEqual({ status: true, message: "", data: identity });
});

it.each([
  { ...identity, id: 1 },
  { ...identity, email: undefined },
  { ...identity, locale: "fr" },
  { user: identity, mfa_required: true, mfa_verified: false },
])("rejects an invalid identity projection", async (data) => {
  serve({ status: true, message: "", data });
  await expect(api.get(path, schema)).rejects.toMatchObject({
    kind: "contract",
    requestId,
  });
});

it.each([
  [401, "UNAUTHENTICATED"],
  [403, "FORBIDDEN"],
] as const)(
  "normalizes an identity rejection with status %s",
  async (status, code) => {
    serve(
      { status: false, message: "Access denied", code, data: null },
      status,
    );
    await expect(api.get(path, schema)).rejects.toMatchObject({
      kind: "http",
      status,
      code,
      requestId,
    });
  },
);
