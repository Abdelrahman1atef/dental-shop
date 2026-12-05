# State Networking


S04 §7–12: central Axios fixed trusted path, strict request and runtime response schemas, preserve HTTP/ETag/X-Request-ID/Retry-After/Location, no raw response. TanStack Query per scope/epoch/locale, cancel/detach old callbacks on login/logout/revoke, no stale protected data or persistent cache. localState/form/URL only appropriate non-sensitive fields. GET retries ≤2 network/503/429; no auto mutation retries/offline replay. I same immutable intent UUID and original If-Match; on timeout or reload verify known resource, no guessed new intent, affected recovery gate if ambiguous. Opaque ETag; 412/428 fresh GET and review. No optimistic financial/stock effects. 202 pending; never imply paid. Backend controls permissions; no invented effective grant from role_codes. No credentials, PII, quote or private data in browser persistent stores/URLs.



Authority: S05 §7 and the scoped sources listed in docs/README.md.
