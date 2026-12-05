# Plan: read the current design and make it more modern, with no MCP and minimal usage

Rule for the whole plan: no Figma connector, no Stitch connector, no screenshots read by Claude unless a step says so.
The design is generated from code, so the code is the source of truth. We improve the code, rebuild, and check with a cheap local audit.

## Why this is cheap
- Reading 64 screens through screenshots or an MCP costs the most. We do not do that.
- Changing a token (colour, radius, spacing, type style) or one component changes all 64 screens at once.
- A small audit plugin counts problems with numbers. Claude reads a 1 to 2 KB report instead of images.

## Usage rules (keep these every session)
1. Edit source files only. Never open `code.js` (72 KB, generated). Rebuild it with `node build.js`.
2. Read files with offset and limit, or grep. Do not re-read a file just written.
3. One phase per session. End each phase by updating `figma-builder/STATUS.md` (10 lines), then `/clear` before the next phase.
4. No subagents, no workflows, no MCP, no browser automation.
5. Batch edits: change tokens first, then components, then the engine, then rebuild once.
6. Ask the owner to look at Figma and send at most 10 short notes. Their eyes are free.

## Phase 0, owner review (free, 10 minutes)
Open the 5 pages. Send a short list, for example "Admin tables too tight", "tiles feel flat", "header looks old".
Optional: screenshot 3 screens only (one Web, one Mobile, one Admin).

## Phase 1, audit plugin (about 15k tokens, one time)
Add menu item "6. Audit" to the plugin. It reads the open file and writes a report frame on a page called "99 Audit" plus the same text in the plugin window with a Copy button.
It checks, per screen:
- text taller than its box, clipped or overlapping text
- text under 12 px, and contrast under 4.5:1 (computed from the bound colour variables)
- fills, strokes, gaps or radii that are not bound to a variable
- spacing that is off the 4 px grid
- frames wider than their page grid, empty frames, duplicate names
- counts per page (screens, components, instances)
Output is numbers and screen ids only. Claude reads that report, not the design.
Optional: export one small contact sheet per category row (PNG at 25 percent) through the plugin window. View only if a number looks wrong.

## Phase 2, "modern" spec written as tokens (about 5k tokens)
Keep the identity (shade-guide signature, Egyptian blue, porcelain, sand grounds, Atkinson). Make it more modern by changing these:

| Area | Now | Proposed |
|---|---|---|
| Type scale | 12, 14, 16, 18, 22, 28, 40 | 12, 14, 16, 20, 24, 32, 48 with tighter headlines and body at 26 px line height |
| Radius | 2, 6, 10, 14 | 8 controls, 12 tiles, 16 panels, 24 sheets, pill for selected states |
| Controls | 44 px high, 6 px radius | 48 px high, 12 px radius, label 15 px |
| Surfaces | flat porcelain, 1 px lines | three tonal layers, hairline borders at 8 percent ink, one soft shadow only for sticky bars and dialogs |
| Product tile | 280 wide, short ground | 1:1 ground, 16 px radius, price larger, quick-add as a small text action |
| Shade tab | tab with small top radius | keep, add selected pill state and a focus ring |
| Icons | none | 24 px line icons (search, cart, user, chevrons, check, close) imported from SVG strings in code, so there is no external asset |
| Status | plain text | small status chip with a dot plus text, never colour alone |
| Tables | equal columns | numbers right-aligned in tabular figures, sticky header, row height 48 customer and 40 admin |
| Admin | sidebar plain text | sidebar with icons, active item as soft pill, compact density |
| Dark mode | none | add a Dark mode to the Color variable collection, so every screen can flip with no rebuild |
| Photos | sand block | simple line illustrations of products drawn as SVG in code (syringe, glove box, mirror, bottle) |

## Phase 3, implement in code (about 40k tokens)
Order matters:
1. `helpers.js`: new PALETTE, RADIUS, TYPE, SPACE tokens, dark mode values, shadow style.
2. `tasks/T01_foundations.js`: make it idempotent first. Right now it creates new component sets on every run. It must find a set by name, remove it, and recreate it, or update it in place. Without this, re-running creates duplicates.
3. Components: button, field, tile, row, shade tab, plus new icon, chip, header, tab bar, sidebar item.
4. `engine.js`: spacing, widths, right-aligned number columns, sticky header look, status chips.
5. Re-run the menu steps in Figma: 1, then 3, 4, 5. Steps 3 to 5 clear and rebuild their pages.
Keep a copy of the current file first (File, Save a copy) so the owner can go back.

## Phase 4, Arabic right-to-left (about 25k tokens)
- Add an `rtl` option in `engine.js` that mirrors row order and alignment and switches to the Cairo font.
- One small string table (`strings.ar.js`) for the screens, written once, reused by every build.
- First 8 key screens (Web and Mobile home, product, cart, checkout), then the rest.

## Phase 5, verify (about 10k tokens)
- Run "6. Audit" again. Target: 0 clipped text, 0 unbound fills, 0 contrast failures, 0 duplicate components.
- Owner reviews the 5 pages and signs off or sends fixes.

## Decisions needed from the owner before Phase 3
1. How modern: soft and rounded (radius 12 to 16, pills), or crisp and sharp (radius 6 to 8)?
2. Keep the sand product grounds, or switch to white grounds with a thin border?
3. Icons in the Admin sidebar and the Mobile bottom bar: yes or no?
4. Dark mode now or later?
5. Arabic right-to-left before or after the visual refresh?

## Rough total
About 95k tokens across 5 sessions, spread out. The expensive parts (screenshots, MCP, reading generated code) are avoided.
