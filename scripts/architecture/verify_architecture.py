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
import tempfile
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
            commands.append((item, ["flutter", "test", "--no-pub", "--reporter", "expanded", "test/architecture"], item))
        elif item == "contracts":
            for script in ("validate_docs.py", "test_openapi_coverage.py", "validate_foundation.py"):
                commands.append((f"contracts:{script}", [sys.executable, f"docs/audit/{script}"], "."))
            commands.append(("contracts:backend", ["php", "artisan", "test", "tests/Feature/ApiExceptionTest.php"], "backend"))
            for app in ("admin-web", "customer-web"):
                commands.append((f"contracts:{app}", ["npm", "exec", "vitest", "run", "src/core/api/architecture_contract.test.ts"], app))
            commands.append(("contracts:customer-mobile", ["flutter", "test", "--no-pub", "--reporter", "expanded", "test/architecture/api_error_golden_contract_test.dart"], "customer-mobile"))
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
    try:
        import yaml
        document = yaml.load(text, Loader=yaml.BaseLoader)
    except Exception as error:  # Structural parser is mandatory, never fall back to grep.
        return [f"ARCH-WF-001 YAML parse/tool failure: {error}"]
    errors: list[str] = []
    if not isinstance(document, dict):
        return ["ARCH-WF-001 workflow root must be a mapping"]
    triggers = document.get("on", {})
    if not isinstance(triggers, dict) or set(triggers) != {"workflow_dispatch"}:
        errors.append("ARCH-WF-002 only manual workflow_dispatch is authorized")
    jobs = document.get("jobs")
    if not isinstance(jobs, dict) or not jobs:
        return errors + ["ARCH-WF-003 workflow must define jobs"]
    required = ("php artisan test", "npm test", "validate_foundation.py", "test_openapi_coverage.py")
    commands: list[str] = []
    scope_choices = {"all", "backend", "web", "contracts"}
    for job_name, job in jobs.items():
        if not isinstance(job, dict):
            errors.append(f"ARCH-WF-003 job {job_name} must be a mapping")
            continue
        condition = str(job.get("if", "")).strip()
        if condition and not valid_scope_condition(condition, scope_choices):
            errors.append(f"ARCH-WF-004 job {job_name} has an unauthorized conditional bypass")
        steps = job.get("steps")
        if not isinstance(steps, list) or not steps:
            errors.append(f"ARCH-WF-003 job {job_name} has no steps")
            continue
        for number, step in enumerate(steps, 1):
            if not isinstance(step, dict):
                errors.append(f"ARCH-WF-003 job {job_name} step {number} must be a mapping")
                continue
            if is_disabled(step.get("if")):
                errors.append(f"ARCH-WF-004 job {job_name} step {number} is disabled")
            elif step.get("if") and step.get("run"):
                errors.append(f"ARCH-WF-004 job {job_name} step {number} conditionally bypasses a command")
            if str(step.get("continue-on-error", "")).lower() == "true":
                errors.append(f"ARCH-WF-005 job {job_name} step {number} swallows command failure")
            command = step.get("run")
            if command is not None:
                command = str(command)
                if not command.strip() or no_op_command(command):
                    errors.append(f"ARCH-WF-006 job {job_name} step {number} has a commented, empty or no-op command")
                if swallowed_failure(command):
                    errors.append(f"ARCH-WF-005 job {job_name} step {number} can swallow command failure")
                commands.append(command)
    flattened = "\n".join(commands)
    for expected in required:
        if expected not in flattened:
            errors.append(f"ARCH-WF-003 required verification command missing: {expected}")
    return errors


def valid_scope_condition(condition: str, scopes: set[str]) -> bool:
    normalized = re.sub(r"\s+", " ", condition).strip().strip("${{ }}")
    terms = [term.strip() for term in normalized.split("||")]
    if not terms:
        return False
    for term in terms:
        match = re.fullmatch(r"inputs\.scope\s*==\s*['\"]([a-z-]+)['\"]", term)
        if not match or match.group(1) not in scopes:
            return False
    return True


