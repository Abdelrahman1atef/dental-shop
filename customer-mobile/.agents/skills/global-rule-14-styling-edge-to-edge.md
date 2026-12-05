---
name: global-rule-14-styling-edge-to-edge
description: Load when working on any UI styling, header, app bar, or screen layout — applies Global Rule 14: edge-to-edge design, no SafeArea, AppColors/AppStyles only, headers own the status-bar inset.
---

# Skill: Global Rule 14 — UI & Styling (Edge-to-Edge)

Source: `.agents/rules/00_global_rules.md` §14.

## The Rule

- **No hardcoded colors or text styles** — only `AppColors.*`, `AppStyles.*` (and
  `.withColor()`, `.grayXXX`), never hex literals (`0x...`, `Color(0x...)`) in feature code.
- **Edge-to-edge design**: **no `SafeArea`** anywhere. Layouts run under the status bar and
  the bottom edge of the phone.
- **Headers own the insets**: AppBar/header widgets add the top inset via
  `MediaQuery.paddingOf(context).top`; pinned bottom bars add `paddingOf(context).bottom`.
- Responsive: `context.theme` / `context.colorScheme` / `context.textTheme` / `context.isDark`,
  `AppSizes.screenPadding`.

## How to Apply

```dart
class ProductsAppBarSection extends StatelessWidget {
  const ProductsAppBarSection({super.key});

  @override
  Widget build(BuildContext context) {
    final double topInset = MediaQuery.paddingOf(context).top;
    return Container(
      padding: EdgeInsetsDirectional.only(top: topInset),
      child: CustomAppBar(title: 'products.title'.tr()),
    );
  }
}
```

- Keep colors in `core/theme/app_colors.dart`; sizes in `app_spacing.dart`; text styles in
  `app_typography.dart` (`AppStyles`).
- `Colors.transparent`/semi-transparent overlays via `AppColors` aliases or `.withAlpha()`.

## Focus Checklist

### Productivity
- `SafeArea` is banned, so every new header follows the same one-liner inset pattern — copy it.

### Code Quality
- The screen renders identically on notched and non-notched devices because the inset is
  measured, not guessed.

### Scalability
- Theme changes (dark mode) propagate automatically since all colors come from the theme.

### Debug
- A pill-shaped header gap or text under the notch = missed `paddingOf(context)` in that
  header. Search the feature for `paddingOf` to see which headers already own their inset.
- A hardcoded color regressing in dark mode = hex literal in a widget — grep `0x` in `features/`.