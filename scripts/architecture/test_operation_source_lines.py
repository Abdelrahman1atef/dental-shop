import json
import sys
import unittest
from unittest import mock
from pathlib import Path

ROOT = Path(__file__).resolve().parents[2]
sys.path.insert(0, str(ROOT / "docs/audit"))

from source_lines import (  # noqa: E402
    INDEX,
    UNCHECKED_DELTAS,
    contract_drift,
    contract_rows,
    contract_rows_in,
    deltas_without_contract_table,
    rows_missing_from_delta,
    stale,
    unreferenced,
)


class OperationSourceLineTests(unittest.TestCase):
    def test_every_index_row_points_at_the_line_it_sits_on(self):
        # A stale line reference sends a reader to the wrong row of the approved
        # document or of the delta that declares the operation, and no other check
        # notices: the index still passes everything else.
        index = json.loads(INDEX.read_text(encoding="utf-8"))
        drifted = stale(index)
        self.assertEqual([], drifted, f"{len(drifted)} row(s) out of step; "
                         "run scripts/architecture/sync_operation_source_lines.py")


    def test_a_controlled_row_its_delta_does_not_state_is_reported(self):
        # The check has to fail on a row that drifts, or it proves nothing: this
        # path is not in that delta, and the real one is.
        delta = "development/F03_SEQUENCE_06_MANUAL_PAYMENT_PROPOSED.md"
        wrong = {"operations": [{"operationId": "F14-API-043", "method": "PATCH",
            "path": "/admin/prices/not-the-seeded-one", "controlledSource": delta}]}
        self.assertEqual([("F14-API-043", "PATCH", "/admin/prices/not-the-seeded-one")], unreferenced(wrong))

        right = {"operations": [{"operationId": "F14-API-043", "method": "PATCH",
            "path": "/admin/prices/seed", "controlledSource": delta}]}
        self.assertEqual([], unreferenced(right))


    def test_an_index_row_that_contradicts_its_delta_table_is_reported(self):
        # The check that would have caught a stale request text merging quietly: the
        # delta states the contract, and the index has to agree with it.
        delta = "development/F03_SEQUENCE_06_MANUAL_PAYMENT_PROPOSED.md"
        agreed = {"operations": [{"operationId": "F14-API-043", "method": "PATCH", "path": "/admin/prices/seed",
            "request": "`{sku_id:id,price:money,reason:s200}`", "response": "`SeedPrice` — 200",
            "controlledSource": delta}]}
        self.assertEqual([], contract_drift(agreed))

        drifted = {"operations": [{"operationId": "F14-API-043", "method": "PATCH", "path": "/admin/prices/seed",
            "request": "`{sku_id:decimal,price:money,reason:s200}`", "response": "`SeedPrice` — 200",
            "controlledSource": delta}]}
        self.assertEqual([("F14-API-043", "request", "`{sku_id:decimal,price:money,reason:s200}`",
            "`{sku_id:id,price:money,reason:s200}`")], contract_drift(drifted))

        wrong_path = {"operations": [{"operationId": "F14-API-043", "method": "PATCH", "path": "/admin/prices/seed-price",
            "request": "`{sku_id:id,price:money,reason:s200}`", "response": "`SeedPrice` — 200",
            "controlledSource": delta}]}
        self.assertEqual([("F14-API-043", "path", "/admin/prices/seed-price", "/admin/prices/seed")],
            contract_drift(wrong_path))


    def test_a_pipe_inside_a_cell_stays_inside_it(self):
        # The escaped pipe is the reason this parser exists in the shape it does. Read
        # as a separator, F14-API-042's request cell became six cells and the row was
        # dropped without a word, which is exactly how a drifting row passed.
        delta = "development/F03_SEQUENCE_06_MANUAL_PAYMENT_PROPOSED.md"
        rows = contract_rows(delta)
        self.assertEqual(12, len(rows), "every row of the F03 contract table must be read")
        # The property, not the sentence: the cell arrives whole and carries every
        # alternative plus its one closing clause. Pinning the literal made every
        # correct edit to this row (a fourth variant, say) redden a gate that is
        # supposed to be about the parser, so the assertion stays on what the parser
        # promises and leaves the row's wording to the row.
        request = rows["F14-API-042"]["request"]
        self.assertTrue(request.startswith("`{"), request)
        for alternative in ("payment_option", "refund_policy", "content:", "popular:"):
            self.assertIn(alternative, request)
        self.assertRegex(request, r"never more$")

    def test_a_contract_row_that_cannot_be_read_stops_the_run(self):
        # A row the parser cannot read is a broken document, not a row to skip: skipping
        # is how a table reports eleven rows out of twelve and calls itself green.
        six_cells = (
            "| Operation | Method | Path | Request | Response |\n"
            "| --- | --- | --- | --- | --- |\n"
            "| `F99-API-001` | POST | /x | `{a:b | c:d}` | `Thing` — 200 |\n"
        )
        with self.assertRaises(ValueError) as raised:
            contract_rows_in(six_cells, "development/TEST.md")
        self.assertIn("6 cells", str(raised.exception))
        self.assertIn("development/TEST.md:3", str(raised.exception))

        no_boundary = (
            "| Operation | Method | Path | Request | Response |\n"
            "| --- | --- | --- | --- | --- |\n"
            "| `F99-API-001` | POST | /x | `{a:b}` | `Thing` — 200\n"
        )
        with self.assertRaises(ValueError) as raised:
            contract_rows_in(no_boundary, "development/TEST.md")
        self.assertIn("cell boundary", str(raised.exception))

    def test_a_controlled_row_its_delta_forgets_fails(self):
        # The delta has a table, so deltas_without_contract_table is satisfied, but the row
        # this index entry points at is not in it and contract_drift skips it silently.
        index = {"operations": [
            {"operationId": "F99-API-001", "method": "GET", "path": "/x", "request": "`{}`",
             "response": "`X` — 200", "controlledSource": "development/F99.md"},
        ]}
        with mock.patch("source_lines.contract_rows", return_value={}):
            self.assertEqual(rows_missing_from_delta(index), ["F99-API-001"])
        with mock.patch("source_lines.contract_rows", return_value={"F99-API-001": {"method": "GET"}}):
            self.assertEqual(rows_missing_from_delta(index), [])

    def test_the_deltas_without_a_contract_table_are_pinned(self):
        # The list is the deltas still stating their contract in prose, and it is empty now
        # that the last one has a table. Pinned, a new delta without a table fails instead of
        # joining it quietly, and a table added to one on the list has to be removed in the
        # same commit, so the count can only fall.
        index = json.loads(INDEX.read_text(encoding="utf-8"))
        self.assertEqual(sorted(UNCHECKED_DELTAS), deltas_without_contract_table(index))
        self.assertEqual(0, len(UNCHECKED_DELTAS), 'every delta states its contract in a table now')


if __name__ == "__main__":
    unittest.main()
