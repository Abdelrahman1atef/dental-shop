import { z } from "zod";
import { api, paginated, success } from "@/core/api/client";
import { KNOWN_EVIDENCE_TYPES } from "@/core/api/evidenceTypes";

export type KnownEvidenceType = (typeof KNOWN_EVIDENCE_TYPES)[number];

const identifier = z
  .string()
  .regex(/^[1-9][0-9]{0,19}$/)
  .refine((value) => value.length < 20 || value <= "18446744073709551615");
const user = z.object({
  id: identifier,
  username: z.string().min(1).max(120),
  display_name: z.string().min(1).max(150),
  status: z.enum(["active", "disabled"]),
  version: z.int().min(1).max(4294967295),
  role_codes: z.array(z.string()),
});
const staff = user.extend({
  activation_pending: z.boolean(),
  activation_code_issued: z.boolean(),
  recovery_authorization_issued: z.boolean(),
});
/**
 * An operation id, validated by shape rather than by membership.
 *
 * The lists this replaces had to be edited whenever the server added an operation, and until they were, one
 * unrecognised value cost the owner their whole session. The grant is the server's decision; the panel only
 * needs to know which ids it can act on, so an unrecognised operation is kept and simply not offered.
 */
const operationId = z.string().regex(/^F(0[2-9]|1[0-9])-API-[0-9]{3}$/);

const operations = z
  .array(z.unknown())
  .transform((values) =>
    values
      .filter(
        (value): value is string =>
          typeof value === "string" && operationId.safeParse(value).success,
      )
      .filter((value, index, all) => all.indexOf(value) === index),
  );

// A read strips a key it does not declare: see "API response decoding" in STANDARDS.md. Pinned in
// `adminReadInventory.json` before it was converted (#288).
export const role = z.object({
  id: identifier,
  code: z.string().min(1).max(60),
  name: z.string().min(1).max(120),
  permission_codes: z.array(z.string()),
  version: z.int().min(1),
});
export type AdminRole = z.infer<typeof role>;
const session = z.object({
  user,
  mfa_required: z.boolean(),
  mfa_verified: z.boolean(),
  stage: z.enum([
    "active",
    "enrollment_required",
    "mfa_required",
    "recovery_enrollment",
  ]),
  session_context: z.string().regex(/^[0-9a-f]{64}$/),
  expires_at: z.iso.datetime(),
  mfa_expires_at: z.iso.datetime().nullable(),
  fresh_mfa_expires_at: z.iso.datetime().nullable(),
  owner_security_access: z.object({
    staff_onboarding: z.boolean(),
    staff_recovery: z.boolean(),
    staff_security_management: z.boolean(),
    staff_name_edit: z.boolean().optional(),
    role_list: z.boolean().optional(),
    // Absent from an older server, which is the same as "not offered".
    security_review: z.boolean().optional(),
  }),
  catalog_draft_access: z.object({
    read_operations: operations,
    write_operations: operations,
  }),
  purchasing_access: z.object({
    read_operations: operations,
    write_operations: operations,
    procurement_evidence_types: z
      .record(z.string(), z.array(z.string()))
      .optional(),
    receiving_access: z
      .object({
        read_operations: operations,
        write_operations: operations,
        can_release: z.boolean().optional(),
        evidence_read_types: z.array(z.string()).optional(),
      })
      .optional(),
    count_access: z
      .object({
        read_operations: operations,
        write_operations: operations,
      })
      .optional(),
    landed_cost_access: z
      .object({
        read_operations: operations,
        write_operations: operations,
      })
      .optional(),
    bundle_access: z
      .object({
        read_operations: operations,
        write_operations: operations,
      })
      .optional(),
    // The two cost screens. Absent from a server built before them, which is
    // the same as "not offered": the panels render nothing without it.
    reporting_access: z
      .object({
        read_operations: operations,
        write_operations: operations,
      })
      .optional(),
  }),
});
const code = z.string().regex(/^[A-Za-z0-9_-]{43}$/);
const password = z
  .string()
  .max(256)
  .refine((value) => [...value].length <= 128);
