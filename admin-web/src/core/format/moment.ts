/**
 * A moment, written the way a person reads it.
 *
 * The API sends ISO 8601 - `2026-12-15T21:14:42.000000Z` - and that string is a serial number in a sentence: no
 * locale, no timezone conversion, six decimal places and a `Z`, in an Arabic interface. Four screens rendered it
 * straight into the page and three others each built their own formatter, which is the shape #279 found in the
 * buttons: a treatment written inline in a few places and skipped in the next file.
 *
 * So there is one formatter, here, and every screen reaches for it. The locale follows the console's language, the
 * date is medium and the time is short, because a person reads "15 Dec 2026, 23:14" and not the machine's instant.
 *
 * `null` stays `null` so a caller can decide what an absent moment means on its own screen, and a value that cannot
 * be parsed comes back unchanged rather than as "Invalid Date": a screen showing the server's own string is a
 * visible defect, while "Invalid Date" is a defect that reads as a formatting quirk.
 */

/** The console's two languages, as `Intl` names them. */
const locale = (arabic: boolean) => (arabic ? "ar-EG" : "en-GB");

export function formatMoment(
  value: string | Date | null,
  arabic: boolean,
  options: { dateOnly?: boolean } = {},
): string | null {
  if (value === null) return null;
  const date =
    value instanceof Date
      ? value
      : new Date(value.length === 10 ? `${value}T00:00:00` : value);
  if (Number.isNaN(date.getTime())) {
    return typeof value === "string" ? value : null;
  }
  return new Intl.DateTimeFormat(locale(arabic), {
    dateStyle: "medium",
    ...(options.dateOnly === true ? {} : { timeStyle: "short" as const }),
  }).format(date);
}
