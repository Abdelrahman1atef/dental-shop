"""Every decision record either names the operations it authorizes, or says why it cannot.

`docs/governance/approvals` is where a decision lives. A record that names the operations it
authorizes can be checked against the rows that cite it; a record that names none cannot, and
`decision_citations` has to except it in writing. This keeps that second set from growing by
accident: a new record that names no operation fails here until its reason is written into
`PROSE_RECORDS`.

One boundary to know before tightening it: this counts a mention of an operation, not an
authorization. Sixteen pairs today have a record naming an operation whose guards do not cite it
back, and a reciprocal-citation rule would fail all sixteen on its first run, so that is a
decision of its own rather than a tightening of this rule.

It fails in both directions. A record that names no operation and is not in the dict is a
violation. An entry in the dict with no record to match is a violation, and so is an entry
whose record has since started naming operations, because then the exception is no longer
true. A count that added the checked records to the excepted ones would hide exactly the
distinction this file exists to draw, so the printed line keeps them apart.
"""
from __future__ import annotations

import re

OPERATION_RE = re.compile(r"F\d\d-API-\d{3}")

# A record that names no operation, with the reason it cannot. Each entry is a file name
# under docs/governance/approvals; an entry that stops being true fails.
PROSE_RECORDS: dict[str, str] = {
    "Dental_Pilot_Decision_DR-C02-CONTACT-001_2026-11-22.md":
        "the owner's decision on customer contact data, recorded against a Findings id",
    "Dental_Pilot_Decision_DR-GAP14-COD-001_2026-11-22.md":
        "the owner's COD rule of one confirmation at checkout, recorded against GAP-14",
    "Dental_Pilot_Design_Readiness_and_Business_Gates_After_C02_2026-11-22.md":
        "a design-readiness and business-gate review, not a decision about an operation",
    "Dental_Pilot_Owner_Decisions_and_Review_Closure_2026-11-22.md":
        "the administrative closure of the owner's decisions and the gap review",
    "OWNER_DECISIONS_2026-12-06_COMMUNICATIONS.md":
        "it authorizes no implementation",
    "OWNER_DECISIONS_2026-12-07_UI_FOUNDATION.md":
        "the owner's UI foundation decision, a design direction rather than an operation",
    "OWNER_DECISIONS_2026-12-11_F06_STAGE_3_IMPLEMENTATION_AND_WORKFLOW.md":
        "the owner's authorization of a stage and an engineering workflow",
    "OWNER_DECISIONS_2026-12-12_CHECKOUT_CONTENT.md":
        "the owner's own words on checkout copy, countries and payment options",
    "OWNER_DECISIONS_2026-12-12_DELIVERY_REFUND_NOTIFICATIONS.md":
        "the owner's own words on delivery coverage, refund policy and notifications",
    "OWNER_DECISIONS_2026-12-12_F06_STAGE_3_BRANCH_SELECTION.md":
        "the owner's direction on which branch a stage runs on, a process decision",
    "OWNER_DECISIONS_2026-12-12_PRICING_PAYMENT_TAX.md":
        "the owner's own words on pricing, payment and tax",
}


def names_an_operation(text: str) -> bool:
    return OPERATION_RE.search(text or "") is not None


def findings(records: dict[str, str], prose: dict[str, str] | None = None) -> tuple[list[str], dict[str, int]]:
    """Return (violations, counts) for every record under the approvals folder."""
    prose = PROSE_RECORDS if prose is None else prose
    violations: list[str] = []
    counts = {"records": len(records), "checked": 0, "excepted": 0}
    for name, text in sorted(records.items()):
        if names_an_operation(text):
            counts["checked"] += 1
            if name in prose:
                violations.append(
                    f"{name} is recorded as a prose record, but it names an operation now, so the entry is stale"
                )
            continue
        if name in prose:
            counts["excepted"] += 1
            continue
        violations.append(
            f"{name} names no operation and no recorded reason covers it: name the operations it authorizes, or add "
            "it to decision_records.PROSE_RECORDS with the reason it cannot"
        )
    for name in sorted(prose):
        if name not in records:
            violations.append(f"PROSE_RECORDS records {name}, which is not under docs/governance/approvals")
    return violations, counts
