import { readFileSync, readdirSync, statSync } from "node:fs";
import { join } from "node:path";
import { expect, it } from "vitest";

/**
 * Every `admin-` class this app puts on an element has a rule behind it.
 *
 * A class with no rule renders unstyled and nothing fails. The storefront's cart table
 * was wrapped in `admin-table-wrap`, a name that only means something here, and the
 * storefront had no rule for it: the table could not scroll and the phone layout was
 * 454px wide in a 390px viewport. This is the same check for the app that owns the
 * name, so a rule cannot go missing on this side either.
 *
 * Only `admin-` names are checked. Everything else in this app is a Tailwind utility,
 * which the build generates, and asserting those against our stylesheet would fail on
 * classes that are correctly styled by the framework. A class outside that prefix that
 * needs a rule belongs in the stylesheet under the same prefix.
 */
const root = join(process.cwd(), "src");

/**
 * The eight names below are used and unstyled today, and they are recorded rather than
 * fixed: the admin's visual design is deferred, so giving them rules now would be a
 * design pass by the back door. Naming them here means a new unstyled class fails the
 * test while the existing debt stays visible in the one place a person will look, and
 * the design pass has its list.
 *
 * `admin-button-primary` left this list when the buttons were given variants: a class
 * with no rule on a button is not deferred design, it is a button drawn as bare text,
 * which is what #279 was about. The eight that remain are layout and prose classes,
 * none of them a control, and they are still the deferred design pass.
 */
const KNOWN_UNSTYLED = new Set([
  "admin-fieldset",
  "admin-hint",
  "admin-list",
  "admin-list-actions",
  "admin-list-row",
  "admin-panel",
  "admin-panel-error",
  "admin-settings-list",
]);

function sources(directory: string): string[] {
  return readdirSync(directory).flatMap((entry) => {
    const path = join(directory, entry);
    if (statSync(path).isDirectory()) return sources(path);
    return /\.tsx?$/.test(entry) && !/\.test\.tsx?$/.test(entry) ? [path] : [];
  });
}

/**
 * Every literal class in a source file, from one place: two regexes here drifted once
 * already, and the narrower one reported a class as stale while it was on a screen.
 */
function classesIn(text: string): string[] {
  const literal = /className=(?:"([^"]+)"|\{`([^`]+)`\}|\{"([^"]+)"\})/g;
  return Array.from(text.matchAll(literal), (match) => {
    const raw = match[1] ?? match[2] ?? match[3] ?? "";
    return raw.split(/\s+/);
  }).flat();
}

/**
 * Every `<button>` in the admin carries one of the three button variants.
 *
 * Tailwind's preflight resets a button to `background-color: transparent; border: 0`, so a button with no class -
 * or with a class that has no rule, like the four families this app invented and never styled - is drawn as its own
 * label text. The receiving screen showed the consequence: eighteen buttons that read as captions, one of them
 * disabled with nothing saying why.
 *
 * The check is deliberately positive and deliberately literal: the `className` has to be a string literal that
 * contains one of the three variant tokens. Judging whether an expression "can" be empty is not decidable from source,
 * and a guard that has to reason about the expression is the thing this replaces.
 *
 * It fails closed. A conditional class - `className={busy ? "admin-button" : "admin-button-secondary"}` - offers a
 * variant on both branches and still fails here, because the check reads a literal and there is none. That is the
 * intended trade: a caller with a conditional writes both classes into one literal
 * (`"admin-button-secondary"` and a second attribute, or a helper that returns one of the three), rather than the
 * guard growing a judge. Extra tokens after the variant are fine, which is how a caller adds layout without inventing
 * a treatment.
 *
 * It also covers the three `button-*` families the class test above cannot see, because that one only looks at
 * `admin-` names - and it is why `admin-button-primary` is deleted rather than given a rule: a fourth variant is a
 * design decision, not something a call site gets to invent. One fourth variant has since been decided, by the owner,
 * in #286: `admin-button-quiet` for logging out, which is not the screen's act. It is in the list below with a rule in
 * the stylesheet, and a call site still cannot invent one.
 */
const BUTTON_VARIANTS = [
  "admin-button",
  "admin-button-secondary",
  "admin-table-action",
  "admin-button-quiet",
];

/** The whole opening tag, so a multi-line element is read once rather than per line. */
function buttonTags(text: string): string[] {
  const tags: string[] = [];
  for (const match of text.matchAll(/<button\b/g)) {
    const start = match.index ?? 0;
    let depth = 0;
    let quote: string | null = null;
    for (let i = start + "<button".length; i < text.length; i += 1) {
      const character = text[i];
      if (quote !== null) {
        if (character === quote) quote = null;
      } else if (character === '"' || character === "'") {
        quote = character;
      } else if (character === "{" || character === "(") {
        depth += 1;
      } else if (character === "}" || character === ")") {
        depth -= 1;
      } else if (character === ">" && depth <= 0) {
        tags.push(text.slice(start, i + 1));
        break;
      }
    }
  }
  return tags;
}

it("gives every button one of the four variants", () => {
  const unclassed: string[] = [];
  for (const path of sources(root)) {
    const text = readFileSync(path, "utf8");
    for (const tag of buttonTags(text)) {
      const className =
        /className=("([^"]*)"|\{`([^`]*)`\}|\{"([^"]*)"\})/.exec(tag);
      const literal = className?.[2] ?? className?.[3] ?? className?.[4] ?? "";
      const tokens = literal.split(/\s+/).filter((token) => token !== "");
      const variant = tokens.find((token) => BUTTON_VARIANTS.includes(token));
      if (variant === undefined) {
        const label = /t\(\s*"([^"]*)"/.exec(tag)?.[1] ?? tag.slice(0, 60);
        unclassed.push(`${path.slice(root.length)}: ${label}`);
      }
    }
  }

  expect(
    unclassed,
    "these buttons carry no admin-button, admin-button-secondary, admin-table-action or admin-button-quiet, so preflight draws them as bare text",
  ).toEqual([]);
});

it("names no admin- class the stylesheet does not style", () => {
  const css = readFileSync(join(root, "core/theme/index.css"), "utf8");
  const styled = new Set(
    Array.from(css.matchAll(/\.([A-Za-z0-9_-]+)/g), (match) => match[1]),
  );

  const missing = new Map<string, string>();
  for (const path of sources(root)) {
    for (const name of classesIn(readFileSync(path, "utf8"))) {
      // A template hole is a computed name; the static half is checked elsewhere.
      if (name === "" || name.includes("$") || name.includes("{")) continue;
      if (!name.startsWith("admin-")) continue;
      if (styled.has(name) || KNOWN_UNSTYLED.has(name)) continue;
      missing.set(name, path.slice(root.length));
    }
  }

  expect(
    Array.from(missing, ([name, path]) => `${name} (${path})`),
    "these admin- classes are used in a screen and have no rule in core/theme/index.css",
  ).toEqual([]);

  // A debt list that nobody prunes becomes a lie: a name that has been styled, or
  // removed from the screens, must leave the list in the same change.
  const used = new Set<string>();
  for (const path of sources(root)) {
    for (const name of classesIn(readFileSync(path, "utf8"))) used.add(name);
  }
  expect(
    Array.from(KNOWN_UNSTYLED).filter((name) => !used.has(name)),
    "these names are in KNOWN_UNSTYLED and no longer used, so the list is stale",
  ).toEqual([]);
});
