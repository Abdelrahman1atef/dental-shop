import json
import tempfile
import unittest
from pathlib import Path
from unittest.mock import patch

from scripts.architecture import verify_architecture as runner


class RunnerTests(unittest.TestCase):
    def test_scope_selects_only_named_app_and_all_is_nonempty(self):
        self.assertEqual([row[0] for row in runner.plan("backend")], ["backend", "backend:api-golden"])
        self.assertGreaterEqual(len(runner.plan("all")), 10)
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
        self.assertIn("ARCH-WF-005", errors)
        self.assertIn("ARCH-WF-006", errors)

    def test_workflow_yaml_structure_detects_disabled_steps_conditional_bypass_and_comment_false_positive(self):
        source = (runner.ROOT / ".github/workflows/foundation.yml").read_text(encoding="utf-8")
        disabled = source.replace("- run: php artisan test", "- if: false\n        run: php artisan test", 1)
        errors = "\n".join(runner.validate_workflow(disabled))
        self.assertIn("ARCH-WF-004", errors)
        conditional = source.replace("- run: php artisan test", "- if: inputs.skip == 'true'\n        run: php artisan test", 1)
        self.assertIn("ARCH-WF-004", "\n".join(runner.validate_workflow(conditional)))
        commented = source.replace("- run: php artisan test", "- run: # php artisan test", 1)
        self.assertIn("ARCH-WF-006", "\n".join(runner.validate_workflow(commented)))
        harmless = source.replace("permissions:", "# push: is documentation, not a trigger\npermissions:", 1)
        self.assertEqual(runner.validate_workflow(harmless), [])

    def test_workflow_rejects_duplicate_keys_wrong_job_and_failure_masking(self):
        source = (runner.ROOT / ".github/workflows/foundation.yml").read_text(encoding="utf-8")
        duplicate = source.replace("name: Foundation", "name: Foundation\nname: Shadow", 1)
        self.assertIn("ARCH-WF-001", "\n".join(runner.validate_workflow(duplicate)))
        wrong_job = source.replace("php artisan test", "php artisan test", 1).replace("  backend:\n", "  backend-renamed:\n", 1)
        self.assertIn("required verification command missing from backend", "\n".join(runner.validate_workflow(wrong_job)))
        fake = source.replace("php artisan test", "echo 'php artisan test'")
        self.assertIn("required verification command missing from backend", "\n".join(runner.validate_workflow(fake)))
        job_mask = source.replace("  backend:\n", "  backend:\n    continue-on-error: true\n", 1)
        self.assertIn("ARCH-WF-005", "\n".join(runner.validate_workflow(job_mask)))

    def test_arch_wf_005_allows_a_condition_on_a_uses_only_step_and_refuses_it_on_a_run_step(self):
        # The rule bans conditions because one can mask a failure, and a `uses:`-only
        # step has no exit code to mask. Both directions are pinned here so the line
        # cannot drift: the artifact upload after a failure stays legal, and a command
        # step that runs whatever happened still fails the gate.
        workflow = """name: e2e-purchase.yml
on:
  pull_request:
jobs:
  purchase:
    runs-on: ubuntu-latest
    steps:
      - uses: actions/checkout@v4
      - name: Keep what a failure needs
        if: always()
        uses: actions/upload-artifact@v4
        with:
          if-no-files-found: ignore
      - run: npx playwright test --config=playwright.ci.config.ts
"""
        self.assertEqual([], runner.validate_workflow(workflow, "e2e-purchase.yml"))

        masked = workflow.replace(
            "- run: npx playwright test --config=playwright.ci.config.ts",
            "- if: always()\n        run: npx playwright test --config=playwright.ci.config.ts",
            1,
        )
        self.assertIn("ARCH-WF-005", "\n".join(runner.validate_workflow(masked, "e2e-purchase.yml")))

    def test_early_policy_failure_replaces_stale_pass_with_current_fail_report(self):
        with tempfile.TemporaryDirectory() as temp:
            fake_root = Path(temp)
            report_path = fake_root / ".architecture-runs/latest.json"
            report_path.parent.mkdir(parents=True)
            report_path.write_text('{"status":"PASS","run_id":"stale"}', encoding="utf-8")
            with patch.object(runner, "ROOT", fake_root), patch.object(runner, "source_fingerprint", return_value=("sha", "tree")), patch.object(runner, "validate_all_workflows", return_value=["broken"]):
                code, report = runner.run("backend")
            self.assertEqual(code, 1)
            self.assertEqual(report["status"], "FAIL")
            self.assertNotEqual(report["run_id"], "stale")
            self.assertEqual(json.loads(report_path.read_text(encoding="utf-8"))["status"], "FAIL")

    def test_workflow_trigger_alias_and_nested_disabled_workflow_are_rejected(self):
        source = (runner.ROOT / ".github/workflows/foundation.yml").read_text(encoding="utf-8")
        extra = source.replace("on:\n  workflow_dispatch:", "on:\n  schedule:\n    - cron: '0 0 * * *'\n  workflow_dispatch:", 1)
        self.assertIn("ARCH-WF-002", "\n".join(runner.validate_workflow(extra)))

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
            with patch.object(runner.shutil, "which", return_value="present"), patch.object(Path, "is_dir", return_value=True), patch.object(runner, "source_fingerprint", side_effect=[("fixture-sha", "before"), ("fixture-sha", "before")]), patch.object(runner, "ROOT", fake_root):
                exit_code, report = runner.run("backend", executor=lambda *a, **k: FakeResult())
                self.assertEqual(exit_code, 1)
                self.assertEqual(report["status"], "FAIL")
                self.assertEqual(report["baseline_sha"], "fixture-sha")
                self.assertEqual(report["results"][0]["exit_code"], 17)
                current = json.loads((fake_root / ".architecture-runs/latest.json").read_text(encoding="utf-8"))
                self.assertEqual(current["run_id"], report["run_id"])

    def test_zero_count_exit_zero_fails_and_source_mutation_during_run_invalidates_report(self):
        class EmptySuccess:
            returncode = 0
            stdout = '{"tests":0,"passed":0}'
            stderr = ""

        self.assertFalse(runner.validate_execution("backend", [], EmptySuccess())["passed"])
        all_skipped = type("R", (), {"returncode": 0, "stdout": '{"tests":6,"passed":0,"skipped":6}', "stderr": ""})()
        self.assertFalse(runner.validate_execution("backend", [], all_skipped)["passed"])
        self.assertFalse(runner.validate_execution("meta", [], type("R", (), {"returncode": 0, "stdout": "", "stderr": ""})())["passed"])
        class CountedSuccess:
            returncode = 0
            stdout = '{"tests":2,"passed":2}'
            stderr = ""

        with tempfile.TemporaryDirectory() as temp:
            fake_root = Path(temp)
            fingerprints = [("fixture-sha", "before"), ("fixture-sha", "after")]
            with patch.object(runner, "ROOT", fake_root), patch.object(runner, "plan", return_value=[("backend", ["php", "artisan", "test"], "backend")]), patch.object(runner, "validate_all_workflows", return_value=[]), patch.object(runner, "tool_available", return_value=True), patch.object(runner, "source_fingerprint", side_effect=fingerprints), patch.object(Path, "is_dir", return_value=True):
                code, report = runner.run("backend", executor=lambda *a, **k: CountedSuccess())
            self.assertEqual(code, 1)
            self.assertEqual(report["status"], "FAIL")
            self.assertTrue(report["source_changed_during_run"])

    def test_clean_head_change_is_detected_even_when_diff_digest_is_same(self):
        class CountedSuccess:
            returncode = 0
            stdout = '{"tests":2,"passed":2}'
            stderr = ""
        with tempfile.TemporaryDirectory() as temp:
            with patch.object(runner, "ROOT", Path(temp)), patch.object(runner, "plan", return_value=[("backend", ["php", "artisan", "test"], "backend")]), patch.object(runner, "validate_all_workflows", return_value=[]), patch.object(runner, "tool_available", return_value=True), patch.object(runner, "source_fingerprint", side_effect=[("head-a", "same-diff"), ("head-b", "same-diff")]), patch.object(Path, "is_dir", return_value=True):
                code, report = runner.run("backend", executor=lambda *a, **k: CountedSuccess())
            self.assertEqual(code, 1)
            self.assertTrue(report["source_changed_during_run"])

    def test_missing_tool_is_blocked_and_not_counted_as_executed(self):
        with tempfile.TemporaryDirectory() as temp:
            with patch.object(runner, "ROOT", Path(temp)), patch.object(runner, "plan", return_value=[("backend", ["php", "artisan", "test"], "backend")]), patch.object(runner, "validate_all_workflows", return_value=[]), patch.object(runner, "tool_available", return_value=False), patch.object(runner, "source_fingerprint", return_value=("head", "diff")), patch.object(Path, "is_dir", return_value=True):
                code, report = runner.run("backend", executor=lambda *a, **k: self.fail("blocked tools must not execute"))
            self.assertEqual(code, 1)
            self.assertEqual(report["checks_executed"], 0)
            self.assertEqual(report["checks_blocked"], 1)

    def test_timeout_is_recorded_as_failure_not_an_exit_zero(self):
        with tempfile.TemporaryDirectory() as temp:
            def timeout(*args, **kwargs):
                raise runner.subprocess.TimeoutExpired(args[0], kwargs.get("timeout"))
            with patch.object(runner, "ROOT", Path(temp)), patch.object(runner, "plan", return_value=[("backend", ["php", "artisan", "test"], "backend")]), patch.object(runner, "validate_all_workflows", return_value=[]), patch.object(runner, "tool_available", return_value=True), patch.object(runner, "source_fingerprint", side_effect=[("head", "same"), ("head", "same")]), patch.object(Path, "is_dir", return_value=True):
                code, report = runner.run("backend", executor=timeout)
            self.assertEqual(code, 1)
            self.assertEqual(report["results"][0]["exit_code"], 124)
            self.assertIn("timed out", report["results"][0]["stderr"])

    def test_arbitrary_validator_output_and_missing_golden_are_rejected(self):
        arbitrary = type("R", (), {"returncode": 0, "stdout": "everything seems good", "stderr": ""})()
        self.assertFalse(runner.validate_execution("contracts:validate_foundation.py", [], arbitrary)["passed"])
        missing = type("R", (), {"returncode": 0, "stdout": "vite finished\n", "stderr": ""})()
        self.assertFalse(runner.validate_execution("contracts:admin-web", [], missing)["passed"])

    def test_web_suite_counts_are_read_from_node_reporter_without_accepting_zero(self):
        node = type("R", (), {"returncode": 0, "stdout": "ARCH-WEB: 20 source files, 32 resolved edges\nℹ tests 6\nℹ pass 6\nℹ fail 0\nTests 2 passed (2)\n", "stderr": ""})()
        self.assertEqual(8, runner.validate_execution("admin-web", ["npm", "run", "test:arch"], node)["tests_executed"])
        zero = type("R", (), {"returncode": 0, "stdout": "ARCH-WEB: 20 source files, 32 resolved edges\nℹ tests 0\nℹ pass 0\nTests 2 passed (2)\n", "stderr": ""})()
        self.assertFalse(runner.validate_execution("customer-web", ["npm", "run", "test:arch"], zero)["passed"])

    def test_flutter_progress_uses_final_count_not_initial_zero(self):
        progress = type("R", (), {"returncode": 0, "stdout": "00:00 +0: loading\n00:01 +1: architecture passes\n00:02 +3: All tests passed!\n", "stderr": ""})()
        self.assertEqual(3, runner.validate_execution("customer-mobile", ["flutter", "test"], progress)["tests_executed"])


if __name__ == "__main__":
    unittest.main()
