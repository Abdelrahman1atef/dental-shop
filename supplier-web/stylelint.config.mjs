/**
 * The same two rules as the storefront, for the same reason: this app carries the most
 * bespoke CSS in the repository, and an invalid declaration there is dropped by the
 * browser with nothing in the build to notice.
 *
 * `declaration-property-value-no-unknown` resolves custom properties only against the
 * files it is given, so keep `src/core/theme/index.css` in the glob below. If tokens
 * move into their own stylesheet, add that file rather than switching the rule off.
 */
export default {
  rules: {
    "declaration-property-value-no-unknown": true,
    "property-no-unknown": true,
  },
};
