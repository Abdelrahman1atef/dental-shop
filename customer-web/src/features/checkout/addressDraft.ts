/**
 * The delivery address, kept across the sign-in.
 *
 * The buyer types their address before they have an account, then signs in at
 * the moment of buying. The local one-click sign-in leaves the page and comes
 * back, so the form would be empty on return; the draft is held in
 * sessionStorage, which survives the round trip and dies with the tab.
 *
 * Session-only and cleared once an order is placed: a half-typed address from
 * last week is not something anyone should find waiting for them.
 */
export type AddressDraft = {
  recipient_name: string;
  mobile: string;
  street_details: string;
  region_code: string;
  delivery_notes: string;
};

const KEY = "dental-shop.checkout.address";

export const emptyAddress: AddressDraft = {
  recipient_name: "",
  mobile: "",
  street_details: "",
  region_code: "",
  delivery_notes: "",
};

export function readAddressDraft(): AddressDraft {
  try {
    const raw = window.sessionStorage.getItem(KEY);
    if (raw === null) return emptyAddress;
    const parsed: unknown = JSON.parse(raw);
    if (typeof parsed !== "object" || parsed === null) return emptyAddress;
    const values = parsed as Record<string, unknown>;
    const text = (value: unknown) => (typeof value === "string" ? value : "");
    return {
      recipient_name: text(values.recipient_name),
      mobile: text(values.mobile),
      street_details: text(values.street_details),
      region_code: text(values.region_code),
      delivery_notes: text(values.delivery_notes),
    };
  } catch {
    return emptyAddress;
  }
}

export function saveAddressDraft(draft: AddressDraft): void {
  try {
    window.sessionStorage.setItem(KEY, JSON.stringify(draft));
  } catch {
    // A browser that refuses storage still checks out; it only loses the
    // address across the sign-in.
  }
}

export function clearAddressDraft(): void {
  try {
    window.sessionStorage.removeItem(KEY);
  } catch {
    // Nothing to clear if storage was never usable.
  }
}
