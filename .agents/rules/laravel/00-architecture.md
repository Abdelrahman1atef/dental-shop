# Architecture


BE-D01–16 / LA-01–20. Conventional Laravel app/Http Controllers/Requests/Resources/Middleware, Models, Services, Policies, Enums, Jobs, Integrations. Route exact operation ID; controller thin; Form Request allowlist and Policy scope; direct Eloquent for simple authorized CRUD/read; Service for nontrivial business transactions. Resources explicit DTO; no raw models, hidden observers or duplicate business logic. Jobs invoke same Service with durable IDs, no independent rules. Provider adapter handles transport/verification only. No mandatory Repository/DDD framework. S03 §3–5 canonical.



Authority: S05 §7 and the scoped sources listed in docs/README.md.
