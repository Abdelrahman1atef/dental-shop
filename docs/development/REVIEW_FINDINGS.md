# Review findings

[FD-01–FD-10](FOUNDATION_SETUP_REPORT.md) record the initial foundation work. The independent reviewer verified baseline `9a828daa6db8f5cddc33846fe0745cbe20495410`, original S01–S05, the app foundations, agent inventory and [baseline CI](https://github.com/Abdelrahman1atef/dental-shop/actions/runs/47522894299).

| ID | FOUNDATION-03 disposition |
| --- | --- |
| FA-01 | Corrected the OpenAPI pagination response to `current_page`. Contract fixtures cover required keys, types and bounds. |
| FA-02 | Registry parity and applicable controls are checked for progressively authored operations. Coverage distinguishes authored contracts, explicit release gates and missing definitions. |
| FA-03 | Both React clients project the known response fields and reject invalid known values. Synthetic fixtures verify additive compatibility and required fields. |
| FA-04 | [Project status](PROJECT_STATUS.md) and [test evidence](TEST_EVIDENCE.md) record the verified baseline and all five successful jobs. |
| FA-05 | [Root instructions](../../AGENTS.md) specify Arabic owner-facing communication and English engineering instructions. |
| FA-06 | PR submission workflow applied. Protected-main enforcement is blocked by current GitHub plan availability and owner authorization. See [Git governance](GETTING_STARTED.md#git-governance). |
| FA-07 | Current-session discovery verified within the observable limits below. |
| FA-08 | The [first slice package](IMPLEMENTATION_ROADMAP.md#first-identity-slice-preparation) defines two read-only contracts. Business implementation remains gated. |
| FA-09 | The [slice gate plan](IMPLEMENTATION_ROADMAP.md#decisions-and-build-evidence) details design decisions and required implementation evidence. |
| FA-10 | [Flutter](MOBILE_COMPATIBILITY.md) remains an independent checkout temporarily excluded from the root index. |

The initial FOUNDATION-03 submission awaited independent acceptance. The subsequent owner disposition is recorded below. Record decisions and gate changes in the [authoritative registers](../governance/foundation-registers.md).

## Agent discovery in this session

The root instructions were provided in the task context, and the project skills appeared in the native skill catalog. This establishes availability, with skill execution confirmed by explicitly opening the selected SKILL.md files. The backend and two React AGENTS.md files were located and read explicitly. Automatic scoped AGENTS.md injection was not observable in this root-scoped session. Rules and workflows were explicitly opened through the linked paths. The foundation script verifies the 17 rules, 21 skill files and 15 workflows plus local Markdown links. Other clients were not tested.

## Owner disposition — 2026-12-05

FOUNDATION-03 was accepted for Flutter integration. PR #1 was merged at the authorized head. The former protected-main and mandatory PR requirement is superseded by the [controlled workflow override](../governance/foundation-registers.md#controlled-override--2026-12-05). The independent review of workflow commit `6aee5148b811562beec560e0dcfc150f7cf34b4d` is complete.

| ID | Status | Required closure |
| --- | --- | --- |
| FA-11 | OPEN | Enforce exact customer/admin security scheme separation in the OpenAPI validator. |
| FA-12 | OPEN | Add negative contract tests for crossed customer/admin credential schemes. |
| FA-13 | OPEN | Complete operation-specific DTO and error-code validation. |
| FA-14 | OPEN | Complete effective physical schema definitions, including nullability, defaults, constraints and indexes, before affected migrations. |

These findings gate the affected F14/F01 implementation. FOUNDATION-04 repository integration has separate verification requirements.

## FOUNDATION-04 Android build finding

The user-edited Android application ID `com.example.customer-mobile` contains a hyphen. After correcting the separate Java namespace in the isolated candidate, the original ID still fails Android package validation. The historical `com.example.almasader_base` passes the isolated package-name check. Choosing an application ID for the debug baseline requires explicit owner authorization. See the [stabilization evidence](TEST_EVIDENCE.md#foundation-04--toolchain-stabilization).

### Android build finding disposition

The owner approved `com.dentalshop.customer`. The final APK and its merged manifest verify this application ID. The historical finding above records the invalid pre-correction ID. FA-11 through FA-14 and the existing identity, security and consumer gates remain open. [Final verification](TEST_EVIDENCE.md#foundation-04--android-identity-and-integration).