def is_disabled(condition: object) -> bool:
    if condition is None:
        return False
    value = str(condition).strip().lower()
    return value in {"false", "${{ false }}", "!true", "${{ !true }}"}


def no_op_command(command: str) -> bool:
    normalized = re.sub(r"(?m)#.*$", "", command).strip().lower()
    return normalized in {"", "true", "echo", "exit 0", ":"} or bool(re.fullmatch(r"(?:true|:|echo\s+['\"]?[^\n]*)", normalized))


def swallowed_failure(command: str) -> bool:
    active = re.sub(r"(?m)#.*$", "", command).lower()
    return bool(re.search(r"\|\|\s*(?:true|:|exit\s+0)\b|;\s*(?:true|exit\s+0)\b|continue-on-error", active))


def validate_all_workflows(root: Path) -> list[str]:
    files = sorted((root / ".github/workflows").glob("*.y*ml"))
    if not files:
        return ["ARCH-WF-001 no workflow files discovered"]
    failures = []
    for file in files:
        failures.extend(f"{file.relative_to(root)}: {error}" for error in validate_workflow(file.read_text(encoding="utf-8")))
    return failures


def run(scope: str, executor: Callable = subprocess.run) -> tuple[int, dict]:
    workflow_errors = validate_all_workflows(ROOT)
    if workflow_errors:
        raise RuntimeError("\n".join(workflow_errors))
    commands = plan(scope)
    results = []
    report_dir = ROOT / ".architecture-runs"
    report_dir.mkdir(exist_ok=True)
    report_path = report_dir / "latest.json"
    if report_path.exists():
        report_path.unlink()
    baseline_sha, before = source_fingerprint(ROOT)
    started = datetime.now(timezone.utc).isoformat()
    write_report(report_path, {"run_id": started, "baseline_sha": baseline_sha, "scope": scope, "status": "RUNNING", "checks_planned": len(commands), "checks_executed": 0, "results": []})
    for name, argv, cwd in commands:
        print(f"RUNNING {name}", flush=True)
        workdir = ROOT / cwd
        exe = argv[0]
        available = tool_available(exe)
        if not workdir.is_dir() or not available:
            result = {"name": name, "command": argv, "cwd": str(workdir), "status": "BLOCKED", "exit_code": None, "reason": "required root or tool unavailable"}
            results.append(result)
            print(f"BLOCKED {name}: required root or tool unavailable", flush=True)
            continue
        command = platform_command(argv)
        completed = executor(command, cwd=workdir, text=True, encoding="utf-8", errors="replace", capture_output=True, check=False, shell=isinstance(command, str))
        check = validate_execution(name, argv, completed)
        result_status = "PASS" if completed.returncode == 0 and check["passed"] else "FAIL"
        results.append({"name": name, "command": command, "logical_command": argv, "cwd": str(workdir), "status": result_status, "exit_code": completed.returncode, **check, "stdout": completed.stdout[-12000:], "stderr": completed.stderr[-12000:]})
        print(f"{result_status} {name} exit={completed.returncode}", flush=True)
        write_report(report_path, {"run_id": started, "baseline_sha": baseline_sha, "scope": scope, "status": "RUNNING", "checks_planned": len(commands), "checks_executed": len(results), "results": results})
    sha, after = source_fingerprint(ROOT)
    changed_during = before != after
    overall = "PASS" if results and len(results) == len(commands) and all(result["status"] == "PASS" for result in results) and not changed_during else "FAIL"
    report = {"run_id": started, "baseline_sha": baseline_sha, "working_diff_sha256": before, "post_run_diff_sha256": after, "source_changed_during_run": changed_during, "scope": scope, "status": overall, "checks_planned": len(commands), "checks_executed": len(results), "results": results}
    write_report(report_path, report)
    return (0 if overall == "PASS" else 1), report


def write_report(path: Path, report: dict) -> None:
    with tempfile.NamedTemporaryFile("w", encoding="utf-8", dir=path.parent, delete=False) as handle:
        json.dump(report, handle, indent=2)
        handle.write("\n")
        temporary = Path(handle.name)
    temporary.replace(path)


