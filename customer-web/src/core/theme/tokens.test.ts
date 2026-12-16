import { readFileSync } from "node:fs";
import { resolve } from "node:path";
import { expect, it } from "vitest";

/*
 * The direction's tokens, asserted where they now live: the values are in tokens.css and this
 * app's stylesheet only aliases them. Read from disk rather than importing the stylesheets,
 * because the test runner stubs CSS imports and every assertion would pass on an empty string.
 */
const read = (path: string) =>
  readFileSync(resolve(process.cwd(), path), "utf8");
const tokens = read("src/core/theme/tokens.css");
const app = read("src/core/theme/index.css");
const shell = read("src/core/theme/shell.css");

const declared = (css: string, property: string) =>
  [...css.matchAll(new RegExp(`${property}:\\s*([^;]+);`, "g"))].map((match) =>
    match[1].trim(),
  );

/** WCAG relative-luminance contrast, so the palette checks its own arithmetic. */
const luminance = (hex: string) => {
  const value = hex.replace("#", "");
  const [r, g, b] = [0, 2, 4].map((offset) => {
    const channel = parseInt(value.slice(offset, offset + 2), 16) / 255;
    return channel <= 0.03928
      ? channel / 12.92
      : ((channel + 0.055) / 1.055) ** 2.4;
  });
  return 0.2126 * r + 0.7152 * g + 0.0722 * b;
};
const contrast = (a: string, b: string) => {
  const [light, dark] = [luminance(a), luminance(b)].sort((x, y) => y - x);
  return (light + 0.05) / (dark + 0.05);
};

it("uses the four radii and no others", () => {
  const allowed = new Set([
    "var(--radius-pill)",
    "var(--radius-card)",
    "var(--radius-media)",
    "var(--radius-field)",
  ]);

  const used = new Set(declared(app, "border-radius"));

  expect([...used].sort()).toEqual([...allowed].sort());
});

it("aliases those four radii to the token scale instead of repeating values", () => {
  expect(declared(app, "--radius-pill")).toEqual(["var(--r-pill)"]);
  expect(declared(app, "--radius-card")).toEqual(["var(--r-md)"]);
  expect(declared(app, "--radius-media")).toEqual(["var(--r-md)"]);
  expect(declared(app, "--radius-field")).toEqual(["var(--r-sm)"]);

  expect(declared(tokens, "--r-pill")).toEqual(["999px"]);
  expect(declared(tokens, "--r-md")).toEqual(["12px"]);
  expect(declared(tokens, "--r-sm")).toEqual(["8px"]);
});

it("sets Latin in Inter and Arabic in Cairo, the brand's two faces", () => {
  const stack = declared(tokens, "--font")[0];

  expect(stack).toContain("Inter Variable");
  expect(stack).toContain("Cairo Variable");
  // Inter first, so a mixed line falls back per glyph: Inter has no Arabic in it, and Cairo
  // behind it carries the Arabic rather than the whole page going to one face.
  expect(stack.indexOf("Inter Variable")).toBeLessThan(stack.indexOf("Cairo"));
  expect(declared(app, "--font-stack")).toEqual(["var(--font)"]);
});

it("keeps the brand palette, taken from the owner's tokens", () => {
  expect(declared(tokens, "--ink")).toEqual(["#0f2a59"]);
  expect(declared(tokens, "--accent")).toEqual(["#12b6a6"]);
  expect(declared(tokens, "--action")).toEqual(["#0b7c73"]);
  expect(declared(tokens, "--muted")).toEqual(["#5a6b73"]);
  expect(declared(tokens, "--control")).toEqual(["#75868e"]);

  // The app's own names are aliases, so the storefront cannot drift from the console.
  expect(declared(app, "--ui-primary")).toEqual(["var(--ink)"]);
  expect(declared(app, "--ui-brand-action")).toEqual(["var(--action)"]);
  expect(declared(app, "--ui-muted")).toEqual(["var(--muted)"]);
});

it("keeps the palette legible: body, action, and control boundaries", () => {
  expect(contrast("#5a6b73", "#ffffff")).toBeGreaterThanOrEqual(4.5); // muted label on a card
  expect(contrast("#0b7c73", "#ffffff")).toBeGreaterThanOrEqual(4.5); // white text on the action fill
  expect(contrast("#3d5159", "#ffffff")).toBeGreaterThanOrEqual(4.5); // body text
  // Non-text contrast for a control boundary is 3:1; --line-2 measures 1.45:1 and is decorative.
  expect(contrast("#75868e", "#ffffff")).toBeGreaterThanOrEqual(3);
});

it("carries one shadow, on the floating action only", () => {
  const used = new Set(declared(app, "box-shadow"));

  for (const value of used) {
    expect(["var(--shadow-float)", "none"]).toContain(value);
  }
  expect(declared(app, "--shadow-float")).toEqual(["var(--shadow-2)"]);
  expect(declared(tokens, "--shadow-2")).toEqual([
    "0 12px 32px rgba(15, 42, 89, 0.1)",
  ]);
});

it("never writes a font shorthand without the family", () => {
  // A shorthand with no family is invalid and the browser drops the whole declaration, which is
  // how the first version of this scale silently did nothing.
  const shorthands = [
    ...app.matchAll(/font:\s*var\(--text-[a-z]+\)[^;]*;/g),
  ].map((match) => match[0]);

  expect(shorthands.length).toBeGreaterThan(5);
  for (const shorthand of shorthands) {
    expect(shorthand).toContain("var(--font-stack)");
  }
});

it("draws the footer as the navy band, with the artwork's own surface under it", () => {
  // The lockup in the footer is the knockout file, drawn in white. It shipped on --ui-surface,
  // which is white, so the mark was there and invisible. The band is the design and it is also
  // what makes that artwork legible, so both are asserted.
  const block = shell.slice(shell.indexOf(".sf-footer {"));
  const rule = block.slice(0, block.indexOf("}"));

  expect(rule).toContain("background: var(--ink);");
  expect(rule).toContain("color: var(--on-navy-muted);");
  expect(declared(app, "--ui-on-brand")).toEqual(["var(--on-navy)"]);
  expect(declared(tokens, "--on-navy")).toEqual(["#ffffff"]);
  // #c3d0e6 on #0f2a59 measures 9.02:1, well over the 4.5:1 a body label needs.
  expect(declared(tokens, "--on-navy-muted")).toEqual(["#c3d0e6"]);
  expect(contrast("#c3d0e6", "#0f2a59")).toBeGreaterThanOrEqual(4.5);
});

it("keeps the footer's address legible on the band", () => {
  // The address is a fact the shop typed, so it takes the brighter of the two on-brand colours.
  // At --ui-secondary it measured 1.68:1 on the navy, which is invisible text that every other
  // assertion in this file still passes.
  const block = shell.slice(shell.indexOf(".sf-footer .addr {"));
  const rule = block.slice(0, block.indexOf("}"));

  expect(rule).toContain("color: var(--on-navy);");
});
