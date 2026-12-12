# Testing And Quality


PHPUnit backend, real MySQL independent connections for constraints/locking/concurrency, actual route/DTO contract fixtures, provider sandbox; Vitest/RTL/MSW/Playwright web, existing Flutter contract fixtures only. Test happy/negative/boundary/permission/foreign/duplicate/stale/unknown/rollback paths and AR/EN where applicable. Seed synthetic data; never use live credentials or mock payment success in production. Run applicable pinned linters and type checks. Build when the affected scope requires build-level verification. Record commands, environment, results and scope-based exclusions. NOT RUN with reason if unavailable; no fake PASS or deletion of failing tests. Critical money/stock/security risks need direct negative and race evidence. No arbitrary coverage percentage.



Authority: S05 §7 and the scoped sources listed in docs/README.md.

## Mandatory architecture tests

[Architecture regression rules](10-architecture-regression.md) define the additional owner-required architecture gate. Add and run executable, deterministic architecture tests alongside existing suites. Use the existing pinned test toolchains; test rules with intentionally failing fixtures as well as valid fixtures. Static checks do not prove runtime security, transaction correctness, concurrency or business policy; retain direct integration/negative/race tests. Do not run Flutter auto-formatting; apply its existing scoped analyzer/test rules. Run only affected application checks; the 2026-12-11 owner override authorizes affected-area automatic CI. Foundation remains manual-only; do not run browser journeys, provider calls, deployments or unrelated application builds without separate authorization.
