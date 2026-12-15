"""The screen-grant guard, against fixtures that must fail and the repository that must not."""

from __future__ import annotations

import tempfile
import unittest
from pathlib import Path

from check_screen_grants import violations

PANEL = "admin-web/src/features/shipments/ShipmentsPanel.tsx"

GATE = 'const canList = access.read_operations.includes("F05-API-010");\n'


def tree(php: str, gate: str = GATE) -> Path:
    root = Path(tempfile.mkdtemp())
    (root / PANEL).parent.mkdir(parents=True, exist_ok=True)
    (root / PANEL).write_text(gate, encoding="utf-8")
    projection = root / "backend/app/Identity/AdminIdentity.php"
    projection.parent.mkdir(parents=True, exist_ok=True)
    projection.write_text(php, encoding="utf-8")
    return root


PROJECTION = """<?php
private const PURCHASING_READ = ['F06-API-001', %s];
private const PURCHASING_SOURCE_PERMISSIONS = [
    'F05-API-010' => ['PERM-F05-PICK-READ'],
];
"""


class ScreenGrantTest(unittest.TestCase):
    def test_a_gate_the_projection_cannot_satisfy_is_reported(self) -> None:
        # The state this guard exists for: the code is granted and mapped, and the read list does not carry it, so the
        # projection classifies it as a write and the screen renders nothing.
        found = violations(tree(PROJECTION % "'F05-API-001'"))
        self.assertEqual(1, len(found))
        self.assertIn("ARCH-GRANT-002 F05-API-010", found[0])
        self.assertIn(PANEL, found[0])

    def test_a_gate_the_read_list_carries_passes(self) -> None:
        self.assertEqual([], violations(tree(PROJECTION % "'F05-API-001', 'F05-API-010'")))

    def test_a_gate_an_intersected_array_carries_passes(self) -> None:
        # The receiving, count, landed-cost, bundle and tax reads are classified by an intersection rather than by the
        # list above, and a code that arrives that way is reachable.
        php = """<?php
private const PURCHASING_READ = ['F06-API-001'];
$receivingRead = array_values(array_intersect($read, ['F05-API-010']));
"""
        self.assertEqual([], violations(tree(php)))

    def test_a_gate_outside_the_family_is_not_this_guard_s_business(self) -> None:
        # The narrowness is deliberate and stated in the module: catalog and order codes are projected elsewhere, so a
        # gate on one is out of scope rather than a failure.
        found = violations(
            tree(PROJECTION % "'F05-API-001'", 'access.read_operations.includes("F02-API-007");\n')
        )
        self.assertEqual([], found)

    def test_the_repository_has_no_unreachable_screen_gate(self) -> None:
        root = Path(__file__).resolve().parents[2]
        self.assertEqual([], violations(root))


if __name__ == "__main__":
    unittest.main()
