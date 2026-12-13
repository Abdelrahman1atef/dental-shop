import sys
import unittest
from pathlib import Path

ROOT = Path(__file__).resolve().parents[2]
sys.path.insert(0, str(ROOT / "docs/audit"))

from operation_grants import check, granted_codes, routed_operations, violations  # noqa: E402

ENTRY = {"reason": "no grant migration names it", "slice": "the slice that waits on it"}


class OperationGrantTests(unittest.TestCase):
    def test_a_routed_operation_with_no_grant_and_no_entry_fails(self):
        findings = check(["F99-API-001"], [], {})
        self.assertEqual(len(findings), 1)
        self.assertTrue(findings[0].startswith("GRANT-001 F99-API-001"), findings)

    def test_a_granted_operation_passes(self):
        self.assertEqual(check(["F99-API-001"], ["F99-API-001"], {}), [])

    def test_a_listed_operation_passes_while_it_is_ungranted(self):
        self.assertEqual(check(["F99-API-001"], [], {"F99-API-001": ENTRY}), [])

    def test_a_listed_operation_that_a_migration_now_grants_fails(self):
        # The entry has to go when the grant lands, or the list stops describing the tree.
        findings = check(["F99-API-001"], ["F99-API-001"], {"F99-API-001": ENTRY})
        self.assertEqual(len(findings), 1)
        self.assertTrue(findings[0].startswith("GRANT-002"), findings)

    def test_a_listed_operation_the_routes_no_longer_declare_fails(self):
        findings = check([], [], {"F99-API-001": ENTRY})
        self.assertEqual(len(findings), 1)
        self.assertTrue(findings[0].startswith("GRANT-003"), findings)

    def test_an_entry_without_a_reason_or_a_slice_fails(self):
        for field in ("reason", "slice"):
            entry = dict(ENTRY)
            entry[field] = "  "
            findings = check(["F99-API-001"], [], {"F99-API-001": entry})
            self.assertEqual(len(findings), 1)
            self.assertIn(field, findings[0])

    def test_the_route_reader_takes_the_codes_the_names_declare(self):
        routes = (
            "Route::post('skus', 'createSku')->name('F02-API-013');\n"
            "Route::get('skus/{id}', 'skuDetail')->name('F02-API-012');\n"
            "Route::get('health', 'health');\n"
        )
        self.assertEqual(routed_operations(routes), ["F02-API-012", "F02-API-013"])

    def test_the_grant_reader_takes_codes_from_any_migration_text(self):
        migration = "$role->permission_codes = ['F02-API-012', 'F14-API-036'];"
        self.assertEqual(granted_codes([migration]), {"F02-API-012", "F14-API-036"})

    def test_this_repository_has_no_unresolved_grant_finding(self):
        self.assertEqual(violations(), [])


if __name__ == "__main__":
    unittest.main()
