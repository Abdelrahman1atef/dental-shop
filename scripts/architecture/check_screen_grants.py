"""Every operation a screen gates its read on must be one the projection can produce.

The defect this exists for: `ShipmentsPanel` returned nothing unless
`purchasing_access.read_operations` carried `F05-API-010`, and `AdminIdentity` never
put it there - the code was granted to the owner and classified as a write, so the
screen was unreachable for every session while its unit tests passed against a
stubbed projection. Nothing in the repository compares the two sides, because one is
TypeScript and the other is PHP.

What this checks, and what it does not
--------------------------------------
It reads two things and compares them:

- the codes a screen gates on: `read_operations.includes("<code>")` in
  `admin-web/src/**/*.tsx` and `*.ts`;
- the codes the purchasing projection can classify as reads: the literals in
  `PURCHASING_READ` in `backend/app/Identity/AdminIdentity.php`.

`PURCHASING_READ` is the whole answer, and an `array_intersect($read, [...])` is not
evidence of anything: `$read` is built in exactly one place, from that constant, and
every intersect after it narrows the list. An intersect cannot put a code in, so a
code that appears only inside one is projected no more than a code that appears
nowhere - counting those arrays as reachable was this guard's own false negative.

It is deliberately narrow, and the narrowness is the honest part:

- it covers the `F05` family only, because that is the family whose gate-to-projection
  link is one list; the other families (catalog, orders, settings) are projected by
  constants this does not follow, and checking them here would produce false alarms;
- it sees the direct `read_operations.includes("...")` shape, not
  `.some((operation) => operation === "...")` or a code held in a variable;
- it does not know which projection a given panel receives, so a gate on a code from
  another family is out of scope rather than checked.

A guard that overstates itself is the defect it is meant to catch, so widening this
means teaching it the gate-to-projection link, not adding an exemption list.
"""

from __future__ import annotations

import re
import sys
from pathlib import Path

WEB_ROOT = Path("admin-web/src")
PROJECTION = Path("backend/app/Identity/AdminIdentity.php")

GATE = re.compile(r'read_operations\.includes\(\s*"([A-Z0-9-]+)"\s*\)')
CODE = re.compile(r"'([A-Z0-9-]+)'")
IN_SCOPE = re.compile(r"\AF05-API-\d{3}\Z")


def gated_codes(root: Path) -> dict[str, list[str]]:
    """Every F05 code a screen gates its read on, with the files that gate on it."""
    gates: dict[str, list[str]] = {}
    for path in sorted((root / WEB_ROOT).rglob("*")):
        if path.suffix not in (".ts", ".tsx") or not path.is_file() or ".test." in path.name:
            continue
        for code in GATE.findall(path.read_text(encoding="utf-8")):
            if IN_SCOPE.match(code):
                gates.setdefault(code, []).append(path.relative_to(root).as_posix())
    return gates


def projected_read_codes(root: Path) -> set[str]:
    """The F05 codes the purchasing projection can put in `read_operations`."""
    text = (root / PROJECTION).read_text(encoding="utf-8")
    codes: set[str] = set()

    block = re.search(r"PURCHASING_READ\s*=\s*\[(.*?)\];", text, re.S)
    if block is None:
        raise SystemExit("ARCH-GRANT-001 PURCHASING_READ not found: the projection moved or was renamed")
    codes.update(code for code in CODE.findall(block.group(1)) if IN_SCOPE.match(code))
    return codes


def violations(root: Path) -> list[str]:
    projected = projected_read_codes(root)
    return [
        f"ARCH-GRANT-002 {code} is gated by {', '.join(files)} and the projection cannot classify it as a read"
        for code, files in sorted(gated_codes(root).items())
        if code not in projected
    ]


def main(argv: list[str] | None = None) -> int:
    root = Path(argv[0]) if argv else Path(__file__).resolve().parents[2]
    found = violations(root)
    for line in found:
        print(line)
    return 1 if found else 0


if __name__ == "__main__":
    raise SystemExit(main(sys.argv[1:]))
