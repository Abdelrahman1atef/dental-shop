import type { Eligibility } from "./catalogApi";

export { formatMoney, priceRange } from "@/core/utils";

/** The fields every buyable row carries, whether it is a product or a variant. */
export type Buyable = {
  is_purchasable: boolean;
  in_stock: boolean;
  eligibility_status: Eligibility;
};

/**
 * Every state the badge can be in, as a value and not only a type: the badge's class
 * is built from the member, so a state added here without a rule in the stylesheet
 * has to fail a test rather than render as a bare chip.
 */
export const BUY_KINDS = [
  "available",
  "sign_in",
  "out_of_stock",
  "unavailable",
] as const;

export type BuyKind = (typeof BUY_KINDS)[number];

export type BuyState = { kind: BuyKind; label: [string, string] };

/**
 * The buy state, read from the fields the API derives and never recomputed here.
 *
 * The order of the checks is the order a buyer meets them: something that cannot
 * be bought at all, then something that is not there, then something they must
 * sign in for. `sign_in_required` is what a visitor gets for a buyable variant,
 * because buying is the only thing an account is for.
 */
/** What is on the shelf, which is not the same question as what he can do. */
export function availability(row: Buyable): BuyState {
  // Unreachable from the catalogue today: the listing and the grid only carry rows the shop can sell, so a
  // `!is_purchasable` row cannot arrive from them. It is kept because it can fire the moment a price-on-request
  // path exists, and because a cart line can still come back unpurchasable (SKU_UNPRICED, PRICE_CHANGED).
  if (!row.is_purchasable) {
    return { kind: "unavailable", label: ["Not available", "غير متاح"] };
  }
  if (!row.in_stock) {
    return { kind: "out_of_stock", label: ["Out of stock", "غير متوفر"] };
  }
  if (row.eligibility_status === "unknown") {
    return {
      kind: "unavailable",
      label: ["Availability unknown", "التوفر غير معروف"],
    };
  }
  return { kind: "available", label: ["In stock", "متوفر"] };
}

/**
 * What the buyer can do here, which since the guest cart is not the same as
 * what checkout will ask for: a visitor may put a product in the cart with no
 * account, and eligibility is the checkout's question, not the cart's.
 */
export function cartAction(row: Buyable): {
  kind: "add" | "blocked";
  label: [string, string];
} {
  // Unreachable from the catalogue today: the listing and the grid only carry rows the shop can sell, so a
  // `!is_purchasable` row cannot arrive from them. It is kept because it can fire the moment a price-on-request
  // path exists, and because a cart line can still come back unpurchasable (SKU_UNPRICED, PRICE_CHANGED).
  if (!row.is_purchasable) {
    return { kind: "blocked", label: ["Not available", "غير متاح"] };
  }
  if (!row.in_stock) {
    return { kind: "blocked", label: ["Out of stock", "غير متوفر"] };
  }
  return { kind: "add", label: ["Add to cart", "أضف إلى السلة"] };
}

export function buyState(row: Buyable): BuyState {
  // Unreachable from the catalogue today: the listing and the grid only carry rows the shop can sell, so a
  // `!is_purchasable` row cannot arrive from them. It is kept because it can fire the moment a price-on-request
  // path exists, and because a cart line can still come back unpurchasable (SKU_UNPRICED, PRICE_CHANGED).
  if (!row.is_purchasable) {
    return { kind: "unavailable", label: ["Not available", "غير متاح"] };
  }
  if (!row.in_stock) {
    return { kind: "out_of_stock", label: ["Out of stock", "غير متوفر"] };
  }
  if (row.eligibility_status === "sign_in_required") {
    return { kind: "sign_in", label: ["Sign in to buy", "سجّل الدخول للشراء"] };
  }
  if (row.eligibility_status === "eligible") {
    return { kind: "available", label: ["Add to cart", "أضف إلى السلة"] };
  }
  return {
    kind: "unavailable",
    label: ["Availability unknown", "التوفر غير معروف"],
  };
}

export type Axis = {
  code: string;
  name: [string, string];
  values: { value: [string, string]; key: string }[];
};

/**
 * The option axes the product's variants carry, in the order the API sent them.
 *
 * A key is `value_en`, which is what the option rows carry for both languages;
 * two variants never share one value of the same axis, so a selection is a map
 * from axis code to that key.
 */
