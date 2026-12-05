# Stage-specific readiness

Maintain DESIGN-BLOCKING, BUILD-BLOCKING, INTEGRATION-BLOCKING, LAUNCH-BLOCKING, DOCUMENTATION-FIX and HOLD / POST-PILOT. A gate blocks its affected stage/function, not every part of a feature.

| Gate | Decision |
|---|---|
| DG-01 | Catalog publishing/approval permissions |
| DG-02 | Missing products and customer non-response before dispatch |
| DG-03 | Delivery coverage/validation |
| DG-04 | Bundle/campaign calculations |
| DG-05 | Contribution/reporting calculations |
| DG-06 | Restricted-product buyer eligibility |
| DG-07 | Invoice, privacy, finance and security design |

C-14 remains INTEGRATION-BLOCKING and operational evidence: notification before second delivery attempt. GAP-17 Q21 remains unresolved; no RPO/RTO, backup schedule, retention or provider assumed.

[Detailed gate actions](../architecture/supporting/Design_Gates_After_C02_2026-11-22.md). [Updated 62-finding triage](approvals/Dental_Pilot_Gap_Triage_After_C02_2026-11-22.xlsx). [Dependencies](../delivery/dependencies.md).

Documentation completeness, business approval, design/build/integration/launch readiness and implementation/test verification are independent. Legal, capital, storage, supplier, payment, courier, staffing, privacy, recovery and acceptance evidence obligations remain intact.
