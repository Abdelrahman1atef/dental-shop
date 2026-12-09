# Verify Customer Mobile rules

Use this workflow when asked to check mobile rule compliance. The root `AGENTS.md`, current
approved API/database contracts, and `customer-mobile/.agents/rules/00_global_rules.md` control.
This workflow reports evidence; it does not authorize broad automated fixes.

## Checks

Run from `customer-mobile/`:

```powershell
flutter analyze
flutter test
python ../scripts/verify_architecture.py --scope customer-mobile
```

The root architecture runner is the authoritative import/syntax graph check and writes a fresh
report under `.architecture-runs/`. Include exact output and known scoped limitations in
`docs/development/TEST_EVIDENCE.md`. Use the relevant analyzer rule identifier and source path
for every finding. `flutter test` must include `test/architecture`; an empty or undiscovered suite
is a failure.

## Safety

- Do not run `dart format`, formatter MCP tools, `dart fix --apply`, code generators, or
  `build_runner` for this app. Preserve the repository's existing Flutter formatting convention.
- Do not mass-rewrite existing widgets, feature boundaries, state architecture, or translations.
  Correct only authorized, confirmed defects; otherwise report a precise residual.
- Do not suppress a real diagnostic to obtain a clean result. Test rules with isolated positive and
  negative fixtures, not by changing production behavior to satisfy a false positive.
- Do not invoke a browser, provider, CI workflow, deployment, live credentials, owner database or
  owner files as part of a local architecture check.
