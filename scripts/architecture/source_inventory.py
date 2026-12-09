from pathlib import Path

AGENT_ROOTS = [".agents/rules", ".agents/skills", ".agents/workflows", "customer-mobile/.agents/rules", "customer-mobile/.agents/skills", "customer-mobile/.agents/workflows"]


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


def mapping(path: str) -> tuple[str, str, str]:
    if path.endswith("AGENTS.md"):
        return "All apps", "ARCH-G01..06", "Authority and scope: human source review; implementation/test commands are exercised by app suites and runner meta-tests."
    if "/rules/" in path:
        if "/laravel/" in path or "/api/" in path or "/database/" in path:
            return "Backend / contracts", "ARCH-BE; ARCH-API/DB", "Syntax/source discovery in PHPUnit; runtime contract, MySQL, security and transaction rules remain in their named integration suites."
        if "/react/" in path:
            return "Admin Web + Customer Web", "ARCH-WEB", "Full TypeScript AST import graph and direct-fetch boundaries; RTL/MSW suites cover behavioral rules."
        if "customer-mobile/.agents/rules/" in path:
            return "Customer Mobile", "ARCH-MOB", "Dart AST parse, relative import graph, cycle and package-alias fixtures; UI/state/auth rules not statically automated remain human/runtime checks."
        return "All apps", "ARCH-G01..06; SECURITY; TEST", "Automated checks cover source discovery and scoped suite execution; business/security behavior needs specific runtime tests and review."
    if "/skills/" in path:
        return "Task dependent", "META-INVENTORY", "Procedural guidance inventory; apply only to the named task and run affected app tests. Skills do not independently authorize behavior."
    return "Task dependent", "META-INVENTORY", "Workflow instruction inventory; workflow checker protects manual-only trigger and required verification steps. Task-specific commands remain conditional."


