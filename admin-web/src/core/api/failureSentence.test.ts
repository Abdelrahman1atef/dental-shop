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
it("renders no generic load sentence without the helper", () => {
  const found: string[] = [];
  for (const path of sources(root)) {
    const text = readFileSync(path, "utf8");
    for (const match of text.matchAll(/"Could not load/g)) {
      const at = match.index ?? 0;
      // The call this string is an argument to: the nearest setter before it, and whether the helper sits inside that
      // same call. Reading the enclosing call rather than a line window is what stops a helper call in the previous
      // statement from excusing a bare sentence here.
      const setter = Math.max(
        text.lastIndexOf("setError(", at),
        text.lastIndexOf("setMessage(", at),
        text.lastIndexOf("setFeedback(", at),
      );
      const helper = text.lastIndexOf("failureSentence(", at);
      const line = text.slice(0, at).split("\n").length;
      if (setter === -1 || helper < setter) {
        found.push(`${path.slice(root.length)}:${line}`);
      }
    }
  }
  expect(
    found,
    "these panels say a read could not load without asking the helper why it failed",
  ).toEqual([]);
});
