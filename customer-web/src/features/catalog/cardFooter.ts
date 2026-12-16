/*
 * The card's footer holds one price and one action, and the action is one of two shapes: `.add`,
 * the compact square a direct add uses, or `.btn-sm`, the labelled button a navigation uses.
 * Nothing in `.pcard` chooses between them - the caller passes the control - so the rule lives
 * here, where both callers and the design contract can read it, instead of in a variant class
 * that would only restate what the control's own class already says.
 */
export const CARD_FOOTER_ACTION_SHAPES = ["add", "btn-sm"] as const;

export function cardFooterShape(foot: Element): {
  prices: number;
  actions: Element[];
  shapes: string[];
} {
  const actions = Array.from(foot.querySelectorAll(".btn"));
  return {
    prices: foot.querySelectorAll(".price").length,
    actions,
    shapes: actions.map((action) =>
      CARD_FOOTER_ACTION_SHAPES.filter((shape) =>
        action.classList.contains(shape),
      ).join(" "),
    ),
  };
}