def render_matrix(root: Path) -> str:
    sources = instruction_sources(root)
    lines = [
        "# Architecture rule-to-verification matrix",
        "",
        "Generated from the current repository instruction tree by `scripts/architecture/build_source_matrix.py`. Each entry is a tracked rule/skill/workflow/AGENTS source; this table does not claim every sentence is static or automatically proven.",
        "",
        f"Inventory: **{len(sources)}** instruction sources ({sum('/rules/' in p for p in sources)} rule files, {sum('/skills/' in p for p in sources)} skills, {sum('/workflows/' in p for p in sources)} workflows, {sum(p.endswith('AGENTS.md') for p in sources)} AGENTS files). Effective S01–S05 controls are listed separately below.",
        "",
        "## Stable executable check IDs",
        "",
        "| ID | Scope | Executable evidence |",
        "| --- | --- | --- |",
        "| ARCH-BE-001..003 | Laravel source | `backend/tests/Architecture/ArchitectureRulesTest.php`: source discovery, PHP parse and business-to-HTTP dependency boundary. |",
        "| ARCH-WEB-001..006 | Each React app | `tools/architecture/typescript_architecture.mjs`: tsconfig/source discovery, parser diagnostics, feature/core boundaries, cycles, direct feature `fetch`, cross-app edges. |",
        "| ARCH-MOB-001..005 | Flutter source | `customer-mobile/test/architecture/architecture_rules_test.dart`: `lib/src` discovery, Dart AST parse, package alias, cycles, unresolved relative import. |",
        "| ARCH-CONTRACT-001 | Laravel + both React apps + Flutter | Shared `docs/architecture/golden/api-error-envelope-v1.json`; actual server renderer, Zod failure schemas and Dio failure mapper plus negative mismatch. |",
        "| ARCH-WF-001..005 / ARCH-RUN-001..003 | Workflow and local runner | `scripts/architecture/test_runner.py`: manual-only trigger, required step, no-op/swallowed failure, scoped plan, failure propagation, current report. |",
        "| META-INVENTORY | Rules/skills/workflows | Current matrix source list is compared with discovered tracked instruction files by `test_source_matrix.py`. |",
        "",
        "## Effective technical and contract authority",
        "",
        "| Source | Invariant governed | Verification / disposition |",
        "| --- | --- | --- |",
        "| `docs/01_Database_Design_and_Rules_PROPOSED.md` + `docs/architecture/effective-database.md` | Effective S01 v1.2 physical schema and correction chain | Actual migration/MySQL checks when schema changes; architecture scan alone does not establish migration safety. |",
        "| `docs/02_API_Design_and_Rules_APPROVED.md`, `docs/architecture/api-operation-index.json`, `docs/architecture/openapi-draft.json` | S02 DTO, method, auth flags, errors, IDs, decimal/date/null/pagination | OpenAPI coverage validator and actual Laravel/API consumer golden; incomplete design/runtime coverage remains visible. |",
        "| `docs/03_Laravel_Backend_Architecture_and_Rules_APPROVED.md`, `docs/architecture/permissions.md` | S03 transactions, locks, grants, replay, audit and security | PHPUnit architecture + actual integration/MySQL suites; operational policy remains separate. |",
        "| `docs/04_React_Web_Architecture_and_Rules_APPROVED.md` | S04 independent app/layer architecture and client boundaries | Both independent TypeScript AST graphs + full app tests. |",
        "| `docs/05_Final_Technical_Review_and_Agent_Rules_APPROVED.md`, `docs/development/MOBILE_COMPATIBILITY.md` | S05 and mobile consumer compatibility | Dart-aware architecture suite and applicable existing tests; no Flutter architecture/configuration redesign. |",
        "| `docs/architecture/contracts.md`, `docs/architecture/cross-layer-traceability.md`, `docs/features/F01.md`–`F14.md` | Shared interfaces and approved feature requirements | Source review and affected contract/runtime suites; gated or unimplemented operations are not activated by this baseline. |",
        "",
        "## Instruction-by-instruction inventory",
        "",
        "| ID | Source | Kind | Scope | Mapping | Evidence or disposition |",
        "| --- | --- | --- | --- | --- | --- |",
    ]
    for number, source in enumerate(sources, 1):
        scope, ids, evidence = mapping(source)
        lines.append(f"| INS-{number:03d} | `{source}` | {source_kind(source)} | {scope} | {ids} | {evidence} |")
    lines += [
        "",
        "## Human/runtime/operational dispositions",
        "",
        "- Authorization, identity separation, current MFA, sensitive cache/data and secure replay require actual runtime security tests; AST rules are supporting evidence only.",
        "- Database locks, idempotency atomicity, money/stock integrity, migrations and races require isolated real MySQL evidence when affected; no architecture static scan substitutes.",
        "- Flutter View/Section/Widget composition, Cubit state transitions, GetIt registrations, localization, design tokens and no-format convention require scoped source review plus `flutter analyze`/`flutter test`; this baseline does not mass-refactor legacy screens.",
        "- Browser/device visual behavior, provider assurance, production storage/scanner, privacy/legal, backup/restore, CI and deployment are manual/operational gates and remain NOT RUN unless separately authorized and evidenced.",
        "- There is no blanket legacy allowlist. The Admin Web aggregate `IdentityPanel` is now located under `src/app/` as an app composition root; it is not a feature-to-feature exception.",
        "- Known Flutter structural deviations remain open under the existing View/Section/Widget rules: `features/intro/presentation/widgets/language_bottom_sheet.dart` reads and builds Cubit state inside a Widget; `features/auth/presentation/views/firebase_customer_auth_view.dart` hosts BlocListener/BlocBuilder inside a View; `features/auth/presentation/views/firebase_customer_identity_settings_view.dart` also hosts state builders in a View. These are legacy source-review findings, not test skips or approved exceptions; no broad UI refactor was authorized by ARCH-BASELINE-01.",
        "",
    ]
    return "\n".join(lines)


if __name__ == "__main__":
    repo = Path(__file__).resolve().parents[2]
    target = repo / "docs/architecture/architecture-test-matrix.md"
    target.write_text(render_matrix(repo), encoding="utf-8", newline="\n")
    print(f"Wrote {target.relative_to(repo)} ({len(instruction_sources(repo))} instruction sources)")
