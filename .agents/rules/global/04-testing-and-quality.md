# Testing And Quality


PHPUnit backend, real MySQL independent connections for constraints/locking/concurrency, actual route/DTO contract fixtures, provider sandbox; Vitest/RTL/MSW/Playwright web, existing Flutter contract fixtures only. Test happy/negative/boundary/permission/foreign/duplicate/stale/unknown/rollback paths and AR/EN where applicable. Seed synthetic data; never use live credentials or mock payment success in production. Run applicable pinned linters and type checks. Build when the affected scope requires build-level verification. Record commands, environment, results and scope-based exclusions. NOT RUN with reason if unavailable; no fake PASS or deletion of failing tests. Critical money/stock/security risks need direct negative and race evidence. No arbitrary coverage percentage.



Authority: S05 §7 and the scoped sources listed in docs/README.md.
