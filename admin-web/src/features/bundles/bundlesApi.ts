import { z } from "zod";
import { api, paginated, success } from "@/core/api/client";

const id = z
  .string()
  .regex(/^[1-9][0-9]{0,19}$/)
  .refine((v) => v.length < 20 || v <= "18446744073709551615");

export const bundleLine = z.object({
  sku_id: id,
  quantity: z.number().int().positive().max(4294967295),
});

/** Proposed field list: S02 names Bundle but no approved document lists its fields. */
export const bundle = z.object({
  id,
  code: z.string(),
  name_ar: z.string(),
  name_en: z.string(),
  status: z.literal("draft"),
  version: z.number().int().positive(),
  items: z.array(bundleLine),
});

export type Bundle = z.infer<typeof bundle>;
export type BundleLine = z.infer<typeof bundleLine>;

const composition = z.strictObject({
  code: z.string().trim().min(1).max(60),
  name_ar: z.string().trim().min(1).max(180),
  name_en: z.string().trim().min(1).max(180),
  items: z.array(bundleLine).min(1),
});

export const bundlesApi = {
  list: (query: Record<string, string | number>, signal?: AbortSignal) =>
    api.list("/admin/bundles", paginated(bundle), { query, signal }),
  detail: (bundleId: string, signal?: AbortSignal) =>
    api.get(`/admin/bundles/${id.parse(bundleId)}`, success(bundle), {
      signal,
    }),
  create: (body: z.input<typeof composition>, key: string) =>
    api.mutate("POST", "/admin/bundles", success(bundle), {
      body: composition.parse(body),
      idempotencyKey: key,
    }),
  replaceComposition: (
    bundleId: string,
    body: z.input<typeof composition>,
    ifMatch: string,
    key: string,
  ) =>
    api.mutate(
      "PATCH",
      `/admin/bundles/${id.parse(bundleId)}`,
      success(bundle),
      {
        body: composition.parse(body),
        idempotencyKey: key,
        ifMatch,
      },
    ),
};
