"""Verify the extracted API index and materialized agent catalog."""
import hashlib
import json
from pathlib import Path
import re
from urllib.parse import unquote, urlsplit

from decision_citations import findings as decision_citation_findings
from decision_records import findings as decision_record_findings
from operation_grants import violations as grant_violations
from source_lines import UNCHECKED_DELTAS, rows_missing_from_delta, contract_drift, deltas_without_contract_table, stale, unreferenced
from validate_openapi_coverage import unique_keys, validate_coverage

ROOT = Path(__file__).resolve().parents[2]
ARCH = ROOT / "docs/architecture"
s01 = ROOT / "docs/01_Database_Design_and_Rules_PROPOSED.md"
assert hashlib.sha256(s01.read_bytes()).hexdigest() == (
    "a88d704b08ab0fe44e4930afaa47f1ec0bff86a2329748ea19dfc1ba012dd437"
)
index = json.loads((ARCH / "api-operation-index.json").read_text(encoding="utf-8"), object_pairs_hook=unique_keys)
source = (ROOT / "docs" / index["source"]).read_text(encoding="utf-8-sig")
pattern = (
    r"^\| (F\d\d-API-\d+) " + chr(96) + r"([A-Z]+) (\S+)" + chr(96)
    + r" \| (.*?) \| (.*?) \| (.*?) \| (.*?) \|$"
)
rows = re.findall(pattern, source, re.M)
records = index["operations"]
columns = ("operationId", "method", "path", "flags", "request", "response", "guardsAndTraceability")
controlled_operation_ids = {record["operationId"] for record in records if record.get("controlledSource")}
effective_source_rows = [row for row in rows if row[0] not in controlled_operation_ids]
assert effective_source_rows == [tuple(row[column] for column in columns) for row in records
                                 if "controlledSource" not in row]
DECLARED_DELTAS = {
    "development/F02_CATALOG_PRICE_EDITOR_CONTROLLED_DELTA_PROPOSED.md": "ingressevent-01M9R7NM5WCXWXVDPHZ4JS838R",
    "development/F02_PUBLIC_MEDIA_CONTROLLED_DELTA_PROPOSED.md": "DR-F02-MEDIA-001",
    "development/F02_CATALOG_FACETS_CONTROLLED_DELTA_PROPOSED.md": "DR-F02-CATALOG-001",
    "development/F04_BUYER_CANCEL_CONTROLLED_DELTA_PROPOSED.md": "DR-F04-CANCEL-001",
    "development/F14_TAX_SETTING_PROPOSED.md": "DR-PRC-PAY-001",
    "development/F03_SEQUENCE_06_MANUAL_PAYMENT_PROPOSED.md": "DR-PAY-COD-001",
    "development/F14_ROLE_PERMISSION_CODES_DELTA_PROPOSED.md": "DR-F14-ROLE-CODES-001",
    "development/F06_SKU_STOCK_DELTA_PROPOSED.md": "DR-F06-SKU-STOCK-001",
}
for record in records:
    if "controlledSource" in record:
        assert record["controlledSource"] in {
            "development/F02_CATALOG_PRICE_EDITOR_CONTROLLED_DELTA_PROPOSED.md",
            "development/IDENTITY-02_DESIGN.md",
            "development/IDENTITY-03_DESIGN.md",
            "development/F02_DRAFT_CATALOG_DESIGN_PROPOSED.md",
            "development/F07_STAGE_01_PREREQUISITES_PROPOSED.md",
            "development/F07_PO_APPROVALS_CONTROLLED_DELTA_PROPOSED.md",
            "development/F06_STAGE_03_PREREQUISITES_PROPOSED.md",
            "development/F14_TAX_SETTING_PROPOSED.md",
            "development/F03_SEQUENCE_06_MANUAL_PAYMENT_PROPOSED.md",
            "development/F02_PUBLIC_MEDIA_CONTROLLED_DELTA_PROPOSED.md",
            "development/F02_CATALOG_FACETS_CONTROLLED_DELTA_PROPOSED.md",
            "development/F04_BUYER_CANCEL_CONTROLLED_DELTA_PROPOSED.md",
            "development/F14_ROLE_PERMISSION_CODES_DELTA_PROPOSED.md",
            "development/F06_SKU_STOCK_DELTA_PROPOSED.md",
        }
        overlay = (ROOT / "docs" / record["controlledSource"]).read_text(encoding="utf-8")
        if record["controlledSource"] == "development/IDENTITY-02_DESIGN.md":
            assert record["path"] in overlay
            assert "9c27afea225e99b1d1566111f474d0019cd352c7" in overlay
        elif record["controlledSource"] == "development/IDENTITY-03_DESIGN.md":
            assert record["operationId"] in overlay
            assert "DR-CUSTOMER-AUTH-001" in overlay
        elif record["controlledSource"] == "development/F02_DRAFT_CATALOG_DESIGN_PROPOSED.md":
            assert record["operationId"] in overlay
            assert "DR-F02-DRAFT-002" in overlay
        elif record["controlledSource"] == "development/F06_STAGE_03_PREREQUISITES_PROPOSED.md":
            assert record["operationId"] in overlay
            assert "D-F06-02" in overlay
        elif record["controlledSource"] in DECLARED_DELTAS:
            # These deltas are declared by decision, so each overlay must carry
            # the decision row that authorizes the operations it lists.
            assert record["operationId"] in overlay
            assert DECLARED_DELTAS[record["controlledSource"]] in overlay
        else:
            assert record["operationId"] in overlay
            if record["controlledSource"] == "development/F07_PO_APPROVALS_CONTROLLED_DELTA_PROPOSED.md":
                assert "DR-F07-PO-001" in overlay
            else:
                assert "DR-F07-PROC-001" in overlay
