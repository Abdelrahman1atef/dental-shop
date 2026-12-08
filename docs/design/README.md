# UI design foundation — current authority

**APPROVED — flexible visual reference; Figma authoring deferred/non-blocking (2026-12-07).** See [DR-UI-FOUNDATION-001](../governance/approvals/OWNER_DECISIONS_2026-12-07_UI_FOUNDATION.md).

- [Existing Figma design](https://www.figma.com/design/PKaBuSpv5U3tiSyComVusC/?node-id=0-1) — optional visual starting point, not a business or implementation contract.
- [UI-01 master plan](UI-01_Design_System_and_Master_Plan_PROPOSED.md) — flexible screen/flow/component planning reference; earlier snapshot preserved.
- [B0 design system specification](UI-B0_Design_System_Execution_Spec.md) — flexible component/token/layout reference; actual Figma authoring deferred, not a prerequisite for authorized coding.

For assigned work, use current approved functional requirements, actual API contracts, existing app architecture and reusable UI first. Adapt visual details as needed and do not wait for Figma access or pixel approval. Do not infer feature, grant, architecture, policy or implementation authorization. The prior reset below remains applicable to all other legacy designs and to obsolete business behavior in this specific Figma. The latest decision supersedes only the old prohibition on using this design as a preference.

## Authorized implementation — 2026-12-08

[DR-UI-FOUNDATION-002](../governance/approvals/OWNER_DECISIONS_2026-12-08_STAGE_B_AND_UI_IMPLEMENTATION.md) authorizes [UI-FOUNDATION-01](../development/UI_FOUNDATION_01_IMPLEMENTATION_PROMPT.md): apply reusable visual tokens/components/layouts to currently implemented journeys in all three clients. Figma remains optional; no new feature or business contract.

## Reviewed owner export — 2026-12-08

[Complete raw Figma CSS reference and review](figma-export-2026-12-08/README.md): 190 screen/state wrappers across AR/EN for all clients, plus Design System, direct source line index and actual component variant details. Use this local source alongside B0 for assigned UI work; source behavior remains subordinate to effective decisions. Do not import raw CSS or treat design data as real.

## Historical reset (preserved)

All prior Figma designs, Design System, proposed screen inventory/count (including 64), layouts, wireframes, prototypes, generation instructions and design-specific mappings are **LEGACY / SUPERSEDED**. They have no authority in the developer/design reading workflow. Original local evidence is byte-preserved in the separately exported Dental_Shop_Legacy_Design_Archive.zip. No remote Figma file was changed or fetched; the reset applies to its authority, not its preservation/deletion.

The new design team must use [product scope](../business/product.md), [14 feature specifications](../features/README.md), [approved decision precedence](../governance/authority.md), [detailed business rules](../governance/business-rules.md), [permissions](../architecture/permissions.md), [functional contracts](../architecture/contracts.md), [nine NFR](../architecture/non-functional.md), data/relationships, acceptance scenarios and [stage-specific readiness](../delivery/readiness-matrix.md). Source screen identifiers are evidence aliases only. Required fields, validations, roles, warnings, state visibility, AR/EN and business gates survive the reset.

This release creates no replacement Design System, screen inventory, visual layout, wireframe, prototype or Figma design. The next phase will plan those independently. Unaffected design work need not wait for deferred operating decisions. Final approval of affected flows remains gated as listed in the readiness matrix. This business baseline is a candidate for independent review and owner acceptance.
