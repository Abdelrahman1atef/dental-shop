"""Portable local-only architecture verification runner; never invokes CI or a browser."""
from __future__ import annotations

import argparse
import hashlib
import json
import os
import re
import shutil
import subprocess
import sys
from datetime import datetime, timezone
from pathlib import Path
from typing import Callable

ROOT = Path(__file__).resolve().parents[2]
SCOPES = ("all", "backend", "admin-web", "customer-web", "customer-mobile", "contracts", "meta")


def plan(scope: str) -> list[tuple[str, list[str], str]]:
    if scope not in SCOPES:
        raise ValueError(f"ARCH-RUN-001 unsupported scope: {scope}")
    commands: list[tuple[str, list[str], str]] = []
    selected = {
        "all": ["backend", "admin-web", "customer-web", "customer-mobile", "contracts", "meta"],
        "meta": ["meta"],
        "contracts": ["contracts"],
    }.get(scope, [scope])
    for item in selected:
        if item == "backend":
            commands.append((item, ["php", "artisan", "test", "--testsuite=Architecture"], "backend"))
            commands.append(("backend:api-golden", ["php", "artisan", "test", "tests/Feature/ApiExceptionTest.php"], "backend"))
        elif item in ("admin-web", "customer-web"):
            commands.append((item, ["npm", "run", "test:arch"], item))
        elif item == "customer-mobile":
            commands.append((item, ["flutter", "test", "--no-pub", "test/architecture"], item))
        elif item == "contracts":
            for script in ("validate_docs.py", "test_openapi_coverage.py", "validate_foundation.py"):
                commands.append((f"contracts:{script}", [sys.executable, f"docs/audit/{script}"], "."))
            commands.append(("contracts:backend", ["php", "artisan", "test", "tests/Feature/ApiExceptionTest.php"], "backend"))
            for app in ("admin-web", "customer-web"):
                commands.append((f"contracts:{app}", ["npm", "exec", "vitest", "run", "src/core/api/architecture_contract.test.ts"], app))
            commands.append(("contracts:customer-mobile", ["flutter", "test", "--no-pub", "test/architecture/api_error_golden_contract_test.dart"], "customer-mobile"))
        elif item == "meta":
            commands.append((item, [sys.executable, "-m", "unittest", "discover", "-s", "scripts/architecture", "-p", "test_*.py", "-v"], "."))
    if not commands:
        raise ValueError(f"ARCH-RUN-002 zero checks planned for {scope}")
    validate_commands(commands)
    return commands


def validate_commands(commands: list[tuple[str, list[str], str]]) -> None:
    if not commands:
        raise ValueError("ARCH-RUN-002 zero checks planned")
    for name, argv, _ in commands:
        joined = " ".join(argv).strip().lower()
        if not argv or not joined or joined in {"true", "echo", "exit 0", ":"}:
            raise ValueError(f"ARCH-RUN-003 no-op or empty verification command: {name}")


def platform_command(argv: list[str], windows: bool | None = None, resolver: Callable = shutil.which) -> list[str] | str:
    is_windows = os.name == "nt" if windows is None else windows
    resolved = resolver(argv[0])
    if is_windows and resolved and resolved.lower().endswith((".cmd", ".bat")):
        return subprocess.list2cmdline([resolved, *argv[1:]])
    return argv


def validate_workflow(text: str) -> list[str]:
    errors = []
    header = text.split("jobs:", 1)[0]
    if "workflow_dispatch:" not in header:
        errors.append("ARCH-WF-001 manual workflow_dispatch is required")
    for event in ("push:", "pull_request:", "schedule:"):
        if event in header:
            errors.append(f"ARCH-WF-002 automatic trigger is not authorized: {event}")
    for required in ("php artisan test", "npm test", "validate_foundation.py", "test_openapi_coverage.py"):
        if required not in text:
            errors.append(f"ARCH-WF-003 required verification step missing: {required}")
    if "continue-on-error: true" in text or "|| true" in text:
        errors.append("ARCH-WF-004 verification failure is swallowed")
    if re.search(r"(?m)^\s*(?:-\s*)?(?:run:\s*)?(?:echo\b|true\s*$|:\s*$)", text):
        errors.append("ARCH-WF-005 no-op workflow command")
    return errors


