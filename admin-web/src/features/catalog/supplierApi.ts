import { z } from "zod";
import { api, paginated, success } from "@/core/api/client";
const id = z.string().regex(/^[1-9]\d{0,19}$/);
export const account = z.object({ id, name: z.string(), active: z.boolean() });
export const submission = z.object({
  id,
  supplier: z.string(),
  status: z.literal("pending"),
  brand: z.string(),
  sku_code: z.string(),
  name_ar: z.string(),
  name_en: z.string(),
  pack_variant: z.string(),
});
export type Submission = z.infer<typeof submission>;
const issueInput = z.strictObject({
  name: z.string().trim().min(1).max(120),
  key_digest: z.string().regex(/^[0-9a-f]{64}$/),
});
const decision = z.strictObject({});
const receipt = success(z.object({ id }));
const hex = (bytes: Uint8Array) =>
  Array.from(bytes, (b) => b.toString(16).padStart(2, "0")).join("");
export const supplierApi = {
  accounts: (page: number, signal: AbortSignal) =>
    api.list("/admin/supplier-accounts", paginated(account), {
      query: { page },
      signal,
    }),
  inbox: (page: number, signal: AbortSignal) =>
    api.list("/admin/supplier-submissions", paginated(submission), {
      query: { page },
      signal,
    }),
  generate: () => hex(crypto.getRandomValues(new Uint8Array(32))),
  issue: async (name: string, key: string) => {
    const digest = await crypto.subtle.digest(
      "SHA-256",
      new TextEncoder().encode(key),
    );
    return api.mutate("POST", "/admin/supplier-accounts", receipt, {
      body: issueInput.parse({ name, key_digest: hex(new Uint8Array(digest)) }),
    });
  },
  revoke: (value: string) =>
    api.mutate(
      "POST",
      "/admin/supplier-accounts/" + id.parse(value) + "/revoke",
      receipt,
      { body: decision.parse({}) },
    ),
  decline: (value: string) =>
    api.mutate(
      "POST",
      "/admin/supplier-submissions/" + id.parse(value) + "/decline",
      receipt,
      { body: decision.parse({}) },
    ),
};
