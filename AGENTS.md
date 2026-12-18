# Dental Shop — Project Agent Instructions

## 1. Project Scope

Dental e-commerce single-seller pilot.

Applications:
- Customer Web: React
- Super Admin: React
- Customer Mobile: Flutter
- Backend: Laravel
- Database: MySQL

No marketplace or supplier dashboard in the pilot.

## 2. Source of Truth

Read the latest approved owner decisions,
Governance v39 and applicable feature specifications.

Use the effective approved technical baseline.

Proposals and historical references are not approvals.

## 3. Mandatory Engineering Rules

Read the relevant rules under .agents/rules/.

Respect the approved architecture.
Inspect existing code before making changes.
Reuse or extend before creating new abstractions.

Do not change Flutter architecture.

## 4. Development Process

Discover
Analyze
Plan
Implement
Test
Review
Document

Use the relevant skill and workflow.

## 5. Business and Security Constraints

Never invent business rules.
Never bypass authorization, inventory controls,
financial approvals or audit requirements.

Do not implement unresolved gated behavior
as a production capability.

## 6. API and Database

Use approved API operations and schemas.
Follow the effective database design.
Preserve money precision and historical records.
Handle concurrency and idempotency safely.

## 7. Testing

Run relevant tests.
Report actual results.
Never mark an unexecuted test as passed.

## 8. Change Control

Business or architecture changes require approval.
Record technical deltas and affected requirements.

## 9. Definition of Done

Apply the project Definition of Done.
Disclose all remaining blockers and limitations.

## Mandatory first-pass quality gate

