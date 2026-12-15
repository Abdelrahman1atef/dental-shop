#!/usr/bin/env python3
"""Fail when production code compares `document_type` against a string literal.

Every document type is named in two places on the server: `AdminIdentity::PROCUREMENT_EVIDENCE_TYPES`
(what the session offers) and `ProcurementEvidenceController::TYPES` (what the staging endpoint
accepts). A consumer that compares a row's `document_type` to a bare string is a third copy, and
nothing notices when it drifts: rename or mistype the literal and the gate either refuses legitimate
uploads or matches the wrong type, while every existing test stays green because the loops only read
the declared lists.

Two properties are enforced, because they fail for different reasons and a single code would hide one
behind the other:

    EVIDENCE-TYPE-001  the literal names a type no declared list carries. The gate compares against
                       something the session never offers or the endpoint never accepts.
    EVIDENCE-TYPE-002  the literal names a declared type, copied as a string instead of read from the
                       constant AdminIdentity holds for it. Membership is satisfied today and the copy
                       drifts on the next rename, which no test that loops over the lists would notice.

`AdminIdentity` names every declared type in a constant beside the lists, and every comparison reads
that constant, so a rename is one edit. A comparison that copies the string is a second name for the
same value with nothing binding the two.

Two shapes are matched, because a search written for `===` misses the second:

    $stage->document_type !== 'dispatch_handover'
    ->where('document_type', 'payment_qr')          (and 'evidence.document_type')

Out of scope, and deliberately: a comparison against a `$type` parameter or one row against another
(`$stage->document_type === $row->document_type`), and `$fingerprint['document_type']`. Those are
bound to whatever arrived, and the declared side is already covered by the loops.
"""
from __future__ import annotations

import re
import sys
from pathlib import Path

ROOT = Path(__file__).resolve().parents[2]
SKIP = {"vendor", "node_modules", ".git", "storage", "bootstrap/cache"}

# `$stage->document_type`, `(string) $evidence->document_type`, `$this->row->document_type`.
OPERAND = r"(?:\(string\)\s*)?\$[A-Za-z_][A-Za-z0-9_]*(?:->[A-Za-z_][A-Za-z0-9_]*)*->document_type"
COMPARE_LEFT = re.compile(rf"({OPERAND})\s*(?:===|!==)\s*'([a-z_]+)'")
COMPARE_RIGHT = re.compile(rf"'([a-z_]+)'\s*(?:===|!==)\s*({OPERAND})")
SQL_PREDICATE = re.compile(r"->where\(\s*'([A-Za-z_.]*document_type)'\s*,\s*'([a-z_]+)'")

CONSTANT = re.compile(r"const\s+([A-Z][A-Z0-9_]*)\s*=\s*'([a-z_]+)'")


def php_files(root: Path) -> list[Path]:
    out = []
    for path in (root / "backend/app").rglob("*.php"):
        if any(part in SKIP for part in path.parts):
            continue
        out.append(path)
    return sorted(out)


def constant_values(text: str) -> dict[str, str]:
    return dict(CONSTANT.findall(text))


def declared_from_block(text: str, opening: str, constants: dict[str, str]) -> set[str]:
    """The strings inside one `NAME = [ ... ];` block, with `self::X` resolved."""
    start = text.find(opening)
    if start < 0:
        raise ValueError(f"no {opening} in the source this check reads")
    end = text.find("];", start)
    if end < 0:
        raise ValueError(f"{opening} has no closing bracket")
    block = text[start:end]
    values = set(re.findall(r"'([a-z_]+)'", block))
    for name in re.findall(r"(?:self|AdminIdentity)::([A-Z][A-Z0-9_]*)", block):
        if name not in constants:
            raise ValueError(f"the declared list names {name}, which has no constant")
        values.add(constants[name])
    return values


def declared_types(root: Path) -> set[str]:
    identity = (root / "backend/app/Identity/AdminIdentity.php").read_text(encoding="utf-8")
    controller = (root / "backend/app/Purchasing/ProcurementEvidenceController.php").read_text(
        encoding="utf-8"
    )
    constants = constant_values(identity)
    offered = declared_from_block(identity, "PROCUREMENT_EVIDENCE_TYPES = [", constants)
    accepted = declared_from_block(controller, "TYPES = [", constants)
    return offered | accepted


def compared_literals(line: str) -> list[str]:
    """One description per comparison on this line, with the literal it names left for the caller."""
    out = [f"compares document_type to '{m[1]}'" for m in COMPARE_LEFT.findall(line)]
    out += [f"compares document_type to '{m[0]}'" for m in COMPARE_RIGHT.findall(line)]
    out += [f"filters {column} by '{literal}'" for column, literal in SQL_PREDICATE.findall(line)]
    return out


def literals_in(line: str) -> list[str]:
    out = [m[1] for m in COMPARE_LEFT.findall(line)]
    out += [m[0] for m in COMPARE_RIGHT.findall(line)]
    out += [literal for _, literal in SQL_PREDICATE.findall(line)]
    return out


def findings_in(text: str, declared: set[str], name: str) -> list[str]:
    """The literal names a type no declared list carries."""
    out = []
    for number, line in enumerate(text.splitlines(), start=1):
        for phrase, literal in zip(compared_literals(line), literals_in(line)):
            if literal not in declared:
                out.append(f"{name}:{number} {phrase}")
    return out


def copied_findings_in(text: str, declared: set[str], name: str) -> list[str]:
    """The literal names a declared type, copied instead of read from its constant."""
    out = []
    for number, line in enumerate(text.splitlines(), start=1):
        for phrase, literal in zip(compared_literals(line), literals_in(line)):
            if literal in declared:
                out.append(f"{name}:{number} {phrase} as a literal, which copies the declared value")
    return out


def check(root: Path) -> list[str]:
    declared = declared_types(root)
    out: list[str] = []
    for path in php_files(root):
        relative = path.relative_to(root).as_posix()
        text = path.read_text(encoding="utf-8")
        out.extend(f"EVIDENCE-TYPE-001 {line}" for line in findings_in(text, declared, relative))
        out.extend(f"EVIDENCE-TYPE-002 {line}" for line in copied_findings_in(text, declared, relative))
    return out


def main() -> int:
    try:
        found = check(ROOT)
    except ValueError as failure:
        print(f"EVIDENCE-TYPE-000 {failure}")
        return 1
    undeclared = [line for line in found if line.startswith("EVIDENCE-TYPE-001")]
    copied = [line for line in found if line.startswith("EVIDENCE-TYPE-002")]
    for line in undeclared:
        print(f"{line}, which is not in PROCUREMENT_EVIDENCE_TYPES or TYPES")
    for line in copied:
        print(f"{line}; read the AdminIdentity constant instead")
    if undeclared:
        print(
            f"\n{len(undeclared)} document-type literal(s) name a type no declared list carries. "
            "Read the declared list, or add the type to both lists and the client's known types."
        )
    if copied:
        print(
            f"\n{len(copied)} document-type literal(s) copy a declared type's string. "
            "Read the constant AdminIdentity holds for the type."
        )
    return 1 if found else 0


if __name__ == "__main__":
    sys.exit(main())
