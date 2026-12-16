import { readFileSync } from "node:fs";
import { resolve } from "node:path";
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
    // shell.css reads the frame's own tokens (--h-topbar, --h-rail, --w-wrap, --logo-h, --t-nano,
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

    expect(count(/#[0-9a-fA-F]{3,8}\b/g)).toBe(28);
    expect(count(/[0-9.]+px/g)).toBe(115);
    expect(count(/rgba?\(/g)).toBe(0);
    expect(count(/[0-9.]+rem/g)).toBe(196);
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
    // storefront.css is the app-owned page layer (home today) and is not in the index.css count.
    // Its twelve px are optical: a 40px tile icon, the 380px bloom and its 80px and 120px offsets.
    // The band's colours and the accent button on navy are tokens.
    const css = read("src/core/theme/storefront.css");
    const count = (pattern: RegExp) => (css.match(pattern) ?? []).length;

    expect(count(/#[0-9a-fA-F]{3,8}\b/g)).toBe(0);
    expect(count(/[0-9.]+px/g)).toBe(12);
    expect(count(/rgba?\(/g)).toBe(0);
    expect(count(/[0-9.]+rem/g)).toBe(0);
  });
});
