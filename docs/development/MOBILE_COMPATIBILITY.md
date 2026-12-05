# Flutter consumer compatibility

The existing Flutter repository at `customer-mobile/` uses Dio, Flutter Bloc and GetIt. Its Git status was clean when inspected. Retain the mobile scope and its current architecture.

Read-only inspection of the Dio consumer, auth response decoder and failure mapper found that the auth decoder reads a nested `data.user` and accepts `data.token` or `data.access_token`. Its acceptance of legacy fields does not authorize a change to S02. The failure mapper reads the response message and validation errors. Full handling of canonical error codes, pagination, correlation, ETags, and idempotent replay still requires parser fixtures against the actual consumer paths.

Use the shared API error example in the [OpenAPI draft](../architecture/openapi-draft.json) as a fixture input. Validate the complete S02 MobileSession DTO and applicable response/error headers before integrating F01-API-003. Its verification and recovery gate remains open.

Flutter parser execution: **NOT RUN**. No source, dependencies, lockfile, mobile CI, or agent instructions were modified. The Flutter architecture decision remains outside the foundation scope.

### FOUNDATION-03 checkout status

The independent checkout remains temporarily deferred from the root monorepo index at HEAD `154ca1f383e8ca903fbcc2e6d8dc8b756078962f`. The current read-only status shows the existing tracked edits and untracked agent directory. Its history, architecture, Git metadata and working tree remain preserved. Root tracking excludes the checkout under the [temporary arrangement](GETTING_STARTED.md#flutter-checkout). Parser and integration evidence remains outstanding.