const newPassword = password.refine((value) => [...value].length >= 15);
const username = z.string().min(1).max(120);
const totp = z.string().regex(/^[0-9]{6}$/);
const empty = z.strictObject({});
const savedCodes = z.object({
  recovery_code: code.nullable(),
  emergency_code: code.nullable(),
});
const activated = z.object({ activated: z.literal(true) });
const revoked = z.object({ revoked: z.boolean() });
const issued = z.object({
  activation_code: code.nullable(),
  expires_at: z.iso.datetime().nullable(),
});
const auditEvent = z.object({
  id: identifier,
  actor_admin_id: identifier.nullable(),
  event_type: z.string(),
  subject_id: identifier.nullable(),
  occurred_at: z.iso.datetime(),
  correlation_id: z.string().nullable(),
  outcome: z.enum(["success", "denied"]),
  reason_code: z.string().nullable(),
});
const securityReview = z.object({
  id: identifier,
  reviewer_id: identifier,
  version: z.int().min(1),
  review_date: z.string().regex(/^\d{4}-\d{2}-\d{2}$/),
  status: z.enum(["open", "completed", "escalated"]),
  notes: z.string().nullable(),
  suspicious_event_id: identifier.nullable(),
  // The event the review is about, named rather than numbered: the id alone says nothing to the
  // person reading the escalation.
  // The web bundle is served separately from the API, so a bundle can meet a server that predates
  // this key. Tolerant rather than required: the card then shows no event line instead of failing
  // the whole parse and taking the screen down with it.
  suspicious_event: z
    .object({
      id: identifier,
      event_type: z.string().min(1),
      occurred_at: z.iso.datetime(),
    })
    .nullish()
    .transform((value) => value ?? null),
  escalation: z
    .object({ target_admin_id: identifier, delivery_state: z.string() })
    .nullable(),
  escalated_at: z.iso.datetime().nullable(),
  completed_at: z.iso.datetime().nullable(),
  created_at: z.iso.datetime(),
});
const enrollment = z.object({
  provisioning_uri: z.string().startsWith("otpauth://totp/"),
  expires_at: z.iso.datetime(),
});
const challenge = z.object({
  challenge_id: identifier,
  method: z.literal("totp"),
  expires_at: z.iso.datetime(),
});

export type AdminSession = z.infer<typeof session>;
export type SecurityReview = z.infer<typeof securityReview>;
export type Staff = z.infer<typeof staff>;
export type AuditEvent = z.infer<typeof auditEvent>;

