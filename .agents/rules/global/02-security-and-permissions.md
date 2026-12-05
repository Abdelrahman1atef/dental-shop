# Security And Permissions


Deny by default. Distinct customer/admin principals, exact credential channels; admin cookie only, mobile customer bearer only. Sanctum, policy per operation/record, fresh active/auth_version/grant on every request including replay; scope nested resources and return 404 for foreign resources. MFA current session for finance and protected owner operations (except approved bootstrap/challenge/logout). No owner wildcard or self-check stock adjustment. Session/CSRF isolation, regenerate session, HTTPS, Secure HttpOnly cookie, exact CORS, no tokens in browser storage. Fail closed for DEP-018/022 and G03. Scan uploads before usable evidence ID, private authorized streaming, no public sensitive links. Parameter binding; field allowlists; no PAN/CVV, secrets or sensitive PII logs. Initial S02 limits (120/min public IP/principal, login 5/min identity+IP plus aggregate IP, checkout 10/min, sensitive 20/min, upload 10/min). Verify current permission under mutation lock; deny stale revocation and prevent last-owner lockout. Do not invent roles. Read S02 §1/8, S03 §6/10/11 and S04 §12.



Authority: S05 §7 and the scoped sources listed in docs/README.md.
