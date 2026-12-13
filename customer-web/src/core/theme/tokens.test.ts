import { readFileSync } from "node:fs";
import { resolve } from "node:path";
import { expect, it } from "vitest";

// Read from disk rather than importing the stylesheet: the test runner stubs CSS
// imports, so an import would hand every assertion an empty string and pass.
const css = readFileSync(
  resolve(process.cwd(), "src/core/theme/index.css"),
  "utf8",
);

/**
 * The stylesheet as the source of truth for the direction's tokens. These read the file
 * itself, so a stray value added later fails here rather than showing up as a page that
 * quietly stops matching the others.
 */
const declarations = (property: string) =>
  [...css.matchAll(new RegExp(`${property}:\\s*([^;]+);`, "g"))].map((match) =>
    match[1].trim(),
  );

it("uses the four radii and no others", () => {
  const allowed = new Set([
    "var(--radius-pill)",
    "var(--radius-card)",
    "var(--radius-media)",
    "var(--radius-field)",
  ]);

  const used = new Set(declarations("border-radius"));

  expect([...used].sort()).toEqual([...allowed].sort());
});

it("declares those four radii once, as tokens", () => {
  expect(declarations("--radius-pill")).toEqual(["999px"]);
  expect(declarations("--radius-card")).toEqual(["22px"]);
  expect(declarations("--radius-media")).toEqual(["12px"]);
  expect(declarations("--radius-field")).toEqual(["10px"]);
});

it("sets Arabic in Cairo and Latin in Plus Jakarta Sans", () => {
  // The stack is one token, used by the page and by every scale shorthand.
  const stack = declarations("--font-stack")[0];

  expect(stack).toContain("Plus Jakarta Sans Variable");
  expect(stack).toContain("Cairo Variable");
  // Cairo after the Latin face, so a mixed line falls back per glyph rather than
  // handing the whole page to a font that has no Arabic in it.
  expect(stack.indexOf("Plus Jakarta Sans")).toBeLessThan(
    stack.indexOf("Cairo"),
  );
});

it("keeps the palette, including its deliberate drift from the documented system", () => {
  expect(css).toContain("--ui-primary: #0e6e78;");
  expect(css).toContain("--ui-ink: #12262e;");
  expect(css).toContain("--ui-muted: #596c74;");
  expect(css).toContain("--ui-border: #dde5e8;");
  expect(css).toContain("--ui-control-border: #75868e;");
  // UI-01 documents muted as #6b7c83 and the background as #f5f8f9. Both were changed
  // on purpose: the documented muted measures 4.07:1 on its background, this one 5.14:1.
  expect(css).toContain("--ui-background: #f4f8f8;");
});

it("carries one shadow, on the floating action only", () => {
  // Cards and controls are edged, not lifted: the only shadow is the token, used by a
  // floating action, so a second literal anywhere fails here.
  const used = new Set(declarations("box-shadow"));

  for (const value of used) {
    expect(["var(--shadow-float)", "none"]).toContain(value);
  }
  expect(declarations("--shadow-float")).toEqual([
    "0 12px 30px rgba(3, 26, 34, 0.1)",
  ]);
});

it("does not fall back to Inter, which has no Arabic", () => {
  expect(css).not.toMatch(/\bInter\b/);
});

it("never writes a font shorthand without the family", () => {
  // A shorthand with no family is invalid and the browser drops the whole declaration,
  // which is how the first version of this scale silently did nothing.
  const shorthands = [
    ...css.matchAll(/font:\s*var\(--text-[a-z]+\)[^;]*;/g),
  ].map((match) => match[0]);

  expect(shorthands.length).toBeGreaterThan(5);
  for (const shorthand of shorthands) {
    expect(shorthand).toContain("var(--font-stack)");
  }
});
