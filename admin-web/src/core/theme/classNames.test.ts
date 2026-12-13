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
 * The nine names below are used and unstyled today, and they are recorded rather than
 * fixed: the admin's visual design is deferred, so giving them rules now would be a
 * design pass by the back door. Naming them here means a new unstyled class fails the
 * test while the existing debt stays visible in the one place a person will look, and
 * the design pass has its list.
 */
const KNOWN_UNSTYLED = new Set([
  "admin-button-primary",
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
    const text = readFileSync(path, "utf8");
    for (const match of text.matchAll(
      /className=(?:"([^"]+)"|\{`([^`]+)`\})/g,
    )) {
      for (const name of (match[1] ?? match[2] ?? "").split(/\s+/)) {
        used.add(name);
      }
    }
  }
  expect(
    Array.from(KNOWN_UNSTYLED).filter((name) => !used.has(name)),
    "these names are in KNOWN_UNSTYLED and no longer used, so the list is stale",
  ).toEqual([]);
});
