import unittest

from scripts.architecture import check_pr_body as gate

TEMPLATE = gate.TEMPLATE.read_text(encoding="utf-8")

FILLED = {
    "task and approved scope": "- Task: the pull request body gate, base 5f2c0bafafd836dffe00d8896bc66bb3fec1b5b3, head abc1234",
    "changes": "- Adds `scripts/architecture/check_pr_body.py` and the workflow that runs it.",
    "fixtures": "- No fixtures: the check reads a body and a path list given on the command line.",
    "executed validation": "- `python -m unittest scripts.architecture.test_pr_body_check` 12 tests OK",
    "test proof": "- `test_an_empty_section_fails` (scripts/architecture/test_pr_body_check.py): delete the body under `## Changes` at line 88 -> `FAIL: test_an_empty_section_fails`",
    "ci result": "- PR Body green at abc1234.",
    "visual claims": "- No visual claims: nothing rendered changed.",
    "decisions made without owner approval": "- A new automatic workflow, recorded in this pull request. The owner has not approved it.",
    "independent review": "- `scripts/architecture/check_pr_body.py` line 1: read the rule list.",
}


def body_with(**overrides: str) -> str:
    sections = dict(FILLED)
    sections.update({key.lower().replace("_", " "): value for key, value in overrides.items()})
    return "\n\n".join(f"## {heading.title()}\n\n{sections[heading.lower()]}" for heading in gate.parse_sections(TEMPLATE)) + "\n"


class PrBodyCheckTests(unittest.TestCase):
    def check(self, body: str, changed: list[str] | None = None) -> list[str]:
        return gate.check(body, changed or [], TEMPLATE)

    def test_a_filled_body_passes(self):
        self.assertEqual(self.check(body_with()), [])

    def test_an_empty_body_fails(self):
        self.assertIn("PR-BODY-001", "\n".join(self.check("   \n")))

    def test_a_missing_section_fails(self):
        body = body_with().split("## Fixtures")[0] + "## Executed validation\n\n- ran\n"
        self.assertIn("PR-BODY-002", "\n".join(self.check(body)))

    def test_a_section_left_as_the_template_fails(self):
        # The unedited template is the case a copy-paste author produces.
        self.assertIn("PR-BODY-004", "\n".join(self.check(TEMPLATE)))

    def test_an_empty_section_fails(self):
        self.assertIn("PR-BODY-003", "\n".join(self.check(body_with(fixtures="- "))))

    def test_a_bare_answer_fails(self):
        for answer in ("n/a", "TBD", "see description", "no unapproved decisions"):
            errors = "\n".join(self.check(body_with(visual_claims=answer)))
            self.assertIn("PR-BODY-005", errors, answer)

    def test_a_test_proof_entry_without_a_runner_line_fails(self):
        proof = "- `test_an_empty_section_fails`: delete the body under `## Changes` at line 88"
        self.assertIn("PR-BODY-006", "\n".join(self.check(body_with(**{"test proof": proof}))))

    def test_a_runner_line_without_a_test_name_fails(self):
        proof = "- the empty section case: the runner printed 1 failed"
        self.assertIn("PR-BODY-006", "\n".join(self.check(body_with(**{"test proof": proof}))))

    def test_runner_lines_from_each_runner_pass(self):
        for line in (
            "`FAIL: test_an_empty_section_fails`",
            "FAIL  src/features/catalog/DraftCatalog.test.tsx > disables the panel",
            "1 failed | 326 passed (327) `DraftCatalog.test.tsx`",
            "--- FAIL: TestCheckPrBody (0.01s)",
        ):
            proof = f"- one case, mutation at line 88 -> {line}"
            self.assertEqual(self.check(body_with(**{"test proof": proof})), [], line)

    def test_a_table_of_test_proof_rows_is_one_entry_per_row(self):
        proof = (
            "| Test | Mutation | Runner output |\n"
            "| --- | --- | --- |\n"
            "| `test_a_filled_body_passes` | line 30 | `FAIL: test_a_filled_body_passes` |\n"
            "| `test_an_empty_body_fails` | line 34 | |\n"
        )
        self.assertIn("PR-BODY-006", "\n".join(self.check(body_with(**{"test proof": proof}))))

    def test_a_table_header_and_its_rule_row_are_not_entries(self):
        proof = (
            "| Test | Mutation | Runner output |\n"
            "| --- | --- | --- |\n"
            "| `test_a_filled_body_passes` | line 30 | `FAIL: test_a_filled_body_passes` |\n"
        )
        self.assertEqual(self.check(body_with(**{"test proof": proof})), [])

    def test_no_new_tests_needs_the_existing_test_that_would_fail(self):
        self.assertEqual(self.check(body_with(**{"test proof": "no new tests, because `test_a_filled_body_passes` fails if the gate stops reading the template"})), [])
        self.assertIn("PR-BODY-007", "\n".join(self.check(body_with(**{"test proof": "no new tests, because nothing changed in the gate"}))))

    def test_a_contract_path_and_changed_none_fails(self):
        body = body_with(**{"decisions made without owner approval": "I checked contract rows, schema, state names, permissions and policy text and changed none."})
        self.assertIn("PR-BODY-008", "\n".join(self.check(body, ["docs/governance/approvals/AGENT_DECISION_DR-F02-MEDIA-001_2026-12-13.md"])))
        self.assertEqual(self.check(body), [])

    def test_each_contract_path_is_matched(self):
        body = body_with(**{"decisions made without owner approval": "I checked contract rows, schema, state names, permissions and policy text and changed none."})
        for path in (
            "docs/architecture/api-operation-index.json",
            "backend/database/migrations/2026_12_14_000000_add_flag.php",
            "docs/governance/approvals/AGENT_DECISION_DR-F02-PUBLISH-001_2026-12-13.md",
        ):
            self.assertIn("PR-BODY-008", "\n".join(self.check(body, [path])), path)
        self.assertEqual(self.check(body, ["admin-web/src/app/IdentityPanel.tsx"]), [])

    def test_a_listed_decision_passes_while_a_contract_path_is_touched(self):
        body = body_with(**{"decisions made without owner approval": "- A new migration, recorded in `docs/governance/approvals/AGENT_DECISION_X.md`. The owner has not approved it."})
        self.assertEqual(self.check(body, ["backend/database/migrations/2026_12_14_000000_add_flag.php"]), [])

    def test_a_template_with_no_sections_fails_closed(self):
        self.assertIn("PR-BODY-009", "\n".join(gate.check(body_with(), [], "no sections here")))


if __name__ == "__main__":
    unittest.main()
