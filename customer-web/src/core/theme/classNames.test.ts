import { readFileSync, readdirSync } from "node:fs";
import { join, resolve } from "node:path";
import { expect, it } from "vitest";

/**
 * Every `shop-` class the app puts on an element has to be a class the stylesheet
 * defines. A name the stylesheet does not know is not a cosmetic slip: the element
 * renders unstyled and nothing fails, which is how the catalogue shipped a
 * `shop-pagination` row against a `.shop-paging` rule and how the orders tables
 * shipped a `shop-table-scroll` wrapper that never scrolled.
 *
 * The check reads the source rather than a rendered page, so it covers screens no
 * test happens to mount. It reads literals only: a class assembled by a helper is
 * invisible here, and that is the one gap to keep in mind when adding one.
 */
const root = resolve(process.cwd(), "src");
const stylesheet = readFileSync(
  resolve(process.cwd(), "src/core/theme/index.css"),
  "utf8",
);

const defined = new Set(
  [...stylesheet.matchAll(/\.([a-zA-Z][a-zA-Z0-9_-]*)/g)].map(
    (match) => match[1],
  ),
);

function sourceFiles(directory: string): string[] {
  return readdirSync(directory, { withFileTypes: true }).flatMap((entry) => {
    const path = join(directory, entry.name);
    if (entry.isDirectory()) return sourceFiles(path);
    if (!/\.tsx?$/.test(entry.name)) return [];
    if (/\.test\.tsx?$/.test(entry.name)) return [];
    return [path];
  });
}

/** `shop-badge-${tone}` is a prefix, not a class: the literal stops at the dash. */
const used = new Set<string>();
const prefixes = new Set<string>();

for (const file of sourceFiles(root)) {
  const text = readFileSync(file, "utf8");
  for (const match of text.matchAll(
    /className=(?:"([^"]*)"|\{`([^`]*)`\}|\{"([^"]*)"\})/g,
  )) {
    const raw = match[1] ?? match[2] ?? match[3] ?? "";
    for (const token of raw.split(/\s+/)) {
      const name = token.replace(/\$\{[^}]*\}/g, "");
      if (!name.startsWith("shop-")) continue;
      if (name.endsWith("-")) {
        prefixes.add(name);
      } else if (/^shop-[a-z0-9-]+$/.test(name)) {
        used.add(name);
      }
    }
  }
}

it("finds the classes it is meant to be checking", () => {
  // A scan that silently matches nothing would pass this file's other test.
  expect(used.size).toBeGreaterThan(20);
  expect([...used]).toContain("shop-paging");
  expect([...used]).toContain("shop-table-scroll");
});

it("gives every shop- class a rule in the stylesheet", () => {
  const unruled = [...used].filter((name) => !defined.has(name));

  expect(unruled).toEqual([]);
});

it("gives every shop- class prefix at least one rule", () => {
  const empty = [...prefixes].filter(
    (prefix) => ![...defined].some((name) => name.startsWith(prefix)),
  );

  expect(empty).toEqual([]);
});
