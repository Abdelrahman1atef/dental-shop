import { readFileSync, readdirSync, statSync } from "node:fs";
import { join } from "node:path";
import { expect, it } from "vitest";

/**
 * Every class a screen names has a rule behind it.
 *
 * A class with no rule renders unstyled and nothing fails: the cart's table wrapper
 * was `admin-table-wrap`, which exists only in the admin app, so the table could not
 * scroll and the phone layout was 454px wide in a 390px viewport. The width assertion
 * in the E2E run caught it; this catches the next one without a browser, and names the
 * file it came from.
 */
// vitest runs from the app directory, and the stylesheet path is relative to it.
const root = join(process.cwd(), "src");

function sources(directory: string): string[] {
  return readdirSync(directory).flatMap((entry) => {
    const path = join(directory, entry);
    if (statSync(path).isDirectory()) return sources(path);
    return /\.tsx?$/.test(entry) && !/\.test\.tsx?$/.test(entry) ? [path] : [];
  });
}

it("names no class the stylesheet does not style", () => {
  const css = ["tokens", "base", "components", "shell", "storefront", "index"]
    .map((name) => readFileSync(join(root, `core/theme/${name}.css`), "utf8"))
    .join("\n");
  const styled = new Set(
    Array.from(css.matchAll(/\.([A-Za-z0-9_-]+)/g), (match) => match[1]),
  );

  // Tailwind generates these from its own layer, so they are styled without a rule in
  // our stylesheet. Anything else without a rule is ours and unstyled.
  const generated = new Set(["sr-only"]);

  const missing = new Map<string, string>();
  for (const path of sources(root)) {
    const text = readFileSync(path, "utf8");
    const literal = /className=(?:"([^"]+)"|\{`([^`]+)`\}|\{"([^"]+)"\})/g;
    for (const match of text.matchAll(literal)) {
      const raw = match[1] ?? match[2] ?? match[3] ?? "";
      for (const name of raw.split(/\s+/)) {
        // A template hole is a computed name; the static half is checked elsewhere.
        if (name === "" || name.includes("$") || name.includes("{")) continue;
        if (!styled.has(name) && !generated.has(name))
          missing.set(name, path.slice(root.length));
      }
    }
  }

  expect(
    Array.from(missing, ([name, path]) => `${name} (${path})`),
    "these classes are used in a screen and have no rule in core/theme/index.css: a class of ours needs a rule, and a Tailwind utility needs adding to `generated` above",
  ).toEqual([]);
});
