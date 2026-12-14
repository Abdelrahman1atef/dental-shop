"""Build deterministic instruction and rule-level architecture traceability."""
from __future__ import annotations

import hashlib
import re
from pathlib import Path

AGENT_ROOTS = [
    ".agents/rules", ".agents/skills", ".agents/workflows",
    "customer-mobile/.agents/rules", "customer-mobile/.agents/skills", "customer-mobile/.agents/workflows",
]


def instruction_sources(root: Path) -> list[str]:
    found = {candidate for candidate in ("AGENTS.md", "backend/AGENTS.md", "admin-web/AGENTS.md", "customer-web/AGENTS.md") if (root / candidate).is_file()}
    for folder in AGENT_ROOTS:
        directory = root / folder
        if directory.exists():
            found.update(p.relative_to(root).as_posix() for p in directory.rglob("*.md") if p.is_file())
    return sorted(found)


def source_kind(path: str) -> str:
    if path.endswith("AGENTS.md"):
        return "Scoped instructions"
    if "/rules/" in path:
        return "Normative rule"
    if "/skills/" in path:
        return "Task skill"
    return "Workflow"


def stable_id(prefix: str, value: str) -> str:
    return f"{prefix}-{hashlib.sha256(value.encode('utf-8')).hexdigest()[:10].upper()}"


def extract_rules(root: Path, source: str) -> list[tuple[str, int, str, str]]:
    text = (root / source).read_text(encoding="utf-8")
    heading = "Document scope"
    rules: list[tuple[str, int, str, str]] = []
    in_fence = False
    for number, raw in enumerate(text.splitlines(), 1):
        line = raw.strip()
        if line.startswith("```") or line.startswith("~~~"):
            in_fence = not in_fence
            continue
        if in_fence or not line or line.startswith("|") or line.startswith("<!--"):
            continue
        if line.startswith("#"):
            heading = re.sub(r"^#+\s*", "", line).strip()
            rules.append((stable_id("RULE", source + "\0heading\0" + heading), number, heading, "Section scope; see the complete source for normative detail."))
            continue
        match = re.match(r"^(?:[-*+]\s+|\d+[.)]\s+)(.+)$", line)
        if match:
            statement = re.sub(r"\s+", " ", match.group(1)).strip()
            rules.append((stable_id("RULE", source + "\0" + heading + "\0" + statement), number, heading, statement))
            continue
        if line.startswith("> "):
            line = line[2:].strip()
        if line and not line.startswith("---"):
            statement = re.sub(r"\s+", " ", line).strip()
            if len(statement) > 18:
                rules.append((stable_id("RULE", source + "\0" + heading + "\0" + statement), number, heading, statement))
    rules = rules or [(stable_id("RULE", source), 1, "Document scope", "No separately structured rule text; manual source review is required.")]
    occurrences: dict[str, int] = {}
    unique = []
    for rule_id, line, section, statement in rules:
        ordinal = occurrences.get(rule_id, 0)
        occurrences[rule_id] = ordinal + 1
        if ordinal:
            rule_id = stable_id("RULE", source + "\0duplicate\0" + rule_id + "\0" + str(ordinal))
        unique.append((rule_id, line, section, statement))
    return unique


