# The two shell candidates, and the contract sentence

Three frames from #309, the evidence branch that never merged, preserved here because its CI artifact expires on
2026-12-23 and these are the only pictures of the two shapes #286 is choosing between.

- `candidate-a-1440.png` — sign out (`تسجيل الخروج`) as a full-width secondary outline, with request additional
  verification (`طلب التحقق الإضافي`) carrying the primary fill. Two primaries stacked, which is what #286 records.
- `candidate-b-1440.png` — sign out as a quiet text action in the header, verification keeping the fill.
- `contract-sentence-1440.png` — the contract-rejection sentence from #257/#301 rendered in the orders panel, produced
  by answering one read with a body the screen cannot decode. It is evidence of how the sentence renders, not of the
  server's behaviour.

All three were rendered by the app on a real stack through the `E2E admin` capture job: candidate A from run
`49680169706` (commit `47a5864`), candidate B and the contract sentence from run `49680517893` (commit `0e4d95b`), both
on branch `evidence/f286-shell-primaries`.

If a candidate is chosen, landing it is a new one-file pull request on current main carrying only that variant's 34
lines of `admin-web/src/app/IdentityPanel.tsx` from #309 — not a rebase of that branch, which is thirteen merges behind
and would revert the guards merged since.
