import { clsx, type ClassValue } from "clsx";
import { twMerge } from "tailwind-merge";
export const cn = (...values: ClassValue[]) => twMerge(clsx(values));

/**
 * A price, with Western digits in both languages: an Egyptian trade catalogue
 * prints `175.00 EGP`, and Arabic-Indic digits inside a right-to-left line put
 * the currency on the wrong side of the number.
 *
 * The order of the words is fixed here and stays fixed. Where it sits in a
 * right-to-left line is the renderer's problem, and the answer is <bdi> around
 * the price, not a second format.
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

/**
 * How many items a speciality holds, in the form the number takes.
 *
 * Arabic counts by the shape of the number, not by a single plural: two takes the dual,
 * three to ten the plural, and eleven and up the singular accusative. One string for all
 * of them reads as a mistake to anyone who speaks it, so the boundary is where the test is.
 */
export function countLabel(count: number, arabic: boolean) {
  if (!arabic) return `${count} ${count === 1 ? "item" : "items"}`;
  const form = new Intl.PluralRules("ar-EG").select(count);
  const word =
    form === "two"
      ? "صنفان"
      : form === "few"
        ? "أصناف"
        : form === "many" || form === "other"
          ? "صنفًا"
          : "صنف";
  return `${count} ${word}`;
}

/**
 * A moment as a date and time, in the reader's language.
 *
 * Orders carry UTC instants; the buyer reads them in the shop's own clock, so
 * the browser's zone decides and the language decides the wording.
 */
export function formatMoment(value: string | null, language: string) {
  if (value === null) return null;
  const at = new Date(value);
  if (Number.isNaN(at.getTime())) return null;
  return new Intl.DateTimeFormat(language === "ar" ? "ar-EG" : "en-GB", {
    dateStyle: "medium",
    timeStyle: "short",
  }).format(at);
}
