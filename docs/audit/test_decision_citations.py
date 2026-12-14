import unittest

from decision_citations import findings


def record(operation, guards):
    return {"operationId": operation, "guardsAndTraceability": guards}


class DecisionCitationTests(unittest.TestCase):
    def check(self, records, decisions=None, approvals=None):
        approvals = approvals or {}
        # An approvals record is one of the decision documents, so it is declared too.
        return findings(records, decisions if decisions is not None else dict(approvals), approvals)

    def test_a_row_citing_nothing_is_not_checked(self):
        violations, unchecked, without = self.check([record("F02-API-001", "FR-CAT-001; PERM-01")])
        self.assertEqual((violations, unchecked, without), ([], [], 1))

    def test_a_citation_that_declares_nowhere_fails(self):
        violations, _, _ = self.check([record("F02-API-001", "DR-MADE-UP-001")], {"docs/development/x.md": "DR-OTHER-001"})
        self.assertEqual(1, len(violations))
        self.assertIn("DR-MADE-UP-001", violations[0])
        self.assertIn("no document", violations[0])

    def test_a_citation_recorded_elsewhere_than_approvals_passes(self):
        violations, unchecked, _ = self.check(
            [record("F02-API-001", "DR-F02-DRAFT-002")],
            {"docs/development/F02_DRAFT_CATALOG_DESIGN_PROPOSED.md": "DR-F02-DRAFT-002 authorizes F02-API-001"},
        )
        self.assertEqual((violations, unchecked), ([], []))

    def test_a_record_that_names_the_row_passes(self):
        violations, _, _ = self.check(
            [record("F02-API-011", "DR-F02-GROUP-FILTER-001")],
            {"docs/governance/approvals/AGENT_DECISION_DR-F02-GROUP-FILTER-001_2026-12-14.md": "F02-API-011 is extended"},
            {"AGENT_DECISION_DR-F02-GROUP-FILTER-001_2026-12-14.md": "F02-API-011 is extended"},
        )
        self.assertEqual([], violations)

    def test_a_record_that_names_only_a_neighbour_fails(self):
        # The realistic case: a decision id copied from the row above and never edited.
        violations, _, _ = self.check(
            [record("F02-API-012", "DR-F02-MEDIA-001")],
            {"docs/governance/approvals/AGENT_DECISION_DR-F02-MEDIA-001_2026-12-13.md": "F02-API-024 attaches media"},
            {"AGENT_DECISION_DR-F02-MEDIA-001_2026-12-13.md": "F02-API-024 attaches media"},
        )
        self.assertEqual(1, len(violations))
        self.assertIn("F02-API-012", violations[0])
        self.assertIn("F02-API-024", violations[0])

    def test_another_records_operations_do_not_rescue_a_citation(self):
        # Only the record that carries the cited id speaks for it; a neighbouring record that
        # happens to name this row must not make a wrong citation look resolved.
        violations, _, _ = self.check(
            [record("F02-API-012", "DR-F02-MEDIA-001")],
            approvals={
                "AGENT_DECISION_DR-F02-MEDIA-001_2026-12-13.md": "F02-API-024 attaches media",
                "AGENT_DECISION_DR-OTHER-001_2026-12-13.md": "F02-API-012 is something else",
            },
        )
        self.assertEqual(1, len(violations))
        self.assertIn("F02-API-024", violations[0])

    def test_a_cross_reference_to_the_operation_the_row_points_at_passes(self):
        violations, _, _ = self.check(
            [record("F06-API-008", "F06-API-009 lifts a hold under DR-F06-UNBLOCK-001")],
            {"docs/governance/approvals/AGENT_DECISION_DR-F06-UNBLOCK-001_2026-12-14.md": "F06-API-009 lifts a hold"},
            {"AGENT_DECISION_DR-F06-UNBLOCK-001_2026-12-14.md": "F06-API-009 lifts a hold"},
        )
        self.assertEqual([], violations)

    def test_a_record_naming_no_operation_is_reported_not_passed(self):
        violations, unchecked, _ = self.check(
            [record("F03-API-008", "DR-GAP14-COD-001")],
            {"docs/governance/approvals/Dental_Pilot_Decision_DR-GAP14-COD-001_2026-11-22.md": "the owner accepts one confirmation"},
            {"Dental_Pilot_Decision_DR-GAP14-COD-001_2026-11-22.md": "the owner accepts one confirmation"},
        )
        self.assertEqual([], violations)
        self.assertEqual(1, len(unchecked))
        self.assertIn("F03-API-008", unchecked[0])


if __name__ == "__main__":
    unittest.main()
