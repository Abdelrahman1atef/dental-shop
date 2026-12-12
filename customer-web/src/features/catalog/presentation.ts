import type { Eligibility } from "./catalogApi";

/** The fields every buyable row carries, whether it is a product or a variant. */
export type Buyable = {
  is_purchasable: boolean;
  in_stock: boolean;
  eligibility_status: Eligibility;
};

export type BuyKind = "available" | "sign_in" | "out_of_stock" | "unavailable";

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

export function buyState(row: Buyable): BuyState {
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

/**
 * A price, with Western digits in both languages: an Egyptian trade catalogue
 * prints `175.00 EGP`, and Arabic-Indic digits inside a right-to-left line put
 * the currency on the wrong side of the number.
 */
export function formatMoney(value: string | null) {
  if (value === null) return null;
  const amount = Number(value);
  if (!Number.isFinite(amount)) return `${value} EGP`;
  return `${new Intl.NumberFormat("en-EG", {
    minimumFractionDigits: 2,
    maximumFractionDigits: 2,
  }).format(amount)} EGP`;
}

/** The range over the purchasable variants, as the product row returns it. */
export function priceRange(from: string | null, to: string | null) {
  const low = formatMoney(from);
  const high = formatMoney(to);
  if (low === null && high === null) return null;
  if (low === null || high === null || from === to) return low ?? high;
  return `${low} – ${high}`;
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
