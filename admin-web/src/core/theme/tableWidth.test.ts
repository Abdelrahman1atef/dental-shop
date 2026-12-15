import { readFileSync } from "node:fs";
import { join } from "node:path";
import { expect, it } from "vitest";

/**
 * A table takes the width of its content, and the box around it scrolls the surplus.
 *
 * Measured at 390 in a 337px box with the theme as it was: the shipments row split `ORD-RBA2J7` over
 * two lines and its handed-over moment over three, and the orders row did the same to its order number
 * and its payment. The box already scrolled, but the table was squeezed to the box instead of keeping
 * its own width, so there was nothing to scroll to and the cells paid for it in broken words.
 *
 * The floor is asserted at the top level of the stylesheet rather than inside a media query, because
 * the squeeze is not a phone behaviour: the same table in a narrow column on a desktop does the same.
 */
type Rule = { selectors: string[]; declarations: Map<string, string> };

function topLevelRules(css: string): Rule[] {
  const text = css.replace(/\/\*[\s\S]*?\*\//g, "");
  const rules: Rule[] = [];
  let depth = 0;
  let blockStart = 0;
  for (let index = 0; index < text.length; index += 1) {
    if (text[index] === "{") {
      if (depth === 0) blockStart = index;
      depth += 1;
    } else if (text[index] === "}") {
      depth -= 1;
      if (depth === 0) {
        const block = text.slice(blockStart + 1, index);
        const selectors = text
          .slice(0, blockStart)
          .split("}")
          .pop()!
          .split(",")
          .map((selector) => selector.trim())
          .filter(Boolean);
        const declarations = new Map<string, string>();
        for (const declaration of block.split(";")) {
          const colon = declaration.indexOf(":");
          if (colon > 0) {
            declarations.set(
              declaration.slice(0, colon).trim(),
              declaration.slice(colon + 1).trim(),
            );
          }
        }
        rules.push({ selectors, declarations });
      }
    }
  }
  return rules;
}

const rules = topLevelRules(
  readFileSync(join(process.cwd(), "src/core/theme/index.css"), "utf8"),
);

it("an admin table keeps its own width so its cells are not squeezed into broken words", () => {
  const tableRules = rules.filter((rule) =>
    rule.selectors.includes(".admin-table"),
  );

  // The last matching rule is the one the cascade uses, so it is the one worth asserting. A later
  // `.admin-table { min-width: auto }` would leave this declaration in the file and take the floor
  // away, and a check that only asked whether the string appears anywhere stays green through that.
  expect(
    tableRules.at(-1)?.declarations.get("min-width"),
    "the last .admin-table rule in the cascade does not give the table the width of its content",
  ).toBe("max-content");
});
