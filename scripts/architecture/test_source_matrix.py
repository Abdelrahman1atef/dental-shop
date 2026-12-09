import unittest
from pathlib import Path

from scripts.architecture.source_inventory import instruction_sources


class SourceMatrixTests(unittest.TestCase):
    def test_matrix_covers_every_current_instruction_source_once(self):
        root = Path(__file__).resolve().parents[2]
        sources = instruction_sources(root)
        matrix = (root / "docs/architecture/architecture-test-matrix.md").read_text(encoding="utf-8")
        self.assertGreater(len(sources), 0)
        for source in sources:
            self.assertEqual(matrix.count(f"`{source}`"), 1, f"missing or duplicated source: {source}")
        self.assertIn(f"**{len(sources)}** instruction sources", matrix)


if __name__ == "__main__":
    unittest.main()