# Every row's recorded sourceLine is resolved from the document that carries it, so
# a row that moves without the index moving with it fails here instead of sending a
# reader to a neighbouring row.
assert stale(index) == [], "index rows point at the wrong source line"
# A controlled row whose delta never states its method and path is a row whose
# identity nothing in its own document supports.
assert unreferenced(index) == [], "controlled rows missing from their delta"
# Where a delta states an operation's method, path, request or response in its table,
# the index has to agree with it. This is the check that was missing when a stale
# request text could merge quietly.
drift = contract_drift(index)
assert drift == [], f"{len(drift)} index row(s) contradict their delta: {drift[:5]}"
# A controlled row whose delta has a table but no row for it is compared by nothing, so it
# reads as checked while nothing checks it.
assert rows_missing_from_delta(index) == [], (
    f"controlled rows their delta does not state: {rows_missing_from_delta(index)}"
)
# A delta with no table is a delta whose rows nothing compares field by field. The
# list is pinned, so it can only shrink on purpose: a new delta that arrives without
# a table fails here rather than joining a set nobody counts.
unchecked = deltas_without_contract_table(index)
assert unchecked == sorted(UNCHECKED_DELTAS), (
    f"the set of deltas without a contract table moved: {sorted(set(unchecked) ^ set(UNCHECKED_DELTAS))}"
)
assert len(rows) == len({row[0] for row in rows}) == len({row[1:3] for row in rows}) == 279
assert len(list((ROOT / ".agents/rules").rglob("*.md"))) == 18
assert len(list((ROOT / ".agents/skills").rglob("SKILL.md"))) == 21
assert len(list((ROOT / ".agents/workflows").glob("*.md"))) == 15
# A route that ships without its grant answers a refusal to every caller while the
# suite stays green, because the feature tests insert the codes into the role row
# themselves. Every routed operation is therefore either named by a grant migration
# or listed in the ungranted file with the reason and the slice it waits on.
grant_findings = grant_violations()
assert grant_findings == [], "\n".join(grant_findings)
# A row cites the decisions that authorize it. Each cited id has to be one the governance record
# declares, and where an approvals record carries the id, that record has to name an operation the
# row is or points at in the clause that carries the decision. A decision id copied from the row
# above is the case this catches. A record that names no operation is written into
# decision_citations.UNCHECKED_CITATIONS with its reason, or it fails. A row that cites no decision
# is not checked: most rows trace to an approved requirement id, and demanding a decision for each
# would invent one.
governance_documents = {path.relative_to(ROOT).as_posix(): path.read_text(encoding="utf-8", errors="ignore")
                        for path in (ROOT / "docs/governance").rglob("*.md")}
