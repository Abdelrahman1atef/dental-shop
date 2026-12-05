# Errors Logging


Central stable localized API error codes, correlation X-Request-ID; no raw SQL/stack or provider payload. HTTP semantics per S02, 202 durable accepted not completed, timeout unknown not failed. Logs safe actor/scope/operation/outcome/duration; separate immutable audit and financial/stock ledgers. Audit successful sensitive effects within transaction; denial outside rollback with redaction. Never log credentials, card, phone/address, evidence or request payload. Monitor queue delay, failed jobs, unknown provider operations, backup failure, DB/disk/TLS. No invented SLA or notification policy.



Authority: S05 §7 and the scoped sources listed in docs/README.md.
