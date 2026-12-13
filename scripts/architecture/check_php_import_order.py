#!/usr/bin/env python3
"""Fail when a PHP file's `use` block is not in the order Pint wants.

Pint cannot run in every agent's environment (PHP is not installed in all of them), and the
import-order rule is the one that has cost review rounds twice: a block in the wrong order is a
red CI job whose only fix is moving a line. This checks that one rule with no PHP needed, so the
class of failure is caught before the push rather than after it.

Pint is the authority, not this script: it re-implements one of Pint's rules and the two will
disagree at the edges, so a file is not ready because this is quiet, it is ready when CI's
`vendor/bin/pint --test` agrees.
"""
from __future__ import annotations

import re
import sys
from pathlib import Path

ROOT = Path(__file__).resolve().parents[2]
SKIP = {"vendor", "node_modules", ".git", "storage", "bootstrap/cache"}
IMPORT = re.compile(r"^use\s+([^;]+);", re.MULTILINE)


def php_files() -> list[Path]:
    out = []
    for path in (ROOT / "backend").rglob("*.php"):
        if any(part in SKIP for part in path.parts):
            continue
        out.append(path)
    return sorted(out)


def imports(text: str) -> list[str]:
    # Only the top-level block: the first run of `use` lines before any other statement.
    block = []
    for line in text.splitlines():
        stripped = line.strip()
        if stripped.startswith("use ") and stripped.endswith(";"):
            block.append(stripped[4:-1].strip())
        elif stripped == "" or stripped.startswith(("<?php", "namespace ", "declare(", "/*", "*", "//")):
            continue
        else:
            break
    return block


def out_of_order(text: str) -> list[str]:
    """The imports that are not where Pint would put them, as human-readable lines."""
    found = imports(text)
    classes = [name for name in found if not name.startswith(("function ", "const "))]
    expected = sorted(classes, key=str.lower)
    if classes == expected:
        return []

    return [
        f"import {actual!r} should be {wanted!r}"
        for actual, wanted in zip(classes, expected)
        if actual != wanted
    ]


def main() -> int:
    problems = []
    for path in php_files():
        for problem in out_of_order(path.read_text(encoding="utf-8")):
            problems.append(f"{path.relative_to(ROOT)}: {problem}")

    for problem in problems:
        print(problem)
    if problems:
        print("Pint is the authority: fix these, then let `vendor/bin/pint --test` agree.")
    # Both numbers, because "0 problems" cannot be told apart from "nothing scanned": a SKIP set
    # that grew, or a glob that stopped reaching backend/app, would otherwise leave this green
    # and empty, which is the one failure mode a gate cannot report about itself.
    print(f"{len(php_files())} file(s) scanned, {len(problems)} with an out-of-order import block")
    return 1 if problems else 0


if __name__ == "__main__":
    sys.exit(main())
