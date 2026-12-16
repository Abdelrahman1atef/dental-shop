import { readFileSync, readdirSync } from "node:fs";
import { join, resolve } from "node:path";
import { expect, it } from "vitest";
import { BUY_KINDS } from "@/features/catalog/presentation";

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
/**
 * The whole layer, in the order the browser applies it. The storefront's own classes live in
 * shell.css and storefront.css now, and a reader that only opened index.css would call every one
 * of them unruled the moment a slice moved it.
 */
const stylesheet = [
  "tokens",
  "base",
  "components",
  "shell",
  "storefront",
  "index",
]
  .map((name) =>
    readFileSync(resolve(process.cwd(), `src/core/theme/${name}.css`), "utf8"),
  )
  .join("\n");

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

/** The text between `className={` and its matching `}`, braces and all. */
function classNameExpression(text: string, open: number): string {
  let depth = 0;
  for (let index = open; index < text.length; index += 1) {
    if (text[index] === "{") depth += 1;
    if (text[index] === "}") {
      depth -= 1;
      if (depth === 0) return text.slice(open + 1, index);
    }
  }
  return text.slice(open + 1);
}

function collect(raw: string) {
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

for (const file of sourceFiles(root)) {
  const text = readFileSync(file, "utf8");
  // Every string literal anywhere in the attribute, so both branches of a ternary
  // count. A gate that only sees `className="one"` misses the class a conditional
  // picks, which is how shop-product-no-media could vanish from the stylesheet
  // with this file still green.
  for (const match of text.matchAll(/className=\{/g)) {
    const expression = classNameExpression(text, match.index! + 10);
    for (const literal of expression.matchAll(/[`"']([^`"']*)[`"']/g)) {
      collect(literal[1]);
    }
  }
  for (const match of text.matchAll(/className="([^"]*)"/g)) collect(match[1]);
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

/**
 * A class mentioned only as a descendant is a class with no rule of its own.
 *
 * `.shop-buyrow .shop-copy` names `shop-copy` and styles nothing on it: the element the class is on
 * is not the subject of the selector, so it renders as the browser's default. The check above counts
 * that as "a rule", which is how the copy button shipped as a grey box. Here the class has to be the
 * subject of at least one selector, which is what a rule that reaches it looks like.
 */
it("gives every shop- class a rule of its own, not only a mention as a descendant", () => {
  // Comments are stripped first: a rule's selector follows the comment above it, and a chunk that
  // begins with `/*` is a comment rather than a selector.
  const bare = stylesheet.replace(/\/\*[\s\S]*?\*\//g, "");
  const subjects = new Set<string>();
  for (const match of bare.matchAll(/([^{}]+)\{/g)) {
    for (const selector of match[1].split(",")) {
      const first = selector.trim();
      if (!first.startsWith(".")) continue;
      const name = /^\.([a-zA-Z][a-zA-Z0-9_-]*)/.exec(first)?.[1];
      if (name !== undefined) subjects.add(name);
    }
  }

  const unruled = [...used].filter((name) => !subjects.has(name));

  expect(unruled).toEqual([]);
});

it("gives every shop- class prefix at least one rule", () => {
  const empty = [...prefixes].filter(
    (prefix) => ![...defined].some((name) => name.startsWith(prefix)),
  );

  expect(empty).toEqual([]);
});

/**
 * The badge's class is built from the state, so a state without a rule renders a
 * bare chip. Checking every member by name closes what the prefix check above
 * leaves open: a fifth state, or a rename, would satisfy "some rule starts with
 * shop-badge-" and still look wrong on the page.
 */
it("gives every buy state its own badge rule", () => {
  const unruled = BUY_KINDS.filter(
    (kind) => !defined.has(`shop-badge-${kind}`),
  );

  expect(unruled).toEqual([]);
});

/**
 * The other direction: a rule whose last user is gone.
 *
 * The checks above go from the screens to the stylesheet, so a rule left behind when a screen is
 * rewritten is invisible to them. `.shop-card-meta` was the cart table's meta line, and the cart's
 * rewrite left it styling nothing. A stale rule is not harmless: the next person reads it as the
 * style of something.
 */
it("adds no shop- rule whose class no screen uses", () => {
  const orphans = [...defined]
    .filter((name) => name.startsWith("shop-") && !used.has(name))
    .sort();

  // A ratchet, not a clean sheet. These rules were already here when the check arrived, and each
  // is either dead or reached by a class this reader cannot see; burning them down is its own
  // piece of work. What the list buys today is that a rule whose last user is removed in a change
  // has to be deleted in that change: `.shop-card-meta` was the cart table's and would have joined
  // this list silently.
  expect(orphans).toEqual([
    // The four the reader cannot see: ProductPage builds them as `shop-badge-${stock.kind}`.
    // The test above checks each of the four by name instead.
    "shop-badge-available",
    "shop-badge-out_of_stock",
    "shop-badge-sign_in",
    "shop-badge-unavailable",
  ]);
});