Before using `READY_FOR_REVIEW`, apply the complete acceptance and delivery gate in [.agents/rules/global/01-agent-workflow.md](.agents/rules/global/01-agent-workflow.md#mandatory-first-pass-quality-and-delivery-gate). It is bounded by the explicit task authority and complements, rather than replaces, the Definition of Done.
## Mandatory reading and discovery

Start with [docs/README.md](docs/README.md), the owner decisions, relevant F01–F14 source and S01–S05. Use the effective S01 v1.2 correction chain. Read the closest scoped AGENTS.md and applicable global and application rules. Explicitly read .agents/skills/<name>/SKILL.md and .agents/workflows/<name>.md when native discovery is unavailable.

Use the simple monorepo and Laravel monolith with one MySQL database and independent React applications. Use Arabic for all progress updates, questions, and owner-facing communication. Use English for technical engineering instructions. Validate through automated checks. Preserve Flutter source, dependencies, rules and configuration.

## Task review and Git handoff

Apply the [global task workflow](.agents/rules/global/01-agent-workflow.md). Start with the [status](docs/development/PROJECT_STATUS.md), [task register](docs/development/TASK_REGISTER.md) and [review findings](docs/development/REVIEW_FINDINGS.md). The delivery handoff for the project owner is Arabic. Use English for code, identifiers, comments and technical instructions. Before each task, fetch and compare main, inspect open pull requests and branches, and confirm no concurrent work owns the same phase. Use one branch per phase. Submit every change through a pull request and wait for review before merge; never push directly to or merge into main. Follow the [12 December owner workflow direction](docs/governance/approvals/OWNER_DECISIONS_2026-12-12_F06_STAGE_3_BRANCH_SELECTION.md) and [controlled registers](docs/governance/foundation-registers.md). Affected-area automatic CI remains authorized; Foundation and operational checks remain gated. Run applicable local checks under the [Local-first Testing policy](docs/governance/foundation-registers.md#controlled-override--2026-12-06), report the exact commit and stop before the next phase until separately authorized.

## Flutter instruction scope

For `customer-mobile/`, read the existing [Flutter rules](customer-mobile/.agents/rules/00_global_rules.md), relevant Flutter skills and workflows, then apply the global project rules and shared API contracts. Use Flutter-specific instructions for implementation decisions inside Flutter. The Laravel and React rule sets apply within their own applications. Read the Flutter catalog explicitly when the coding client does not auto-discover nested agent files.

## UI design reference (DR-UI-FOUNDATION-001)

For assigned React or Flutter UI work, read the [current design entry point](docs/design/README.md) and [owner decision](docs/governance/approvals/OWNER_DECISIONS_2026-12-07_UI_FOUNDATION.md). The existing Figma, UI-01 and B0 are flexible visual preferences, not implementation contracts. Do not wait for Figma access, B0 authoring, fixed screen counts or pixel approval. Reuse existing components and adapt presentation within approved scope, maintaining accessibility, AR/EN and RTL/LTR, real API states, security and architecture. Never copy obsolete business behavior from mockups. Record material deviations; request owner approval only for changes requiring existing change control. This does not authorize an unassigned implementation task. DR-F02-DRAFT-004 separately accepts finite Stage B synthetic progression; DR-UI-FOUNDATION-002 separately authorizes [UI-FOUNDATION-01](docs/development/UI_FOUNDATION_01_IMPLEMENTATION_PROMPT.md) for existing client UI only. Future business features still require authorization.

For each assigned UI feature, read the [owner-supplied Figma CSS export review](docs/design/figma-export-2026-12-08/README.md), [design system details](docs/design/figma-export-2026-12-08/DESIGN_SYSTEM_DETAILS.md) and [screen index](docs/design/figma-export-2026-12-08/SCREEN_INDEX.md). Inspect relevant raw line ranges before adapting the actual UI. Do not copy raw CSS, mockup secrets/data or obsolete flows. No Figma access or additional feature authority is implied.

## Mandatory architecture regression gate (owner instruction — 2026-12-09)

Read [architecture regression rules](.agents/rules/global/10-architecture-regression.md) before changing code, dependencies, contracts, tests or architecture rules. Execute the affected architecture suite in addition to applicable unit, integration, contract, security and regression checks. Rule conformance must be demonstrated by executable checks where practical, not by documentation alone. Preserve the approved architecture and Flutter-specific conventions. The ARCH-BASELINE-01 executable baseline has local evidence recorded in `docs/development/TEST_EVIDENCE.md`; report local check statuses precisely. Independent acceptance is pending, so do not report overall architecture acceptance until that review. This rule does not authorize a feature, architecture change, CI or deployment.

## Verification standard and active architecture baseline

Read [Testing and Architecture Verification Standard](docs/development/TESTING_AND_ARCHITECTURE_STANDARD.md) for all engineering changes. Use [ARCH-BASELINE-01 implementation brief](docs/development/ARCH_BASELINE_01_IMPLEMENTATION.md) for the owner-authorized initial baseline. The [source inventory](docs/development/TEST_VERIFICATION_SOURCE_INVENTORY.md) is discovery evidence, not a test pass. Checker/workflow self-tests and golden contract fixtures complement existing suites. Run CI on every push and keep the existing approved architecture.

## Frontend UI guardrails

This repository contains two React 19 + Vite applications, `admin-web` and `customer-web`. They use the existing CSS
variable/token theme, shared local primitives, Tailwind 4 tooling, Cairo typography, and RTL/LTR localization.

- Reuse existing design tokens, CSS variables, shared primitives, and application patterns before adding new styles or abstractions.
- Use logical CSS properties and utilities for direction-sensitive layout (`ms-*`, `me-*`, `ps-*`, `pe-*`, `start`, and `end`); do not introduce physical `left`/`right` margins, padding, or alignment rules.
- Preserve Cairo’s configured weights and line-heights, and verify Arabic diacritics and numeral rendering whenever text styles change.
- Maintain a clear typographic hierarchy, consistent spacing, accessible contrast, visible keyboard/focus states, and equivalent AR/EN behavior.
- Avoid generic AI-template layouts, redundant wrapper elements, one-off visual systems, and unrequested UI libraries.
- Keep UI changes inside the owning React application and preserve API, authorization, business-logic, and architectural boundaries.
- For both `admin-web` and `customer-web`, require Playwright checks at desktop and mobile viewports in both LTR and RTL; when Playwright/browser inspection is unavailable or not authorized, run the strongest applicable automated checks and report the limitation.
