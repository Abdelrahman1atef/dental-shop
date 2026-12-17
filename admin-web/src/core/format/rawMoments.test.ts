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
 * must not be flagged.
 *
 * What it cannot see, said plainly because the hole is the likelier failure than the shape:
 *
 * - **A wrapper call.** `{moment(row.recorded_at)}` and `{stamp(event.occurred_at)}` are how six files render a moment
 *   today, and this scan is blind to both. A wrapper name cannot be told from a formatter by shape, so scanning for it
 *   would either flag every correctly formatted value or none.
 * - **A wrapper that stops formatting.** `const moment = (iso: string) => iso.slice(0, 10)` renders `2026-12-13` and
 *   passes this guard, because it is called through a name the scan treats as a formatter. That is the real risk here,
 *   not a second inline formatter: the inline ones are gone and the wrappers are what a future edit will drift.
 * - **A moment computed into a variable** and rendered later, and one formatted through a component rather than a
 *   function.
 *
 * Closing those needs a scan that resolves an identifier to its definition, which this is not. So the guard covers the
 * shape that produced all four defects and nothing else, and the rest stays review's job - stated here so nobody reads
 * a green run as covering a wrapper that quietly stopped calling `formatMoment`.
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

it("scans the panels, not an empty list", () => {
  // A source scan has one hole that matters: it passes when it walks nothing. Asserting the file this PR is about is
  // in the list fails both if the walk breaks and if that file ever leaves the scan - a count would only catch the
  // first, and only while the count happened to change.
  const scanned = components(root).map((path) =>
    path.slice(root.length).replaceAll("\\", "/"),
  );
  expect(scanned).toContain("/features/settings/TaxSettingPanel.tsx");
  expect(scanned).toContain("/features/identity/AuditEventsPanel.tsx");
  expect(scanned.length).toBeGreaterThan(20);
});

it("renders no moment straight from the API", () => {
  const found: string[] = [];
  for (const path of components(root)) {
    const text = readFileSync(path, "utf8");
    for (const match of text.matchAll(BARE_MOMENT)) {
      const at = match.index ?? 0;
      const line = text.slice(0, at).split("\n").length;
      found.push(
        `${path.slice(root.length).replaceAll("\\", "/")}:${line} ${match[0]}`,
      );
    }
  }
  expect(
    found,
    "these components render an ISO moment straight into the page instead of through formatMoment",
  ).toEqual([]);
});
