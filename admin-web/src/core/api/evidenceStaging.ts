import { z } from "zod";
import { api, success } from "./client";

/**
 * F14-API-034, the one path a document takes into the shop.
 *
 * It lives in core rather than in a feature because the types are procurement types that several features stage -
 * receiving a receipt, a purchase order's commitment, and now the handover document dispatch cannot record without -
 * and a feature may not import another feature (ARCH-WEB-003). One call, one schema, so a type that stages in one
 * screen stages in all of them.
 *
 * The upload is multipart because the bytes are the evidence. The answer carries the evidence id the consuming command
 * names, and a staging handle the caller may read the metadata back with; the handle is null on a replay, which is the
 * server saying this upload was already counted.
 */
const id = z
  .string()
  .regex(/^[1-9][0-9]{0,19}$/)
  .refine((value) => value.length < 20 || value <= "18446744073709551615");

const staged = z.object({
  id,
  staging_handle: z
    .string()
    .regex(/^[A-Za-z0-9_-]{43}$/)
    .nullable(),
  state: z.enum(["staged", "consumed", "expired"]).optional(),
  document_type: z.string().optional(),
  mime_type: z.enum(["application/pdf", "image/jpeg", "image/png"]).optional(),
  byte_size: z.string().optional(),
  sha256: z.string().optional(),
  original_name: z.string().nullable().optional(),
  expires_at: z.iso.datetime().optional(),
});

export type StagedEvidence = z.infer<typeof staged>;

export function stageEvidence(file: File, type: string, key: string) {
  const form = new FormData();
  form.set("file", file);
  form.set("document_type", type);
  return api.mutate(
    "POST",
    "/admin/procurement-evidence/staging",
    success(staged),
    { idempotencyKey: key, body: form },
  );
}
