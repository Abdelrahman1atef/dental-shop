import unittest

from decision_citations import findings


def record(operation, guards):
    return {"operationId": operation, "guardsAndTraceability": guards}


class DecisionCitationTests(unittest.TestCase):
    def check(self, records, decisions=None, approvals=None, exceptions=None):
        approvals = approvals or {}
        # An approvals record is one of the decision documents, so it is declared too.
        return findings(records, decisions if decisions is not None else dict(approvals), approvals,
                        {} if exceptions is None else exceptions)

    def test_a_row_citing_nothing_is_not_checked(self):
        violations, counts = self.check([record("F02-API-001", "FR-CAT-001; PERM-01")])
        self.assertEqual([], violations)
        self.assertEqual(1, counts["rows_without"])
        self.assertEqual(0, counts["citations"])

    def test_a_citation_that_declares_nowhere_fails(self):
        violations, _ = self.check([record("F02-API-001", "DR-MADE-UP-001")], {"docs/governance/authority.md": "DR-OTHER-001"})
        self.assertEqual(1, len(violations))
        self.assertIn("DR-MADE-UP-001", violations[0])
        self.assertIn("does not declare", violations[0])

    def test_a_truncated_id_does_not_resolve_to_a_longer_one(self):
        violations, _ = self.check(
            [record("F02-API-001", "DR-F02-CATALOG")],
            {"docs/governance/approvals/AGENT_DECISION_DR-F02-CATALOG-001_2026-12-13.md": "F02-API-001 is listed"},
            {"AGENT_DECISION_DR-F02-CATALOG-001_2026-12-13.md": "F02-API-001 is listed"},
        )
        self.assertEqual(1, len(violations))
        self.assertIn("does not declare", violations[0])

    def test_a_citation_declared_only_by_the_register_is_counted_not_checked(self):
        violations, counts = self.check(
            [record("F02-API-001", "DR-F02-DRAFT-002")],
            {"docs/governance/authority.md": "DR-F02-DRAFT-002 is recorded"},
        )
        self.assertEqual([], violations)
        self.assertEqual(1, counts["declared_only"])

    def test_a_record_that_names_the_row_passes(self):
        violations, counts = self.check(
            [record("F02-API-011", "DR-F02-GROUP-FILTER-001")],
            {"docs/governance/approvals/AGENT_DECISION_DR-F02-GROUP-FILTER-001_2026-12-14.md": "F02-API-011 is extended"},
            {"AGENT_DECISION_DR-F02-GROUP-FILTER-001_2026-12-14.md": "F02-API-011 is extended"},
        )
        self.assertEqual([], violations)
        self.assertEqual(1, counts["cross_checked"])

    def test_a_record_that_names_only_a_neighbour_fails(self):
        # The realistic case: a decision id copied from the row above and never edited.
        violations, _ = self.check(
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
        violations, _ = self.check(
            [record("F02-API-012", "DR-F02-MEDIA-001")],
            approvals={
                "AGENT_DECISION_DR-F02-MEDIA-001_2026-12-13.md": "F02-API-024 attaches media",
                "AGENT_DECISION_DR-OTHER-001_2026-12-13.md": "F02-API-012 is something else",
            },
        )
        self.assertEqual(1, len(violations))
        self.assertIn("F02-API-024", violations[0])

    def test_a_pointer_in_the_clause_that_carries_the_decision_passes(self):
        violations, counts = self.check(
            [record("F06-API-008", "F06-007 stays required; F06-API-009 lifts a hold under DR-F06-UNBLOCK-001; D-F06-HOLD-01")],
            {"docs/governance/approvals/AGENT_DECISION_DR-F06-UNBLOCK-001_2026-12-14.md": "F06-API-009 lifts a hold"},
            {"AGENT_DECISION_DR-F06-UNBLOCK-001_2026-12-14.md": "F06-API-009 lifts a hold"},
        )
        self.assertEqual([], violations)
        self.assertEqual(1, counts["cross_references"])

    def test_a_passing_mention_elsewhere_in_the_row_is_not_a_pointer(self):
        # The reviewer's false pass: the row mentions a neighbouring operation, but the clause
        # that carries the decision names nothing.
        violations, _ = self.check(
            [record("F06-API-008", "returns the same shape as F06-API-001; DR-F06-UNBLOCK-001")],
            {"docs/governance/approvals/AGENT_DECISION_DR-F06-UNBLOCK-001_2026-12-14.md": "F06-API-001 is extended"},
            {"AGENT_DECISION_DR-F06-UNBLOCK-001_2026-12-14.md": "F06-API-001 is extended"},
        )
        self.assertEqual(1, len(violations))
        self.assertIn("points at one in the clause", violations[0])

    def test_a_record_naming_no_operation_needs_a_recorded_exception(self):
        approvals = {"Dental_Pilot_Decision_DR-GAP14-COD-001_2026-11-22.md": "the owner accepts one confirmation"}
        violations, counts = self.check([record("F03-API-008", "DR-GAP14-COD-001")], approvals=approvals,
                                        exceptions={("F03-API-008", "DR-GAP14-COD-001"): "the owner's COD decision"})
        self.assertEqual([], violations)
        self.assertEqual(1, counts["recorded_exceptions"])

        violations, _ = self.check([record("F04-API-020", "DR-GAP14-COD-001")], approvals=approvals,
                                   exceptions={("F03-API-008", "DR-GAP14-COD-001"): "the owner's COD decision"})
        self.assertTrue(any("no recorded exception covers" in violation for violation in violations), violations)

    def test_an_exception_no_row_cites_any_more_is_a_finding(self):
        violations, _ = self.check(
            [record("F04-API-020", "FR-ORD-001")],
            {"docs/governance/approvals/Dental_Pilot_Decision_DR-GAP14-COD-001_2026-11-22.md": "the owner accepts one confirmation"},
            exceptions={("F03-API-008", "DR-GAP14-COD-001"): "the owner's COD decision"},
        )
        self.assertEqual(1, len(violations))
        self.assertIn("no row cites it any more", violations[0])


if __name__ == "__main__":
    unittest.main()
