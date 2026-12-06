import { http, HttpResponse } from "msw";
import { expect, it } from "vitest";
import { z } from "zod";
import { api, success } from "@/core/api/client";
import { server } from "@/test/setup";

const path = "/admin/me";
const requestId = "123e4567-e89b-42d3-a456-426614174000";
const headers = { "X-Request-ID": requestId };
const schema = success(
  z.object({
    user: z.object({
      id: z
        .string()
        .regex(/^[1-9][0-9]{0,19}$/)
        .refine((id) => id.length < 20 || id <= "18446744073709551615"),
      username: z.string().min(1).max(120),
      display_name: z.string().min(1).max(150),
      status: z.enum(["active", "disabled"]),
      version: z.int().min(1).max(4294967295),
      role_codes: z.array(z.string()),
    }),
    mfa_required: z.boolean(),
    mfa_verified: z.boolean(),
  }),
);
const identity = {
  user: {
    id: "18446744073709551615",
    username: "fixture",
    display_name: "Fixture",
    status: "active",
    version: 1,
    role_codes: [],
  },
  mfa_required: true,
  mfa_verified: false,
};

function serve(body: Parameters<typeof HttpResponse.json>[0], status = 200) {
  server.use(
    http.get(`*/api/v1${path}`, () =>
      HttpResponse.json(body, { status, headers }),
    ),
  );
}

it("decodes the current identity through the API client", async () => {
  serve({ status: true, message: "تم", data: identity });
  await expect(api.get(path, schema)).resolves.toMatchObject({
    status: 200,
    requestId,
    body: { status: true, message: "تم", data: identity },
  });
});

it("discards additive and unexpected sensitive response fields", async () => {
  serve({
    status: true,
    message: "",
    metadata: "fixture",
    data: {
      ...identity,
      token: "fixture",
      user: {
        ...identity.user,
        future_label: "Fixture",
        password_hash: "fixture",
      },
    },
  });
  const result = await api.get(path, schema);
  expect(result.body).toEqual({ status: true, message: "", data: identity });
});

it.each([
  { ...identity, user: { ...identity.user, id: 1 } },
  { ...identity, user: { ...identity.user, id: "18446744073709551616" } },
  { ...identity, mfa_verified: undefined },
  { ...identity, user: { ...identity.user, role_codes: [1] } },
  {
    id: "00000000000000000000000001",
    mobile: "+201000000000",
    email: null,
    display_name: null,
    locale: null,
    status: "active",
    version: 1,
  },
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
