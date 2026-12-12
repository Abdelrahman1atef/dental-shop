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
import time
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


def parse_workflow(text: str) -> tuple[dict, list[str]]:
    try:
        import yaml
        class UniqueLoader(yaml.BaseLoader):
            pass
        def construct_mapping(loader, node, deep=False):
            mapping = {}
            for key_node, value_node in node.value:
                key = loader.construct_object(key_node, deep=deep)
                if key in mapping:
                    raise ValueError(f"duplicate YAML key: {key}")
                mapping[key] = loader.construct_object(value_node, deep=deep)
            return mapping
        UniqueLoader.add_constructor(yaml.resolver.BaseResolver.DEFAULT_MAPPING_TAG, construct_mapping)
        document = yaml.load(text, Loader=UniqueLoader)
    except Exception as error:  # Structural parser is mandatory, never fall back to grep.
        return {}, [f"ARCH-WF-001 YAML parse/tool failure: {error}"]
    if not isinstance(document, dict):
        return {}, ["ARCH-WF-001 workflow root must be a mapping"]
    return document, []


def validate_workflow(text: str) -> list[str]:
    """Validate the intentionally manual, whole-repository Foundation workflow."""
    document, errors = parse_workflow(text)
    if errors:
        return errors
    return validate_foundation_document(document)


def validate_foundation_document(document: dict) -> list[str]:
    errors: list[str] = []
    triggers = document.get("on", {})
    if not isinstance(triggers, dict) or set(triggers) != {"workflow_dispatch"}:
        errors.append("ARCH-WF-002 Foundation must remain manual workflow_dispatch only")
    jobs = document.get("jobs")
    if not isinstance(jobs, dict) or not jobs:
        return errors + ["ARCH-WF-003 workflow must define jobs"]
    scope_choices = {"all", "backend", "web", "contracts"}
    inputs = ((triggers.get("workflow_dispatch") or {}).get("inputs") or {}) if isinstance(triggers, dict) else {}
    scope = inputs.get("scope") if isinstance(inputs, dict) else None
    choices = ((scope or {}).get("options") or []) if isinstance(scope, dict) else []
    if set(choices) != scope_choices or len(choices) != len(scope_choices):
        errors.append("ARCH-WF-003 dispatch scope options do not match the supported foundation scopes")
    required_by_job = {
        "backend": ("php artisan test",),
        "web": ("npm test",),
        "contracts": ("python docs/audit/validate_foundation.py", "python docs/audit/test_openapi_coverage.py"),
    }
    seen_required = {name: set() for name in required_by_job}
    for job_name, job in jobs.items():
        if not isinstance(job, dict):
            errors.append(f"ARCH-WF-003 job {job_name} must be a mapping")
            continue
        condition = str(job.get("if", "")).strip()
        if condition and not valid_scope_condition(condition, scope_choices):
            errors.append(f"ARCH-WF-004 job {job_name} has an unauthorized conditional bypass")
        if str(job.get("continue-on-error", "")).strip().lower() in {"true", "${{ true }}"}:
            errors.append(f"ARCH-WF-005 job {job_name} swallows failures")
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
            if step.get("if") and re.search(r"failure\(\)|always\(\)|cancelled\(\)|\|\|\s*true", str(step.get("if")), re.I):
                errors.append(f"ARCH-WF-005 job {job_name} step {number} condition may mask failure")
            command = step.get("run")
            if command is not None:
                command = str(command)
                active = "\n".join(line for line in command.splitlines() if not line.lstrip().startswith(("#", "<!--")))
                if not active.strip() or no_op_command(active):
                    errors.append(f"ARCH-WF-006 job {job_name} step {number} has a commented, empty or no-op command")
                if swallowed_failure(active):
                    errors.append(f"ARCH-WF-005 job {job_name} step {number} can swallow command failure")
                if job_name in required_by_job:
                    for expected in required_by_job[job_name]:
                        if re.search(rf"(?m)^\s*(?:[A-Z_][A-Z0-9_]*=\S+\s+)*{re.escape(expected)}\b", active):
                            seen_required[job_name].add(expected)
    for job_name, expected_commands in required_by_job.items():
        for expected in expected_commands:
            if expected not in seen_required[job_name]:
                errors.append(f"ARCH-WF-003 required verification command missing from {job_name}: {expected}")
    errors.extend(validate_job_integrity(jobs))
    return errors


