import { readdirSync, readFileSync } from "node:fs";
import { join, resolve } from "node:path";
import { describe, expect, it } from "vitest";

/*
 * The design layer has one authored source (shared/design/*.css) and a copy in this app, because
 * the two React apps stay independent (docs/04 §2) while §16 D16 wants one token vocabulary.
 * These assertions are what keep the copies from drifting the way the two palettes did.
 *
 * Read from disk rather than importing the stylesheets: the test runner stubs CSS imports.
 */
const read = (path: string) =>
  readFileSync(resolve(process.cwd(), path), "utf8");
const canonical = (name: string) => read(`../shared/design/${name}.css`);
const local = (name: string) => read(`src/core/theme/${name}.css`);

describe("design layer", () => {
  it.each(["tokens", "base", "components"])(
    "%s.css is the canonical file, byte for byte",
    (name) => {
      expect(local(name)).toBe(canonical(name));
    },
  );

  it("defines every token that the base and the components read", () => {
    const defined = new Set(
      [...canonical("tokens").matchAll(/(--[a-z0-9-]+)\s*:/g)].map(
        (match) => match[1],
      ),
    );
    // shell.css and storefront.css read the frame's and the shop's own tokens (--h-topbar, --h-rail, --w-wrap, --logo-h, --t-nano,
    // --b-rail, --gap-tight, --gap-nano), so it is in this set too: a name it mistypes fails here
    // rather than rendering as a dropped declaration nobody looks at.
    const used = new Set(
      [
        ...`${local("base")}${local("components")}${read("src/core/theme/shell.css")}${read("src/core/theme/storefront.css")}`.matchAll(
          /var\((--[a-z0-9-]+)/g,
        ),
      ].map((match) => match[1]),
    );

    expect([...used].filter((name) => !defined.has(name))).toEqual([]);
  });

  it("keeps no second copy of the palette in the app stylesheet", () => {
    expect(read("src/core/theme/index.css")).not.toMatch(/^\s*@theme\s*\{/m);
  });

  it("holds the hardcoded-literal budget, which may only go down", () => {
    // Exact, not a ceiling. A slice that moves rules onto tokens lowers the number in the same
    // commit, so the drop is a line in the diff; a `<=` form would let one slice free literals
    // for the next to spend back without failing. When the last legacy rule is gone, delete this.
    const css = read("src/core/theme/index.css");
    const count = (pattern: RegExp) => (css.match(pattern) ?? []).length;

    expect(count(/#[0-9a-fA-F]{3,8}\b/g)).toBe(23);
    expect(count(/[0-9.]+px/g)).toBe(76);
    expect(count(/rgba?\(/g)).toBe(0);
    expect(count(/[0-9.]+rem/g)).toBe(151);
  });

  it("holds the shell sheet's own budget, so its literals cannot grow either", () => {
    // shell.css is the app-owned frame and it is not in the index.css count, so it gets its own
    // numbers. The seven px values are the only literals it is allowed: the frame's structural
    // sizes (bar, header, rail, wrap, logo, gaps, the rail's underline) are tokens, because a
    // tweak to one of them has to be a token change rather than a hunt through a sheet.
    const css = read("src/core/theme/shell.css");
    const count = (pattern: RegExp) => (css.match(pattern) ?? []).length;

    expect(count(/#[0-9a-fA-F]{3,8}\b/g)).toBe(0);
    expect(count(/[0-9.]+px/g)).toBe(7);
    expect(count(/rgba?\(/g)).toBe(0);
    expect(count(/[0-9.]+rem/g)).toBe(0);
  });

  it("holds the storefront sheet's own budget, so its literals cannot grow either", () => {
    // storefront.css is the shop's component layer: the band, the code card, the tiles, the
    // product card, and the catalogue's own page. Its sizes that a tweak would touch are tokens;
    // what is left here is optical - six hairlines and nothing else.
    const css = read("src/core/theme/storefront.css");
    const count = (pattern: RegExp) => (css.match(pattern) ?? []).length;

    expect(count(/#[0-9a-fA-F]{3,8}\b/g)).toBe(0);
    expect(count(/[0-9.]+px/g)).toBe(21);
    expect(count(/rgba?\(/g)).toBe(0);
    expect(count(/[0-9.]+rem/g)).toBe(0);
  });
});

/*
 * Every screen that draws the shared card has to hold it to the card's own rules. The footer
 * contract is only binding if a new caller cannot skip it, so this walks the source the way the
 * class allowlist does: any component that renders `.pcard` must import the shape check.
 */
describe("card callers", () => {
  const walk = (dir: string): string[] =>
    readdirSync(dir, { withFileTypes: true }).flatMap((entry) => {
      const path = join(dir, entry.name);
      if (entry.isDirectory()) return walk(path);
      return entry.name.endsWith(".tsx") && !entry.name.includes(".test.")
        ? [path]
        : [];
    });

  it("makes every screen that draws a .pcard hold it to the footer contract", () => {
    const callers = walk("src").filter((path) => {
      const source = readFileSync(path, "utf8");
      return /className="[^"]*\bpcard\b/.test(source);
    });

    expect(callers.length).toBeGreaterThan(0);
    const unchecked = callers.filter((path) => {
      const source = readFileSync(path, "utf8");
      return !/from "\.\/cardFooter"/.test(source);
    });

    expect(
      unchecked,
      "a screen renders .pcard without importing the footer contract",
    ).toEqual([]);
  });
});
