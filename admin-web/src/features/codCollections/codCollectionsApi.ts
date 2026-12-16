import { z } from "zod";
import { api, paginated, success } from "@/core/api/client";

const id = z
  .string()
  .regex(/^[1-9][0-9]{0,19}$/)
  .refine((v) => v.length < 20 || v <= "18446744073709551615");

/** The moment as the server writes it: UTC, to the second. */
const moment = z.string().min(1);

/**
 * A money string, exactly as the contract types it: a positive decimal with two places, never a float. The write
 * validates the same shape and the column is `DECIMAL(14,2)` with a `> 0` check, so every row the API records is one
 * this accepts.
 */
const money = z.string().regex(/^[1-9][0-9]{0,9}\.[0-9]{2}$/);

/**
 * One cash-on-delivery collection, as `CodCollectionProjection::detail()` answers it.
 *
 * Ten keys, and no more. There is no fee, net or settlement figure here because none of those exists until a
 * settlement is recorded, and a schema that invented one would be a number the shop cannot stand behind.
 *
 * `remittance_due_at` is the only nullable key: it is the only column in `cod_collections` without NOT NULL, and the
 * write accepts a collection whose due date nobody has set. A schema that demanded a moment there would reject a
 * body the server can send.
 *
 * `status` is the schema's own vocabulary - `pending`, `collected`, `disputed` - and not the console's invention. The
 * write records `collected`; the other two exist in the table's CHECK because the settlement this read does not yet
 * carry will need them.
 */
export const codCollection = z.object({
  id,
  shipment_id: id,
  gross_collected: money,
  currency: z.literal("EGP"),
  collected_at: moment,
  remittance_due_at: moment.nullable(),
  status: z.enum(["pending", "collected", "disputed"]),
  evidence_id: id,
  recorded_by: id,
  recorded_at: moment,
});

export type CodCollection = z.infer<typeof codCollection>;

export const codCollectionsApi = {
  list: (query: Record<string, string | number>, signal?: AbortSignal) =>
    api.list("/admin/cod-collections", paginated(codCollection), {
      query,
      signal,
    }),
  detail: (collectionId: string, signal?: AbortSignal) =>
    api.get(`/admin/cod-collections/${collectionId}`, success(codCollection), {
      signal,
    }),
};