def validate_job_integrity(jobs: object) -> list[str]:
    errors: list[str] = []
    if not isinstance(jobs, dict):
        return ["ARCH-WF-003 workflow must define jobs"]
    for job_name, job in jobs.items():
        if not isinstance(job, dict):
            errors.append(f"ARCH-WF-003 job {job_name} must be a mapping")
            continue
        condition = str(job.get("if", "")).strip()
        if condition and not valid_scope_condition(condition, {"all", "backend", "web", "contracts"}):
            errors.append(f"ARCH-WF-004 job {job_name} has an unauthorized conditional bypass")
        if str(job.get("continue-on-error", "")).strip().lower() in {"true", "$" + "{{ true }}"}:
            errors.append(f"ARCH-WF-005 job {job_name} swallows failures")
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
            if step.get("if") and re.search(r"failure\(\)|always\(\)|cancelled\(\)|\|\|\s*true", str(step.get("if")), re.I):
                errors.append(f"ARCH-WF-005 job {job_name} step {number} condition may mask failure")
            command = step.get("run")
            if command is not None:
                active = "\n".join(line for line in str(command).splitlines() if not line.lstrip().startswith(("#", "<!--")))
                if not active.strip() or no_op_command(active):
                    errors.append(f"ARCH-WF-006 job {job_name} step {number} has a commented, empty or no-op command")
                if swallowed_failure(active):
                    errors.append(f"ARCH-WF-005 job {job_name} step {number} can swallow command failure")
    return errors


def _run_commands(job: dict) -> list[str]:
    return [str(step.get("run", "")) for step in job.get("steps", []) if isinstance(step, dict)]


def _has_command(commands: list[str], expected: str) -> bool:
    return any(re.search(rf"(?m)^\s*(?:[A-Z_][A-Z0-9_]*=\S+\s+)*{re.escape(expected)}(?:\s|$)", command) for command in commands)


