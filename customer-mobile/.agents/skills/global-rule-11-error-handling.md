---
name: global-rule-11-error-handling
description: Load when adding API error handling, failure flows, or user-facing error messages — applies Global Rule 11: centralized ErrorHandler, typed Failures, failure.userMessage.
---

# Skill: Global Rule 11 — Error Handling & Failures

Source: `.agents/rules/00_global_rules.md` §11.

## The Rule

- **Centralize**: `ErrorHandler.handleDioException()` / `ErrorHandler.handleException()`
  convert errors into `Failure` types — no ad-hoc try/catch/string checks in features.
- **Typed failures** derived from base `Failure`:
  - `ServerFailure` (5xx)
  - `ValidationFailure` (422 — carries an `errors` map for field errors)
  - `AuthFailure` (401)
  - `PermissionFailure` (403)
  - `NoInternetFailure` & `NetworkFailure`
- **User feedback**: `failure.userMessage` gives the localized message — never show
  raw exception text.

## How to Apply

```dart
// data source call wraps automatically (interceptor) or explicitly:
final result = await apiConsumer.post<GenericResponse<X>>(...);

// cubit:
result.fold(
  onSuccess: (data) => emit(...success...),
  onFailure: (failure) => emit(
    state.copyWith(status: StateStatus.error(failure.message)),
  ),
);
```

- Field validation errors from `ValidationFailure.errors` map: map to `CustomTextField` errors.
- Never `catch (e) { showSnackBar(e.toString()); }` — route it through `ErrorHandler`.

## Focus Checklist

### Productivity
- Error plumbing is one file (`core/error/`) — features just call `.fold()` and
  `userMessage`.

### Code Quality
- No duplicated error strings; failure classes are the single taxonomy.

### Scalability
- New backend error code = new `Failure` subtype + one `handleDioException` branch.

### Debug
- A failed request prints the typed `Failure` in one place — grep the failure class name to
  find every screen it surfaces on.