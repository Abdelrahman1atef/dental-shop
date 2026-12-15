import { readFileSync, readdirSync, statSync } from "node:fs";
import { join } from "node:path";
import { expect, it } from "vitest";

/**
 * No component renders a moment without going through `formatMoment`.
 *
 * The API sends ISO 8601 and the console must not print it: `2026-12-15T21:14:42.000000Z` is a serial number in a
 * sentence. Four screens did exactly that and seven others each built their own `Intl.DateTimeFormat`, which is the
 * shape #279 found in the buttons - a treatment written inline in a few places, copied, and then skipped in the next
 * file.
 *
 * Three scans, and this is what each one actually covers rather than what it would be nice for them to cover:
 *
 * 1. **A hardcoded moment**: an ISO-8601-shaped string literal in a component, outside a comment and outside an
 *    attribute value. Catches a placeholder or default left in the render. Does **not** catch a template literal
 *    built from parts, or a date written in another shape.
 * 2. **A datetime field printed by itself**: a child expression whose whole expression is an identifier or member
 *    access ending in `_at`, `_date`, `_time`, `At`, `Date` or `Time`. Catches `{setting.updated_at}` and
 *    `{session.expires_at}`. Does **not** catch a field inside a larger expression (`{a.b_at ?? t(...)}`), a field
 *    passed to some other call (`{String(a.b_at)}`), or a field whose name says nothing about being a datetime
 *    (`{row.stamp}`). Those are the edges this scan leaves open, and scan 3 is what keeps them from being reached
 *    through a formatter of the panel's own.
 * 3. **A local formatter**: `new Intl.DateTimeFormat(` anywhere in a component file. This is the one that matters
 *    most, because a panel with its own formatter passes scans 1 and 2 completely - the call site reads
 *    `{moment(row.recorded_at)}`, which looks exactly like the correct code.
 *
 * **The attribute exclusion is narrow on purpose.** A moment handed to a control as a value - `value`,
 * `defaultValue`, `min`, `max`, `step` - is plumbing, and a `placeholder` teaching a format to type is a hint rather
 * than output. Everything else, including `title` and `aria-label`, carries text a person reads, so a moment there
 * is a moment printed. A blanket exclusion of every attribute is what would hide the next one.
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
/** A member access, which is the shape a datetime field arrives in: `setting.updated_at`, `session.expires_at`. */
const MOMENT_ACCESS = /\b([A-Za-z_$][\w$]*\.[A-Za-z_$][\w$]*)\b/g;

/** Attributes that carry a value for a control rather than text for a person. */
const VALUE_ATTRIBUTES = new Set([
  "value",
  "defaultValue",
  "min",
  "max",
  "step",
  "placeholder",
  "form",
]);

/**
 * True when the match is text a person reads rather than a value handed to a control.
 *
 * `title` and `aria-label` are deliberately not in the list: a tooltip and a screen-reader label are read, so a
 * moment in either is a moment printed. Only the attributes above pass a value through.
 */
function isJsxText(line: string, index: number): boolean {
  let i = index - 1;
  while (i >= 0 && line[i] === " ") i -= 1;
  if (line[i] !== "=") return true;
  // Walk back over `attr=` to the attribute's name.
  let j = i - 1;
  while (j >= 0 && /[A-Za-z]/.test(line[j])) j -= 1;
  const attribute = line.slice(j + 1, i);
  return !VALUE_ATTRIBUTES.has(attribute);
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

it("builds no formatter of its own", () => {
  const found: string[] = [];
  for (const path of sources(root)) {
    const text = readFileSync(path, "utf8");
    text.split("\n").forEach((line, index) => {
      if (isComment(line)) return;
      if (line.includes("new Intl.DateTimeFormat(")) {
        found.push(`${path.slice(root.length)}:${index + 1}`);
      }
    });
  }
  expect(
    found,
    "these components build their own DateTimeFormat; a local formatter passes both other scans, so this is the one that keeps the helper the only one",
  ).toEqual([]);
});

it("renders no datetime field without formatMoment", () => {
  const found: string[] = [];
  for (const path of sources(root)) {
    const text = readFileSync(path, "utf8");
    text.split("\n").forEach((line, index) => {
      if (isComment(line)) return;
      for (const match of line.matchAll(MOMENT_ACCESS)) {
        const field = match[1];
        const leaf = field.split(".").pop() ?? field;
        if (!NAMES_A_MOMENT.test(leaf)) continue;
        const start = match.index ?? 0;
        // The expression container this access sits in: `{` before it, and nothing but `}` after it.
        const open = line.lastIndexOf("{", start);
        if (open === -1 || !isJsxText(line, open)) continue;
        // A JSX child container opens right after a tag; `{` after anything else is an object literal or a block.
        if (!line.slice(0, open).trimEnd().endsWith(">")) continue;
        const before = line.slice(open + 1, start);
        const after = line.slice(start + field.length).trimStart();
        // Anything but a bare expression - an argument to a call, half of a `??`, a template literal - is not
        // this scan's business: the call or the expression decides what it prints.
        if (/[=(`]/.test(before) || !after.startsWith("}")) continue;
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
