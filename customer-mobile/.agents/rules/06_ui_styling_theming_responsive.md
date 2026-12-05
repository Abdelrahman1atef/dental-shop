# 06. UI Styling, Theming, and Responsive Design

This document defines visual consistency, dark mode support, and responsive layouts.

---

## 1. Spacing and Layout
- **Gaps between widgets**: (MANDATORY) use the `.ph` / `.pw` extensions — `16.ph`, `12.pw`.
  NEVER a raw `SizedBox`.
- **Padding, margin, radius**: (MANDATORY) use `AppSizes` from `lib/core/theme/app_spacing.dart`.
  NEVER a raw number.
- **Naming is the value**: `AppSizes.s16` = 16dp spacing, `AppSizes.r12` = 12dp radius. There are no
  t-shirt sizes (`sm`/`md`/`lg`/`xs`) — do not reintroduce them.
- **The scale is closed**: `s2 s3 s4 s6 s8 s10 s12 s16 s20 s24 s32 s40 s48 s56 s64` and
  `r4 r8 r10 r12 r14 r16 r20 r24` + `rPill` (fully rounded). Need an off-scale value? Round to the
  nearest token instead of adding one.
- **Layout roles**: `screenPadding` (screen horizontal margin), `screenBottomPadding`.

---

## 2. Theming & Dark Mode (Context Extensions)
**MANDATORY**: Use `context` extensions from `lib/core/utils/extensions.dart` to access theme data.

| Type | Extension | Usage |
| :--- | :--- | :--- |
| **Theme** | `context.theme` | `context.theme.primaryColor` |
| **Colors** | `context.colorScheme` | `context.colorScheme.surface` |
| **Text** | `context.textTheme` | `context.textTheme.bodyMedium` |
| **Brightness**| `context.isDark` | `if (context.isDark) ...` |
| **Brightness**| `context.isLight` | `if (context.isLight) ...` |

---

## 3. Colors
**MANDATORY**: `lib/core/theme/app_colors.dart` is the only place a hex literal may appear.
`AppColors` is a deliberately small token set — treat it as closed.

- **Adding a token** is justified by a new *role*, never by a new *shade*. Need a lighter or darker
  variant? `AppColors.warning.withValues(alpha: 0.35)` — do not add a near-duplicate.
- **Brand**: `primary`, `primaryLight`, `primaryDark`, `primary50` (tinted surface),
  `accent`, `accentLight`, `accentDark`, `secondary`. These 8 are the only per-project values —
  when copying this base to a new app, edit them and nothing else.
- **Neutrals**: `white`, `black`, `transparent`, `gray50/100/200/300/400/600/800`.
- **Semantic**: `success` / `warning` / `error` each come as a triple — base, `…Light` (background),
  `…Dark` (text/icon on that background). Plus `info` / `infoLight`. Status chips and badges must use
  a `…Light` background with its matching `…Dark` foreground.
- **Surfaces**: `background` (scaffold), `surface` (cards/sheets), `surfaceAlt` (inputs/wells),
  `border`, `borderSoft`, `disabled`.
- **Text**: `textPrimary`, `textSecondary`. For anything else chain a color on `AppStyles`
  (see §4) instead of reaching for a new token.
- **Effects**: `gradientStart`/`gradientEnd`, `shimmerBase`/`shimmerHighlight`.

---

## 4. Typography
**MANDATORY**: `lib/core/theme/app_typography.dart` is the **only** text-style file. `AppStyles` is the
only entry point — never build a `TextStyle` by hand and never add a second styles file.

- **Font family**: declared once in `AppStyles.fontFamily`. Changing the app font is a one-line change
  there — never write `fontFamily:` anywhere else.
- **Naming**: `AppStyles.s<size><Weight>` — e.g. `AppStyles.s12Medium`, `AppStyles.s16Bold`.
  Weights: `Light` w300, `Regular` w400, `Medium` w500, `SemiBold` w600, `Bold` w700,
  `ExtraBold` w800. Sizes 10–32 are all defined; for an off-scale size or w900 use
  `AppStyles.of(size, weight)` or `21.0.bold` / `32.0.black`.
- **Colors**: chain a color getter — `AppStyles.s12Medium.primary`, `.white`, `.secondary`, `.error`,
  `.gray600`, … For an arbitrary color use `.withColor(color)`. Do **not** use `.copyWith(color: ...)`.
- **Every axis is chainable**: `.s13` swaps the size, `.bold` swaps the weight, `.primary` swaps the
  color — so `AppStyles.s12Medium.s13` is exactly `AppStyles.s13Medium`. Prefer the direct base name
  (`AppStyles.s13Medium`) when you know it; chain only when re-pointing one axis of an existing style.
- **Other modifiers**: `.tight` (line height 1.2), `.italic`, `.underline`, `.lineThrough`,
  `.withSize()`, `.withWeight()`, `.withHeight()`. Line height is a uniform 1.5 — use `.tight` for
  headings that need less.

---

## 5. Assets
Use the `Photo` extension on strings to access assets easily:
- `'my_icon'.svg()` -> `assets/icons/my_icon.svg`
- `'my_image'.png()` -> `assets/images/my_image.png`
- `'my_bg'.jpeg("backgrounds")` -> `assets/backgrounds/my_bg.jpg`
- **Rendering**: (MANDATORY) Always use `CustomImage` from `lib/core/common/widgets/custom_image.dart` for all images.
- **Extensions**: Use `Photo` extension for asset paths.
- **Missing Assets**: Add a `TODO` with a temporary asset name if an image is missing.
- **RTL Handling**: Match reference images exactly. Images are provided in RTL format; DO NOT mirror or reverse layouts.
- **Visual Accuracy**: Match the UI to provided design references/images as closely as possible.
