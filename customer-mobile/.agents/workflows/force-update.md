---
description: Roll out (or roll back) a forced app update by changing the VALUES of the existing Firebase Remote Config keys. No code change or app release needed.
---

# Force Update Rollout

## Goal

Make every install older than a chosen version block on the "Update Required" screen
until the user updates from the store. This is done **only by editing values** of keys
that already exist in Remote Config. Never add or rename keys for a rollout.

## Keys (fixed — defined in `RemoteConfigKeys`, `lib/core/services/remote_config_service.dart`)

| Key | Type | Purpose |
|-----|------|---------|
| `force_update` | Boolean | Master switch. `false` = never block anyone. |
| `android_version` | String `version+build` | Minimum allowed Android install. |
| `ios_version` | String `version+build` | Minimum allowed iOS install. |
| `android_store_link` | String | Play Store URL. Empty → own Play page from package id. |
| `ios_store_link` | String | App Store URL. **Must be set** — iOS can't derive it; empty disables the button. |
| `base_url` | String | API base URL (read at startup). **Do not touch during a rollout.** |

An install is blocked when `force_update == true` **and** its `version+build` is lower than
the platform minimum. Equal or higher is allowed. A minimum without `+build` ignores the build.

## Mandatory Rules

- Change values only; keep the key set identical to `remoteconfig.template.json`.
- Always **publish** the change in the Firebase console — saving a draft does nothing.
- Never raise a minimum above a version that is not yet live in the store, or users get
  locked out with nowhere to update to.
- Leave the other platform's version at `1.0.0+1` if it isn't part of this rollout.
- Fail-open is by design: if config can't be read/parsed, nobody is blocked.

## Workflow

### 1. Prepare (before touching Remote Config)

1. Release the new build to the store and confirm it is **publicly available** on each
   platform being forced (`pubspec.yaml` `version:` e.g. `1.0.8+8`).
2. Confirm `android_store_link` / `ios_store_link` are correct, opening them in a browser.

### 2. Roll out (change values)

Firebase console → Remote Config → edit the existing parameters:

| Key | Set to |
|-----|--------|
| `android_version` | the store build to require, e.g. `1.0.8+8` |
| `ios_version` | the iOS build to require, e.g. `1.0.8+8` |
| `force_update` | `true` |

Then click **Publish changes**.

> Staging tip: set the version values first and publish with `force_update = false`,
> verify, then flip `force_update` to `true` as a separate publish. It is the single
> kill switch in both directions.

### 3. How it reaches devices

- Running apps: picked up near-instantly via the Remote Config real-time listener.
- Backgrounded apps: re-fetched on resume.
- Cold start: fetched during startup (release builds fetch at most every 15 min; the
  real-time listener and resume fetch cover the gap).

### 4. Verify

1. On a device/emulator with an **older** build installed: reopen the app → "Update
   Required" screen appears; "Update Now" opens the correct store page.
2. On the **new** build: app opens normally.
3. Boundary check: set the minimum equal to the installed `version+build` → not blocked;
   one build higher → blocked.

### 5. Roll back / stop forcing

Set `force_update` to `false` and publish. Installs return to normal on their next
config update. Leave version values as they are.

## Local testing (debug builds)

Debug builds fetch with no throttle. Use a temporary value change in the console (or a
dev project), install the app, set `android_version` above the installed `version+build`,
`force_update = true`, publish, and background/resume the app.

## Code map

- Key names, defaults, fetch settings, real-time listener: `lib/core/services/remote_config_service.dart`
- Decision logic + version compare: `lib/core/services/app_update_checker.dart`
- Wiring (startup, resume, live updates): `lib/src/app.dart`
- Screen: `lib/core/common/widgets/layout/force_update_screen.dart`
- Importable template: `remoteconfig.template.json`
- Tests: `test/unit/app_update_checker_test.dart`
