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
 * The same range as two parts, so a card can let the dash break between them.
 *
 * A card footer is a narrow column: "175.00 EGP - 195.00 EGP" is one unbreakable string, and a
 * string that cannot break overflows the card rather than wrapping. Each number stays whole, and
 * the separator is the place the line is allowed to break.
 */
export function priceParts(
  from: string | null,
  to: string | null,
): {
  first: string | null;
  second: string | null;
} {
  const low = formatMoney(from);
  const high = formatMoney(to);
  if (low === null && high === null) return { first: null, second: null };
  if (low === null || high === null || from === to)
    return { first: low ?? high, second: null };
  return { first: low, second: high };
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
  // The bands are the language's, not a range anyone guessed: `many` is eleven to
  // ninety-nine and takes the accusative singular, while a hundred and a hundred and one
  // are `other`, which takes the plain singular. Mapping `other` onto صنفًا would have the
  // page say "100 صنفًا" to a reader who would never write it.
  const word =
    form === "two"
      ? "صنفان"
      : form === "few"
        ? "أصناف"
        : form === "many"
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
