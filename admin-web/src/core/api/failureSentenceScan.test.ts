import { readFileSync, readdirSync, statSync } from "node:fs";
import { join } from "node:path";
import { expect, it } from "vitest";

/**
 * Every catch that reports a failed read asks `failureSentence` for the words.
 *
 * #257 gave a contract rejection its own sentence - the server answered and the answer was not the shape the screen
 * reads - and twelve screens pass their "Could not load ..." sentence through it. What #257 did not leave behind is a
 * guard, so #323 recorded the class: a screen written tomorrow can set the sentence directly, compile, pass every
 * test, and read correctly until the day a panel meets a body it cannot decode. The stock panel was exactly that, and
 * it printed `failure.code ?? failure.kind` - a machine token - or "The request failed." for every kind alike.
 *
 * The rule is the positive shape the twelve screens already have: a `catch` whose `try` body makes a read, and which
 * sets a message, must call `failureSentence(`. What this can and cannot see, said plainly because the holes are the
 * likelier failure than the shape:
 *
 * - **A read is a call on something named `...Api` - `api.get(`, `stockApi.list(`, `catalogApi.detail(` - in the
 *   `try`.** The `Api` in the name is what keeps a `Map.get(` in an upload path from being read as a read: the first
 *   version of this scan matched two upload catches in `CatalogEvidencePanel` that way. A read through a differently
 *   named method is invisible to it.
 * - **The message setter is `setError`, `setNotice` or `setMessage`.** A panel that keeps its failure in a reducer or
 *   an object field is invisible to this.
 * - **A catch with no message setter is not a failure report.** Rethrows, aborts and refusals that call a refresh are
 *   left alone, which is why the rule is "sets a message" and not "every catch".
 * - **Comments are stripped before the scan**, so a commented-out catch or a docblock that names one cannot trip it.
 *
 * The scan is exercised on fixtures below as well as on the tree, so a scan that reads nothing fails here rather than
 * passing quietly.
 */

const READ_CALL = /\b[A-Za-z_$][\w$]*[Aa]pi\.(?:get|list|detail)\(/;
const MESSAGE_SETTER = /set(?:Error|Notice|Message)\(/;
const CATCH = /\bcatch\s*(?:\([^)]*\))?\s*\{/g;

/** Drop comments so a docblock or a disabled line cannot be mistaken for code. */
function stripComments(source: string): string {
  return source
    .replace(/\/\*[\s\S]*?\*\//g, "")
    .replace(/(^|[^:])\/\/[^\n]*/g, "$1");
}

/** The index of the brace that closes the block opening at `open`. */
function closingBrace(source: string, open: number): number {
  let depth = 0;
  for (let index = open; index < source.length; index += 1) {
    if (source[index] === "{") depth += 1;
    if (source[index] === "}") {
      depth -= 1;
      if (depth === 0) return index;
    }
  }
  return -1;
}

export type Offender = { file: string; line: number; text: string };

/**
 * The catches in one file that report a failed read without asking for the sentence.
 *
 * `file` is only used for the message; the scan itself works on the source alone, which is what lets the fixtures
 * below exercise it.
 */
export function bareReadFailures(file: string, raw: string): Offender[] {
  const source = stripComments(raw);
  const found: Offender[] = [];
  for (const match of source.matchAll(CATCH)) {
    const open = (match.index ?? 0) + match[0].length - 1;
    const close = closingBrace(source, open);
    if (close === -1) continue;
    const block = source.slice(open, close + 1);
    if (!MESSAGE_SETTER.test(block)) continue;
    if (/failureSentence\(/.test(block)) continue;
    const tryStart = source.lastIndexOf("try {", match.index ?? 0);
    if (tryStart === -1) continue;
    const attempt = source.slice(tryStart, match.index ?? 0);
    if (!READ_CALL.test(attempt)) continue;
    found.push({
      file,
      line: source.slice(0, match.index ?? 0).split("\n").length,
      text: block.replace(/\s+/g, " ").slice(0, 120),
    });
  }
  return found;
}

/** Every component under `src/features`, which is where a panel reads. */
function components(directory: string): string[] {
  return readdirSync(directory).flatMap((entry) => {
    const path = join(directory, entry);
    if (statSync(path).isDirectory()) return components(path);
    return path.endsWith(".tsx") && !path.includes(".test.") ? [path] : [];
  });
}

it("finds the shape it is looking for, and leaves a compliant catch alone", () => {
  const bare = `try { const a = await stockApi.list({}); setRows(a); }
    catch (failure) { setError("Could not load stock."); }`;
  const compliant = `try { const a = await stockApi.list({}); setRows(a); }
    catch (failure) { setError(failureSentence(failure, t, "Could not load stock.", "…")); }`;
  const write = `try { await stockApi.save({}); } catch (failure) { setError("Not saved."); }`;
  const silent = `try { const a = await stockApi.list({}); setRows(a); } catch (failure) { rethrow(failure); }`;

  expect(bareReadFailures("bare.tsx", bare)).toHaveLength(1);
  expect(bareReadFailures("compliant.tsx", compliant)).toHaveLength(0);
  expect(bareReadFailures("write.tsx", write)).toHaveLength(0);
  expect(bareReadFailures("silent.tsx", silent)).toHaveLength(0);
  // A commented-out catch is not a catch.
  expect(
    bareReadFailures("commented.tsx", `// ${bare}`.replace(/\n/g, "\n// ")),
  ).toHaveLength(0);
});

it("reports no read failure in a component that sets its own sentence", () => {
  const root = join(process.cwd(), "src/features");
  const files = components(root);
  expect(files.length, "no components were scanned").toBeGreaterThan(20);

  const offenders = files.flatMap((path) =>
    bareReadFailures(
      path.slice(process.cwd().length + 1),
      readFileSync(path, "utf8"),
    ),
  );
  expect(
    offenders.map((offender) => `${offender.file}:${offender.line}`),
    "a catch reports a failed read with its own sentence, so a contract rejection reads as a retryable failure",
  ).toEqual([]);
});