def validate_area_workflow(text: str, area: str) -> list[str]:
    document, errors = parse_workflow(text)
    if errors:
        return errors
    profile = CI_PROFILES.get(area)
    if profile is None:
        return [f"ARCH-WF-001 unsupported automatic CI area: {area}"]
    triggers = document.get("on")
    if not isinstance(triggers, dict) or set(triggers) != {"push", "pull_request", "workflow_dispatch"}:
        errors.append(f"ARCH-WF-002 {area} CI must define push, pull_request and workflow_dispatch")
        triggers = triggers if isinstance(triggers, dict) else {}
    for event in ("push", "pull_request"):
        block = triggers.get(event)
        paths = block.get("paths") if isinstance(block, dict) else None
        branches = block.get("branches") if isinstance(block, dict) else None
        if not isinstance(block, dict) or set(block) != {"branches", "paths"} or branches != ["**"] or not isinstance(paths, list) or set(paths) != set(profile["paths"]) or len(paths) != len(profile["paths"]):
            errors.append(f"ARCH-WF-003 {area} {event} path filter must be exactly {profile['paths']}; unrelated areas must not trigger")
    dispatch = triggers.get("workflow_dispatch")
    if dispatch not in ({}, None, ""):
        errors.append(f"ARCH-WF-003 {area} manual dispatch must not widen scope with arbitrary inputs")
    jobs = document.get("jobs")
    if not isinstance(jobs, dict):
        return errors + [f"ARCH-WF-003 {area} workflow must define jobs"]
    expected_job_commands = profile["jobs"] if "jobs" in profile else {profile["job"]: profile["commands"]}
    if set(jobs) != set(expected_job_commands):
        errors.append(f"ARCH-WF-003 {area} workflow jobs must be exactly {sorted(expected_job_commands)}")
    errors.extend(validate_job_integrity(jobs))
    commands: list[str] = []
    for job_name, expected_commands in expected_job_commands.items():
        job = jobs.get(job_name)
        if not isinstance(job, dict):
            continue
        job_commands = _run_commands(job)
        commands.extend(job_commands)
        directory = profile.get("job_directories", {}).get(job_name)
        if directory is None and job_name == profile.get("job"):
            directory = profile.get("directory")
        if directory is not None:
            defaults = job.get("defaults", {}).get("run", {}) if isinstance(job.get("defaults"), dict) else {}
            if defaults.get("working-directory") != directory:
                errors.append(f"ARCH-WF-003 {area} job {job_name} working directory must be {directory}")
        for expected in expected_commands:
            if not _has_command(job_commands, expected):
                errors.append(f"ARCH-WF-003 required verification command missing from {area}/{job_name}: {expected}")
    joined = "\n".join(commands).lower()
    for forbidden in profile["forbidden"]:
        if forbidden in joined:
            errors.append(f"ARCH-WF-003 {area} workflow invokes unrelated or out-of-scope work: {forbidden}")
    job = jobs.get(profile.get("job"), {})
    if not isinstance(job, dict):
        job = {}
    if area == "backend":
        versions = [step.get("with", {}).get("php-version") for candidate in jobs.values() if isinstance(candidate, dict) for step in candidate.get("steps", []) if isinstance(step, dict) and "setup-php" in str(step.get("uses", "")) and isinstance(step.get("with"), dict)]
        if not versions or any(version != profile["php_version"] for version in versions):
            errors.append(f"ARCH-WF-004 backend CI PHP version must be {profile['php_version']} to match composer.json")
    elif area in {"admin-web", "customer-web"}:
        versions = [step.get("with", {}).get("node-version") for step in job.get("steps", []) if isinstance(step, dict) and "setup-node" in str(step.get("uses", "")) and isinstance(step.get("with"), dict)]
        if versions != [profile["node_version"]]:
            errors.append(f"ARCH-WF-004 {area} Node version must be {profile['node_version']} to match package.json")
        if not any("npm@" + profile["npm_version"] in command for command in commands):
            errors.append(f"ARCH-WF-004 {area} must pin npm@{profile['npm_version']}")
    elif area == "customer-mobile":
        versions = [step.get("with", {}).get("flutter-version") for step in job.get("steps", []) if isinstance(step, dict) and "flutter-action" in str(step.get("uses", "")) and isinstance(step.get("with"), dict)]
        if versions != [profile["flutter_version"]]:
            errors.append(f"ARCH-WF-004 Mobile Flutter version must be {profile['flutter_version']} to match pubspec.yaml")
    elif area == "meta":
        python_versions = [step.get("with", {}).get("python-version") for step in job.get("steps", []) if isinstance(step, dict) and isinstance(step.get("with"), dict)]
        if profile["python_version"] not in python_versions:
            errors.append(f"ARCH-WF-004 meta workflow Python version must be {profile['python_version']}")
    return errors


