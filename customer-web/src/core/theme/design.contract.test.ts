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
    const used = new Set(
      [
        ...`${local("base")}${local("components")}`.matchAll(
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
    // Exact, not a ceiling. A slice that moves rules onto tokens lowers the number in the same commit, so
    // the drop is a line in the diff; `toBeLessThanOrEqual` would hold only one way, and a slice that
    // removed literals would leave headroom for the next one to spend back while still passing. When the
    // last legacy rule is gone, delete this test.
    const css = read("src/core/theme/index.css");
    const count = (pattern: RegExp) => (css.match(pattern) ?? []).length;

    expect(count(/#[0-9a-fA-F]{3,8}\b/g)).toBe(43);
    expect(count(/[0-9.]+px/g)).toBe(201);
    expect(count(/rgba?\(/g)).toBe(0);
    expect(count(/[0-9.]+rem/g)).toBe(231);
  });
});
