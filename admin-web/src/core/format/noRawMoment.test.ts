import { readFileSync, readdirSync, statSync } from "node:fs";
import { join } from "node:path";
import { expect, it } from "vitest";

/**
 * No component renders a moment without going through `formatMoment`.
 *
 * The API sends ISO 8601 and the console must not print it: `2026-12-15T21:14:42.000000Z` is a serial number in a
 * sentence, and four screens did exactly that while three others each built their own formatter (#285). The buttons
 * in #279 had the same shape - a treatment written inline in a few places and skipped in the next file - so this is
 * the same kind of check, applied to a value rather than to a class.
 *
 * Two scans, because there are two ways it recurs:
 *
 * 1. **A hardcoded moment**: an ISO-8601-shaped string literal in a component. Someone writing an example, a
 *    placeholder or a default and leaving it in the render.
 * 2. **A field that names itself as a datetime**: a JSX expression that is an identifier or member access ending in
 *    `_at`, `_date`, `_time`, `At`, `Date` or `Time`, not wrapped in `formatMoment`. That is `{setting.updated_at}`
 *    and `{row.occurred_at}`, which no literal scan can see because the value arrives at runtime.
 *
 * Both scans look at **JSX text only**, not at attribute values. `value={draft.expiryDate}` is an input carrying a
 * date for the browser's own date control, and `placeholder="2026-12-09T10:20:30Z"` is a placeholder teaching the
 * format to type - neither is a moment printed into a sentence. That exclusion is the one judgement in this file,
 * and it is stated because a guard that silently skips half its population is the sweep mistake from #279.
 *
 * The second scan has a false-positive class worth naming: a field called `expires_at` rendered as a relative phrase
 * ("in 3 days") would be flagged, and the answer is a short allowlist with the reason at each entry. There are none
 * today, so there is no list - and one entry with a reason is cheaper than a guard nobody trusts.
 */
const root = join(process.cwd(), "src");

function sources(directory: string): string[] {
  return readdirSync(directory).flatMap((entry) => {
    const path = join(directory, entry);
    if (statSync(path).isDirectory()) return sources(path);
    return /\.tsx$/.test(entry) && !/\.test\.tsx$/.test(entry) ? [path] : [];
  });
}

/** The files allowed to write a moment by hand, each with the reason it is allowed. Empty, and it should stay so. */
const ALLOWED: Array<{ file: string; field: string; why: string }> = [
  {
    file: "features/settings/TaxSettingPanel.tsx",
    field: "setting.updated_at",
    why:
      "The owner's question is open (#285): either the version line renders a localised date, or the timestamp " +
      "goes and `الإصدار 1` is all it shows. Deciding it here would settle a product call inside a helper change.",
  },
];

const ISO_LITERAL = /["'`]\d{4}-\d{2}-\d{2}T\d{2}:\d{2}/;
const MOMENT_FIELD = /\{\s*([A-Za-z_$][\w$]*(?:\.[A-Za-z_$][\w$]*)*)\s*\}/g;

/** True when the match is a JSX child rather than an attribute value, which is where a moment is printed. */
function isJsxText(line: string, index: number): boolean {
  let i = index - 1;
  while (i >= 0 && line[i] === " ") i -= 1;
  return line[i] !== "=";
}

/** True when the line is a comment: a moment named in prose is documentation, not output. */
function isComment(line: string): boolean {
  const trimmed = line.trimStart();
  return (
    trimmed.startsWith("*") ||
    trimmed.startsWith("//") ||
    trimmed.startsWith("/*")
  );
}
const NAMES_A_MOMENT = /(_at|_date|_time|At|Date|Time)$/;

it("renders no hardcoded ISO timestamp", () => {
  const found: string[] = [];
  for (const path of sources(root)) {
    const text = readFileSync(path, "utf8");
    for (const line of text.split("\n")) {
      if (isComment(line)) continue;
      const match = ISO_LITERAL.exec(line);
      if (match !== null && isJsxText(line, match.index)) {
        found.push(`${path.slice(root.length)}: ${line.trim()}`);
      }
    }
  }
  expect(
    found,
    "these lines carry an ISO-8601 literal in a component; a moment a person reads goes through formatMoment",
  ).toEqual([]);
});

it("renders no datetime field without formatMoment", () => {
  const found: string[] = [];
  for (const path of sources(root)) {
    const text = readFileSync(path, "utf8");
    const lines = text.split("\n");
    lines.forEach((line, index) => {
      if (isComment(line)) return;
      for (const match of line.matchAll(MOMENT_FIELD)) {
        if (!isJsxText(line, match.index)) continue;
        const field = match[1];
        const leaf = field.split(".").pop() ?? field;
        if (!NAMES_A_MOMENT.test(leaf)) continue;
        if (
          ALLOWED.some(
            (entry) => path.endsWith(entry.file) && entry.field === field,
          )
        )
          continue;
        found.push(`${path.slice(root.length)}:${index + 1} {${field}}`);
      }
    });
  }
  expect(
    found,
    "these JSX expressions render a field that names itself as a datetime without formatMoment",
  ).toEqual([]);
});