def trace(path: str, heading: str, statement: str) -> tuple[str, str]:
    text = (heading + " " + statement).lower()
    if any(token in text for token in ("flutter", "cubit", "widget", "section", "repository", "datasource", "data source", "apiconsumer", "getit", "blocprovider", "router")):
        return "ARCH-MOB-001..017", "Executable: `customer-mobile/test/architecture/architecture_rules_test.dart`; `flutter test --no-pub test/architecture` (manual localization/design review remains separate)."
    # A git fetch is not an HTTP fetch: "fetch and compare origin/main" was filed as a web rule and given a
    # TypeScript suite that cannot check it. The web branch is skipped when the rule is about git or review, so a
    # genuine data-fetching rule still lands there.
    gitish = any(token in text for token in ("git fetch", "origin/main", "pull request", "task branch", "merge into `main`", "merge into main"))
    if not gitish and any(token in text for token in ("react", "axios", "fetch", "feature-based", "cross-app", "frontend", "web app", "admin web", "customer web")):
        return "ARCH-WEB-001..007", "Executable: `tools/architecture/typescript_architecture.test.mjs`; per-app `npm run test:arch` (RTL/runtime behavior remains in app tests)."
    if any(token in text for token in ("laravel", "controller", "service", "php", "namespace", "eloquent", "transaction", "backend")):
        return "ARCH-BE-001..005", "Executable: `backend/tests/Architecture/ArchitectureRulesTest.php`; `php artisan test --testsuite=Architecture` (MySQL/security behavior remains runtime evidence)."
    if gitish or any(token in text for token in ("workflow", "github actions", "manual-only", "verification runner", "check command", "ci trigger")) or "/workflows/" in path:
        return "ARCH-WF-001..008 / ARCH-RUN-001..004", "Executable: `scripts/architecture/test_runner.py` and the workflow validator in `scripts/architecture/verify_architecture.py`: YAML structure, trigger/conditional/failure checks, declared area workflows and their required commands; `python -m unittest discover -s scripts/architecture -p 'test_*.py'`."
    if any(token in text for token in ("api", "contract", "dto", "openapi", "pagination", "decimal", "operation id")):
        return "ARCH-CONTRACT-001", "Executable: shared API error-envelope producer/consumer golden tests; other feature DTO semantics require named API integration tests and manual source conformance."
    if "/skills/" in path:
        return "META-RULE-TRACE", "Manual: apply this task-specific procedure only when its trigger applies; verify the named affected suite and record evidence. Skill text is not itself authorization."
    return "META-RULE-TRACE", "Runtime/manual: source authority and affected feature behavior require task-scoped human review and the applicable unit, integration, security or operational evidence; no static pass is claimed."