export const identityApi = {
  me: (signal?: AbortSignal) =>
    api.get("/admin/me", success(session), { signal }),
  login: (body: unknown) =>
    api.mutate("POST", "/admin/auth/login", success(session), {
      body: z.strictObject({ username, password }).parse(body),
    }),
  logout: () =>
    api.mutate("POST", "/admin/auth/logout", success(revoked), {
      body: empty.parse({}),
    }),
  activate: (body: unknown) =>
    api.mutate("POST", "/admin/auth/activate", success(activated), {
      body: z
        .strictObject({
          username,
          activation_code: code,
          password: newPassword,
        })
        .parse(body),
    }),
  recover: (body: unknown) =>
    api.mutate(
      "POST",
      "/admin/auth/recovery",
      success(
        z.object({
          stage: z.literal("recovery_enrollment"),
          expires_at: z.iso.datetime(),
        }),
      ),
      {
        body: z
          .strictObject({
            username,
            password,
            code,
            method: z.enum([
              "recovery_code",
              "owner_emergency",
              "staff_recovery",
            ]),
          })
          .parse(body),
      },
    ),
  enrollment: () =>
    api.mutate(
      "POST",
      "/admin/auth/mfa/enrollment/start",
      success(enrollment),
      { body: {} },
    ),
  confirm: (proof: string) =>
    api.mutate(
      "POST",
      "/admin/auth/mfa/enrollment",
      success(savedCodes.extend({ mfa_verified: z.literal(false) })),
      { body: { proof: totp.parse(proof) } },
    ),
  challenge: () =>
    api.mutate("POST", "/admin/auth/mfa/challenges", success(challenge), {
      body: {},
    }),
  verify: (id: string, proof: string) =>
    api.mutate(
      "POST",
      `/admin/auth/mfa/challenges/${identifier.parse(id)}/verify`,
      success(z.object({ mfa_verified: z.literal(true) })),
      { body: { proof: totp.parse(proof) } },
    ),
  rotate: (currentPassword: string, key: string, receiptOnly = false) =>
    api.mutate(
      "POST",
      "/admin/auth/recovery-codes/rotate",
      success(savedCodes),
      {
        idempotencyKey: key,
        receiptOnly,
        body: { current_password: password.parse(currentPassword) },
      },
    ),
  changePassword: (body: unknown) =>
    api.mutate(
      "POST",
      "/admin/auth/password/change",
      success(z.object({ changed: z.literal(true) })),
      {
        body: z
          .strictObject({
            current_password: password,
            new_password: newPassword,
          })
          .parse(body),
      },
    ),
  list: () => api.list("/admin/users", paginated(staff)),
  detail: (id: string) =>
    api.get(`/admin/users/${identifier.parse(id)}`, success(staff)),
  roles: () =>
    api.list("/admin/roles", paginated(role), { query: { sort_by: "code" } }),
  renameStaff: (id: string, display_name: string, ifMatch: string) =>
    api.mutate("PATCH", `/admin/users/${identifier.parse(id)}`, success(user), {
      ifMatch,
      body: z
        .strictObject({ display_name: z.string().trim().min(1).max(150) })
        .parse({ display_name }),
    }),
  create: (body: unknown, key: string, receiptOnly = false) =>
    api.mutate("POST", "/admin/users", success(issued.extend({ user })), {
      idempotencyKey: key,
      receiptOnly,
      body: z
        .strictObject({ username, display_name: z.string().min(1).max(150) })
        .parse(body),
    }),
  issueActivation: (
    id: string,
    ifMatch: string,
    key: string,
    receiptOnly = false,
  ) =>
    api.mutate(
      "POST",
      `/admin/users/${identifier.parse(id)}/activation-code`,
      success(issued),
      { ifMatch, idempotencyKey: key, receiptOnly, body: {} },
    ),
  cancelActivation: (id: string, ifMatch: string) =>
    api.mutate(
      "DELETE",
      `/admin/users/${identifier.parse(id)}/activation-code`,
      success(revoked),
      { ifMatch },
    ),
  issueRecovery: (
    id: string,
    ifMatch: string,
    key: string,
    receiptOnly = false,
  ) =>
    api.mutate(
      "POST",
      `/admin/users/${identifier.parse(id)}/recovery-authorizations`,
      success(
        z.object({
          recovery_code: code.nullable(),
          expires_at: z.iso.datetime().nullable(),
        }),
      ),
      {
        ifMatch,
        idempotencyKey: key,
        receiptOnly,
        body: { reason_code: "PHONE_AND_CODE_LOST" },
      },
    ),
  cancelRecovery: (id: string, ifMatch: string) =>
    api.mutate(
      "DELETE",
      `/admin/users/${identifier.parse(id)}/recovery-authorizations/current`,
      success(revoked),
      { ifMatch },
    ),
  disable: (
    id: string,
    ifMatch: string,
    reason: string,
    key: string,
    receiptOnly = false,
  ) =>
    api.mutate(
      "POST",
      `/admin/users/${identifier.parse(id)}/disable`,
      success(user),
      {
        ifMatch,
        idempotencyKey: key,
        receiptOnly,
        body: { reason: z.string().min(1).max(500).parse(reason) },
      },
    ),
  audit: (page = 1) =>
    api.list("/admin/audit-events", paginated(auditEvent), { query: { page } }),
  // The detail applies the same owner check and the same identity-only scope as
  // the list, on the server; this call adds no parameter that could widen it.
  securityReviews: (page = 1, status?: string) =>
    api.list("/admin/security-reviews", paginated(securityReview), {
      query: status === undefined ? { page } : { page, status },
    }),
  // The detail carries the version as an ETag, which is what the completion is guarded by.
  securityReview: (idValue: string, signal?: AbortSignal) =>
    api.get(
      `/admin/security-reviews/${identifier.parse(idValue)}`,
      success(securityReview),
      { signal },
    ),
  recordSecurityReview: (body: unknown, key: string, receiptOnly = false) =>
    api.mutate("POST", "/admin/security-reviews", success(securityReview), {
      idempotencyKey: key,
      receiptOnly,
      body: z
        .strictObject({
          review_date: z.string().regex(/^\d{4}-\d{2}-\d{2}$/),
          notes: z.string().max(5000).optional(),
          suspicious_event_id: identifier.optional(),
        })
        .parse(body),
    }),
  completeSecurityReview: (
    idValue: string,
    notes: string | undefined,
    ifMatch: string,
    key: string,
    receiptOnly = false,
  ) =>
    api.mutate(
      "POST",
      `/admin/security-reviews/${identifier.parse(idValue)}/complete`,
      success(securityReview),
      {
        ifMatch,
        idempotencyKey: key,
        receiptOnly,
        body: z
          .strictObject({ notes: z.string().max(5000).optional() })
          .parse(notes === undefined ? {} : { notes }),
      },
    ),
  auditEvent: (idValue: string, signal?: AbortSignal) =>
    api.get(
      `/admin/audit-events/${identifier.parse(idValue)}`,
      success(auditEvent),
      {
        signal,
      },
    ),
};
