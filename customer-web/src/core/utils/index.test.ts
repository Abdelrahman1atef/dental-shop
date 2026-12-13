import { describe, expect, it } from "vitest";
import { countLabel } from "./index";

/**
 * The count beside a speciality, in the form Arabic gives a number.
 *
 * Arabic has no single plural: two takes the dual, three to ten the plural, and eleven and
 * up the singular accusative. One string for every count is what a reader notices first, so
 * each side of both boundaries is asserted here rather than a single comfortable number.
 */
describe("countLabel in Arabic", () => {
  it.each([
    [0, "0 صنف"],
    [1, "1 صنف"],
    [2, "2 صنفان"],
    [3, "3 أصناف"],
    [10, "10 أصناف"],
    [11, "11 صنفًا"],
    [12, "12 صنفًا"],
    [99, "99 صنفًا"],
    [100, "100 صنف"],
    [101, "101 صنف"],
  ])("%i reads %s", (count, expected) => {
    expect(countLabel(count, true)).toBe(expected);
  });
});

describe("countLabel in English", () => {
  it("says one item and many items", () => {
    expect(countLabel(1, false)).toBe("1 item");
    expect(countLabel(0, false)).toBe("0 items");
    expect(countLabel(22, false)).toBe("22 items");
  });
});
