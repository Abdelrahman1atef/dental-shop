import { describe, expect, it } from "vitest";
import { formatMoment } from "./moment";

describe("formatMoment", () => {
  it("writes an ISO instant the way a person reads it, in the console's language", () => {
    const iso = "2026-12-15T21:14:42.000000Z";
    // The exact string depends on the runner's timezone, so the assertion is on the shape: no `T`, no fractional
    // seconds, no trailing Z, and the year in it. A raw ISO string fails all four.
    for (const arabic of [false, true]) {
      const written = formatMoment(iso, arabic);
      expect(written).not.toBeNull();
      expect(written).not.toContain("T");
      expect(written).not.toContain("Z");
      expect(written).not.toMatch(/\.\d{3,}/);
      // The digits are the locale's: `ar-EG` writes ٢٠٢٦ where `en-GB` writes 2026, so the assertion is that the
      // year survived at all rather than which glyphs it used.
      expect(written).toMatch(/2026|٢٠٢٦/);
    }
  });

  it("leaves an absent moment absent, and a date-only value a date", () => {
    expect(formatMoment(null, false)).toBeNull();
    // A date-only value parses on its own, and renders without a time only when the caller asks: the panel that
    // means a date says so, the one that means a moment gets the moment.
    expect(formatMoment("2026-12-15", false)).toContain("2026");
    const dateOnly = formatMoment("2026-12-15", false, { dateOnly: true });
    expect(dateOnly).not.toBeNull();
    expect(dateOnly).toContain("2026");
    expect(dateOnly).not.toContain(":");
  });

  it("returns a value it cannot parse unchanged rather than inventing Invalid Date", () => {
    expect(formatMoment("not a moment", false)).toBe("not a moment");
  });

  it("takes a Date as readily as a string", () => {
    const date = new Date("2026-12-15T21:14:42.000Z");
    expect(formatMoment(date, false)).toBe(
      formatMoment(date.toISOString(), false),
    );
  });
});