def source_fingerprint(root: Path) -> tuple[str, str]:
    sha_result = subprocess.run(["git", "rev-parse", "HEAD"], cwd=root, text=True, capture_output=True, check=False)
    if sha_result.returncode:
        raise RuntimeError("ARCH-RUN-004 cannot determine baseline SHA")
    diff_result = subprocess.run(["git", "diff", "--binary", "HEAD"], cwd=root, capture_output=True, check=False)
    staged_result = subprocess.run(["git", "diff", "--cached", "--binary", "HEAD"], cwd=root, capture_output=True, check=False)
    status_result = subprocess.run(["git", "status", "--porcelain"], cwd=root, capture_output=True, check=False)
    untracked_result = subprocess.run(["git", "ls-files", "--others", "--exclude-standard"], cwd=root, capture_output=True, check=False)
    if any(result.returncode for result in (diff_result, staged_result, status_result, untracked_result)):
        raise RuntimeError("ARCH-RUN-004 failed to fingerprint working tree")
    digest = hashlib.sha256(diff_result.stdout + staged_result.stdout + status_result.stdout)
    paths = untracked_result.stdout.decode("utf-8", errors="replace").splitlines()
    for relative in sorted(p for p in paths if not p.replace("\\", "/").startswith("storage/")):
        candidate = (root / relative).resolve()
        if candidate.is_file() and candidate.is_relative_to(root):
            digest.update(relative.encode("utf-8"))
            digest.update(candidate.read_bytes())
    return sha_result.stdout.strip(), digest.hexdigest()


def tool_available(name: str) -> bool:
    if shutil.which(name) or (os.name == "nt" and shutil.which(name + ".cmd")):
        return True
    if name == "npm" and os.name == "nt":
        return shutil.which("npm.CMD") is not None
    return False


def validate_execution(name: str, argv: list[str], result: subprocess.CompletedProcess) -> dict:
    output = (result.stdout or "") + "\n" + (result.stderr or "")
    if result.returncode != 0:
        return {"passed": False, "tests_executed": 0, "validation": "nonzero exit"}
    count = None
    if name.startswith("backend") or name == "contracts:backend":
        match = re.search(r'"tests"\s*:\s*(\d+)', output)
        if not match:
            return {"passed": False, "tests_executed": 0, "validation": "missing PHPUnit test count"}
        count = int(match.group(1))
    elif name in {"admin-web", "customer-web"}:
        match = re.search(r"(?:# tests|ℹ tests)\s+(\d+)", output)
        if not match:
            return {"passed": False, "tests_executed": 0, "validation": "missing Node test count"}
        count = int(match.group(1))
    elif name.startswith("contracts:admin-web") or name.startswith("contracts:customer-web"):
        match = re.search(r"Tests\s+(\d+) passed", output)
        if not match:
            return {"passed": False, "tests_executed": 0, "validation": "missing Vitest test count"}
        count = int(match.group(1))
    elif name == "customer-mobile":
        matches = re.findall(r"\+(\d+)\s*:", output)
        if matches:
            count = max(int(value) for value in matches)
        elif "All tests passed" in output:
            match = re.search(r"Executed\s+(\d+)\s+tests?", output)
            if not match:
                return {"passed": False, "tests_executed": 0, "validation": "missing Flutter test count"}
            count = int(match.group(1))
        else:
            return {"passed": False, "tests_executed": 0, "validation": "missing Flutter test count"}
    elif name == "meta":
        match = re.search(r"Ran\s+(\d+) tests?", output)
        if not match:
            return {"passed": False, "tests_executed": 0, "validation": "missing unittest count"}
        count = int(match.group(1))
    else:
        if not output.strip():
            return {"passed": False, "tests_executed": 0, "validation": "empty successful output"}
        count = 1
    return {"passed": count > 0, "tests_executed": count, "validation": "nonzero verified execution count" if count else "zero tests executed"}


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