def render_matrix(root: Path) -> str:
    sources = instruction_sources(root)
    all_rules = [(source, rule) for source in sources for rule in extract_rules(root, source)]
    lines = [
        "# Architecture rule-to-verification matrix", "",
        "Generated by `scripts/architecture/source_inventory.py`. Stable IDs are derived from the exact source path and normalized rule statement; a material text change creates a new ID, while discovery order and file movement do not renumber other rules.", "",
        f"Instruction inventory: **{len(sources)}** sources; **{len(all_rules)}** structured rule/section entries. Counts: {sum('/rules/' in p for p in sources)} rule files, {sum('/skills/' in p for p in sources)} skills, {sum('/workflows/' in p for p in sources)} workflows, {sum(p.endswith('AGENTS.md') for p in sources)} AGENTS files.", "",
        "Every entry has either a named executable suite or an explicit manual/runtime disposition. A mapped architecture test does not prove business security, migration safety, visual behavior or operational acceptance. S01–S05 authority is tracked separately below.", "",
        "## Stable executable architecture IDs", "",
        "| ID | Scope | Executable test |", "| --- | --- | --- |",
        "| ARCH-BE-001..005 | Laravel | `backend/tests/Architecture/ArchitectureRulesTest.php`: AST source discovery/parse, PSR-4 namespace, alias/FQCN service boundary, thin controller transaction/persistence boundary. |",
        "| ARCH-WEB-001..007 | Both independent React apps | `tools/architecture/typescript_architecture.test.mjs`: complete tsconfig source discovery, semantic internal imports, aliases/re-exports/dynamic imports, Axios/fetch transports, cycles and boundary fixtures. |",
        "| ARCH-MOB-001..017 | Flutter | `customer-mobile/test/architecture/architecture_rules_test.dart`: Dart AST, View/Section/Widget, Cubit, repository/DataSource/ApiConsumer, router BlocProvider and GetIt boundaries. |",
        "| ARCH-CONTRACT-001 | Laravel + Admin + Customer + Flutter | Shared API error-envelope golden at `docs/architecture/golden/api-error-envelope-v1.json`, tested through actual server renderer, Zod schemas and Dio mapper. |",
        "| ARCH-WF-001..008 / ARCH-RUN-001..004 | Workflows and runner | `scripts/architecture/test_runner.py`: YAML structure, trigger/conditional/failure checks, freshness, test count, source fingerprint and missing-tool behavior. `verify_architecture.py` ARCH-WF-007/008: every workflow is the manual foundation gate or a declared area workflow, and each area workflow runs its required command. |",
        "| META-RULE-TRACE | Instruction corpus | `scripts/architecture/test_source_matrix.py`: every discovered stable instruction source and rule entry is represented exactly once. |", "",
        "## Effective technical authority", "",
        "| Source | Invariant | Evidence class |", "| --- | --- | --- |",
        "| Effective S01 v1.2 and correction chain | MySQL physical schema, constraints, migration ordering | Actual isolated MySQL clean/populated/rollback tests; never static-only. |",
        "| S02, API index and progressive OpenAPI | Exact operations, DTOs, flags, IDs, decimal/date/null/pagination | OpenAPI coverage plus actual HTTP/consumer golden tests. |",
        "| S03 and permissions | Current authorization, lock graph, idempotency, audit, replay | Real auth/MySQL integration, independent connections, rollback/race tests. |",
        "| S04 | Independent React applications/layers and transport boundary | Separate TypeScript AST graph per app plus RTL/MSW runtime tests. |",
        "| S05 and mobile compatibility | Conventional monolith, React and preserved Flutter boundaries | PHP/TypeScript/Dart architecture suites and app tests; manual design/behavior checks remain. |",
        "| F01–F14 approved specifications and deltas | Business behavior and scope | Human source review plus affected TC/SC runtime tests; no rule map authorizes gated behavior. |", "",
        "## Instruction source index", "",
        "| Stable source ID | Path | Kind | Rule entries |", "| --- | --- | --- | --- |",
    ]
    for source in sources:
        entries = extract_rules(root, source)
        lines.append(f"| {stable_id('INS', source)} | `{source}` | {source_kind(source)} | {len(entries)} |")
    lines += ["", "## Rule-level traceability", "", "| Stable rule ID | Source:line | Section | Source statement | Test or disposition |", "| --- | --- | --- | --- | --- |"]
    for source, (rule_id, line, heading, statement) in all_rules:
        ids, evidence = trace(source, heading, statement)
        # Rule text is quoted evidence, not a second Markdown document. Escape
        # link delimiters so source-relative links are never reinterpreted from
        # the generated matrix's different directory.
        safe_statement = statement.replace("|", "\\|").replace("[", "&#91;").replace("]", "&#93;")
        if len(safe_statement) > 240:
            safe_statement = safe_statement[:237] + "..."
        safe_heading = heading.replace("|", "\\|").replace("[", "&#91;").replace("]", "&#93;")
        lines.append(f"| {rule_id} ({ids}) | `{source}:{line}` | {safe_heading} | {safe_statement} | {evidence} |")
    lines += [
        "", "## Explicit non-static and operational dispositions", "",
        "- Authentication grants, owner designation, MFA freshness, customer/admin principal separation, no cost leakage, identity/permission revocation and idempotent effect safety require named runtime security/HTTP tests; the AST checks do not prove these.",
        "- MySQL locks, idempotency atomicity, transaction rollback, migration compatibility, quote/PO approval hash integrity and independent-process races require isolated actual MySQL. Do not treat SQLite/mocks as a substitute.",
        "- Flutter localization, visual accessibility, text scaling, touch target and rendered navigation remain manual/runtime reviews; static architecture checks only enforce source composition and dependencies.",
        "- Browser/device, provider, real storage/scanner, privacy/legal, backup/restore, CI and deployment are operational/manual gates and are NOT RUN unless separately authorized.",
        "- No blanket legacy allowlist is created. The previously documented Flutter view/widget violations were corrected by pure widget + section state composition; any future violation fails `ARCH-MOB`.", "",
    ]
    return "\n".join(lines)


if __name__ == "__main__":
    repo = Path(__file__).resolve().parents[2]
    target = repo / "docs/architecture/architecture-test-matrix.md"
    target.write_text(render_matrix(repo), encoding="utf-8", newline="\n")
    print(f"Wrote {target.relative_to(repo)} ({len(instruction_sources(repo))} sources; {sum(len(extract_rules(repo, source)) for source in instruction_sources(repo))} rules)")
