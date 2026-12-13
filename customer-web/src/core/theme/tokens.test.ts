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

it("sets Arabic in Cairo and Latin in Inter, the brand's two faces", () => {
  // The stack is one token, used by the page and by every scale shorthand.
  const stack = declarations("--font-stack")[0];

  expect(stack).toContain("Inter Variable");
  expect(stack).toContain("Cairo Variable");
  // Cairo after the Latin face, so a mixed line falls back per glyph rather than
  // handing the whole page to a font that has no Arabic in it.
  expect(stack.indexOf("Inter Variable")).toBeLessThan(stack.indexOf("Cairo"));
});

it("keeps the brand palette, taken from the owner's tokens", () => {
  // Navy is the structure and teal the accent, and the action fill is the darkened teal: white on
  // the bright one measures 2.5:1, which is why the two are different tokens.
  expect(css).toContain("--ui-primary: #0f2a59;");
  expect(css).toContain("--ui-brand-teal: #12b6a6;");
  expect(css).toContain("--ui-brand-action: #0b7c73;");
  expect(css).toContain("--ui-ink: #0f2a59;");
  expect(css).toContain("--ui-muted: #596c74;");
  expect(css).toContain("--ui-border: #dde5e8;");
  expect(css).toContain("--ui-control-border: #75868e;");
  // The background is the brand's #f5f7fa now, and the documented muted was replaced by one that
  // measures 5.14:1 on it rather than 4.07:1.
  expect(css).toContain("--ui-background: #f5f7fa;");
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

it("keeps an Arabic face behind the Latin one, so a mixed line is never tofu", () => {
  // Inter is the brand's Latin face and it has no Arabic in it, which is why the stack names
  // Cairo straight after: a mixed line falls back per glyph instead of rendering boxes.
  const stack = declarations("--font-stack")[0];

  expect(stack).toContain("Cairo Variable");
  expect(stack.indexOf("Cairo")).toBeGreaterThan(stack.indexOf("Inter"));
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

it("draws the footer as the navy band, with the artwork's own surface under it", () => {
  // The lockup in the footer is the knockout file, drawn in white. It shipped on
  // --ui-surface, which is white, so the mark was there and invisible. The band is the
  // design and it is also what makes that artwork legible, so both are asserted: the
  // background and the light text that sits on it.
  const block = css.slice(css.indexOf(".shop-footer {"));
  const rule = block.slice(0, block.indexOf("}"));

  expect(rule).toContain("background: var(--ui-brand-navy);");
  expect(rule).toContain("color: var(--ui-on-brand-muted);");
  expect(declarations("--ui-on-brand")).toEqual(["#fff"]);
  // #c9d3e6 on #0f2a59 measures 9.32:1, well over the 4.5:1 a body label needs.
  expect(declarations("--ui-on-brand-muted")).toEqual(["#c9d3e6"]);
});

it("keeps the footer's address legible on the band", () => {
  // The address is a fact the shop typed, so it takes the brighter of the two on-brand colours.
  // At --ui-secondary it measured 1.68:1 on the navy, which is invisible text that every other
  // assertion in this file still passes.
  const block = css.slice(css.indexOf(".shop-footer-address {"));
  const rule = block.slice(0, block.indexOf("}"));

  expect(rule).toContain("color: var(--ui-on-brand);");
});
