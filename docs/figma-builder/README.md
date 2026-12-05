# Dental Shop Builder (Figma Desktop plugin, local only)

Builds the Dental Shop v3 design system and all 64 screens inside **your own Figma Desktop**, in man atef's team.
Nothing here talks to the internet and nothing uses the claude.ai Figma connector (that connector belongs to the masader account).
Project-local setup: this folder and its rules apply to the dental_shop project only.

## Look (v3)
- Soft and rounded: 14 px controls, 24 px tiles, pill search and filters, 48 px buttons and fields.
- Signature: the dentist's shade guide. Every product tile is a swatch (tab shape with a small ring hole) tinted in a different shade (A1 to D2), so the catalog reads like a shade-guide board. Shade tabs pick shade and pack.
- Type: Atkinson Hyperlegible Next (slashed zero, built for numbers), tighter headlines, roomier body text.
- Line icons are drawn in code (sidebar, bottom bar, header). Status chips use a dot plus text.
- Light and Dark modes on the colour variables. English left-to-right only for now.

## One-time setup
1. Figma Desktop (man atef): create a new empty Design file in man atef's team (or reuse the current one).
2. Plugins, Development, Import plugin from manifest..., choose `D:\Programing\Projects\dental_shop\figma-builder\manifest.json`. Already imported? Re-importing is not needed. Turn on "Hot reload plugin" in Manage plugins so new code loads.

## Run the steps (in this order)
Right-click the canvas, Plugins, Development, Dental Shop Builder, then pick one item:

| Menu item | What it does | Page |
|---|---|---|
| 1. Foundations and components | Light and Dark colour variables, space and radius tokens, 7 text styles, 6 components (shade tab, button, field, product tile, list row, status chip). Safe to run again. | 01 Components |
| 3. Customer Web, 16 screens | W01 to W16 in category rows | 03 Customer Web |
| 4. Customer Mobile, 16 screens | M01 to M16 in category rows | 04 Customer Mobile |
| 5. Super Admin, 32 screens | A01 to A32 in area rows | 05 Super Admin |
| Dark mode for selected screens | Select one or more screens first, then run. | any |
| Light mode for selected screens | Switches the selection back. | any |

If you already built v2: run step 1 (it replaces the old components), then 3, 4 and 5 again. The old "02 Anchor screens" page is no longer used and can be deleted.
Steps 3 to 5 clear and rebuild their own page each time, so do not hand-edit those pages. Duplicate the page first if you want to keep edits.
A message at the bottom of Figma says OK or ERROR when a step ends.

## If you change the code
Edit the files, then run `node build.js` and `node test-harness.js` in this folder. The harness runs the plugin against a mock of Figma and catches typos. It cannot tell you how the layout looks.

## Status (2026-11-23)
- v3 rewrite passes `node build.js` and the local smoke test (all steps, 64 screens, Dark switch, re-run safe).
- v3 has not yet been run in Figma Desktop. The v2 version ran there without errors.
- Not built yet: Arabic right-to-left, real product photos (placeholders only), product line illustrations.
- All prices, counts, dates and names are samples. Anything undecided is written as TBD, and missing money as UNKNOWN.

## Files
- `helpers.js` tokens (colour Light and Dark, space, radius, type), icons, layout and text helpers
- `kit.js` component instance helpers and sample products
- `engine.js` renders any screen from a short list of content blocks, plus the web, mobile and admin shells
- `tasks/T01..T06` one file per menu item
- `dispatch.js` and `manifest.json` connect menu items to tasks
- `build.js` builds `code.js` (the bundle Figma loads); `test-harness.js` smoke test
- `PLAN-modernize.md` the plan this version follows