CI_PROFILES = {
    "backend": {
        "file": "ci-backend.yml", "job": "backend", "directory": "backend", "php_version": "8.3",
        "paths": ["backend/**", "compose.foundation.yml", ".github/workflows/ci-backend.yml"],
        "jobs": {
            "backend": ["composer install", "vendor/bin/pint --test", "composer test"],
            "mysql": ["php artisan migrate --force --no-interaction", "php artisan test --filter"],
            "contracts": ["python docs/audit/validate_foundation.py", "python docs/audit/test_openapi_coverage.py"],
        },
        "job_directories": {"backend": "backend", "mysql": "backend"},
        "forbidden": ["npm ", "flutter "],
    },
    "admin-web": {
        "file": "ci-admin-web.yml", "job": "admin-web", "directory": "admin-web", "node_version": "24.12.0", "npm_version": "11.8.0",
        "paths": ["admin-web/**", "tools/architecture/**", ".github/workflows/ci-admin-web.yml"],
        "commands": ["npm ci", "npm run lint", "npm run format:check", "npm run typecheck", "npm test", "npm run build"],
        "forbidden": ["customer-web/", "npm run test:e2e", "playwright", "flutter ", "composer "],
    },
    "customer-web": {
        "file": "ci-customer-web.yml", "job": "customer-web", "directory": "customer-web", "node_version": "24.12.0", "npm_version": "11.8.0",
        "paths": ["customer-web/**", "tools/architecture/**"],
        "commands": ["npm ci", "npm run lint", "npm run format:check", "npm run typecheck", "npm test", "npm run build"],
        "forbidden": ["admin-web/", "npm run test:e2e", "playwright", "flutter ", "composer "],
    },
    "customer-mobile": {
        "file": "ci-mobile.yml", "job": "mobile", "directory": "customer-mobile", "flutter_version": "3.47.0",
        "paths": ["customer-mobile/**"],
        "commands": ["flutter pub get", "flutter analyze --no-fatal-infos", "flutter test"],
        "forbidden": ["flutter build", "npm ", "composer ", "customer-web/", "admin-web/"],
    },
    "meta": {
        "file": "ci-meta.yml", "job": "meta", "directory": ".", "python_version": "3.10",
        "paths": [".agents/rules/global/**", ".agents/workflows/**", "AGENTS.md", "STANDARDS.md", "scripts/architecture/**", ".github/workflows/**", "docs/**"],
        "commands": ["python scripts/architecture/verify_architecture.py --scope meta", "python docs/audit/validate_foundation.py", "python docs/audit/test_openapi_coverage.py", "python -m openapi_spec_validator docs/architecture/openapi-draft.json"],
        "forbidden": ["php ", "npm ", "flutter ", "playwright"],
    },
}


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


def validate_runtime_pins(root: Path) -> list[str]:
    errors: list[str] = []
    try:
        composer = json.loads((root / "backend/composer.json").read_text(encoding="utf-8"))
        php_constraint = composer["require"]["php"]
        if not str(php_constraint).startswith("^8.3") or CI_PROFILES["backend"]["php_version"] != "8.3":
            errors.append(f"ARCH-WF-004 backend PHP pin {CI_PROFILES['backend']['php_version']} does not satisfy composer constraint {php_constraint}")
    except (OSError, KeyError, TypeError, json.JSONDecodeError) as error:
        errors.append(f"ARCH-WF-004 cannot verify backend PHP requirement: {error}")
    for area in ("admin-web", "customer-web"):
        try:
            manifest = json.loads((root / area / "package.json").read_text(encoding="utf-8"))
            constraint = manifest.get("engines", {}).get("node")
            pinned = CI_PROFILES[area]["node_version"]
            if not constraint or not re.fullmatch(r"24(?:\.x|\.0)?", str(constraint)) or not pinned.startswith("24."):
                errors.append(f"ARCH-WF-004 {area} Node pin {pinned} does not satisfy package constraint {constraint}")
        except (OSError, TypeError, json.JSONDecodeError) as error:
            errors.append(f"ARCH-WF-004 cannot verify {area} Node requirement: {error}")
    try:
        import yaml
        class BaseLoader(yaml.BaseLoader):
            pass
        lock = yaml.load((root / "customer-mobile/pubspec.lock").read_text(encoding="utf-8"), Loader=BaseLoader)
        constraint = lock.get("sdks", {}).get("flutter")
        match = re.fullmatch(r">=([0-9.]+)(?:\s+<([0-9.]+))?", str(constraint or ""))
        pinned = tuple(int(value) for value in CI_PROFILES["customer-mobile"]["flutter_version"].split("."))
        if not match or pinned < tuple(int(value) for value in match.group(1).split(".")) or (match.group(2) and pinned >= tuple(int(value) for value in match.group(2).split("."))):
            errors.append(f"ARCH-WF-004 Flutter pin {CI_PROFILES['customer-mobile']['flutter_version']} does not satisfy pubspec.lock Flutter SDK constraint {constraint}")
    except (OSError, AttributeError, TypeError, ValueError) as error:
        errors.append(f"ARCH-WF-004 cannot verify Flutter SDK requirement: {error}")
    return errors


