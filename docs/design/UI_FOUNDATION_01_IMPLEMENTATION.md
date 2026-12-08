# UI-FOUNDATION-01 implementation record

Status: implemented locally, submitted for independent review. Implementation parent baseline: `08fcdaa` (which contains the reviewed F02 Stage B acceptance `e738270`).

## Live journey and component inventory

- Customer Web (`customer-web/src/App.tsx`): Firebase email/password and Google sign-in, registration, email verification/resend, password recovery, local profile completion, authenticated account, provider linking, verified email change, mobile update, server logout and session/error states. Existing page and shared Axios/AuthContext providers remain in place.
- Customer Mobile: the active Firebase auth/profile/verification/recovery journey and identity settings inherit the updated shared `AppPalette` and Material input/card/button themes. Existing screen structure, Cubit, route, GetIt, Firebase and API boundaries remain. Legacy OTP/guest flows remain outside this visual update.
- Super Admin (`admin-web/src/App.tsx`, `IdentityPanel.tsx`, `DraftCatalog.tsx`, `CatalogEvidencePanel.tsx`): sign-in/activation/recovery, MFA enrollment/challenge, current session, permission-scoped staff identity actions, draft category/SKU list/editor and private evidence/media flows. Existing session epoch, grant checks, ETags, idempotent intents and protected binary lifecycle remain in their owners.
- Reused primitives: Tailwind v4 semantic theme variables and CSS classes for app shell, page/card headers, labels/inputs, buttons, notices, segmented controls, tables, status tags, and responsive navigation; Flutter's existing `AppPalette`, `AppColors`, `AppStyles`, `AppSizes` and Material widget themes.

## Visual application

The customer and admin web apps use semantic text, decorative-border and interactive-boundary colors, visible keyboard outlines, and 48px minimum fields/buttons/navigation controls, responsive card/form layouts, logical-direction borders and spacing, and reduced-motion handling. Admin identity navigation targets the reachable workspace; the catalog anchor appears only in an active, MFA-verified session with projected read operations and targets the actual catalog section. Flutter light/dark palettes apply a stronger field boundary while retaining subtle decorative dividers; shared Material form and button themes use 48dp minimum targets. These token and source checks do not establish rendered WCAG conformance. Cairo remains the bundled mobile font fallback; no web font or runtime dependency was added.

## Deviations and limits

- CSS declaration exports were used as style references; they are not imported. Static sample content, credentials, metrics, fixed frame geometry, mockup OTP, COD follow-up, inbox, publish/review and commerce actions were excluded.
- Source scan of the reachable Customer Web authentication/account screens found no confirmed UTF-8 mojibake sequences; existing Arabic strings were inspected and retained without changing auth behavior, request contracts or locale.
- Admin navigation uses existing session stage, MFA and projected read-operation state. It adds no grant rules, routes, operations or API calls. Backend authorization remains authoritative; API/auth logic and permissions were not changed.
- No browser/device screenshots or Flutter emulator review are claimed here until the actual visual-runtime checks are executed. No production data, owner preview or live provider was used.

## Verification disposition

Final correction commands, exact test counts, artifact provenance, visual runtime limitations, documentation validators and remaining gates are recorded in `docs/development/TEST_EVIDENCE.md` and `PROJECT_STATUS.md`. UI-FOUNDATION-01 is READY_FOR_REVIEW for the implemented and locally tested scope, with the Android APK build and rendered visual acceptance explicitly unresolved; independent review and owner acceptance remain pending. Operational gates remain open.
