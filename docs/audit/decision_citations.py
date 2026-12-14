"""Every decision a foundation row cites has to be recorded, and recorded for it.

A row's `guardsAndTraceability` names the decisions that authorize it, as `DR-` ids. This
checks that each cited id is a decision the governance record declares, and that where a
record under `docs/governance/approvals` carries the id in its file name, that record names
an operation the row is or points at.

It fails closed. A row that cites a record printing no operation fails with "no recorded
exception covers this citation" until that pair and its reason are written into
`UNCHECKED_CITATIONS`, and an entry the rows no longer cite fails too. Meeting that wall is the
rule working: an unchecked citation is a decision nobody has made yet, and the dict is where it
gets made, in writing, with its reason beside it.

What it decides, and what it cannot:

- A cited id the governance record does not declare is a dangling citation, and fails. Ids
  are matched exactly, so a truncated `DR-F02-CATALOG` does not resolve to `DR-F02-CATALOG-001`.
- A record that names operations, none of which is the row's own or one the row points at in
  the same clause, is a citation that belongs to a neighbouring row, and fails. "Points at"
  means an operation id in the clause that carries the decision id: a passing mention
  elsewhere in the row is not a pointer.
- A record that names no operation at all cannot be checked this way. Each such citation has
  to be written into `UNCHECKED_CITATIONS` with its reason, and a citation that is not in
  that dict fails. An entry the rows no longer cite is a finding, so the dict cannot rot.
- A row that cites no decision at all is not checked: most rows trace to an approved
  requirement id, and requiring a decision record for each would mean inventing decisions
  the owner never made.
"""
from __future__ import annotations

import re

DR_RE = re.compile(r"DR-[A-Z0-9-]+")
OPERATION_RE = re.compile(r"F\d\d-API-\d{3}")
SEGMENT_RE = re.compile(r"[;.\n]")

# A citation whose approvals record names no operation, with the reason it cannot be
# cross-checked. Anything not written here is a violation rather than a silent pass.
UNCHECKED_CITATIONS: dict[tuple[str, str], str] = {
    ("F03-API-008", "DR-GAP14-COD-001"):
        "the owner's COD decision authorizes POST /orders without printing an operation id",
}


def cited(guards: str) -> set[str]:
    """The decision ids a row's guards and traceability text cites."""
    return set(DR_RE.findall(guards or ""))


def declares(text: str, decision: str) -> bool:
    """True when the text carries this decision id exactly, not as part of a longer one."""
    return re.search(r"(?<![A-Z0-9-])" + re.escape(decision) + r"(?![A-Z0-9-])", text) is not None


def pointers(guards: str, decision: str) -> set[str]:
    """The operation ids named in the same clause as the decision id."""
    return {
        operation
        for segment in SEGMENT_RE.split(guards or "")
        if declares(segment, decision)
        for operation in OPERATION_RE.findall(segment)
    }


def findings(records, decisions: dict[str, str], approvals: dict[str, str],
             exceptions: dict[tuple[str, str], str] | None = None) -> tuple[list[str], dict[str, int]]:
    """Return (violations, counts).

    `decisions` maps a document path to its text for every document that may declare a
    decision; `approvals` is the subset whose file name carries the decision id.
    """
    exceptions = UNCHECKED_CITATIONS if exceptions is None else exceptions
    violations: list[str] = []
    counts = {"citations": 0, "cross_checked": 0, "recorded_exceptions": 0, "declared_only": 0,
              "cross_references": 0, "rows_without": 0}
    # A record whose file name carries the id declares it, which is how the approvals records
    # are named; the date that follows the id begins with an underscore.
    declared = "\n".join(list(decisions.values()) + list(decisions.keys()))
    cited_pairs: set[tuple[str, str]] = set()
    for record in records:
        operation = record["operationId"]
        guards = record.get("guardsAndTraceability", "")
        ids = cited(guards)
        if not ids:
            counts["rows_without"] += 1
            continue
        for decision in sorted(ids):
            counts["citations"] += 1
            cited_pairs.add((operation, decision))
            if not declares(declared, decision):
                violations.append(
                    f"{operation} cites {decision}, which the governance record does not declare"
                )
                continue
            named = {name: text for name, text in approvals.items() if declares(name, decision)}
            if not named:
                counts["declared_only"] += 1
                continue
            mentioned = {op for text in named.values() for op in OPERATION_RE.findall(text)}
            if not mentioned:
                if (operation, decision) in exceptions:
                    counts["recorded_exceptions"] += 1
                else:
                    violations.append(
                        f"{operation} cites {decision}, recorded in {', '.join(sorted(named))}, which names no "
                        "operation and no recorded exception covers this citation"
                    )
                continue
            pointed = pointers(guards, decision)
            if operation in mentioned:
                counts["cross_checked"] += 1
                continue
            if mentioned & pointed:
                counts["cross_checked"] += 1
                counts["cross_references"] += 1
                continue
            violations.append(
                f"{operation} cites {decision}, but {', '.join(sorted(named))} names only "
                f"{', '.join(sorted(mentioned))}, and the row neither is one of those nor points at one in the "
                "clause that carries the decision"
            )
    for operation, decision in sorted(exceptions):
        if (operation, decision) not in cited_pairs:
            violations.append(
                f"UNCHECKED_CITATIONS records {operation} citing {decision}, but no row cites it any more"
            )
    return violations, counts
