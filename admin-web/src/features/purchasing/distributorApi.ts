import { z } from "zod";
import { api, paginated, success } from "@/core/api/client";

const identifier = z.string().regex(/^[1-9][0-9]{0,19}$/);
const distributor = z.object({
  id: identifier,
  legal_name: z.string().min(1).max(255),
  contact_details: z.string().max(255).nullable(),
  terms_document_id: identifier.nullable(),
  status: z.enum(["pending", "approved", "disabled"]),
  version: z.number().int().positive(),
});

export type Distributor = z.infer<typeof distributor>;
export type DistributorListQuery = {
  page: number;
  per_page: number;
  sort_by: "id" | "legal_name";
  sort_direction: "asc" | "desc";
  status?: Distributor["status"];
  search?: string;
};

export const distributorApi = {
  list: (query: DistributorListQuery, signal?: AbortSignal) =>
    api.list("/admin/distributors", paginated(distributor), { signal, query }),
  detail: (id: string, signal?: AbortSignal) =>
    api.get(
      `/admin/distributors/${identifier.parse(id)}`,
      success(distributor),
      { signal },
    ),
  create: (body: unknown, key: string) =>
    api.mutate("POST", "/admin/distributors", success(distributor), {
      idempotencyKey: key,
      body: z
        .strictObject({
          legal_name: z.string().min(1).max(255),
          contact_details: z.string().max(255).nullable().optional(),
          terms_document_id: identifier.optional(),
        })
        .parse(body),
    }),
  update: (id: string, etag: string, body: unknown) =>
    api.mutate(
      "PATCH",
      `/admin/distributors/${identifier.parse(id)}`,
      success(distributor),
      {
        ifMatch: etag,
        body: z
          .strictObject({
            legal_name: z.string().min(1).max(255).optional(),
            contact_details: z.string().max(255).nullable().optional(),
            terms_document_id: identifier.optional(),
          })
          .parse(body),
      },
    ),
};
