# DR-UI-FOUNDATION-001 — Flexible UI design foundation

**Date:** 2026-12-07 (Africa/Cairo)  
**Status:** APPROVED — visual foundation and planning preference only.  
**Owner evidence (verbatim):** “أعتمد الاتجاه البصري الحالي، ابدأ B0 واستكمل Design System داخل ملف Figma الموجود دون تعديل كود التطبيقات.”  
**Latest owner evidence (verbatim):** “act as figma just foundatoin preffrance and we will make any edit later or if the project need , then accept this and push to main then will ask ai agent to work on”

## Effective decision

- The [existing Figma file](https://www.figma.com/design/PKaBuSpv5U3tiSyComVusC/?node-id=0-1) is accepted as a flexible visual foundation/reference for Customer Web, Customer Mobile and Super Admin. Keep the current teal/neutral direction and Readex Pro as initial preferences, not a frozen pixel contract. Adapt spacing, typography, layout, components, screen grouping and visual states as needed for the actual feature, accessibility, platform conventions and maintained code.
- UI-01 and B0 documents are accepted as planning/reference inputs. The proposed 19 web / 20 mobile / 50 admin functional groups and batches are not fixed screen quotas or implementation sequence; a dialog, tab or state need not be a route. No additional feature or contract is approved by these references.
- **Figma is optional and non-blocking for authorized coding.** Do not wait for MCP access, library completion, exact visual matching, completed B0 boards or per-screen Figma approval. Implement against approved requirements, actual API contracts, security and current architecture, using maintained local UI and reusable components. Improve UI incrementally with the relevant feature; do not launch a separate broad redesign or refactor by inference. Update Figma later if useful and separately authorized; no requirement to purchase or upgrade Figma.
- Existing legacy visual sources remain non-authoritative. The previous design reset is modified only to allow this specific Figma and planning package as a preference. Approved business, functional, legal, security, accessibility and engineering requirements remain binding. No visual reference overrides them.
- For ordinary presentation and usability corrections within assigned scope, the coding agent may choose sensible accessible solutions without repeatedly asking the owner. Changes to business policy, permissions, data/API semantics, scope or architecture still require the existing controlled process. Preserve React Web architecture and existing Flutter Cubit/Bloc, GetIt, repositories/data sources and API/cache consumers.
- Do not copy outdated mobile-first OTP, optional-email identity, second COD confirmation/24-hour expiry, unsupported filters/thumbnail fields, notification inbox/web push, unsupported permissions or invented data from the Figma. Follow DR-CUSTOMER-AUTH-001, DR-GAP14-COD-001, DR-F02-DRAFT-001/002, DR-F13-COMMS-001 and current approved contracts. AR/EN, RTL/LTR, responsive/accessibility and real loading, empty, error, unknown, denial and conflict states remain required where applicable. Backend remains authoritative.
- Preserve current development sequence and task acceptance. At the start of this documentation task, main was `91b0a372cd37747ce330e3ed93986352c2dd719f`, F02-DRAFT-01 Stage A READY_FOR_REVIEW — SYNTHETIC, independent review/owner acceptance pending; Stage B and operational gates remain separately tracked. This decision does not accept F02, authorize a successor task, change its code or authorize general UI implementation. The owner will assign coding-agent work separately.
- B0 disposition: **APPROVED AS FLEXIBLE FOUNDATION; FIGMA AUTHORING DEFERRED / NON-BLOCKING.** Prior MCP Starter limit prevented actual edits; no new Figma nodes or component/token verification are claimed. B0 does not count as completed Figma authoring or runtime UI testing. All relevant business and operational gates remain OPEN as previously recorded.
- This authorization is documentation-only and direct-to-main. No app code, provider configuration, CI dispatch, deployment, real data or new implementation start.

## References and agent handoff

- [Design entry point](../../design/README.md)
- [UI-01 master planning reference](../../design/UI-01_Design_System_and_Master_Plan_PROPOSED.md)
- [B0 execution reference](../../design/UI-B0_Design_System_Execution_Spec.md)
- [Current task register](../../development/TASK_REGISTER.md)
- [Implementation roadmap](../../development/IMPLEMENTATION_ROADMAP.md)

Use the above as a visual starting point for an explicitly assigned task. Inspect live main, relevant task/feature records, scoped agent rules, existing UI, contracts and tests. Reuse before extending; validate affected behavior and local checks, review the diff, document material UI deviations and stop for independent review. Never make Figma a delivery gate.
