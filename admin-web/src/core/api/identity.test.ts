import { readFileSync } from "node:fs";
import { resolve } from "node:path";
import { http, HttpResponse } from "msw";
import { expect, it } from "vitest";
import { knownEvidenceTypes } from "@/core/api/evidenceTypes";
import { identityApi } from "@/features/identity/identityApi";
import { server } from "@/test/setup";

const path = "/admin/me";
const requestId = "123e4567-e89b-42d3-a456-426614174000";
const headers = { "X-Request-ID": requestId };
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
  stage: "mfa_required",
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
  await expect(identityApi.me()).resolves.toMatchObject({
    status: 200,
    requestId,
    body: { status: true, message: "تم", data: identity },
  });
});

it("accepts the real catalogue price grant on an active owner session", async () => {
  const data = {
    ...identity,
    stage: "active",
    mfa_verified: true,
    catalog_draft_access: {
      read_operations: ["F02-API-012"],
      write_operations: ["F02-API-031"],
    },
  };
  serve({ status: true, message: "", data });
  await expect(identityApi.me()).resolves.toMatchObject({ body: { data } });
});

// Generated from the server by `backend/tests/Support/export_session_inventory.php`, and held to it by
// `AdminSessionInventoryTest`: an operation the API can put in a session is decoded here before an owner
// ever meets it.
const inventory = JSON.parse(
  readFileSync(resolve("src/test/adminSessionInventory.json"), "utf8"),
) as Record<string, string[]>;

const sessionWith = (access: Record<string, Record<string, unknown>>) => ({
  ...identity,
  stage: "active",
  mfa_verified: true,
  catalog_draft_access: {
    read_operations: [],
    write_operations: [],
    ...(access.catalog ?? {}),
  },
  purchasing_access: {
    read_operations: [],
    write_operations: [],
    ...(access.purchasing ?? {}),
  },
});

type SessionField = "read_operations" | "write_operations";
const sessionOperationRows: Array<{
  bucket: "catalog" | "purchasing";
  field: SessionField;
  id: string;
}> = [
  ...inventory.catalog_read_operations.map((id) => ({
    bucket: "catalog" as const,
    field: "read_operations" as const,
    id,
  })),
  ...inventory.catalog_write_operations.map((id) => ({
    bucket: "catalog" as const,
    field: "write_operations" as const,
    id,
  })),
  ...inventory.purchasing_read_operations.map((id) => ({
    bucket: "purchasing" as const,
    field: "read_operations" as const,
    id,
  })),
  ...inventory.purchasing_write_operations.map((id) => ({
    bucket: "purchasing" as const,
    field: "write_operations" as const,
    id,
  })),
];

it.each(sessionOperationRows)(
  "decodes the $bucket session operation $id the server can emit",
  async ({ bucket, field, id }) => {
    const catalog = {
      read_operations: [] as string[],
      write_operations: [] as string[],
    };
    const purchasing = {
      read_operations: [] as string[],
      write_operations: [] as string[],
      procurement_evidence_types: { "F14-API-034": inventory.evidence_types },
    };
    (bucket === "catalog" ? catalog : purchasing)[field] = [id];
    serve({
      status: true,
      message: "",
      data: {
        ...identity,
        stage: "active",
        mfa_verified: true,
        catalog_draft_access: catalog,
        purchasing_access: purchasing,
      },
    });
    const result = await identityApi.me();
    const decoded =
      result.body.data[
        bucket === "catalog" ? "catalog_draft_access" : "purchasing_access"
      ];
    expect(decoded[field]).toEqual([id]);
    expect(
      result.body.data.purchasing_access.procurement_evidence_types,
    ).toEqual({ "F14-API-034": inventory.evidence_types });
  },
);

it("keeps an operation it does not know and drops a malformed value", async () => {
  const data = sessionWith({
    catalog: { read_operations: ["F02-API-007", "F14-API-099", "F14-API-099"] },
    purchasing: { write_operations: ["garbage", 7, null, "F07-API-012"] },
  });
  serve({ status: true, message: "", data });
  const result = await identityApi.me();
  expect(result.body.data.catalog_draft_access.read_operations).toEqual([
    "F02-API-007",
    "F14-API-099",
  ]);
  expect(result.body.data.purchasing_access.write_operations).toEqual([
    "F07-API-012",
  ]);
});

it("offers only the evidence types the picker knows", () => {
  expect(
    knownEvidenceTypes([
      "receipt_source_document",
      "future_evidence_type",
      "lot_hold_reason",
    ]),
  ).toEqual(["receipt_source_document", "lot_hold_reason"]);
  expect(knownEvidenceTypes(inventory.evidence_types)).toEqual(
    inventory.evidence_types,
  );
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
  const result = await identityApi.me();
  expect(result.body).toEqual({ status: true, message: "", data: identity });
});

it.each([
  { ...identity, user: { ...identity.user, id: 1 } },
  { ...identity, user: { ...identity.user, id: "18446744073709551616" } },
  { ...identity, mfa_verified: undefined },
  { ...identity, stage: "invalid" },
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
  await expect(identityApi.me()).rejects.toMatchObject({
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
    await expect(identityApi.me()).rejects.toMatchObject({
      kind: "http",
      status,
      code,
      requestId,
    });
  },
);

it("keeps activation separate from sign-in and validates outgoing keys", async () => {
  const input = {
    username: "fixture",
    activation_code: "a".repeat(43),
    password: "long fixture phrase",
  };
  expect(() =>
    identityApi.activate({ ...input, role_codes: ["owner"] }),
  ).toThrow();
  server.use(
    http.post("*/api/v1/admin/auth/activate", async ({ request }) => {
      expect(await request.json()).toEqual(input);
      return HttpResponse.json({
        status: true,
        message: "",
        data: { activated: true },
      });
    }),
  );
  await expect(identityApi.activate(input)).resolves.toMatchObject({
    body: { data: { activated: true } },
  });
});
