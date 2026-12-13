import json
import sys
import unittest
from pathlib import Path

ROOT = Path(__file__).resolve().parents[2]
sys.path.insert(0, str(ROOT / "docs/audit"))

from source_lines import INDEX, stale  # noqa: E402


class OperationSourceLineTests(unittest.TestCase):
    def test_every_index_row_points_at_the_line_it_sits_on(self):
        # A stale line reference sends a reader to the wrong row of the approved
        # document or of the delta that declares the operation, and no other check
        # notices: the index still passes everything else.
        index = json.loads(INDEX.read_text(encoding="utf-8"))
        drifted = stale(index)
        self.assertEqual([], drifted, f"{len(drifted)} row(s) out of step; "
                         "run scripts/architecture/sync_operation_source_lines.py")


if __name__ == "__main__":
    unittest.main()