export function axesOf(
  variants: {
    option_values: {
      option_code: string;
      option_name_ar: string;
      option_name_en: string;
      value_ar: string;
      value_en: string;
      sort_order: number;
    }[];
  }[],
): Axis[] {
  const axes = new Map<string, Axis>();
  for (const variant of variants) {
    for (const option of variant.option_values) {
      let axis = axes.get(option.option_code);
      if (axis === undefined) {
        axis = {
          code: option.option_code,
          name: [option.option_name_en, option.option_name_ar],
          values: [],
        };
        axes.set(option.option_code, axis);
      }
      if (!axis.values.some((entry) => entry.key === option.value_en)) {
        axis.values.push({
          key: option.value_en,
          value: [option.value_en, option.value_ar],
        });
      }
    }
  }
  return [...axes.values()];
}

/**
 * The variant a selection names, or undefined when no variant carries exactly
 * that combination.
 *
 * Set equality, not containment: a variant names the selection when it carries
 * exactly the chosen axes, each at the chosen value. One row per axis per SKU
 * makes the row count the axis count, so a partial selection names nothing and
 * the page keeps showing the product's range instead of one variant's price. A
 * narrower variant is still named when the buyer has chosen exactly its axes.
 */
export function variantFor<
  T extends { option_values: { option_code: string; value_en: string }[] },
>(variants: T[], selection: Record<string, string>): T | undefined {
  const chosen = Object.keys(selection);
  if (chosen.length === 0) return undefined;
  return variants.find(
    (variant) =>
      variant.option_values.length === chosen.length &&
      variant.option_values.every(
        (option) => selection[option.option_code] === option.value_en,
      ),
  );
}

/** Whether a value of one axis still has a variant with everything else chosen. */
export function valueAvailable<
  T extends {
    option_values: { option_code: string; value_en: string }[];
  },
>(variants: T[], selection: Record<string, string>, code: string, key: string) {
  const candidate = { ...selection, [code]: key };
  const others = Object.entries(candidate).filter(([entry]) => entry !== code);
  return variants.some(
    (variant) =>
      variant.option_values.some(
        (option) => option.option_code === code && option.value_en === key,
      ) &&
      others.every(([otherCode, otherValue]) =>
        variant.option_values.some(
          (option) =>
            option.option_code === otherCode && option.value_en === otherValue,
        ),
      ),
  );
}

/**
 * The pack line, in the language the page is in.
 *
 * The catalogue stores one bilingual string per pack — `علبة 100 / box of 100` — Arabic
 * first, Latin second. Printed whole inside a right-to-left paragraph, the bidi
 * algorithm reorders the Latin half and it reads as `علبة 100/100 box`, so the page
 * picks its own half instead. A pack with no separator is shown as it is: guessing
 * which half is which would be worse than showing what the data says.
 */
export function packLabel(
  pack: string | null | undefined,
  arabic: boolean,
): string | null {
  if (pack === null || pack === undefined) return null;
  const halves = pack.split(" / ");
  if (halves.length < 2) return pack.trim();
  // Which half is which is a property of the script, not of the position: the field
  // is only a string, so an admin may type the pair either way round.
  const arabicHalf = halves.find((half) => /[\u0600-\u06FF]/.test(half));
  const latinHalf = halves.find((half) => !/[\u0600-\u06FF]/.test(half));
  const chosen = arabic ? (arabicHalf ?? latinHalf) : (latinHalf ?? arabicHalf);
  return chosen === undefined ? pack.trim() : chosen.trim();
}

/**
 * The price as the card says it: "من 175.00 إلى 195.00 ج.م" for a range, one price for
 * a product that has one. Written in words rather than with a dash because an en dash
 * between two numbers in an RTL line puts the currency in the middle of the range.
 */
export function priceLabel(
  from: string | null,
  to: string | null,
  arabic: boolean,
): string {
  if (from === null && to === null) {
    return arabic ? "السعر عند الطلب" : "Price on request";
  }
  if (from === null || to === null || from === to) {
    const one = (from ?? to) as string;
    return `${one} ${arabic ? "ج.م" : "EGP"}`;
  }
  return arabic ? `من ${from} إلى ${to} ج.م` : `${from} – ${to} EGP`;
}
