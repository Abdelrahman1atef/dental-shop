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
 * 2. **A datetime field printed by itself**: a child expression whose whole expression is a member access ending in
 *    `_at`, `_date`, `_time`, `At`, `Date` or `Time` - `<dd>{setting.updated_at}</dd>`, `<p>When: {row.occurred_at}</p>`
 *    and `title={row.occurred_at}` alike, because the container test reads the character before the brace rather than
 *    requiring the brace to follow a tag. Does **not** catch a field inside a larger expression
 *    (`{a.b_at ?? t(...)}`), a field passed to some other call (`{String(a.b_at)}`), a bare identifier rather than a
 *    member access (`{expires_at}`), a child that opens on the line after its tag, or a field whose name says nothing
 *    about being a datetime (`{row.stamp}`). Its own fixtures in `sees a labelled field and an attribute, and not an
 *    object literal` pin both halves: the shapes it must catch and the shapes it must leave alone.
 * 3. **A local formatter**: `new Intl.DateTimeFormat(` anywhere in a component file. This is the one that matters
 *    most, because a panel with its own formatter passes scans 1 and 2 completely - the call site reads
 *    `{moment(row.recorded_at)}`, which looks exactly like the correct code. Does **not** catch the other ways to build
 *    one: `toLocaleDateString`, `toLocaleTimeString`, `Intl.DateTimeFormat` called without `new`, or a `format(`
 *    assembled by hand. `toLocaleDateString` is the likely next copy of this idiom and it is not covered.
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

/** The character before a `{` says what kind of brace it is, and only some of them open a child expression. */
const OBJECT_LITERAL_PREFIXES = new Set(["(", ",", ":", "[", "?", "&", "|"]);

/**
 * True when the `{` at `open` opens a JSX expression container rather than an object literal or a block.
 *
 * `>` before the brace is a tag; a word or `)` before it is a call or a name. `=> {` is an arrow body, `= {` is an
 * attribute, and `(`, `,`, `:`, `[`, `?`, `&`, `|` all put a brace inside an expression that is not a child.
 */
function opensAChild(line: string, open: number): boolean {
  const before = line.slice(0, open).trimEnd();
  if (before === "") return true;
  if (before.endsWith("=>")) return false;
  // An attribute container: `isJsxText` decides whether that attribute is read or is plumbing.
  if (before.endsWith("=")) return true;
  const lastTag = before.lastIndexOf(">");
  const lastBrace = Math.max(before.lastIndexOf("{"), before.lastIndexOf("}"));
  if (lastTag !== -1 && lastTag > lastBrace) return true;
  return !OBJECT_LITERAL_PREFIXES.has(before[before.length - 1]);
}

/**
 * The fields a file prints by themselves: a child expression that is exactly one member access naming a moment.
 *
 * This is the shape that answered for `{setting.updated_at}` and for the raw `{detail.valid_until}` in #289, and it is
 * the shape a label is followed by - `<p>When: {row.occurred_at}</p>` - which is why the container test reads the
 * character before the brace instead of requiring the brace to follow a tag.
 */
function rawFieldsIn(text: string): string[] {
  const found: string[] = [];
  text.split("\n").forEach((line, index) => {
    if (isComment(line)) return;
    for (const match of line.matchAll(MOMENT_ACCESS)) {
      const field = match[1];
      const leaf = field.split(".").pop() ?? field;
      if (!NAMES_A_MOMENT.test(leaf)) continue;
      const start = match.index ?? 0;
      const open = line.lastIndexOf("{", start);
      // A value handed to a control is plumbing; a title or an aria-label is text a person reads.
      if (open === -1 || !opensAChild(line, open) || !isJsxText(line, open))
        continue;
      const before = line.slice(open + 1, start);
      // An argument to a call, half of a `??`, a template literal: the call or the expression decides what prints.
      if (/[=(`]/.test(before)) continue;
      const tail = line.slice(start + field.length).trimStart();
      if (!tail.startsWith("}")) continue;
      const after = tail.slice(1).trimStart();
      // `{ key: value },` on a line of its own is an object property, not a rendered value.
      if (/^[,);:]/.test(after)) continue;
      found.push(`${index + 1} {${field}}`);
    }
  });
  return found;
}

it("renders no datetime field without formatMoment", () => {
  const found: string[] = [];
  for (const path of sources(root)) {
    const text = readFileSync(path, "utf8");
    for (const hit of rawFieldsIn(text)) {
      const field = hit.replace(/^\d+ /, "");
      if (
        ALLOWED.some(
          (entry) => path.endsWith(entry.file) && `{${entry.field}}` === field,
        )
      )
        continue;
      found.push(`${path.slice(root.length)}:${hit}`);
    }
  }
  expect(
    found,
    "these JSX expressions render a field that names itself as a datetime without formatMoment",
  ).toEqual([]);
});

/**
 * The guard's own fixtures. It has been wrong twice in the way its comment said it was right, so the shapes are
 * asserted rather than described: a container after a label, an attribute that is read, an attribute that is not,
 * an object literal, and a call.
 */
it("sees a labelled field and an attribute, and not an object literal", () => {
  const caught = [
    "<p>When: {row.occurred_at}</p>",
    "<dd>{session.expires_at}</dd>",
    "title={row.occurred_at}",
    "aria-label={row.occurred_at}",
  ];
  const missed = [
    "value={row.occurred_at}",
    "placeholder={row.occurred_at}",
    "{formatMoment(row.occurred_at, ar)}",
    "{Date.parse(row.occurred_at) <= now}",
    "{ row.occurred_at: 1 }",
    "...(draft.expiryDate ? { expiry_date: draft.expiryDate } : {})",
    '{row.occurred_at ?? t("Unknown")}',
    "{row.stamp}",
  ];
  for (const line of caught) {
    expect(rawFieldsIn(line), `should be caught: ${line}`).toHaveLength(1);
  }
  for (const line of missed) {
    expect(rawFieldsIn(line), `should not be caught: ${line}`).toEqual([]);
  }
});
