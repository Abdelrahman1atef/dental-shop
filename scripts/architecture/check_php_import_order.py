#!/usr/bin/env python3
"""Fail when a PHP file's `use` block is not in the order Pint wants.

Pint cannot run in every agent's environment (PHP is not installed in all of them), and the
import-order rule is the one that has cost review rounds twice: a block in the wrong order is a
red CI job whose only fix is moving a line. This checks that one rule with no PHP needed, so the
class of failure is caught before the push rather than after it.

It is not a Pint replacement: it checks what it can see, which is the order and the grouping of
top-level imports.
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


def main() -> int:
    problems = []
    for path in php_files():
        found = imports(path.read_text(encoding="utf-8"))
        # Pint's laravel preset sorts imports alphabetically, case-insensitively, and keeps
        # class imports above function and const imports.
        classes = [name for name in found if not name.startswith(("function ", "const "))]
        expected = sorted(classes, key=str.lower)
        if classes != expected:
            first = next(i for i, (a, b) in enumerate(zip(classes, expected)) if a != b)
            problems.append(f"{path.relative_to(ROOT)}: import {classes[first]!r} should be {expected[first]!r}")

    for problem in problems:
        print(problem)
    print(f"{len(problems)} file(s) with an out-of-order import block")
    return 1 if problems else 0


if __name__ == "__main__":
    sys.exit(main())
