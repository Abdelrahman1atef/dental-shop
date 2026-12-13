import { z } from "zod";
import { api, paginated, success } from "@/core/api/client";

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
  }),
  catalog_draft_access: z.object({
    read_operations: z.array(
      z.string().regex(/^(F02-API-0(0[78]|1[12]|26)|F14-API-02[34])$/),
    ),
    write_operations: z.array(
      z.string().regex(/^(F02-API-0(0[9]|1[03]|14|18|20|21|31)|F14-API-022)$/),
    ),
  }),
  purchasing_access: z.object({
    read_operations: z.array(
      z
        .string()
        .regex(
          /^(F06-API-(00[1245]|023)|F07-API-(00[12679]|01[0189])|F10-API-00[89]|F14-API-(01[67]|03[56]))$/,
        ),
    ),
    write_operations: z.array(
      z
        .string()
        .regex(
          /^(F06-API-(006|007|008)|F07-API-(00[348]|01[2-9])|F10-API-01[01]|F14-API-034)$/,
        ),
    ),
    procurement_evidence_types: z
      .object({
        "F14-API-034": z.array(
          z.enum([
            "distributor_terms",
            "quote_terms",
            "quote_quality",
            "po_line_source",
            "po_owner_decision",
            "po_commitment",
            "receipt_source_document",
            "qc_inspection_record",
            "lot_hold_reason",
            "landed_cost_document",
            "receipt_pricing_cost",
          ]),
        ),
        "F14-API-035": z.array(
          z.enum([
            "distributor_terms",
            "quote_terms",
            "quote_quality",
            "po_line_source",
            "po_owner_decision",
            "po_commitment",
            "receipt_source_document",
            "qc_inspection_record",
            "lot_hold_reason",
            "landed_cost_document",
          ]),
        ),
        "F14-API-036": z.array(
          z.enum([
            "distributor_terms",
            "quote_terms",
            "quote_quality",
            "po_line_source",
            "po_owner_decision",
            "po_commitment",
            "receipt_source_document",
            "qc_inspection_record",
            "lot_hold_reason",
            "landed_cost_document",
          ]),
        ),
      })
      .optional(),
    receiving_access: z
      .object({
        read_operations: z.array(z.string().regex(/^F06-API-(00[1245]|023)$/)),
        write_operations: z.array(z.string().regex(/^F06-API-00[678]$/)),
        can_release: z.boolean().optional(),
        evidence_read_types: z
          .array(
            z.enum([
              "receipt_source_document",
              "qc_inspection_record",
              "lot_hold_reason",
            ]),
          )
          .optional(),
      })
      .optional(),
    count_access: z
      .object({
        read_operations: z.array(z.string().regex(/^F06-API-0(1[0167])$/)),
        write_operations: z.array(
          z.string().regex(/^F06-API-0(1[2-9]|2[012])$/),
        ),
      })
      .optional(),
    landed_cost_access: z
      .object({
        read_operations: z.array(z.string().regex(/^F07-API-018$/)),
        write_operations: z.array(z.string().regex(/^F07-API-019$/)),
      })
      .optional(),
    bundle_access: z
      .object({
        read_operations: z.array(z.string().regex(/^F10-API-00[89]$/)),
        write_operations: z.array(z.string().regex(/^F10-API-01[01]$/)),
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
  auditEvent: (idValue: string, signal?: AbortSignal) =>
    api.get(
      `/admin/audit-events/${identifier.parse(idValue)}`,
      success(auditEvent),
      {
        signal,
      },
    ),
};
