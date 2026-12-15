import unittest
from pathlib import Path

from scripts.architecture.check_document_type_literals import (
    ROOT,
    check,
    declared_types,
    findings_in,
)

DECLARED = {"dispatch_handover", "expense_evidence"}


class LiteralScanTests(unittest.TestCase):
    def test_a_literal_compared_on_the_left_fails(self):
        # Declared set without this type: the comparison names something no list carries.
        text = "abort_unless((string) $stage->document_type !== 'dispatch_handover', 422);"
        self.assertEqual(
            findings_in(text, {"expense_evidence"}, "A.php"),
            ["A.php:1 compares document_type to 'dispatch_handover'"],
        )

    def test_a_literal_compared_on_the_right_fails(self):
        text = "if ('expense_evidance' === (string) $row->document_type) {"
        self.assertEqual(
            findings_in(text, DECLARED, "A.php"),
            ["A.php:1 compares document_type to 'expense_evidance'"],
        )

    def test_a_declared_literal_passes_while_the_constant_lands(self):
        # The check allows a literal that is declared, so it can land before every
        # consumer reads a constant: the property it enforces is membership, not style.
        text = "$ok = (string) $evidence->document_type === 'expense_evidence';"
        self.assertEqual(findings_in(text, DECLARED, "A.php"), [])

    def test_a_sql_predicate_is_matched_because_an_equals_search_misses_it(self):
        text = "->where('document_type', 'payment_qr')->first();"
        self.assertEqual(
            findings_in(text, DECLARED, "A.php"),
            ["A.php:1 filters document_type by 'payment_qr'"],
        )
        qualified = "->where('evidence.document_type', 'po_line_source')"
        self.assertEqual(
            findings_in(qualified, DECLARED, "A.php"),
            ["A.php:1 filters evidence.document_type by 'po_line_source'"],
        )

    def test_a_parameter_or_a_row_compared_to_a_row_is_not_a_finding(self):
        # Bound to whatever arrived: the declared side is what the loops already cover.
        for text in (
            "$stage->document_type === $row->document_type",
            "$evidence->document_type === $type",
            "$stage->document_type === $fingerprint['document_type']",
        ):
            self.assertEqual(findings_in(text, DECLARED, "A.php"), [], text)

    def test_the_declared_set_is_read_from_the_two_lists_themselves(self):
        declared = declared_types(ROOT)
        # Both lists, and the constant one of them now uses instead of a literal.
        self.assertIn("expense_evidence", declared)
        self.assertIn("dispatch_handover", declared)
        self.assertIn("landed_cost_document", declared)

    def test_no_production_comparison_names_a_type_no_list_declares(self):
        found = check(ROOT)
        self.assertEqual(found, [], "\n".join(found))


class RepositoryTests(unittest.TestCase):
    def test_the_scanner_reads_the_real_tree_rather_than_a_sample(self):
        files = list(Path(ROOT, "backend/app").rglob("*.php"))
        self.assertGreater(len(files), 50)
