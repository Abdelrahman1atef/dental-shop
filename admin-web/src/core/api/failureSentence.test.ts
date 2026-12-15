import { readFileSync, readdirSync, statSync } from "node:fs";
import { join } from "node:path";
import { expect, it } from "vitest";
import { ApiError } from "./client";
import { failureSentence } from "./failureSentence";

const t = (english: string) => english;

it("tells a contract rejection apart from a failure a retry could fix", () => {
  const contract = failureSentence(
    new ApiError("contract", "GET", 200),
    t,
    "Could not load the orders.",
    "تعذر تحميل الطلبات.",
  );
  const http = failureSentence(
    new ApiError("http", "GET", 500),
    t,
    "Could not load the orders.",
    "تعذر تحميل الطلبات.",
  );
  expect(contract).not.toBe(http);
  expect(contract).toMatch(/could not read what the server sent/);
  expect(contract).toMatch(/needs an update/);
  expect(http).toBe("Could not load the orders.");
});

it("leaves anything that is not an ApiError on the generic sentence", () => {
  expect(
    failureSentence(new Error("offline"), t, "Could not load.", "تعذر."),
  ).toBe("Could not load.");
});

const root = join(process.cwd(), "src");

function sources(directory: string): string[] {
  return readdirSync(directory).flatMap((entry) => {
    const path = join(directory, entry);
    if (statSync(path).isDirectory()) return sources(path);
    return /\.tsx$/.test(entry) && !/\.test\.tsx$/.test(entry) ? [path] : [];
  });
}

/**
 * Every generic load sentence goes through the helper.
 *
 * This is the population guard, and it reads one thing: a `"Could not load` string in a panel must sit inside a
 * `failureSentence(...)` call. It does not read the `kind === "contract"` branch - the unit test above does that - so
 * the two together are what stop a panel from reporting a contract rejection as a retryable failure. Either one alone
 * passes for the wrong reason: the scan would pass with a helper that always returns the generic sentence, and the
 * unit test would pass with a panel that never calls it.
 */
/**
 * The string has to sit inside the parentheses of a `failureSentence(` call.
 *
 * The parenthesis matching is the whole mechanism: from the `failureSentence(` before the string, walk forward
 * counting brackets, and the string must fall before that call closes. A comparison of offsets - "is the helper the
 * last thing before the string" - passes for `setError(cond ? failureSentence(...) : t("Could not load X."))` and for
 * a helper call followed by `const message = t("Could not load X."); setError(message);`, and both of those are panels
 * that lie. This reads the call's own extent instead.
 *
 * What it does not read: whether the sentence a panel computes elsewhere is the helper's, and whether the helper's
 * branch is right - that is the unit test above. A scan and a unit test, each pinning what the other cannot.
 */
function insideHelper(text: string, at: number): boolean {
  const call = text.lastIndexOf("failureSentence(", at);
  if (call === -1) return false;
  let depth = 0;
  for (
    let index = call + "failureSentence".length;
    index < text.length;
    index += 1
  ) {
    const character = text[index];
    if (character === "(") depth += 1;
    else if (character === ")") {
      depth -= 1;
      if (depth === 0) return at < index;
    }
  }
  return false;
}

/**
 * The shapes this guard claims. `re-` is in it because one of the sites it covers says "Could not re-read the order",
 * and a guard whose alternation cannot see a shape its own population uses is not covering that population.
 */
const GENERIC_SENTENCE = /"Could not (?:re-)?(?:load|open|read|verify)/g;

/** Line numbers of generic sentences that sit outside the helper's parentheses. */
function bareSentences(text: string): number[] {
  const lines: number[] = [];
  for (const match of text.matchAll(GENERIC_SENTENCE)) {
    const at = match.index ?? 0;
    if (!insideHelper(text, at))
      lines.push(text.slice(0, at).split("\n").length);
  }
  return lines;
}

it("flags a re-read sentence written without the helper", () => {
  const outside = [
    "function panel() {",
    '  setError(t("Could not re-read the order; saving remains paused."));',
    "}",
  ].join("\n");
  expect(bareSentences(outside)).toEqual([2]);

  const inside = [
    "function panel() {",
    "  setError(",
    '    failureSentence(failure, t, "Could not re-read the order.", "تعذر."),',
    "  );",
    "}",
  ].join("\n");
  expect(bareSentences(inside)).toEqual([]);
});

it("renders no generic failure sentence without the helper", () => {
  const found: string[] = [];
  for (const path of sources(root)) {
    const text = readFileSync(path, "utf8");
    for (const line of bareSentences(text))
      found.push(`${path.slice(root.length)}:${line}`);
  }
  expect(
    found,
    "these panels say a read failed without asking the helper why it failed",
  ).toEqual([]);
});
