import { readFileSync, readdirSync, statSync } from "node:fs";
import { join, relative } from "node:path";
import { expect, it } from "vitest";

/**
 * No `403` branch may return without saying something.
 *
 * The shape this catches is exact and decidable: a branch whose whole body is `await onAuthorizationFailure?.();`
 * followed by `return;`. That body speaks nothing by definition - no message, no state, no throw - so the check needs
 * no window and no judgement about whether some JSX two lines away counts. Everything else counts as speaking: any
 * statement beyond the refresh and the return, including a `set…` call, a message rendered inside the branch, a
 * `refuse(…)`, or a `throw`.
 *
 * The shape is why this exists rather than a per-panel test, and the definition is the pattern in the loop below rather
 * than a number: `rg -n 'status === 403|refusal !== null|commandRefusal !== null' src --glob '!*.test.tsx'` lists every
 * site this scan will look at, so a reader can re-derive the set instead of trusting a count. An earlier draft of this
 * comment quoted a measurement taken with a looser window; it was neither the same set nor reproducible, which is why it
 * is gone. Issue #239 is where the work that closes this scan's blind spots is tracked.
 *
 * What it cannot see, stated so nobody reads it as wider than it is:
 * - a 403 handled in a shared helper the branch calls (the branch speaks, the helper may not);
 * - a refusal reached through a different status constant or a computed status;
 * - a branch that sets state which is never rendered - it speaks, and the operator still sees nothing. `readRefusal.test.tsx`
 *   holds the read side of that and `refusedSaves.test.tsx` the write side, six `commandRefusalFor` branches across the
 *   storefront content, tax and delivery screens, each proven able to fail;
 * - anything outside `admin-web/src`, and any file whose name marks it a test;
 * - a screen whose read is behind a button, because this scan only sees the branch and not what renders. The five screens
 *   that were in this position are named in issue #239 and now have rendering rows in `readRefusal.test.tsx`; this scan
 *   still cannot tell you that what they set is displayed, so the row is what holds that, not this file.
 *
 * When it fails it names the file and the line, which is where the fix goes.
 */
const ROOT = join(import.meta.dirname, "..");

function sources(directory: string): string[] {
  return readdirSync(directory).flatMap((entry) => {
    const path = join(directory, entry);
    if (statSync(path).isDirectory()) return sources(path);
    if (!path.endsWith(".tsx") || path.includes(".test.")) return [];
    return [path];
  });
}

/** The body of the block that follows the `status === 403` test, with its braces balanced. */
function branchBody(text: string, from: number): string | null {
  const open = text.indexOf("{", from);
  if (open === -1) return null;
  let depth = 0;
  for (let index = open; index < text.length; index += 1) {
    if (text[index] === "{") depth += 1;
    if (text[index] === "}") {
      depth -= 1;
      if (depth === 0) return text.slice(open + 1, index);
    }
  }
  return null;
}

/** Statements that say nothing to the reader. Comments are stripped before this is asked. */
function speaks(body: string): boolean {
  const withoutComments = body
    .replace(/\/\*[\s\S]*?\*\//g, "")
    .replace(/\/\/[^\n]*/g, "");
  const statements = withoutComments
    .split(";")
    .map((statement) => statement.trim())
    .filter((statement) => statement !== "");
  // A branch that does not return falls through to whatever follows it, and that code speaks: the branch itself is not
  // the thing that decides whether the reader hears about the refusal.
  if (!statements.some((statement) => /^return\b/.test(statement))) return true;
  return statements.some(
    (statement) =>
      !/^return\b/.test(statement) &&
      !/^await onAuthorizationFailure\?\.\(\)$/.test(statement),
  );
}

it("no 403 branch returns without telling the reader something", () => {
  const silent: string[] = [];
  const files = sources(ROOT);
  // An empty list would make this test green for the worst reason: nothing scanned, nothing found.
  expect(files.length, "no sources were scanned").toBeGreaterThan(20);
  for (const path of files) {
    const text = readFileSync(path, "utf8");
    // Both spellings matter. A branch written `if (status === 403) { const refusal = refusalFor(...); if (refusal !==
    // null) { setError(refusal); ... } }` passes an outer-only check on the strength of a call, while the decision - and
    // the silence - lives in the inner branch. Scanning only the outer one counted nineteen conversions while checking
    // that a helper had been called, which is not the same thing.
    const pattern =
      /(?:status === 403|refusal !== null|commandRefusal !== null)/g;
    for (const match of text.matchAll(pattern)) {
      const body = branchBody(text, match.index + match[0].length);
      if (body === null) continue;
      if (speaks(body)) continue;
      const line = text.slice(0, match.index).split("\n").length;
      silent.push(`${relative(ROOT, path)}:${line}`);
    }
  }
  expect(
    silent,
    "a refused request must tell the operator, not return silently",
  ).toEqual([]);
});
