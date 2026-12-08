# UI-FOUNDATION-01 implementation record

Status: implemented locally, submitted for independent review. Implementation parent baseline: `08fcdaa` (which contains the reviewed F02 Stage B acceptance `e738270`).

## Live journey and component inventory

- Customer Web (`customer-web/src/App.tsx`): Firebase email/password and Google sign-in, registration, email verification/resend, password recovery, local profile completion, authenticated account, provider linking, verified email change, mobile update, server logout and session/error states. Existing page and shared Axios/AuthContext providers remain in place.
- Customer Mobile: the active Firebase auth/profile/verification/recovery journey and identity settings inherit the updated shared `AppPalette` and Material input/card/button themes. Existing screen structure, Cubit, route, GetIt, Firebase and API boundaries remain. Legacy OTP/guest flows remain outside this visual update.
- Super Admin (`admin-web/src/App.tsx`, `IdentityPanel.tsx`, `DraftCatalog.tsx`, `CatalogEvidencePanel.tsx`): sign-in/activation/recovery, MFA enrollment/challenge, current session, permission-scoped staff identity actions, draft category/SKU list/editor and private evidence/media flows. Existing session epoch, grant checks, ETags, idempotent intents and protected binary lifecycle remain in their owners.
- Reused primitives: Tailwind v4 semantic theme variables and CSS classes for app shell, page/card headers, labels/inputs, buttons, notices, segmented controls, tables, status tags, and responsive navigation; Flutter's existing `AppPalette`, `AppColors`, `AppStyles`, `AppSizes` and Material widget themes.

## Visual application

The customer and admin web apps now use the reviewed teal/neutral palette, high-contrast muted text and visible keyboard outline, 48px controls, responsive card/form layouts, logical-direction borders and spacing, and reduced-motion handling. Admin layout uses a responsive top bar and compact navigation, with active identity workspace and catalog-draft anchor. Flutter light/dark palettes now use the same semantic direction; shared Material form, button and card themes follow the approved spacing/radius scale and apply to currently active customer auth and identity screens. Cairo remains the bundled mobile font fallback; no web font or runtime dependency was added.

## Deviations and limits

- CSS declaration exports were used as style references; they are not imported. Static sample content, credentials, metrics, fixed frame geometry, mockup OTP, COD follow-up, inbox, publish/review and commerce actions were excluded.
- Current auth wording contains pre-existing mojibake in some Arabic literals. This visual task preserves existing behavior/content; broad translation repair is a separate content correction. RTL direction is still driven by the existing locale provider.
- Admin navigation only describes the currently reachable identity/catalog workspace. No routes, operations or business capabilities were added. API/auth code and permissions were not changed.
- No browser/device screenshots or Flutter emulator review are claimed here until the actual visual-runtime checks are executed. No production data, owner preview or live provider was used.

## Verification disposition

Commands, exact test counts, visual runtime evidence/limitations, documentation validators and remaining gates are recorded in `docs/development/TEST_EVIDENCE.md` and `PROJECT_STATUS.md`. UI-FOUNDATION-01 is READY_FOR_REVIEW only for locally implemented and tested scope after those checks pass; independent review and owner acceptance remain pending. Operational gates remain open.
