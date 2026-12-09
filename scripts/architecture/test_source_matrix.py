import unittest
from pathlib import Path

from scripts.architecture.source_inventory import extract_rules, instruction_sources, trace


class SourceMatrixTests(unittest.TestCase):
    def test_matrix_covers_every_current_instruction_source_once(self):
        root = Path(__file__).resolve().parents[2]
        sources = instruction_sources(root)
        matrix = (root / "docs/architecture/architecture-test-matrix.md").read_text(encoding="utf-8")
        source_index = matrix.split("## Rule-level traceability", 1)[0]
        self.assertGreater(len(sources), 0)
        for source in sources:
            self.assertEqual(source_index.count(f"`{source}`"), 1, f"missing or duplicated source: {source}")
        self.assertIn(f"Instruction inventory: **{len(sources)}** sources;", matrix)

    def test_rule_level_ids_are_stable_unique_and_have_executable_or_explicit_manual_disposition(self):
        root = Path(__file__).resolve().parents[2]
        sources = instruction_sources(root)
        rules = [(source, item) for source in sources for item in extract_rules(root, source)]
        matrix = (root / "docs/architecture/architecture-test-matrix.md").read_text(encoding="utf-8")
        ids = [item[0] for _, item in rules]
        self.assertEqual(len(ids), len(set(ids)))
        self.assertGreater(len(ids), len(sources))
        for source, (rule_id, _, heading, statement) in rules:
            self.assertEqual(matrix.count(rule_id), 1, f"rule missing or duplicated: {rule_id} from {source}")
            _, disposition = trace(source, heading, statement)
            self.assertTrue(disposition.startswith(("Executable:", "Manual:", "Runtime/manual:")))
        self.assertIn("## Rule-level traceability", matrix)

    def test_rule_ids_do_not_depend_on_discovery_order(self):
        root = Path(__file__).resolve().parents[2]
        source = ".agents/rules/global/10-architecture-regression.md"
        first = {rule_id for rule_id, _, _, _ in extract_rules(root, source)}
        second = {rule_id for rule_id, _, _, _ in extract_rules(root, source)}
        self.assertEqual(first, second)


if __name__ == "__main__":
    unittest.main()
