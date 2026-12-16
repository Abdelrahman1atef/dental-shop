import { readFileSync, readdirSync, statSync } from "node:fs";
import { join } from "node:path";
import { expect, it } from "vitest";

/**
 * No component renders a moment straight from the API.
 *
 * The API sends ISO 8601 with six decimal places and a `Z`, which is a serial number in a sentence. Four screens did
 * exactly that while three others each built their own formatter, and the eighth panel would have done it again - so
 * this reads the source rather than trusting the next reviewer to notice (#285).
 *
 * It checks one shape: a JSX expression whose whole content is a bare member access ending in `_at`. That is what the
 * defect looked like in all four places (`{setting.updated_at}`, `{event.occurred_at}`), and it is deliberately not a
 * scan for the field names in any position - a comparison like `{row.occurred_at !== null && ...}` is a condition and
 * must not be flagged. What it cannot see: a moment computed into a variable and rendered later, or one formatted by
 * something other than `formatMoment`. Both are stated so the guard is not read as covering them.
 */
const root = join(process.cwd(), "src");

function components(directory: string): string[] {
  return readdirSync(directory).flatMap((entry) => {
    const path = join(directory, entry);
    if (statSync(path).isDirectory()) return components(path);
    return /\.tsx$/.test(entry) && !/\.test\.tsx$/.test(entry) ? [path] : [];
  });
}

const BARE_MOMENT = /\{\s*[A-Za-z_$][\w$]*(?:\.[A-Za-z_$][\w$]*)*_at\s*\}/g;

it("renders no moment straight from the API", () => {
  const found: string[] = [];
  for (const path of components(root)) {
    const text = readFileSync(path, "utf8");
    for (const match of text.matchAll(BARE_MOMENT)) {
      const at = match.index ?? 0;
      const line = text.slice(0, at).split("\n").length;
      found.push(`${path.slice(root.length)}:${line} ${match[0]}`);
    }
  }
  expect(
    found,
    "these components render an ISO moment straight into the page instead of through formatMoment",
  ).toEqual([]);
});