approval_documents = {name: text for name, text in governance_documents.items() if "/approvals/" in name}
citation_violations, citation_counts = decision_citation_findings(
    records, governance_documents, approval_documents)
assert citation_violations == [], "\n".join(citation_violations)
# A decision record that names no operation cannot be checked against the rows that cite it, so
# each one is written into decision_records.PROSE_RECORDS with its reason. This keeps that set
# from growing by accident, and fails in both directions: a prose record with no entry, an entry
# with no record, and an entry whose record now names operations are all findings.
approvals_root = ROOT / "docs/governance/approvals"
approval_records = {path.relative_to(approvals_root).as_posix(): path.read_text(encoding="utf-8", errors="ignore")
                    for path in approvals_root.rglob("*.md")}
record_violations, record_counts = decision_record_findings(approval_records)
assert record_violations == [], "\n".join(record_violations)
requirements = json.loads((ROOT / "docs/audit/requirements-traceability.json").read_text(encoding="utf-8"))
requirement_ids = {row["id"] for row in requirements}
assert len(requirements) == len(requirement_ids) == 144
assert sum(value.startswith("FR-") for value in requirement_ids) == 75
assert sum(value.startswith("BR-") for value in requirement_ids) == 69
tests = json.loads((ROOT / "docs/audit/test-traceability.json").read_text(encoding="utf-8"))
assert len(tests) == len({row["id"] for row in tests}) == 90
s05 = next((ROOT / "docs").glob("05_*.md")).read_text(encoding="utf-8-sig")
checks = s05.split("## Appendix A.", 1)[1].split("## Appendix B.", 1)[0]
scenarios = s05.split("## Appendix B.", 1)[1].split("## Appendix C.", 1)[0]
assert len(set(re.findall(r"^- \*\*((?:DB|API|BE|WEB)-\d{2})\*\*", checks, re.M))) == 158
assert len(set(re.findall(r"^## (SC-\d{2})$", scenarios, re.M))) == 40
gates = s05.split("## 6. Open business and technical gates", 1)[1].split("## 7.", 1)[0]
assert len(set(re.findall(r"^\| (DEP-\d{3}|CS-01) \|", gates, re.M))) == 41
paths = [ROOT / "README.md", ROOT / "AGENTS.md"]
paths.extend((ROOT / ".agents").rglob("*.md"))
paths.extend((ROOT / "docs").rglob("*.md"))
paths.extend(ROOT / app / "AGENTS.md" for app in ("backend", "customer-web", "admin-web"))
local_links = 0
for path in paths:
    for target in re.findall(r"\]\(([^)\n]+)\)", path.read_text(encoding="utf-8-sig")):
        link = urlsplit(target.strip("<>"))
        if not link.scheme and not link.netloc and link.path:
            assert (path.parent / unquote(link.path)).exists(), (path, target)
            local_links += 1
print(f"PASS: {local_links} local link targets across {len(paths)} Markdown files and S01 source digest")
draft = json.loads((ARCH / "openapi-draft.json").read_text(encoding="utf-8"), object_pairs_hook=unique_keys)
defined, missing, gated_missing = validate_coverage(draft, records)
print(f"OpenAPI design coverage: {len(defined)}/{len(records)} defined, {len(missing)} incomplete "
      f"({len(gated_missing)} carry the S02 G flag). Runtime coverage is not measured here.")
for operation_id, release_gates in sorted(defined.items()):
    if release_gates:
        print(f"BLOCKED release {operation_id}: {', '.join(release_gates)}")
print(f"Decision citations: {citation_counts['citations']} citations from "
      f"{len(records) - citation_counts['rows_without']} rows: {citation_counts['cross_checked']} cross-checked, "
      f"{citation_counts['recorded_exceptions']} recorded exception(s), {citation_counts['declared_only']} declared "
      f"by the governance record and carried by no approvals record, {citation_counts['cross_references']} "
      f"cross-reference pass(es); {citation_counts['rows_without']} rows cite none and are not checked")
print(f"Decision records: {record_counts['records']} under docs/governance/approvals, {record_counts['checked']} name "
      f"the operations they authorize, {record_counts['excepted']} recorded as prose with their reason")
print("PASS: 279 source operations, 144 requirements and rules, 90 test references, agent catalog, foundation navigation, draft JSON")
