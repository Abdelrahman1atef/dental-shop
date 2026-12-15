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
 * The numbers are why this exists rather than a per-panel test: measured with an eight-line window the shape looked
 * like twelve sites, and measured exactly it was twenty-seven. A heuristic under-counted by more than half, and four of
 * the twelve it did find were already correct in three different ways.
 *
 * What it cannot see, stated so nobody reads it as wider than it is:
 * - a 403 handled in a shared helper the branch calls (the branch speaks, the helper may not);
 * - a refusal reached through a different status constant or a computed status;
 * - a branch that sets state which is never rendered - it speaks, and the operator still sees nothing;
 * - anything outside `admin-web/src`, and any file whose name marks it a test.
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
  if (!statements.includes("return")) return true;
  return statements.some(
    (statement) =>
      statement !== "return" &&
      !/^await onAuthorizationFailure\?\.\(\)$/.test(statement),
  );
}

it("no 403 branch returns without telling the reader something", () => {
  const silent: string[] = [];
  for (const path of sources(ROOT)) {
    const text = readFileSync(path, "utf8");
    const pattern = /status === 403/g;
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
