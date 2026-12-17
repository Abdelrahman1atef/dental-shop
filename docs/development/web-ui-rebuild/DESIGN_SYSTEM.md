# Design and specification gate

[Current implementation and phase authorization](WEB_DELIVERY.md) supersede earlier holds and font references. Original evidence remains dated to its baseline.

WEB-00 records the decision. WEB-01–04 prepare and review actual designs. Use [foundation](../../design/README.md), [export index](../../design/figma-export-2026-12-08/SCREEN_INDEX.md), [details](../../design/figma-export-2026-12-08/DESIGN_SYSTEM_DETAILS.md) and shared/design as references. Keep approved behavior when examples diverge.

## Reference approval required before broad screen implementation

Present actual composed static designs using existing resources or standalone vector mockups. Cover home with quick order, catalogue with filters and results, product with variant and unit selection, checkout with delivery and payment, admin workspace with navigation, filters and table, admin detail with operational form. Proposed matrix for each is 390 and 1440 × Arabic RTL and English LTR × light and dark, 48 views. Include realistic long synthetic dental names, EGP, mixed SKU codes, availability, status and error examples. No real customer data. No browser or screenshots authorized.

Record artifact revision, matrix coverage, reviewer, owner decision, date and requested revisions here. Review hierarchy, density, brand, legibility, continuity and keyboard order. Require explicit visual approval before scaling, including revised examples for rejected directions. Text, tokens and passing tests cannot close this gate. Status pending, no designs approved.

## Specification template

Use CW/AW plus source component and child key for each section, tab, form, dialog, drawer and nested action. Before implementation fill in purpose, FR/BR and operation, role and permission, route, entry/exit, back/deep link, breadcrumb and interruption recovery, section order, component and data ownership, bilingual strings, primary and secondary actions, keyboard and pointer behavior, all applicable matrix states, focus, responsive variants, both themes, reading directions, acceptance example and TC/evidence. Mark unavailable or inapplicable interactions explicitly. Compare steps, repeated inputs and requests against baseline.

## Visual and interaction contract

- Use Cairo in both languages, body 15/25, heading steps 26/36, 20/30, 17/26, display 36/48, supporting 13/21 and price 19/28. Phone display 26/36 and H1 22/32. Use one primary task per context. Follow canonical spacing, 1200 wrap, 36/44/52 controls, 18/21/34 icons and 8/12/16 radii. Prefer aligned edges and subtle dividers. Reserve elevation for layering. Avoid oversized whitespace, decorative gradients and dashboard filler.
- Keep imagery proportional, contain product packs in stable square slots, reserve hero aspect ratio and match fallback bounds. Prioritize product name, unit, shade, pack, price, availability and action. Never truncate a distinguishing variant, amount or operational status. Wrap Arabic and English labels and isolate codes, numbers and email. Use exact money and Cairo-aware timestamps, preserve date-only values.
- Use semantic theme pairs for surfaces, text, controls, skeleton, focus and statuses. Proposed default system with light fallback, restore an approved non-sensitive choice before paint. Mirror logical edges and directional arrows including portals. Keep symbols and identifier order intact. Arabic default, preserve unprefixed URLs and existing deep links.
- Test 320, 390, 768, 1024, 1366, 1440, 1920 and 719/720/721, 1099/1100/1101. Stack forms and actions on narrow widths. Keep filters reachable, prevent sticky bars obscuring focus, adapt grids and navigation, preserve admin identifiers, status, totals and row actions in labelled horizontally scrollable tables. Constrain overlay height with internal scroll and reachable exit. Test 200% zoom and 320 CSS px reflow.
- Use labelled fields, inline errors and summary focus, named icons, descriptive upload constraints and previews. Retain input after validation. Announce scoped results and busy state without reading skeleton decoration. Toast only supplemental feedback. Explain destructive scope, protect edits and pending writes. No additional checkout approval.
- Keep sticky, bars, overlays and toast at 5, 6, 50, 60. Dialogs contain focus and restore opener. Menus support escape and keyboard selection. Tooltips dismiss on escape and work on focus. Restore scroll and list focus. Use 120ms transitions and static reduced-motion loading. Aim for 44px touch areas and WCAG 2.2 AA minimum 24 CSS px or valid spacing exception. Verify visible unobscured focus, semantic headings, screen reader names, accessible authentication, text contrast 4.5:1 or 3:1 large, meaningful controls 3:1 and status beyond color.

## WEB-01 reference review

[Revision 1 sizing audit and two light compositions](WEB_01_AUDIT.md) submitted for owner direction on 17 December 2026. Two of 48 proposed combinations have initial excerpts. No visual acceptance recorded.

## WEB-01 revision 2 · 17 December 2026

[All 48 reference views and automated evidence](WEB_01_REFERENCES.md) are available for review. Revision 1 remains historical. Reviewer, owner decision and requested revisions pending. Subsequent runtime changes are tracked separately.
