# Physical Schema


DB-ENG-01–20: use effective S01 v1.2 and S03 §11, not historical v1.1 alone. One MySQL/InnoDB, utf8mb4, strict mode, UTC, internal BIGINT, public IDs only approved, no PHP/JS overflow, DECIMAL(14,2) money/DECIMAL(18,6) costs, exact BCMath, null unknown. FKs RESTRICT history; appropriate indexes; no disabling integrity. Migrations create dependency-safe tables then FKs, test clean + upgrade on real MySQL. Protect reservations (held/committed/exception subset released); physical=released+quarantine+blocked, eligible available=released−reserved; block expired/quality hold; consume on evidenced handover; preserve snapshots, append stock/financial corrections. G11 mismatch and G12 reversal remain affected gates. No fabricated lot or unapproved loss-budget schema. Retention/Q21 open.



Authority: S05 §7 and the scoped sources listed in docs/README.md.
