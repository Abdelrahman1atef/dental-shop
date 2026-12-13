import sys
import unittest
from pathlib import Path

ROOT = Path(__file__).resolve().parents[2]
sys.path.insert(0, str(ROOT / "docs/audit"))

from operation_grants import (  # noqa: E402
    bootstrap_granted_codes,
    check,
    granted_codes,
    public_operations,
    routed_operations,
    staff_granted_codes,
    staff_roles,
    violations,
    whole_file_findings,
)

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

    def test_a_public_operation_owes_no_grant(self):
        # A public route presents no admin identity, so there is nothing for a migration to grant it and
        # no slice can ever deliver the grant. Requiring an entry would make the file say a grant is owed.
        self.assertEqual(check(["F99-API-001"], [], {}, public=["F99-API-001"]), [])

    def test_a_public_operation_listed_as_ungranted_fails(self):
        findings = check(["F99-API-001"], [], {"F99-API-001": ENTRY}, public=["F99-API-001"])
        self.assertEqual(len(findings), 1)
        self.assertTrue(findings[0].startswith("GRANT-009"), findings)

    def test_the_public_reader_takes_the_flag_the_index_declares(self):
        index = {"operations": [
            {"operationId": "F99-API-001", "flags": "P; -"},
            {"operationId": "F99-API-002", "flags": "P; L"},
            {"operationId": "F99-API-003", "flags": "A; -"},
            {"operationId": "F99-API-004", "flags": "C; I"},
        ]}
        self.assertEqual(public_operations(index), {"F99-API-001", "F99-API-002"})

    def test_the_route_reader_takes_the_codes_the_names_declare(self):
        routes = (
            "Route::post('skus', 'createSku')->name('F02-API-013');\n"
            "Route::get('skus/{id}', 'skuDetail')->name('F02-API-012');\n"
            "Route::get('health', 'health');\n"
        )
        self.assertEqual(routed_operations(routes), ["F02-API-012", "F02-API-013"])

    def test_the_grant_reader_takes_codes_from_code_and_not_from_a_mention(self):
        # A docblock that names a code grants nothing. Reading it as a grant is how a
        # route that refuses every caller passes a check built to catch that.
        migration = (
            "/** The order operations the owner's role needs (F04-API-010). */\n"
            "$role->permission_codes = ['F02-API-012', 'F14-API-036']; // F07-API-009 is not granted here\n"
            "# F06-API-001 also is not\n"
        )
        self.assertEqual(granted_codes([migration]), {"F02-API-012", "F14-API-036"})

    def test_a_code_a_staff_role_carries_is_not_a_route_without_a_grant(self):
        self.assertEqual(check(["F99-API-001"], [], {}, ["F99-API-001"]), [])

    def test_a_staff_granted_entry_has_to_name_the_role_that_holds_it(self):
        entry = dict(ENTRY)
        findings = check(["F99-API-001"], [], {"F99-API-001": entry}, ["F99-API-001"])
        self.assertEqual(len(findings), 1)
        self.assertTrue(findings[0].startswith("GRANT-005"), findings)
        named = dict(ENTRY, granted_to="preview staff")
        self.assertEqual(check(["F99-API-001"], [], {"F99-API-001": named}, ["F99-API-001"]), [])

    def test_the_bootstrap_reader_expands_the_range_the_owner_is_seeded_with(self):
        # The owner is seeded with a range, not a literal list; reading only literals
        # would report every one of those operations as ungranted.
        identity = (
            "public function bootstrap(string $u, string $n, string $p): void\n"
            "    {\n"
            "        $codes = array_merge(['PERM-21'], array_map(\n"
            "            static fn (int $operation): string => sprintf('F02-API-%03d', $operation), range(7, 9),\n"
            "        ));\n"
            "    }\n"
            "    public function next(): void {}\n"
        )
        self.assertEqual(bootstrap_granted_codes(identity), {"F02-API-007", "F02-API-008", "F02-API-009"})

    def test_a_constant_bootstrap_merges_counts_and_one_it_does_not_does_not(self):
        identity = (
            "const MERGED = ['F10-API-008'];\n"
            "const UNMERGED = ['F07-API-009'];\n"
            "public function bootstrap(string $u): void\n"
            "    {\n"
            "        $codes = array_merge(self::MERGED);\n"
            "    }\n"
            "    public function next(): void {}\n"
        )
        self.assertEqual(bootstrap_granted_codes(identity), {"F10-API-008"})

    def test_a_missing_bootstrap_raises_instead_of_reporting_no_owner_grants(self):
        with self.assertRaises(ValueError):
            bootstrap_granted_codes("final class AdminIdentity {}")

    def test_a_staff_entry_has_to_name_the_roles_that_actually_hold_the_code(self):
        holders = {"F99-API-001": {"maker", "checker"}, "F99-API-002": {"checker"}}
        entry = {"reason": "r", "slice": "s", "granted_to": "maker, checker"}
        second = {"reason": "r", "slice": "s", "granted_to": "maker, checker"}
        findings = check(["F99-API-001", "F99-API-002"], [], {"F99-API-001": entry, "F99-API-002": second},
                         ["F99-API-001", "F99-API-002"], holders)
        self.assertEqual(len(findings), 1)
        self.assertTrue(findings[0].startswith("GRANT-006 F99-API-002"), findings)

    def test_the_role_reader_splits_the_staff_constant_per_role(self):
        identity = (
            "public const PREVIEW_STAFF = [\n"
            "    'preview.maker' => ['name' => 'M', 'role' => 'maker', 'permissions' => ['PERM-10', 'F06-API-001']],\n"
            "    'preview.checker' => ['name' => 'C', 'role' => 'checker', 'permissions' => ['F06-API-001', 'F06-API-015']],\n"
            "];"
        )
        self.assertEqual(staff_roles(identity), {"F06-API-001": {"maker", "checker"}, "F06-API-015": {"checker"}})

    def test_the_staff_reader_takes_the_codes_from_the_staff_roles(self):
        identity = "public const PREVIEW_STAFF = ['a' => ['permissions' => ['PERM-10', 'F06-API-001']]];"
        self.assertEqual(staff_granted_codes(identity), {"F06-API-001"})

    def test_a_missing_staff_block_raises_instead_of_reporting_no_staff_grants(self):
        # Silence here would report every staff-granted route as ungranted.
        with self.assertRaises(ValueError):
            staff_granted_codes("final class AdminIdentity {}")

    def test_a_truncated_file_fails_rather_than_shrinking_quietly(self):
        # The failure this guards against: a scripted edit wrote only part of both language files and the
        # suite stayed green until a request tried to render a message. The broken file is handed to the
        # check directly, because a test that only looks at the real tree cannot fail.
        findings = whole_file_findings(route_text="<?php\nRoute::get('x');\n",
            lang_texts={"backend/lang/en/api.php": "<?php\nreturn [\n    'A' => 'a',\n"})
        self.assertEqual(len(findings), 2, findings)
        self.assertTrue(all(f.startswith("GRANT-007") for f in findings), findings)

    def test_whole_files_pass(self):
        self.assertEqual(whole_file_findings(), [], "the real files are whole")

    def test_the_route_count_is_pinned(self):
        from operation_grants import ROUTED_OPERATION_COUNT, ROUTES, routed_operations
        self.assertEqual(len(routed_operations(ROUTES.read_text(encoding="utf-8"))), ROUTED_OPERATION_COUNT,
            "a route added or removed moves the pin in the same commit")

    def test_this_repository_has_no_unresolved_grant_finding(self):
        self.assertEqual(violations(), [])


if __name__ == "__main__":
    unittest.main()
