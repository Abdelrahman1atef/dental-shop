"""The import-order check, held to its one rule.

It exists because Pint cannot run everywhere (PHP is not installed in every agent's environment)
and the same formatter red cost two review rounds. This test is also its wiring: the meta scope
runs `unittest discover -s scripts/architecture -p test_*.py`, so a script with a sibling test is
in the gate, and a script without one catches nothing.

Pint stays the authority. This checks order and nothing else, and says so when it fails.
"""
import importlib.util
import unittest
from pathlib import Path

ROOT = Path(__file__).resolve().parents[2]
SPEC = importlib.util.spec_from_file_location(
    "check_php_import_order", ROOT / "scripts/architecture/check_php_import_order.py")
checker = importlib.util.module_from_spec(SPEC)
SPEC.loader.exec_module(checker)


ORDERED = """<?php

namespace App\\Http;

use Illuminate\\Auth\\AuthenticationException;
use Illuminate\\Database\\QueryException;
use Illuminate\\Http\\JsonResponse;
"""

UNORDERED = """<?php

namespace App\\Http;

use Illuminate\\Database\\QueryException;
use Illuminate\\Auth\\AuthenticationException;
use Illuminate\\Http\\JsonResponse;
"""


class ImportOrderTest(unittest.TestCase):
    def test_the_scan_reaches_the_backend(self):
        # The rule is exercised on strings above; this is the part that would rot silently: a SKIP
        # set or a glob that stopped reaching the tree leaves every other test here green.
        self.assertGreater(len(checker.php_files()), 100)

    def test_the_exit_code_is_zero_only_when_nothing_moved(self):
        # The gate reads the exit code, so the exit code is part of the contract.
        self.assertEqual(0, checker.main())
    def test_an_ordered_block_is_quiet(self):
        self.assertEqual([], checker.out_of_order(ORDERED))

    def test_an_out_of_order_block_names_what_moves(self):
        # The failure has to say which import belongs where: a red that only says "wrong order"
        # is a red someone fixes by guessing.
        problems = checker.out_of_order(UNORDERED)
        self.assertTrue(problems)
        self.assertIn("Illuminate\\\\Auth\\\\AuthenticationException", problems[0])
        self.assertIn("Illuminate\\\\Database\\\\QueryException", problems[0])

    def test_a_function_import_does_not_break_the_class_order(self):
        # Pint keeps class imports in one run; a function import below them is not a disorder.
        block = ORDERED + "use function array_map;\n"
        self.assertEqual([], checker.out_of_order(block))


if __name__ == "__main__":
    unittest.main()
