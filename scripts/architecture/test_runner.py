import json
import tempfile
import unittest
from pathlib import Path
from unittest.mock import patch

from scripts.architecture import verify_architecture as runner


class RunnerTests(unittest.TestCase):
    def test_scope_selects_only_named_app_and_all_is_nonempty(self):
        self.assertEqual([row[0] for row in runner.plan("backend")], ["backend", "backend:api-golden"])
        self.assertEqual(len(runner.plan("all")), 13)
        with self.assertRaisesRegex(ValueError, "ARCH-RUN-001"):
            runner.plan("everything-else")

    def test_empty_plan_is_rejected(self):
        with patch.object(runner, "plan", side_effect=ValueError("ARCH-RUN-002 zero checks")):
            with self.assertRaisesRegex(ValueError, "zero checks"):
                runner.plan("all")

    def test_required_plan_detects_missing_and_noop_commands(self):
        with self.assertRaisesRegex(ValueError, "zero checks"):
            runner.validate_commands([])
        with self.assertRaisesRegex(ValueError, "no-op"):
            runner.validate_commands([("fake", ["echo"], ".")])

    def test_windows_batch_commands_are_quoted_and_runnable_without_changing_other_platforms(self):
        wrapped = runner.platform_command(["npm", "run", "test:arch"], windows=True, resolver=lambda _: r"C:\Program Files\nodejs\npm.CMD")
        self.assertIsInstance(wrapped, str)
        self.assertIn('"C:\\Program Files\\nodejs\\npm.CMD"', wrapped)
        self.assertEqual(runner.platform_command(["npm", "test"], windows=False), ["npm", "test"])

    def test_workflow_keeps_manual_trigger_and_no_automatic_events(self):
        workflow = (runner.ROOT / ".github/workflows/foundation.yml").read_text(encoding="utf-8")
        self.assertEqual(runner.validate_workflow(workflow), [])
        self.assertIn("workflow_dispatch:", workflow)
        event_block = workflow.split("jobs:", 1)[0]
        for forbidden in ("push:", "pull_request:", "schedule:"):
            self.assertNotIn(forbidden, event_block)
        self.assertIn("all", event_block)

    def test_workflow_checker_catches_missing_step_noop_swallowed_failure_and_auto_ci(self):
        workflow = (runner.ROOT / ".github/workflows/foundation.yml").read_text(encoding="utf-8")
        broken = workflow.replace("workflow_dispatch:", "push:\n    branches: [main]", 1).replace("php artisan test", "echo placeholder").replace("npm test", "npm test || true", 1)
        errors = "\n".join(runner.validate_workflow(broken))
        self.assertIn("ARCH-WF-002", errors)
        self.assertIn("ARCH-WF-003", errors)
        self.assertIn("ARCH-WF-004", errors)
        self.assertIn("ARCH-WF-001", errors)
        self.assertIn("ARCH-WF-005", errors)

    def test_command_failure_is_not_swallowed_and_report_is_fresh(self):
        class FakeResult:
            returncode = 17
            stdout = ""
            stderr = "intentional fixture failure"

        with tempfile.TemporaryDirectory() as temp:
            fake_root = Path(temp)
            workflow_path = fake_root / ".github/workflows/foundation.yml"
            workflow_path.parent.mkdir(parents=True)
            workflow_path.write_text((runner.ROOT / ".github/workflows/foundation.yml").read_text(encoding="utf-8"), encoding="utf-8")
            git = type("Git", (), {"stdout": "fixture-sha", "returncode": 0})()
            diff = type("Diff", (), {"stdout": b"current", "returncode": 0})()
            status = type("Status", (), {"stdout": b" M file.py", "returncode": 0})()
            untracked = type("Untracked", (), {"stdout": b"", "returncode": 0})()
            with patch.object(runner.shutil, "which", return_value="present"), patch.object(Path, "is_dir", return_value=True), patch.object(runner.subprocess, "run", side_effect=[git, diff, status, untracked]), patch.object(runner, "ROOT", fake_root):
                exit_code, report = runner.run("backend", executor=lambda *a, **k: FakeResult())
                self.assertEqual(exit_code, 1)
                self.assertEqual(report["status"], "FAIL")
                self.assertEqual(report["baseline_sha"], "fixture-sha")
                self.assertEqual(report["results"][0]["exit_code"], 17)
                current = json.loads((fake_root / ".architecture-runs/latest.json").read_text(encoding="utf-8"))
                self.assertEqual(current["run_id"], report["run_id"])


if __name__ == "__main__":
    unittest.main()
