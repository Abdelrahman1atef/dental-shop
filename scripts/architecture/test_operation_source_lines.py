import json
import unittest

from scripts.architecture.sync_operation_source_lines import INDEX, row_lines, stale


class OperationSourceLineTests(unittest.TestCase):
    def test_every_index_row_points_at_the_line_it_sits_on(self):
        # A stale line reference sends a reader to the wrong row of the approved
        # document, and nothing else notices: the index still passes every check.
        index = json.loads(INDEX.read_text(encoding="utf-8"))
        drifted = stale(index, row_lines())
        self.assertEqual([], drifted, f"{len(drifted)} row(s) out of step; "
                         "run scripts/architecture/sync_operation_source_lines.py")


if __name__ == "__main__":
    unittest.main()
