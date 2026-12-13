/**
 * The brand, in one place.
 *
 * The logo files are the owner's, and they are about to change again: a cleaner pair was drawn
 * and vector versions are being prepared. So the paths live here and nothing else names them, and
 * each can be overridden by an environment variable, which makes a new file a configuration
 * change rather than a code change.
 *
 * A file that is missing is not a broken image: every consumer falls back to the wordmark, which
 * is the name set in the brand's own type. The shop must read as KelanCare whether or not the
 * artwork arrived.
 */
export const BRAND = {
  name: "KelanCare",
  /**
   * The bilingual lockup, on light surfaces: the mark, the name and both descriptor lines in the
   * one file. Set the height and let the width follow (3.957:1).
   */
  logoFull:
    (import.meta.env.VITE_BRAND_LOGO_FULL as string | undefined) ??
    "/brand/kelancare-lockup.svg",
  /** The same lockup knocked out for the navy footer, where the navy name would disappear. */
  logoFullLight:
    (import.meta.env.VITE_BRAND_LOGO_FULL_LIGHT as string | undefined) ??
    "/brand/kelancare-lockup-white.svg",
  /** The mark alone on a light surface: a square slot, a loading state, a small badge. */
  logoMark:
    (import.meta.env.VITE_BRAND_LOGO_MARK as string | undefined) ??
    "/brand/kelancare-mark.svg",
  /** The mark alone on a dark surface. */
  logoMarkLight:
    (import.meta.env.VITE_BRAND_LOGO_MARK_LIGHT as string | undefined) ??
    "/brand/kelancare-mark-white.svg",
  /** Where a new pair is dropped in, so the slot never has to be edited to change the artwork. */
  descriptorAr: "مستلزمات وتجهيزات طب الأسنان",
  descriptorEn: "Dental Supplies & Equipment",
} as const;
