# Business Services


S03 §7–11: outer command owns short transaction; current locked reread, idempotency → actor → customer/cart/order → liability/PO → SKU numerical ascending → lot/balance → detail → append ledger/audit. Follow per-operation lock group, no order lock after SKU. FEFO selection separate from lock order. Rollback before bounded retry max 3 total on verified concurrency error, no external calls in closure. Durable payment/refund/inbox/notification intent, afterCommit queue and scheduler recovery, fenced leases; verify provider before unknown retry. Worker timeout 60s, retry_after 90s, lease 120s, initial safe attempts 3, scan every minute; verify operational settings. Separate COD collection/settlement/receipt/allocation/recon; never auto refund. Approvals bind exact content not version alone; recheck scope.



Authority: S05 §7 and the scoped sources listed in docs/README.md.
