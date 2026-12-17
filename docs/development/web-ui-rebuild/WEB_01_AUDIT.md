# WEB-01 · Sizing and visual direction · 17 December 2026

[Current implementation and phase authorization](WEB_DELIVERY.md) supersede earlier holds and font references. Original evidence remains dated to its baseline.

Revision 1 for owner review. Baseline fa45ed4a795630a61e4fc939a8a176a2bf1cf1c6, local main. The owner authorized WEB-01 after the independent review. Scope covers the audit and static proposals only.

## Review two representative compositions

- [CW12–15 · Arabic catalogue, 390 × 816](WEB_01_catalogue_ar.svg). Compare two variants at once. The 16px gutters and 12px gap leave 173px per card, including 149px square media. Keep the two lines of product description separate from the Latin pack and shade, then show availability, price and a 44px action. Longer real names must grow the row. The filter trigger is a proposal pending #364. This excerpt abbreviates the results between the first row and pager.
- [AW15 · English orders, 1440 × 718](WEB_01_orders_en.svg). Use a 1200px workspace, 44px filters and five 58px rows with 36px detail actions. Compare the right-aligned totals without losing delivery or payment state. This excerpt samples navigation and filters. Retain all granted controls, dates, paging, direct links and existing detail behavior.

Both use synthetic records, light surfaces and text branding. These are proposals for density and hierarchy. No production data, new quantities, permissions or selection rules are implied. Request a decision on two-up phone comparison and compact desktop row actions. The broader reference matrix in [DESIGN_SYSTEM](DESIGN_SYSTEM.md) remains pending.

## Sizing decisions for review

Source paths below start at each app's src/core/theme. Shared design values take precedence for sizing proposals. The export at 01_Design_System.figma.txt:1458–1471 shows a 48px primary control. The 1440px frames at 03_Customer_Web.figma.txt:81245 and 04_Super_Admin.figma.txt:131876 use 16px gaps. Retain that rhythm and let content determine height.

|Evidence|Recommendation and exception|
|---|---|
|Shared components.css:26–81,133 and tokens.css|Use 36/44/52 small, standard and large. Keep 15/25 body, 13/21 support, 19/28 price, 26/36 heading and 22/32 phone heading. Allow wrapping and min-height for long bilingual labels. Keep 8/12/16 radii.|
|Customer index.css:603–611,773|Move 42px fields and toggles to 44. Preserve compact quantity rows with 30px stepper glyph controls inside spaced targets. Check adjacent taps and zoom before changing the existing 34px buttons.|
|Customer storefront.css:259,366–412 and draft #364|Keep four columns where they fit. A 216px rail and 24px gap leave 960px at full wrap, or 228px per card with three 16px gaps. Verify the narrowest four-column case at 1101px. At 320px two phone cards have only 138px each. Stack actions or use one column if variant or price wraps unsafely.|
|Admin index.css:290–328,561,769|Propose 44px ordinary controls instead of 48px. Preserve the intentionally quiet 40px logout. OrdersPanel uses admin-button-secondary, so the 34px mobile admin-table-action exception does not apply to it. Retain that exception for dense receiving rows pending target spacing checks. Preserve all columns in a labelled scroll region.|
|Legacy CSS in customer and admin index.css|Customer uses 360/560/900 boundaries and admin uses 600/1023. Keep these until their individual consumers pass adjacent-width checks alongside 720/1100. Never replace media ranges globally.|

## Evidence and holds

Both copies of base.css and components.css match shared/design byte for byte. Customer matches all 114 token names and bytes. Admin omits 17 names in the 26-line shell block at tokens.css:107–132. No direct var(--name) references to those missing names surfaced in admin theme CSS. UX-016 still fails parity. The two index.css files contain 27/14 numeric font-size declarations and 15/17 numeric min-height declarations respectively, including intentional exceptions. Counts measure declarations, not computed sizes.

Both SVGs passed XML parsing, element allowlist, transformed rectangle bounds and Arabic direction checks. Calculated contrast on white was 5.07 for action text and 3.78 for control borders. Muted table text on wash measured 4.99 and success on its tint 4.68. Font availability, clipping, keyboard interaction, zoom and rendered contrast remain unverified.

Fetched main remains 951fa24. #363 f9d05f62 and #364 49f26f4e remain drafts. Recommend retaining both state tests and reconciling the filter changes and facet read under one catalogue owner before editing shared files. #214 remains open for a coordinated pass on eight active exceptions. No disposition or merge assumed. Preserve UX-001/002 security holds, UX-016–018 failures and UX-021 contract escalation. No runtime, token, test or dependency changes. WEB-02 was subsequently authorized.

## WEB-01 revision 2 · 17 December 2026

[All 48 reference views and automated evidence](WEB_01_REFERENCES.md) are available for review. Revision 1 remains historical. Reviewer, owner decision and requested revisions pending. Subsequent runtime changes are tracked separately.
