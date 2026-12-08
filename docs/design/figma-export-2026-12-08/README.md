# Owner-supplied Figma CSS export — reviewed reference, 2026-12-08

**Disposition:** complete raw source retained; reviewed visual reference under DR-UI-FOUNDATION-001/002. This does not approve obsolete mockup behavior, new features, fixed screen counts or a pixel-perfect contract. Owner request (verbatim): “review frist then move all details to github direct”. Baseline reviewed: `7606be34f0855afc4f3808d584818ec06db89972`. Current authorized task: UI-FOUNDATION-01.

## Start here

- [Design System details](DESIGN_SYSTEM_DETAILS.md) — extracted actual text styles, variant geometry and direct source line links.
- [Screen index](SCREEN_INDEX.md) — 190 wrappers with AR/EN labels and source line ranges.
- [Source manifest](manifest.json) — original filenames, sizes, exact original SHA-256, Git blob SHA, and wrapper counts.
- [Original Design System](raw/01_Design_System.figma.txt), [Customer Mobile](raw/02_Customer_Mobile.figma.txt), [Customer Web](raw/03_Customer_Web.figma.txt), [Super Admin](raw/04_Super_Admin.figma.txt).

All four originals are preserved as UTF-8 declaration exports, with exact Git blob SHA matched against uploaded bytes. Total 6,666,453 bytes and 551,361 physical lines; 38 AR + 38 EN Mobile, 35 + 35 Web, 22 + 22 Admin. These are 95 paired design frames, including states, not functional-group counts or 190 required routes. The Design System board is additional, not counted as a screen. Use scoped line ranges; no need to load the whole export into an agent context. Keep the raw files immutable and use subsequent dated snapshots for revisions.

## Findings and visual interpretation

The exports are Figma Inspect-style loose declarations and comments, with repeated layer names, no usable selector tree, static widths/heights, coordinates and clipped text layer names. They are **not runnable CSS**, HTML, a complete design node hierarchy, icon paths, image assets or a live prototype. No PNG/PDF or live visual render was supplied or inspected. CSS alone cannot verify exact visual appearance, interactive behavior, typography asset availability or accessibility. Sample names, amounts, IDs, phone/address strings, counters, dates, QR/key/code illustrations and placeholder data are mockup content, never runtime fixtures, credentials, TOTP seed values or business defaults. The raw sample TOTP key illustration is not a real credential to use. Preserve raw text for reference only; never import it into client bundles or publish it as an asset. No font files supplied.

Observed core palette: #0E6E78 primary, #FFFFFF surface, #F5F8F9 background, #12262E text, #3D5159 secondary, #6B7C83 muted, #DDE5E8 line; #E7F3F4/#CFE7EA teal accents, #EEF2F4 neutral, #9AA9AF disabled; #1F7A50/#E6F4EC success, #8F5B0C/#FCF3E3 warning, #B3342C/#FBEAE8 danger, #2F5FA7/#EAF0FA info, purple #7A4FB5/#F3EDFB design-only TBD. Effective B0 accessible muted #596C74 and visible control outline #75868E remain recommended over low-contrast originals; check actual contrast and focus. Readex Pro throughout, H1 22/30 700, H2 18/26 600, H3 15/22 600, body 14/21 400/600, small 12/18 400/600, button 15/20 or 13/18 600, price 16/22 700. See extracted variant detail for sizes and padding. Preserve native Flutter safe areas, real OS chrome, scroll, keyboard and scaling; 36px visual controls can have 48dp touch targets. Adapt fixed widths instead of copying absolute Figma coordinates. Reuse existing themes and licensed local fonts; Cairo fallback is permitted as previously documented. No new runtime external font fetch.

## UI-FOUNDATION-01 — exact starting points

