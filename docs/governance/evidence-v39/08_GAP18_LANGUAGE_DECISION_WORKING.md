# 08 — GAP-18: Customer Web & Mobile Interface Language — Working Decision

| Field | Value |
|---|---|
| Document ID / Version | `GAP18-LANGUAGE-2026-11-22.02` |
| Date | 2026-11-22 |
| Status | `APPROVED / OWNER OPTION B` — LANGUAGE DECISION ONLY; implementation not evidenced |
| Source | `D-SS10 / لغة العميل` in the `SS-PILOT/0.9` PROPOSED BA ZIP (`tables/decisions.csv`, `docs/business/15-document-control-and-templates.md`) |
| Change summary | Owner approved `GAP18-Q1 / B`; customer AR+EN from launch; prior Arabic-first recommendation superseded; implementation/evidence open |
| Next action | Do NOT re-ask Q1; produce bilingual Web/Mobile FR, UI copy inventory and UAT; start `GAP-19 Q1` only if genuine independent business decision |

## Numbering boundary

- `GAP-18` here is **new in the current decision-session series**, not `GAP-18` in the **legacy Hybrid 45-gap list** (supplier/admin conflict, irrelevant for 1P).
- Original proposal `D-SS10` is unapproved; don't treat its recommendation (Arabic first) as approval.
- No arbitrary number of next GAPs/questions assumed.

## Why a business question, not technical polling

- UI language for Customer Web and Customer Mobile defines customer experience and translation scope, not merely choice of localization framework.
- The 1P pilot serves Egypt with 20–40 SKUs; existing GAP-01…17 do not approve either Arabic-only or bilingual UI.
- Product labels/manufacturer names, warnings, instructions, and official documentation should stay accurate and legally compliant whichever UI language is selected; precise requirements are a later catalog/compliance task.

## Q1 — Which customer-interface language should the six-week pilot offer?

- **A — Arabic user interface at launch; English can be a later iteration. (Recommendation for a lean pilot)** Exact English technical/product names may remain where necessary.
- **B — Arabic and English user interfaces from launch.** Needs complete translations, tests, and content ownership.
- **C — English user interface at launch; Arabic can be a later iteration.**
- **D — Defer the UI-language decision** until customer interviews/scope testing; requires a defined unlock and stops customer UI requirements freeze.

**Owner answer (2026-11-22):** **B — Arabic and English interfaces from launch** (`APPROVED` / decision `GAP18-Q1`). Recommendation A is superseded; Q1 is not to be re-asked.

## Acceptance/implementation and gates (candidate only)

- **BA decision close:** `APPROVED` for Web/Mobile AR+EN by owner `GAP18-Q1 / B`; functional text and localization acceptance requirements are to be baselined in product specs.
- **Implementation:** Customer Web/Mobile labels, checkout, transaction statuses and support UI language reflect approved selection; QA covers RTL/LTR, readable product names, critical safety/compliance text, mobile/web consistency. `NOT_STARTED*` denotes no proof attached, not necessarily no code.
- **Launch:** `CONDITIONAL` pending verified bilingual implementation, tested translated content and applicable compliance. Other blocking gates unaffected.
- **Owner:** Project owner / PO, implementation: Design/Tech/QA, review: Product/Legal as needed.


## Confirmed decision and implementation notes (latest)

- **Source:** explicit owner response dated 2026-11-22, option **B**.
- **Scope:** bilingual UI for **both Customer Web and Customer Mobile**, start of Pilot. Includes language selection/switch, RTL Arabic and LTR English, and consistent user flows; not automatically a Super Admin UI language choice.
- **Implementation remains unverified**; translation ownership, glossary, product-label accuracy, browser/mobile QA and accessibility/readability are tracked as tasks, not additional business policy approvals.
- **Previous suggested A (Arabic-first)** is historical and **SUPERSEDED**, not the active decision; the options above are an audit trail only.
- **Exact status:** `Decision APPROVED / Implementation NOT_STARTED* (evidence absent) / Launch CONDITIONAL`.
- **Next:** candidate `GAP-19 Q1`, repeated unjustified customer COD refusals (`D-SS23` PROPOSED); numbers like “two refusals in 30 days” remain **unapproved assumptions**.
