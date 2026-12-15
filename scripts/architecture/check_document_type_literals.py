#!/usr/bin/env python3
"""Fail when production code compares `document_type` against a string literal.

Every document type is named in two places on the server: `AdminIdentity::PROCUREMENT_EVIDENCE_TYPES`
(what the session offers) and `ProcurementEvidenceController::TYPES` (what the staging endpoint
accepts). A consumer that compares a row's `document_type` to a bare string is a third copy, and
nothing notices when it drifts: rename or mistype the literal and the gate either refuses legitimate
uploads or matches the wrong type, while every existing test stays green because the loops only read
the declared lists.

The property this check enforces is that a literal is a member of the declared set. The stronger
property, which the constants slice is moving toward, is that a gate reads the declared list instead
of naming one type (`in_array($row->document_type, self::TYPES, true)`), and this check allows both
so that it can land before the last literal is gone.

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


def findings_in(text: str, declared: set[str], name: str) -> list[str]:
    out = []
    for number, line in enumerate(text.splitlines(), start=1):
        for literal in [m[1] for m in COMPARE_LEFT.findall(line)] + [
            m[0] for m in COMPARE_RIGHT.findall(line)
        ]:
            if literal not in declared:
                out.append(f"{name}:{number} compares document_type to '{literal}'")
        for column, literal in SQL_PREDICATE.findall(line):
            if literal not in declared:
                out.append(f"{name}:{number} filters {column} by '{literal}'")
    return out


def check(root: Path) -> list[str]:
    declared = declared_types(root)
    out: list[str] = []
    for path in php_files(root):
        relative = path.relative_to(root).as_posix()
        out.extend(findings_in(path.read_text(encoding="utf-8"), declared, relative))
    return out


def main() -> int:
    try:
        found = check(ROOT)
    except ValueError as failure:
        print(f"EVIDENCE-TYPE-000 {failure}")
        return 1
    for line in found:
        print(f"EVIDENCE-TYPE-001 {line}, which is not in PROCUREMENT_EVIDENCE_TYPES or TYPES")
    if found:
        print(
            f"\n{len(found)} document-type literal(s) name a type no declared list carries. "
            "Read the declared list, or add the type to both lists and the client's known types."
        )
        return 1
    return 0


if __name__ == "__main__":
    sys.exit(main())
