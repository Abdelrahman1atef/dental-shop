# Non-functional requirements

Recovered from Development Documentation v1.1 SRS §7, preserved below without promoting draft criteria to business approvals. Applies to all 14 features; F13 owns localization behavior and F14 owns cross-cutting security/recovery coordination. Relevant domain owners retain the operational obligations.



| NFR | Acceptance/design criterion | Decision boundary |
|---|---|---|
| NFR-SEC-01 | TLS for network traffic, secret-managed external credentials, least privilege and logs redaction | Technical design; exact cloud/vendor TBD |
| NFR-SEC-02 | 2FA required for all owners/staff who can access finance records; named accounts and safe account recovery | **Owner approved** GAP-17 Q17–Q19; technical method TBD |
| NFR-SEC-03 | Finance event author, time, correlation, before/after correction links; daily audit-review evidence and immediate suspicious escalation | **Owner approved** GAP-17 Q16–Q20; storage/retention TBD |
| NFR-SEC-DR-01 | Threat/BIA review, documented backup/restore strategy, restore test with original ledger and audit continuity | `GOV-001` only **classifies** GAP17 Q21 as Security/DR; RPO/RTO/frequency/retention explicitly NOT approved |
| NFR-REL-01 | Idempotent payment webhooks, checkout retries, refund requests, shipment updates; double-charge/reserve regression tests | Engineering design; provider semantics before integration |
| NFR-LOC-01 | Arabic+English end-to-end including RTL and product unit accuracy, accessibility and error handling | Language inclusion owner approved GAP18/22; accessibility metrics TBD |
| NFR-PERF-01 | Capacity, response-time and availability service levels: **TBD** after platform/runtime workload study | No invented SLA target |
| NFR-DATA-01 | Audit, data sharing to courier, restricted evidence access, storage region and privacy retention rules reviewed | Legal/security evidence pre-build/pre-launch; do not assume jurisdictional compliance |
| NFR-OPS-01 | Weekly physical inventory count, QC within 3 business days, daily finance review and weekly owner approval; verified staff SOPs | Business cadence approved; actual staffing and tooling TBD |


## Verification obligations

| Requirement | Evidence needed; current result |
|---|---|
| NFR-SEC-01 | Transport, secret exposure and least-privilege checks; NOT RUN |
| NFR-SEC-02 | Financial-access 2FA denial, individual attribution and recovery tests; NOT RUN |
| NFR-SEC-03 | Correction linkage, daily review and immediate escalation records; NOT RUN |
| NFR-SEC-DR-01 | Threat/BIA assessment SEC-DR-E01–E06 and representative ledger/audit restore evidence; NOT VERIFIED |
| NFR-REL-01 | Retry, duplicate, race, out-of-order and unknown-result contract tests; NOT RUN |
| NFR-LOC-01 | AR/EN parity, RTL/LTR, product units, error and accessibility review; NOT RUN |
| NFR-PERF-01 | Workload/capacity study before measurable acceptance targets; TBD |
| NFR-DATA-01 | Data map, courier disclosures, rights/retention/region review; NOT VERIFIED |
| NFR-OPS-01 | Named staff and operating evidence for all approved cadences; NOT VERIFIED |

No performance SLA, accessibility metric, retention duration, backup frequency, RPO/RTO, hosting region or provider is approved by this restoration. Recovery assessment and candidate checks remain in [the detailed Security/DR work item](../governance/evidence-v39/06_NFR_SEC_DR_01_WORKING.md). Q21 remains unanswered. [Original SRS](supporting/04_Software_Requirements_Specification_SOURCE.md) is frozen evidence, not a second maintained baseline.
