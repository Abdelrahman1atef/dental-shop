import tempfile
import unittest
from pathlib import Path

from scripts.architecture import check_pr_body as gate

TEMPLATE = gate.TEMPLATE.read_text(encoding="utf-8")
HEAD = "a0f056a8bcf5bcb60e50c7447d3a92153892a315"

FILLED = {
    "task and approved scope": f"- Task: the pull request body gate, base 5f2c0bafafd836dffe00d8896bc66bb3fec1b5b3, head {HEAD}",
    "changes": "- Adds `scripts/architecture/check_pr_body.py` and the workflow that runs it.",
    "fixtures": "- No fixtures: the check reads a body and a path list given on the command line.",
    "executed validation": "- `python -m unittest scripts.architecture.test_pr_body_check` 24 tests OK",
    "test proof": "- `test_an_empty_section_fails` (scripts/architecture/test_pr_body_check.py): delete the body under `## Changes` -> `FAIL: test_an_empty_section_fails`",
    "ci result": f"- Head {HEAD}: the checks are read from the commit.",
    "visual claims": "- No visual claims: nothing rendered changed.",
    "decisions made without owner approval": "- A new automatic workflow, recorded in this pull request. The owner has not approved it.",
    "independent review": "- `scripts/architecture/check_pr_body.py` line 1: read the rule list.",
}


def body_with(**overrides: str) -> str:
    sections = dict(FILLED)
    sections.update({key.lower().replace("_", " "): value for key, value in overrides.items()})
    return "\n\n".join(f"## {heading.title()}\n\n{sections[heading.lower()]}" for heading in gate.parse_sections(TEMPLATE)) + "\n"


