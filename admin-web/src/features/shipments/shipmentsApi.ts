import { z } from "zod";
import { api, paginated, success } from "@/core/api/client";

const id = z
  .string()
  .regex(/^[1-9][0-9]{0,19}$/)
  .refine((v) => v.length < 20 || v <= "18446744073709551615");

/** The moment as the server writes it: UTC, to the second. */
const moment = z.string().min(1);

/**
 * A shipment row as the list answers it. No status: a shipment has none until
 * delivery attempts and the return receipt exist to move it, so the screen must
 * not invent one.
 */
export const shipmentSummary = z.object({
  id,
  order_id: id,
  order_number: z.string().min(1),
  carrier_code: z.string().min(1).max(60),
  carrier_reference: z.string().min(1).max(150),
  handover_at: moment,
  dispatched_at: moment,
});

/**
 * The handover document as one fact: the document, the moment it was staged and
 * the moment the handover consumed it. The server refuses a shipment whose
 * document its own handover did not consume, so a rendered row always carries
 * `consumed`.
 */
export const shipmentEvidence = z.object({
  id,
  document_type: z.literal("dispatch_handover"),
  original_name: z.string().nullable(),
  mime_type: z.string().min(1),
  byte_size: z.int().positive(),
  staged_at: moment,
  consumed_at: moment,
  state: z.literal("consumed"),
});

export const shipmentDetail = shipmentSummary.extend({
  // The person who handed the parcel over, by name: the read joins the account, so this is the account's display name
  // (VARCHAR(150), NOT NULL) and never the id. A schema that demanded an id here would reject every real answer.
  dispatched_by: z.string().min(1).max(150),
  evidence: shipmentEvidence,
});

export type ShipmentSummary = z.infer<typeof shipmentSummary>;
export type ShipmentDetail = z.infer<typeof shipmentDetail>;

export const shipmentsApi = {
  list: (query: Record<string, string | number>, signal?: AbortSignal) =>
    api.list("/admin/shipments", paginated(shipmentSummary), { query, signal }),
  detail: (shipmentId: string, signal?: AbortSignal) =>
    api.get(`/admin/shipments/${shipmentId}`, success(shipmentDetail), {
      signal,
    }),
};