| Actual client scope | Relevant source frames | Use / adaptation |
| --- | --- | --- |
| Admin sign-in, TOTP and recovery | A01a/A01b/A01c, both locales | Centered white card on neutral surface, 480px sign-in / 560px enrollment reference widths, 32px padding, 18px gap, 16px radius. A01a depicts second-factor step; add current username/password view using same style, not an invented login contract. Use real MFA state, accessible code input, actual enrollment payload; never use the illustration seed/QR. |
| Admin shell and current staff/security | A00, A01, A16 | Sidebar and top bar hierarchy, table layout, account/language controls. Use real current session/capabilities; no fabricated metrics, badges, approval counts, role-management or unimplemented navigation. A16 is visual inspiration only for future authorized permissions scope. |
| Admin draft category/SKU, media/evidence | A09/A10 | Use list, filters, table, page heading, specification grouping and document-card styling, adapt to actual draft category/SKU fields, private file flows, ETag and grant checks. A09/A10 are publishing/review references, not accepted draft-only contracts. No price/stock/eligibility/publication actions or review submit now. |
| Customer Web auth/account | W-03, C-01 · Web, C-04 · Web | Header, centered sign-in/card, segmented flow, field spacing, account card/menu. 1440px example width; real responsive layout. Reconcile all fields and actions to actual Firebase customer identity; not phone-first mock flow. Hide unimplemented customer commerce actions. |
| Customer Mobile auth/account | M-03, C-01, C-04 | 390px sample screen, 16px content padding, 48px large button; actual platform SafeArea/keyboard. Reuse current Flutter ThemeData and widgets for implemented Firebase views. Do not build tabs for absent features. |

For each future authorized feature, start from the corresponding source index row(s), review exact original declarations and current approved requirement/contract, map to maintained reusable components; record any material visual deviations. Use source IDs plus application and locale to disambiguate repeated C-xx IDs; never treat a source ID as a new requirement or API.

## Conflict register — do not copy behavior from these mockups

| Review ID | Exact source evidence | Effective handling |
| --- | --- | --- |
| FIG-R01 | Mobile M-03/C-01, Web W-03/C-01 · Web: sign-in method TBD, older buyer/phone-centric layouts; C-04 shows phone/profile menu | DR-CUSTOMER-AUTH-001 controls: mandatory email and Egyptian mobile for contact, email/password and Google, native verification/recovery, no SMS OTP or per-login OTP; no new eligibility vocabulary. Only actual implemented profile and auth journeys. |
| FIG-R02 | Mobile C-11 EN line 101642, Web C-11 EN line 129997: “GAP-14 · unconfirmed COD expires 24h”; C-05 reminder and expiry examples | DR-GAP14-COD-001 controls: one checkout confirmation; no second COD confirmation or unconfirmed 24h auto-expiration. Do not implement C-11 as additional confirmation or its reminder. Preserve valid electronic 15-minute hold and separate payment states. |
| FIG-R03 | Mobile/Web C-05 Notifications, C-20 Notification permission, customer account menus and nav, push TBD | DR-F13-COMMS-001 controls: operational email and optional own-order mobile push as separately authorized; no notification inbox, web push, badges or marketing by inference. |
| FIG-R04 | Admin A09/A10, buyer verification C-02/C-03/C-22, catalog cards with price, stock, filters, imagery | Actual operation/DTO and legal gate control: F02 only accepted synthetic draft A/B; F02-API-015, 022/023 policy-blocked, CAT-B02 NOT RUN; no new buyer-class values, public listing, publishing, pricing/stock edits, unrestricted image/thumbnail fields or unsupported filters. |
| FIG-R05 | Admin A00/A15/A14/A02/A11/A17/A03/A04/A12/A05/A18/A08/A06/A07/A13/A16 and customer commerce states | Visual references for later approved features only. No current scope expansion, marketplace, supplier login, new grant, new financial behavior or purchase analytics. Validate the actual feature requirement and decisions before coding; never use sample amounts/counts as real state. |
| FIG-R06 | TBD tags, consent/retention/legal/working-hour/shipping/tax/policy examples, account types | Preserve all unresolved policy/launch gates, do not infer an approved value or present a design annotation as production UX. |
| FIG-R07 | Static 390px / 1440px frames, 36px controls, simulated status bar, low contrast muted labels and decorative borders | Adapt responsively; retain semantic/native controls, larger hit targets, accessible focus and contrast, keyboard/RTL/bidi behavior; visual checks still required. |

## Verification and scope

Programmatic review inspected all original text and counted wrappers, styles and component variants; matched each raw full Git blob against independently computed original byte digest. No changes to original design text. Pattern scan found no standard private-key/API-token credential indicators; not a comprehensive secret audit. The mockup seed/code examples remain non-runtime documentation. No app code change, CI, deployment, runtime test, Figma edit or visual equivalence claim. All policy and operational gates remain open. UI-FOUNDATION-01 stays TODO until actual implementation and review.