class PrBodyCheckTests(unittest.TestCase):
    def check(self, body: str, changed: list[str] | None = None, template: str = TEMPLATE, base: str | None = None) -> list[str]:
        return gate.check(body, changed or [], template, HEAD, base)

    def assertCode(self, code: str, body: str, changed: list[str] | None = None, template: str = TEMPLATE, base: str | None = None) -> None:
        self.assertIn(code, "\n".join(self.check(body, changed, template, base)))

    def test_a_filled_body_passes(self):
        self.assertEqual(self.check(body_with()), [])

    def test_an_empty_body_fails(self):
        self.assertCode("PR-BODY-001", "   \n")

    def test_a_missing_section_fails(self):
        body = body_with().split("## Fixtures")[0] + "## Executed validation\n\n- ran\n"
        self.assertCode("PR-BODY-002", body)

    def test_a_section_left_as_the_template_fails(self):
        self.assertCode("PR-BODY-004", TEMPLATE)

    def test_an_empty_section_fails(self):
        self.assertCode("PR-BODY-003", body_with(fixtures="- "))

    def test_a_bare_answer_fails(self):
        for answer in ("n/a", "TBD", "see description", "no unapproved decisions"):
            self.assertCode("PR-BODY-005", body_with(visual_claims=answer))

    def test_a_bare_answer_entry_fails_beside_a_real_one(self):
        self.assertCode("PR-BODY-005", body_with(fixtures="- n/a\n- nothing added"))

    def test_a_test_proof_entry_without_a_runner_line_fails(self):
        proof = "- `test_an_empty_section_fails`: delete the body under `## Changes`"
        self.assertCode("PR-BODY-006", body_with(**{"test proof": proof}))

    def test_a_runner_line_whose_name_is_an_english_word_fails(self):
        self.assertCode("PR-BODY-006", body_with(**{"test proof": "- FAIL inspect the specific case"}))

    def test_prose_that_mentions_a_failure_is_not_runner_output(self):
        proof = "- the earlier draft failed to import `docs/spec.md`, so this line is prose, not runner output"
        self.assertCode("PR-BODY-006", body_with(**{"test proof": proof}))

    def test_runner_lines_from_each_runner_pass(self):
        for line in (
            "`FAIL: test_an_empty_section_fails`",
            "FAIL  src/features/catalog/DraftCatalog.test.tsx > disables the panel",
            "1 failed | 326 passed (327) `DraftCatalog.test.tsx`",
            "--- FAIL: PrBodyCheckTests (0.01s)",
            "not ok 1 - test_a_filled_body_passes",
            "\u00d7 `test_a_filled_body_passes`",
            "\u2717 `test_a_filled_body_passes`",
            "1) Tests\\Feature\\PrBodyCheckTests::test_a_filled_body_passes",
        ):
            self.assertEqual(self.check(body_with(**{"test proof": f"- one case, mutation at line 88\n  {line}"})), [], line)

    def test_a_table_of_test_proof_rows_is_one_entry_per_row(self):
        proof = (
            "| Test | Mutation | Runner output |\n"
            "| --- | --- | --- |\n"
            "| `test_a_filled_body_passes` | line 30 | `FAIL: test_a_filled_body_passes` |\n"
            "| `test_an_empty_body_fails` | line 34 | |\n"
        )
        self.assertCode("PR-BODY-006", body_with(**{"test proof": proof}))

    def test_a_table_header_and_its_rule_row_are_not_entries(self):
        proof = (
            "| Test | Mutation | Runner output |\n"
            "| --- | --- | --- |\n"
            "| `test_a_filled_body_passes` | line 30 | `FAIL: test_a_filled_body_passes` |\n"
        )
        self.assertEqual(self.check(body_with(**{"test proof": proof})), [])

    def test_the_index_keeps_only_test_shaped_names_and_long_descriptions(self):
        with tempfile.TemporaryDirectory() as temp:
            root = Path(temp)
            (root / "sample.test.ts").write_text(
                'it("packs", () => {});\nit("renders the whole panel for the owner", () => {});\nclass the stylesheet {}\nfunction test_a_thing() {}\n',
                encoding="utf-8",
            )
            names, paths, descriptions = gate.test_index(root)
        self.assertNotIn("the", names)
        self.assertIn("test_a_thing", names)
        self.assertNotIn("packs", descriptions)
        self.assertTrue(any("renders the whole panel" in description for description in descriptions))

    def test_a_backend_test_that_cannot_run_locally_may_say_not_run_against_a_real_check(self):
        entry = "- `test_a_filled_body_passes` NOT RUN locally: `Laravel (MySQL 8.4)` is its first execution"
        self.assertEqual(self.check(body_with(**{"test proof": entry})), [])
        self.assertCode("PR-BODY-006", body_with(**{"test proof": "- NOT RUN"}))
        self.assertCode("PR-BODY-006", body_with(**{"test proof": "- NOT RUN `A check that does not exist`"}))
        # The template replaces only the runner line: the test's name is still required, and it has to exist.
        self.assertCode("PR-BODY-012", body_with(**{"test proof": "- NOT RUN locally: `Laravel (MySQL 8.4)` is its first execution"}))
        self.assertCode("PR-BODY-012", body_with(**{"test proof": "- `test_that_does_not_exist` NOT RUN locally: `Laravel (MySQL 8.4)`"}))
        # A job is a check; an upload-artifact input is not.
        self.assertCode("PR-BODY-006", body_with(**{"test proof": "- `test_a_filled_body_passes` NOT RUN: see local-start"}))

    def test_a_runner_line_naming_a_test_the_tree_does_not_have_fails(self):
        self.assertCode("PR-BODY-012", body_with(**{"test proof": "- 1 failed, catalog_refactor"}))
        # A stopword must not be what resolves: the tree's own test files contain
        # "class the stylesheet" and similar, which once indexed "the", "in", "a".
        self.assertCode("PR-BODY-012", body_with(**{"test proof": "- 1 failed in the catalog_refactor"}))
        # The description below exists in IdentityPanel.test.tsx, so only the path check
        # can reject this line: a wrong path must not borrow another file's test name.
        self.assertCode("PR-BODY-012", body_with(**{"test proof": "- FAIL  src/features/catalog/Missing.test.tsx > disables a write under a stale proof instead of fencing it"}))

    def test_executed_validation_needs_a_command_and_a_result(self):
        self.assertCode("PR-BODY-013", body_with(**{"executed validation": "- done"}))
        self.assertCode("PR-BODY-013", body_with(**{"executed validation": "- the suite passed, 82 tests"}))
        self.assertEqual(self.check(body_with(**{"executed validation": "- `npm test` 74 passed"})), [])

    def test_the_head_sha_is_required_and_must_be_a_full_sha(self):
        self.assertIn("PR-BODY-010", "\n".join(gate.check(body_with(), [], TEMPLATE, "")))
        self.assertIn("PR-BODY-010", "\n".join(gate.check(body_with(), [], TEMPLATE, "abc123")))

    def test_a_template_bullet_left_in_the_decisions_section_is_not_a_record(self):
        decisions = (
            "- List every decision you made that the owner did not approve, and where each is recorded (file, delta record or PR comment), and state plainly that the owner has not approved them.\n"
            "- Nothing to declare."
        )
        self.assertCode("PR-BODY-008", body_with(**{"decisions made without owner approval": decisions}), ["backend/database/migrations/2026_12_14_000000_add_flag.php"])

    def test_no_new_tests_needs_the_existing_test_that_would_fail(self):
        proof = "no new tests, because `test_a_filled_body_passes` fails if the gate stops reading the template"
        self.assertEqual(self.check(body_with(**{"test proof": proof})), [])
        self.assertCode("PR-BODY-007", body_with(**{"test proof": "no new tests, because nothing changed in the gate"}))

    def test_no_new_tests_fails_when_the_diff_changes_a_test(self):
        proof = "no new tests, because `test_a_filled_body_passes` fails if the gate stops reading the template"
        self.assertCode("PR-BODY-011", body_with(**{"test proof": proof}), ["admin-web/src/features/catalog/DraftCatalog.test.tsx"])
        self.assertCode("PR-BODY-011", body_with(**{"test proof": proof}), ["scripts/architecture/test_pr_body_check.py"])

    def test_the_task_section_must_name_the_head_sha(self):
        self.assertCode("PR-BODY-010", body_with(**{"task and approved scope": "- T-12."}))

    def test_the_ci_result_section_must_name_the_head_sha(self):
        self.assertCode("PR-BODY-010", body_with(**{"ci result": "- Pending: will fill in after the run."}))

    def test_the_hollow_body_from_review_fails(self):
        body = (
            "## Task and approved scope\n\n- T-12.\n\n## Changes\n\n- Small refactor.\n\n## Fixtures\n\n"
            "- no fixtures, because the check reads two texts given on the command line.\n\n## Executed validation\n\n"
            "- done\n\n## Test proof\n\n- the earlier draft failed to import `docs/spec.md`, so this line is prose, not runner output\n\n"
            "## CI result\n\n- Pending: will fill in after the run.\n\n## Visual claims\n\n- No UI change.\n\n"
            "## Decisions made without owner approval\n\n- Checked contract rows, schema, state names, permissions and policy text; changed nothing.\n\n"
            "## Independent review\n\n- Review the diff.\n"
        )
        errors = "\n".join(self.check(body, ["admin-web/src/app/IdentityPanel.tsx"]))
        self.assertIn("PR-BODY-006", errors)
        self.assertIn("PR-BODY-010", errors)

    def test_a_contract_path_and_no_record_fails(self):
        body = body_with(**{"decisions made without owner approval": "- Nothing to declare."})
        self.assertCode("PR-BODY-008", body, ["docs/governance/approvals/AGENT_DECISION_DR-F02-MEDIA-001_2026-12-13.md"])
        self.assertEqual(self.check(body), [])

    def test_each_contract_path_is_matched(self):
        body = body_with(**{"decisions made without owner approval": "- No decisions were needed; everything followed the existing contract."})
        for path in (
            "docs/architecture/api-operation-index.json",
            "backend/database/migrations/2026_12_14_000000_add_flag.php",
            "docs/governance/approvals/AGENT_DECISION_DR-F02-PUBLISH-001_2026-12-13.md",
        ):
            self.assertCode("PR-BODY-008", body, [path])
        self.assertEqual(self.check(body, ["admin-web/src/app/IdentityPanel.tsx"]), [])

    def test_an_honest_listing_that_also_says_changed_none_passes(self):
        body = body_with(**{"decisions made without owner approval": "- One migration, recorded in `docs/governance/approvals/AGENT_DECISION_X.md`. The owner has not approved it; I changed none of the other contract rows."})
        self.assertEqual(self.check(body, ["backend/database/migrations/2026_12_14_000000_add_flag.php"]), [])

    def test_a_template_with_no_sections_fails_closed(self):
        self.assertIn("PR-BODY-009", "\n".join(self.check(body_with(), [], "no sections here")))

    def test_the_base_template_is_checked_too(self):
        # A head template that renames a section lets a body drop it; the base read is
        # what notices, so this passes head-only and fails base+head.
        head = TEMPLATE.replace("## Visual claims", "## Visual evidence")
        sections = dict(FILLED)
        sections["visual evidence"] = sections.pop("visual claims")
        body = "\n\n".join(f"## {heading.title()}\n\n{sections[heading.lower()]}" for heading in gate.parse_sections(head)) + "\n"
        self.assertEqual(self.check(body, template=head), [])
        self.assertCode("PR-BODY-002", body, template=head, base=TEMPLATE)
        self.assertEqual(self.check(body_with(), template=TEMPLATE, base=TEMPLATE), [])

    def test_a_template_that_grows_takes_effect_in_its_own_pull_request(self):
        head = TEMPLATE + "\n## Risk\n\n- What could go wrong and how it is contained.\n"
        body = body_with() + "\n## Risk\n\n- The gate reads prose it cannot verify; the PR says so.\n"
        self.assertEqual(self.check(body, template=head, base=TEMPLATE), [])
        self.assertCode("PR-BODY-002", body_with(), template=head, base=TEMPLATE)


if __name__ == "__main__":
    unittest.main()
