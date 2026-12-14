import unittest

from decision_records import findings


class DecisionRecordTests(unittest.TestCase):
    def check(self, records, prose=None):
        return findings(records, {} if prose is None else prose)

    def test_a_record_that_names_an_operation_is_checked(self):
        violations, counts = self.check({"a.md": "F02-API-011 is extended"})
        self.assertEqual([], violations)
        self.assertEqual({"records": 1, "checked": 1, "excepted": 0}, counts)

    def test_a_prose_record_with_a_recorded_reason_is_excepted(self):
        violations, counts = self.check({"a.md": "the owner accepts one confirmation"}, {"a.md": "a prose decision"})
        self.assertEqual([], violations)
        self.assertEqual({"records": 1, "checked": 0, "excepted": 1}, counts)

    def test_a_prose_record_without_a_reason_fails(self):
        violations, _ = self.check({"a.md": "the owner accepts one confirmation"})
        self.assertEqual(1, len(violations))
        self.assertIn("a.md", violations[0])
        self.assertIn("no recorded reason", violations[0])

    def test_an_entry_with_no_record_fails(self):
        violations, _ = self.check({"a.md": "F02-API-011 is extended"}, {"gone.md": "a prose decision"})
        self.assertEqual(1, len(violations))
        self.assertIn("gone.md", violations[0])
        self.assertIn("not under docs/governance/approvals", violations[0])

    def test_an_entry_whose_record_names_operations_now_is_stale(self):
        violations, counts = self.check({"a.md": "F02-API-011 is extended"}, {"a.md": "a prose decision"})
        self.assertEqual(1, len(violations))
        self.assertIn("stale", violations[0])
        self.assertEqual(1, counts["checked"])

    def test_the_counts_never_add_the_two_together(self):
        _, counts = self.check(
            {"a.md": "F02-API-011 is extended", "b.md": "prose", "c.md": "prose"},
            {"b.md": "a reason", "c.md": "another reason"},
        )
        self.assertEqual({"records": 3, "checked": 1, "excepted": 2}, counts)


if __name__ == "__main__":
    unittest.main()