def validate_all_workflows(root: Path) -> list[str]:
    files = sorted((root / ".github/workflows").glob("*.y*ml"))
    if not files:
        return ["ARCH-WF-001 no workflow files discovered"]
    expected = {"foundation.yml": "foundation", **{profile["file"]: area for area, profile in CI_PROFILES.items()}}
    actual_names = {file.name for file in files}
    failures = [f"ARCH-WF-001 missing workflow: {name}" for name in sorted(set(expected) - actual_names)]
    failures.extend(f"ARCH-WF-001 unexpected workflow: {name}" for name in sorted(actual_names - set(expected)))
    for file in files:
        area = expected.get(file.name)
        if area is None:
            continue
        text = file.read_text(encoding="utf-8")
        errors = validate_workflow(text) if area == "foundation" else validate_area_workflow(text, area)
        failures.extend(f"{file.relative_to(root)}: {error}" for error in errors)
    failures.extend(validate_runtime_pins(root))
    return failures


def run(scope: str, executor: Callable = subprocess.run) -> tuple[int, dict]:
    report_dir = ROOT / ".architecture-runs"
    report_dir.mkdir(exist_ok=True)
    report_path = report_dir / "latest.json"
    started = datetime.now(timezone.utc).isoformat()
    baseline_sha, before = "unknown", "unknown"
    results = []
    commands = []
    write_report(report_path, {"run_id": started, "baseline_sha": baseline_sha, "scope": scope, "status": "RUNNING", "checks_planned": 0, "checks_executed": 0, "results": []})
    try:
        baseline_sha, before = source_fingerprint(ROOT)
        commands = plan(scope)
        write_report(report_path, {"run_id": started, "baseline_sha": baseline_sha, "scope": scope, "status": "RUNNING", "checks_planned": len(commands), "checks_executed": 0, "results": []})
        workflow_errors = validate_all_workflows(ROOT)
        if workflow_errors:
            raise RuntimeError("\n".join(workflow_errors))
    except Exception as error:
        report = {"run_id": started, "baseline_sha": baseline_sha, "scope": scope, "status": "FAIL", "checks_planned": len(commands), "checks_executed": 0, "results": [], "reason": str(error)}
        write_report(report_path, report)
        return 1, report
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
        try:
            completed = executor(command, cwd=workdir, text=True, encoding="utf-8", errors="replace", capture_output=True, check=False, shell=isinstance(command, str), timeout=900)
        except subprocess.TimeoutExpired as error:
            completed = subprocess.CompletedProcess(command, 124, error.stdout or "", (error.stderr or "") + "\nverification command timed out after 900 seconds")
        except (OSError, FileNotFoundError) as error:
            result = {"name": name, "command": argv, "cwd": str(workdir), "status": "BLOCKED", "exit_code": None, "reason": f"cannot execute required tool: {error}"}
            results.append(result)
            continue
        check = validate_execution(name, argv, completed)
        result_status = "PASS" if completed.returncode == 0 and check["passed"] else "FAIL"
        results.append({"name": name, "command": command, "logical_command": argv, "cwd": str(workdir), "status": result_status, "exit_code": completed.returncode, **check, "stdout": completed.stdout[-12000:], "stderr": completed.stderr[-12000:]})
        print(f"{result_status} {name} exit={completed.returncode}", flush=True)
        write_report(report_path, {"run_id": started, "baseline_sha": baseline_sha, "scope": scope, "status": "RUNNING", "checks_planned": len(commands), "checks_executed": sum(1 for item in results if item["status"] != "BLOCKED"), "results": results})
    try:
        sha, after = source_fingerprint(ROOT)
    except Exception as error:
        sha, after = "unavailable", "unavailable"
        results.append({"name": "source-fingerprint:after", "status": "FAIL", "exit_code": None, "reason": str(error)})
    changed_during = (baseline_sha, before) != (sha, after)
    executed = sum(1 for result in results if result["status"] != "BLOCKED")
    overall = "PASS" if results and len(results) == len(commands) and executed == len(commands) and all(result["status"] == "PASS" for result in results) and not changed_during else ("BLOCKED" if executed == 0 else "FAIL")
    report = {"run_id": started, "baseline_sha": baseline_sha, "post_run_sha": sha, "working_diff_sha256": before, "post_run_diff_sha256": after, "source_changed_during_run": changed_during, "scope": scope, "status": overall, "checks_planned": len(commands), "checks_executed": executed, "checks_blocked": len(commands) - executed, "results": results}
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
        passed_match = re.search(r'"passed"\s*:\s*(\d+)', output)
        skipped_match = re.search(r'"skipped"\s*:\s*(\d+)', output)
        if passed_match and int(passed_match.group(1)) <= 0:
            return {"passed": False, "tests_executed": 0, "validation": "no passed PHPUnit tests"}
        if skipped_match and int(skipped_match.group(1)) >= count:
            return {"passed": False, "tests_executed": 0, "validation": "all PHPUnit tests skipped"}
    elif name in {"admin-web", "customer-web"}:
        match = re.search(r"(?:# tests|ℹ tests)\s+(\d+)", output)
        if not match:
            return {"passed": False, "tests_executed": 0, "validation": "missing Node test count"}
        node_count = int(match.group(1))
        node_pass = re.search(r"(?:# pass|ℹ pass)\s+(\d+)", output)
        node_fail = re.search(r"(?:# fail|ℹ fail)\s+(\d+)", output)
        golden = re.search(r"Tests\s+(\d+) passed", output)
        source = re.search(r"ARCH-WEB:\s+(\d+) source files, (\d+) resolved edges", output)
        if not node_pass or int(node_pass.group(1)) <= 0 or (node_fail and int(node_fail.group(1)) != 0) or not golden or int(golden.group(1)) <= 0 or not source or int(source.group(1)) <= 0:
            return {"passed": False, "tests_executed": 0, "validation": "web architecture source scan, checker tests, or API golden tests missing/empty"}
        count = node_count + int(golden.group(1))
    elif name.startswith("contracts:admin-web") or name.startswith("contracts:customer-web"):
        match = re.search(r"Tests\s+(\d+) passed", output)
        if not match:
            return {"passed": False, "tests_executed": 0, "validation": "missing Vitest test count"}
        count = int(match.group(1))
    elif name.startswith("contracts:validate_docs.py"):
        try:
            payload = json.loads(output)
        except json.JSONDecodeError:
            return {"passed": False, "tests_executed": 0, "validation": "docs validator did not emit structured JSON"}
        if not isinstance(payload, dict) or payload.get("broken_navigation_links") != [] or payload.get("field_attribute_mismatches") != []:
            return {"passed": False, "tests_executed": 0, "validation": "docs validator reported broken navigation or source mismatches"}
        count = 1
    elif name.startswith("contracts:validate_foundation.py"):
        if not re.search(r"(?m)^PASS: \d+ source operations, \d+ requirements and rules, \d+ test references", output):
            return {"passed": False, "tests_executed": 0, "validation": "foundation validator missing its structured PASS count"}
        count = 1
    elif name.startswith("contracts:test_openapi_coverage.py"):
        match = re.search(r"Ran (\d+) tests? in [\d.]+s\s+OK", output)
        if not match or int(match.group(1)) <= 0:
            return {"passed": False, "tests_executed": 0, "validation": "OpenAPI coverage suite missing a positive unittest summary"}
        count = int(match.group(1))
    elif name == "customer-mobile":
        matches = re.findall(r"\+(\d+)\s*:", output)
        if matches:
            count = max(int(value) for value in matches)
            if not re.search(r"All tests passed", output) and not re.search(r"\b\d+ tests?, \d+ passed", output):
                return {"passed": False, "tests_executed": 0, "validation": "Flutter test completion summary missing"}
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
        passed = re.search(r"(?m)^OK\s*$", output)
        if not passed:
            return {"passed": False, "tests_executed": 0, "validation": "unittest completion count mismatch"}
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
