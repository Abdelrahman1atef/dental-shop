/**
 * Two rules, and the reason they are the only two.
 *
 * `declaration-property-value-no-unknown` is what would have caught the type scale in
 * #100: a `font` shorthand with no family is invalid, and the browser drops it silently.
 * It resolves custom properties only against declarations in the files it is given, so
 * the type tokens must stay in `src/core/theme/index.css`. If they ever move to their
 * own stylesheet, pass that file here too (or move them back) — do not switch the rule
 * off, because a rule that is off validates nothing.
 *
 * `property-no-unknown` catches the other half of the same mistake: a misspelled
 * property, which the browser also drops without a word.
 */
export default {
  rules: {
    "declaration-property-value-no-unknown": true,
    "property-no-unknown": true,
  },
};