def run(scope: str, executor: Callable = subprocess.run) -> tuple[int, dict]:
    workflow_errors = validate_workflow((ROOT / ".github/workflows/foundation.yml").read_text(encoding="utf-8"))
    if workflow_errors:
        raise RuntimeError("\n".join(workflow_errors))
    commands = plan(scope)
    results = []
    for name, argv, cwd in commands:
        print(f"RUNNING {name}", flush=True)
        workdir = ROOT / cwd
        exe = argv[0]
        available = shutil.which(exe) is not None or (os.name == "nt" and shutil.which(exe + ".cmd") is not None)
        if not workdir.is_dir() or not available:
            result = {"name": name, "command": argv, "cwd": str(workdir), "status": "BLOCKED", "exit_code": None, "reason": "required root or tool unavailable"}
            results.append(result)
            print(f"BLOCKED {name}: required root or tool unavailable", flush=True)
            continue
        command = platform_command(argv)
        completed = executor(command, cwd=workdir, text=True, capture_output=True, check=False, shell=isinstance(command, str))
        results.append({"name": name, "command": command, "logical_command": argv, "cwd": str(workdir), "status": "PASS" if completed.returncode == 0 else "FAIL", "exit_code": completed.returncode, "stdout": completed.stdout[-12000:], "stderr": completed.stderr[-12000:]})
        print(f"{'PASS' if completed.returncode == 0 else 'FAIL'} {name} exit={completed.returncode}", flush=True)
    sha = subprocess.run(["git", "rev-parse", "HEAD"], cwd=ROOT, text=True, capture_output=True, check=False).stdout.strip()
    diff = subprocess.run(["git", "diff", "--binary", "HEAD"], cwd=ROOT, capture_output=True, check=False).stdout
    status = subprocess.run(["git", "status", "--porcelain"], cwd=ROOT, capture_output=True, check=False).stdout
    untracked = subprocess.run(["git", "ls-files", "--others", "--exclude-standard"], cwd=ROOT, capture_output=True, check=False).stdout.decode("utf-8", errors="replace").splitlines()
    tree_hash = hashlib.sha256()
    tree_hash.update(diff)
    tree_hash.update(status)
    for relative in sorted(p for p in untracked if not p.replace("\\", "/").startswith("storage/")):
        candidate = (ROOT / relative).resolve()
        if candidate.is_file() and candidate.is_relative_to(ROOT):
            tree_hash.update(relative.encode("utf-8"))
            tree_hash.update(candidate.read_bytes())
    fingerprint = tree_hash.hexdigest()
    overall = "PASS" if results and all(result["status"] == "PASS" for result in results) else "FAIL"
    report = {"run_id": datetime.now(timezone.utc).isoformat(), "baseline_sha": sha, "working_diff_sha256": fingerprint, "scope": scope, "status": overall, "checks_planned": len(commands), "checks_executed": sum(result["exit_code"] is not None for result in results), "results": results}
    report_dir = ROOT / ".architecture-runs"
    report_dir.mkdir(exist_ok=True)
    (report_dir / "latest.json").write_text(json.dumps(report, indent=2) + "\n", encoding="utf-8")
    return (0 if overall == "PASS" else 1), report


def main() -> int:
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument("--scope", required=True, choices=SCOPES)
    args = parser.parse_args()
    exit_code, report = run(args.scope)
    for item in report["results"]:
        print(f"{item['status']:7} {item['name']} exit={item['exit_code']}")
        if item.get("reason"):
            print(f"        {item['reason']}")
        if item.get("stderr") and item["status"] != "PASS":
            print(item["stderr"])
    print(f"{report['status']}: {report['checks_executed']}/{report['checks_planned']} checks; report .architecture-runs/latest.json")
    return exit_code


if __name__ == "__main__":
    raise SystemExit(main())
