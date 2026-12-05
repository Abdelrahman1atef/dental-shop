# Agent Workflow


Discover existing code and applicable requirements → Analyze normal and exception paths, gates and security → Plan smallest coherent vertical slice (files/contracts/tests) → Implement authorized scope → Test actual changes → Review Git diff → Document evidence. Stop only the affected blocked work; proceed independently. Do not ask owner for routine engineering details; explicit decision required for business, scope, architecture or incompatible contract changes. A proposed correction is not evidence of execution. Never edit secrets or deploy without authorization. Use relevant skills/workflows; check their discovery in actual tool.



Authority: S05 §7 and the scoped sources listed in docs/README.md.

## Required task completion and review

1. Read the [authoritative documentation](../../../docs/README.md), the [active task](../../../docs/development/TASK_REGISTER.md), and [review findings](../../../docs/development/REVIEW_FINDINGS.md).
2. Inspect scoped source and instructions, then implement the assigned scope.
3. Execute applicable automated tests and inspect the actual Git diff.
4. Update affected documentation and traceability. Record executed commands and results in [test evidence](../../../docs/development/TEST_EVIDENCE.md).
5. Commit the reviewed changes to the task branch. An unborn root baseline requires owner approval before committing. Use GitHub Flow with reviewed PRs into main once the baseline is accepted. Initial remote main setup requires explicit approval. Force pushes and destructive history changes are forbidden.
6. Push the task branch and create or update the PR when authorized. Record the actual base and head SHAs and PR link.
7. Give the owner the [review handoff](../../../docs/development/GETTING_STARTED.md#review-handoff) in Arabic and stop for independent review. Approval and DONE require evidence of acceptance.
