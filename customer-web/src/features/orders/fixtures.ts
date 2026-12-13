import type { CustomerOrder } from "./ordersApi";

/** One order, as F04-API-001 returns it. Shared by the two order tests. */
export function order(over: Partial<CustomerOrder> = {}): CustomerOrder {
  return {
    id: "77",
    order_number: "DS-0077",
    order_state: "confirmed",
    payment_method: "cod",
    confirmed_at: "2026-12-12T09:05:00.000000Z",
    self_cancel_until: "2026-12-12T09:35:00.000000Z",
    subtotal: "370.00",
    discount_total: "0.00",
    tax_total: null,
    delivery_fee: null,
    grand_total: "370.00",
    currency: "EGP",
    current_revision: 1,
    version: 2,
    created_at: "2026-12-12T09:00:00.000000Z",
    payment_state: "unpaid",
    delivery_state: "not_dispatched",
    refund_state: "none",
    allowed_actions: [],
    items: [
      {
        line_key: "l1",
        revision: 1,
        sku_id: "41",
        sku_code_snapshot: "GLV-NIT-M",
        name_ar_snapshot: "جوانتي نيتريل",
        name_en_snapshot: "Nitrile gloves",
        pack_snapshot: "box of 100",
        quantity: 2,
        unit_price: "185.00",
        discount_amount: "0.00",
        tax_amount: null,
        line_total: "370.00",
      },
    ],
    address: {
      recipient_name: "Samir Fathy",
      mobile: "201012345678",
      street_details: "12 El Gomhoria St",
      region_code: "DK",
      region_label: "Dakahlia",
      delivery_notes: null,
      revision: 1,
    },
    ...over,
  };
}
