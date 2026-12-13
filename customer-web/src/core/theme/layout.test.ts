import { readFileSync } from "node:fs";
import { resolve } from "node:path";
import { expect, it } from "vitest";

/**
 * The reading column, read from the stylesheet itself.
 *
 * jsdom does not apply the stylesheet, so a rendered assertion here would prove
 * nothing. These read the file the way the token test does: if the cap is removed
 * and the content goes back to spanning the page, this fails rather than waiting
 * for someone to notice in a screenshot.
 */
const css = readFileSync(
  resolve(process.cwd(), "src/core/theme/index.css"),
  "utf8",
);

// Comments carry semicolons and colons of their own, so they come out before the
// block is read as declarations.
const bare = css.replace(/\/\*[\s\S]*?\*\//g, "");

function declarations(selector: string): Record<string, string> {
  const pattern = new RegExp(
    `${selector.replace(/\./g, "\\.")}\\s*\\{([^}]*)\\}`,
  );
  const block = bare.match(pattern);
  if (block === null) return {};
  return Object.fromEntries(
    block[1]
      .split(";")
      .map((line) => line.trim())
      .filter((line) => line.includes(":"))
      .map((line) => {
        const at = line.indexOf(":");
        return [line.slice(0, at).trim(), line.slice(at + 1).trim()];
      }),
  );
}

it("caps the product detail column at a width a person can read", () => {
  expect(declarations(".shop-product-body")["max-width"]).toBe("760px");
});

it("caps the hero copy, so the band is not a wide empty panel", () => {
  const copy = declarations(".shop-hero-copy");
  expect(copy["max-width"]).toBeTruthy();
  expect(copy["max-width"]).not.toBe("none");
});

it("keeps the hero band sized to its words", () => {
  const padding = declarations(".shop-hero")["padding"] ?? "";
  const largest = Number(padding.match(/([\d.]+)rem\)/)?.[1] ?? "0");
  // It was 3rem of padding on a three-line band, which made it a third of a screen.
  expect(largest).toBeGreaterThan(0);
  expect(largest).toBeLessThanOrEqual(2);
});
