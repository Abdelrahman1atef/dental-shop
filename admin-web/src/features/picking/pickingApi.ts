import { z } from "zod";
import { api, paginated, success } from "@/core/api/client";

/**
 * F05-API-001, 002 and 003 as `App\Picking\PickProjection` returns them.
 *
 * The list is `Pick` without its lines: it is a page of picks to choose from, and
 * one query per row for lines is a cost nobody asked for. The detail carries the
 * lines and the exceptions, and its ETag is the revision the pack and validate
 * moves of the next slice will be guarded against.
 */

const id = z
  .string()
  .regex(/^[1-9][0-9]{0,19}$/)
  .refine((value) => value.length < 20 || value <= "18446744073709551615");
const moment = z.iso.datetime();

export const pickStatuses = [
  "picking",
  "exception",
  "packed",
  "validated",
] as const;

/**
 * A read is lenient, a request is strict. These four shapes are answers, and an answer that carries a field this
 * screen does not read is a widened contract, not a broken one: `z.object` strips it, `z.strictObject` threw a
 * contract rejection for a response the panel could have shown. The added-field detection those strict objects used to
 * provide now lives in `adminReadInventorySeeded.test.ts`, which compares the recorded bodies against these shapes at
 * every level - so the coupling to what the screen parses stays, and only the throw goes. #306.
 */
const summary = z.object({
  id,
  order_id: id,
  status: z.enum(pickStatuses),
  revision: z.int().min(1),
  created_at: moment,
  packed_at: moment.nullable(),
  validated_at: moment.nullable(),
});

const line = z.object({
  pick_pack_line_id: id,
  reservation_id: id,
  lot_id: id.nullable(),
  quantity: z.int().positive(),
  status: z.enum(["allocated", "reversed"]),
  reversed_at: moment.nullable(),
  reversal_reason: z.string().max(500).nullable(),
});

const exception = z.object({
  id,
  pick_pack_line_id: id.nullable(),
  reservation_id: id,
  reason: z.string().min(1).max(500),
  recorded_at: moment,
});

const detail = summary.extend({
  lines: z.array(line).max(200),
  exceptions: z.array(exception).max(200),
});

/**
 * The one shipment row F05-API-009 answers with (`App\Picking\ShipmentProjection`).
 *
 * The carrier fields and the handover moment are what the record exists for: they are the shop's only evidence that the
 * box left with somebody, so the answer carries them rather than an id the caller has to resolve. The order itself is
 * not in the answer, because the command moved it and the screen re-reads it.
 */
const shipment = z.object({
  id,
  order_id: id,
  carrier_code: z.string().min(1).max(60),
  carrier_reference: z.string().min(1).max(150),
  handover_at: moment.nullable(),
  evidence_id: id,
  // An account id. The read's field of the same name, F05-API-011, answers the dispatcher's display name from
  // App\Picking\ShipmentReadProjection, so neither field is a substitute for the other.
  dispatched_by: id,
  dispatched_at: moment.nullable(),
});

/**
 * The two shapes the seeded read inventory decodes. They are the panel's own schemas rather than copies written for
 * the test, so the fixture is checked against what the screen actually parses.
 */
export const pick = summary;
export const pickDetail = detail;

export type Pick = z.infer<typeof summary>;
export type Shipment = z.infer<typeof shipment>;
export type PickDetail = z.infer<typeof detail>;
export type PickStatus = (typeof pickStatuses)[number];

export type PickQuery = {
  order_id?: string;
  status?: PickStatus;
  sort_by?: "id";
  sort_direction?: "asc" | "desc";
  page?: number;
  per_page?: number;
};

/** The endpoint refuses a query key it does not name, so an unset filter is left out. */
function parameters(query: PickQuery) {
  const result: Record<string, string | number> = {};
  for (const [key, value] of Object.entries(query)) {
    if (value === undefined || value === "") continue;
    result[key] = value as string | number;
  }
  return result;
}

