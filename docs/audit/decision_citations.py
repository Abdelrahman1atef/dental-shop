"""Every decision a foundation row cites has to be recorded, and recorded for it.

A row's `guardsAndTraceability` names the decisions that authorize it, as `DR-` ids. This
checks that each cited id is a decision that exists somewhere under `docs/governance` or
`docs/development`, and that where a record under `docs/governance/approvals` carries the
id in its file name, that record names an operation the row is or points at.

What it decides, and what it cannot:

- A cited id that appears in no decision document is a dangling citation, and fails.
- A record that names operations but neither the row's own operation nor one the row names
  is a citation that belongs to a neighbouring row, and fails. This is the case a rule that
  only asked "does the file exist" would miss.
- A record that names no operation at all cannot be checked this way. It is reported, not
  passed: the owner's earlier decision records are prose and Arabic, and naming an operation
  is not what they were written to do.
- A row that cites no decision at all is not checked. 290 of the 312 rows trace to an
  approved requirement id instead, and requiring a decision record for every row would mean
  inventing decisions the owner never made.
"""
from __future__ import annotations

import re

DR_RE = re.compile(r"DR-[A-Z0-9-]+")
OPERATION_RE = re.compile(r"F\d\d-API-\d{3}")


def cited(guards: str) -> set[str]:
    """The decision ids a row's guards and traceability text cites."""
    return set(DR_RE.findall(guards or ""))


def findings(records, decisions: dict[str, str], approvals: dict[str, str]) -> tuple[list[str], list[str], int]:
    """Return (violations, unchecked, rows_without_a_decision).

    `decisions` maps a document path to its text for every document that may declare a
    decision; `approvals` is the subset whose file name carries the decision id.
    """
    violations: list[str] = []
    unchecked: list[str] = []
    without = 0
    # A record whose file name carries the id declares it, which is how the approvals
    # records are named.
    declared = "\n".join(decisions.values()) + "\n" + "\n".join(decisions.keys())
    for record in records:
        operation = record["operationId"]
        guards = record.get("guardsAndTraceability", "")
        ids = cited(guards)
        if not ids:
            without += 1
            continue
        row_operations = set(OPERATION_RE.findall(guards)) | {operation}
        for decision in sorted(ids):
            if decision not in declared:
                violations.append(
                    f"{operation} cites {decision}, which no document under docs/governance or docs/development declares"
                )
                continue
            named = {name: text for name, text in approvals.items() if decision in name}
            if not named:
                continue
            mentioned = {op for text in named.values() for op in OPERATION_RE.findall(text)}
            if not mentioned:
                unchecked.append(
                    f"{operation} cites {decision}, recorded in {', '.join(sorted(named))}, which names no operation"
                )
                continue
            if mentioned & row_operations:
                continue
            violations.append(
                f"{operation} cites {decision}, but {', '.join(sorted(named))} names only "
                f"{', '.join(sorted(mentioned))}, and the row is none of those and points at none of them"
            )
    return violations, unchecked, without