export const pickingApi = {
  list: (query: PickQuery = {}, signal?: AbortSignal) =>
    api.list("/admin/picks", paginated(summary), {
      query: parameters(query),
      signal,
    }),
  pick: (idValue: string, signal?: AbortSignal) =>
    api.get(`/admin/picks/${id.parse(idValue)}`, success(detail), { signal }),
  /**
   * F05-API-004: a short, damaged or invalid line pauses the pick. The reason is the record; evidence is optional in
   * the contract and arrives with the pack and dispatch slice, where a handover cannot be recorded without it.
   */
  exception: (
    pickId: string,
    input: { reservation_id: string; reason: string },
    ifMatch: string,
    key: string,
  ) =>
    api.mutate(
      "POST",
      `/admin/picks/${id.parse(pickId)}/exceptions`,
      success(detail),
      {
        body: input,
        ifMatch,
        idempotencyKey: key,
      },
    ),
  /** F05-API-005: give up one allocation before handover. The line stays as history, marked reversed. */
  reverse: (
    pickId: string,
    input: { pick_pack_line_id: string; reason: string },
    ifMatch: string,
    key: string,
  ) =>
    api.mutate(
      "POST",
      `/admin/picks/${id.parse(pickId)}/reversals`,
      success(detail),
      {
        body: input,
        ifMatch,
        idempotencyKey: key,
      },
    ),
  /**
   * F05-API-006: allocate against a hold the order already has. The quantity is the caller's, not the hold's - a pick
   * of part of a hold is a real pick - and the server refuses more than the hold still has.
   */
  allocate: (
    pickId: string,
    input: { items: { reservation_id: string; quantity: number }[] },
    ifMatch: string,
    key: string,
  ) =>
    api.mutate(
      "POST",
      `/admin/picks/${id.parse(pickId)}/allocations`,
      success(detail),
      {
        body: input,
        ifMatch,
        idempotencyKey: key,
      },
    ),
  /**
   * F05-API-003. The body names one reservation per line at the quantity the hold
   * carries; the precondition is the *order's* tag, because a pick created against
   * a stale read could allocate holds the buyer has since cancelled.
   */
  /**
   * F05-API-007: pack a pick whose every reservation is allocated in full. The body is empty by contract - the server
   * refuses anything in it - so the client sends nothing it could guess: no lines, no quantities, no totals.
   */
  pack: (pickId: string, ifMatch: string, key: string) =>
    api.mutate(
      "POST",
      `/admin/picks/${id.parse(pickId)}/pack`,
      success(detail),
      {
        body: {},
        ifMatch,
        idempotencyKey: key,
      },
    ),
  /**
   * F05-API-008: validation is a decision, so it is recorded with a reason. Evidence is optional in this contract and
   * is what the dispatch slice will require, so it is passed only when the person gives one.
   */
  validate: (
    pickId: string,
    input: { reason: string; evidence_id?: string },
    ifMatch: string,
    key: string,
  ) =>
    api.mutate(
      "POST",
      `/admin/picks/${id.parse(pickId)}/validate`,
      success(detail),
      {
        body: input,
        ifMatch,
        idempotencyKey: key,
      },
    ),
  create: (
    input: {
      order_id: string;
      items: { reservation_id: string; quantity: number }[];
    },
    ifMatch: string,
    key: string,
  ) =>
    api.mutate("POST", "/admin/picks", success(summary), {
      body: input,
      ifMatch,
      idempotencyKey: key,
    }),
  /**
   * F05-API-009: hand the order over. The path is the order's because the order is what the command locks and moves,
   * and the precondition is the *order's* tag rather than the pick's: a handover against a stale read could consume
   * holds the buyer has since cancelled.
   *
   * The handover document is required by the contract and by this client: the server refuses an id that is not a
   * `dispatch_handover` staged by this admin, so a form that could send anything else would be offering a 422.
   */
  dispatch: (
    orderId: string,
    input: {
      carrier_code: string;
      carrier_reference: string;
      handover_at: string;
      evidence_id: string;
    },
    ifMatch: string,
    key: string,
  ) =>
    api.mutate(
      "POST",
      `/admin/orders/${id.parse(orderId)}/dispatch`,
      success(shipment),
      {
        body: z
          .strictObject({
            carrier_code: z.string().trim().min(1).max(60),
            carrier_reference: z.string().trim().min(1).max(150),
            handover_at: moment,
            evidence_id: id,
          })
          .parse(input),
        ifMatch,
        idempotencyKey: key,
      },
    ),
};
