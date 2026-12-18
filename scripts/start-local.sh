#!/usr/bin/env bash
#
# The local synthetic preview, for Linux and macOS.
#
# This is the tested twin. A CI job (.github/workflows/local-start.yml) runs this
# script against a real MySQL, a real Laravel API and both dev servers, and only
# passes when the three of them answer. START_LOCAL.bat is kept in step with this
# file step for step; where the two can differ, this one is the truth.
#
# What it does, in order: export the committed HEAD into an ignored snapshot, build
# an isolated environment file, install dependencies once, start an isolated MySQL on
# 3309, migrate, seed the synthetic catalogue, start the auth emulator, the API and
# both dev servers, then wait until each of them answers before printing the URLs.
#
# Nothing here touches the working tree's .env, the agent test database on 3308, or
# any service this script did not start.
set -Eeuo pipefail

SKIP_MOBILE=0
RESET_DATABASE=0
RESET_OWNER=0
SKIP_FIREBASE=0
CI_MODE=0
KEEP_RUNNING=0

usage() {
    cat <<'EOF'
Usage: scripts/start-local.sh [options]

  --skip-mobile      do not try to start the Flutter app on an Android emulator
  --skip-firebase    do not start the Firebase Auth emulator (the dev sign-in needs it)
  --reset-database   delete this preview's own MySQL volume first (synthetic data only)
  --reset-owner      replace the seeded synthetic owner account
  --ci               non-interactive: no browser, no mobile, no prompts, shut down at the end
  --keep-running     in --ci mode, leave the stack running instead of shutting it down
  -h, --help         this text
EOF
}

for argument in "$@"; do
    case "$argument" in
        --skip-mobile) SKIP_MOBILE=1 ;;
        --skip-firebase) SKIP_FIREBASE=1 ;;
        --reset-database) RESET_DATABASE=1 ;;
        --reset-owner) RESET_OWNER=1 ;;
        --ci) CI_MODE=1; SKIP_MOBILE=1 ;;
        --keep-running) KEEP_RUNNING=1 ;;
        -h|--help) usage; exit 0 ;;
        *) echo "Unknown option: $argument" >&2; usage >&2; exit 2 ;;
    esac
done

ROOT="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
STATE="$ROOT/output/owner-preview"
LOGS="$STATE/logs"
DB_PORT=3309
API_PORT=8000
ADMIN_PORT=5174
CUSTOMER_PORT=5175
SUPPLIER_PORT=5176
FIREBASE_PROJECT="demo-dental-owner-preview"
SNAPSHOT=""
CHILD_PIDS=()
DB_STARTED=0
EMULATOR_READY=0
AUTH_PORT=0
HUB_PORT=0
LOGGER_PORT=0
OWNER_USERNAME=""

say() { printf '\n==> %s\n' "$*"; }
note() { printf '    %s\n' "$*"; }
die() {
    printf '\n!! %s\n' "$*" >&2
    exit 1
}
# A failing command names itself, so nobody has to guess which step broke.
run() {
    printf '    $ %s\n' "$*"
    "$@"
}

# sha256sum is GNU-only and macOS ships shasum instead, so the project name is built
# with whichever of the three is on this machine.
hash_stdin() {
    if command -v sha256sum >/dev/null 2>&1; then
        sha256sum
    elif command -v shasum >/dev/null 2>&1; then
        shasum -a 256
    else
        openssl dgst -sha256 -r
    fi
}

require_tool() {
    command -v "$1" >/dev/null 2>&1 || die "Required tool not found on PATH: $1. See docs/development/GETTING_STARTED.md."
}

port_open() {
    (exec 3<>"/dev/tcp/127.0.0.1/$1") 2>/dev/null && { exec 3>&- 2>/dev/null || true; return 0; }
    return 1
}

find_free_port() {
    local candidate
    for candidate in $(seq "$1" "$2"); do
        if ! port_open "$candidate"; then
            printf '%s' "$candidate"
            return 0
        fi
    done
    die "No free loopback port in range $1-$2. Existing services were not stopped."
}

wait_for_port() {
    local port="$1" label="$2" attempt
    for attempt in $(seq 1 90); do
        if port_open "$port"; then
            return 0
        fi
        sleep 1
    done
    die "$label did not open port $port within 90 seconds. Its log is in $LOGS."
}

wait_for_http() {
    local url="$1" label="$2" attempt code
    for attempt in $(seq 1 90); do
        code="$(curl -s -o /dev/null -w '%{http_code}' --max-time 3 "$url" || true)"
        if [ "$code" = "200" ]; then
            return 0
        fi
        sleep 1
    done
    die "$label did not answer $url with 200 within 90 seconds. Its log is in $LOGS."
}

start_background() {
    local label="$1" directory="$2"
    shift 2
    ( cd "$directory" && exec "$@" ) >"$LOGS/$label.log" 2>&1 &
    CHILD_PIDS+=("$!")
    note "$label started (pid ${CHILD_PIDS[${#CHILD_PIDS[@]}-1]}, log $LOGS/$label.log)"
}

install_once() {
    local directory="$1" marker="$2"
    shift 2
    if [ -f "$directory/$marker" ]; then
        note "$marker present, skipping: $*"
        return 0
    fi
    ( cd "$directory" && run "$@" )
    touch "$directory/$marker"
}

cleanup() {
    local status=$?
    trap - EXIT INT TERM
    if [ "$EMULATOR_READY" = "1" ] && [ -n "$SNAPSHOT" ]; then
        say "Saving the auth emulator state"
        ( cd "$SNAPSHOT" && firebase emulators:export ../firebase-auth --project "$FIREBASE_PROJECT" --config .preview-firebase.json --force ) \
            || note "Could not export Auth Emulator state. Existing SQL data was preserved."
    fi
    if [ "${#CHILD_PIDS[@]}" -gt 0 ]; then
        say "Stopping the services this script started"
        for pid in "${CHILD_PIDS[@]}"; do
            kill "$pid" >/dev/null 2>&1 || true
        done
        sleep 1
        for pid in "${CHILD_PIDS[@]}"; do
            kill -9 "$pid" >/dev/null 2>&1 || true
        done
    fi
    if [ "$DB_STARTED" = "1" ]; then
        docker compose -p "$PROJECT" -f "$SNAPSHOT/compose.owner-preview.yml" stop testing >/dev/null 2>&1 \
            || note "Preview MySQL could not be stopped. Its volume was not deleted."
    fi
    exit "$status"
}

say "Checking Docker before anything else"
# The engine, not the client. `docker --version` and `docker context` both answer with the engine down, so a
# launcher that only asks those gets all the way to compose and then fails with a pipe path and an exit code,
# which is what the owner saw on Windows: "failed to connect to the docker API at
# npipe:////./pipe/dockerDesktopLinuxEngine". Name the cause and the fix instead, and keep the two cases
# apart, because "not installed" and "installed but not answering" need different fixes.
if ! command -v docker >/dev/null 2>&1; then
    die "Docker is not installed, or the docker command is not on PATH. Install Docker Desktop, open a new terminal, then run this again."
fi
if ! docker_engine="$(docker info --format '{{.ServerVersion}}' 2>&1 >/dev/null)"; then
    case "$docker_engine" in
        *npipe*|*dockerDesktopLinuxEngine*|*"cannot find the file"*)
            die "Docker Desktop is not running. Start it, wait until it says Engine running, then run this again." ;;
        *[Ww][Ss][Ll]*)
            die "Docker's WSL2 backend is down. Run wsl --shutdown, start Docker Desktop, wait for Engine running, then run this again." ;;
        *unix://*)
            # The same socket exists on macOS, where there is no systemd to start: the instruction has to match the
            # platform or it sends half the readers to a command that does not exist.
            if [ "$(uname -s)" = "Darwin" ]; then
                die "Docker Desktop is not running. Start it, wait until it says Engine running, then run this again."
            fi
            die "The Docker daemon is not running. Start it (sudo systemctl start docker) and run this again." ;;
        *)
            die "Docker is installed but its engine is not answering. Start Docker Desktop and wait for Engine running, then run this again." ;;
    esac
fi

say "Checking the tools this script needs"
for tool in git php composer node npm curl; do
    require_tool "$tool"
done
if [ "$SKIP_FIREBASE" = "0" ] && ! command -v firebase >/dev/null 2>&1; then
    say "The Firebase CLI is not installed, so the auth emulator will not start"
    note "npm install -g firebase-tools, or pass --skip-firebase to silence this."
    note "The dev sign-in needs it; the API and both web apps do not."
    SKIP_FIREBASE=1
fi
if [ -n "${DOCKER_HOST:-}" ]; then
    die "Unset DOCKER_HOST and select a local Docker before using this launcher."
fi

say "Checking that the preview ports are free"
for port in "$DB_PORT" "$API_PORT" "$ADMIN_PORT" "$CUSTOMER_PORT" "$SUPPLIER_PORT"; do
    if port_open "$port"; then
        die "Port $port is already occupied. No existing process or database was stopped. Close the conflicting service only when safe."
    fi
    note "port $port free"
done

if [ "$SKIP_FIREBASE" = "0" ]; then
    AUTH_PORT="$(find_free_port 9199 9299)"
    HUB_PORT="$(find_free_port 4500 4549)"
    LOGGER_PORT="$(find_free_port 4550 4599)"
    note "emulator ports: auth=$AUTH_PORT hub=$HUB_PORT logging=$LOGGER_PORT"
fi

mkdir -p "$STATE" "$LOGS"
trap cleanup EXIT INT TERM

say "Exporting the committed HEAD into an ignored snapshot"
cd "$ROOT"
SHA="$(git rev-parse HEAD)"
case "$SHA" in
    [0-9a-f][0-9a-f]*) : ;;
    *) die "Cannot identify committed HEAD." ;;
esac
SNAPSHOT="$STATE/$SHA"
ARCHIVE="$STATE/$SHA.tar.gz"
PROJECT="dental-shop-owner-preview-$(printf '%s' "$ROOT" | tr '[:upper:]' '[:lower:]' | hash_stdin | cut -c1-12)"
if [ ! -f "$SNAPSHOT/.preview-export-complete" ]; then
    if [ -e "$SNAPSHOT" ]; then
        die "An incomplete preview snapshot exists at $SNAPSHOT. Rename it before retrying."
    fi
    run git archive --format=tar.gz -o "$ARCHIVE" "$SHA"
    mkdir -p "$SNAPSHOT"
    run tar -xzf "$ARCHIVE" -C "$SNAPSHOT"
    touch "$SNAPSHOT/.preview-export-complete"
    rm -f "$ARCHIVE"
fi
note "preview commit: $SHA"
note "isolated files: $SNAPSHOT"

say "Building the isolated environment"
KEY_FILE="$STATE/app-key.txt"
if [ ! -f "$KEY_FILE" ]; then
    printf 'base64:%s' "$(head -c 32 /dev/urandom | base64 | tr -d '\n')" >"$KEY_FILE"
fi
APP_KEY="$(tr -d '\n' <"$KEY_FILE")"
DB_PASSWORD_FILE="$STATE/db-password.txt"
if [ ! -f "$DB_PASSWORD_FILE" ]; then
    head -c 32 /dev/urandom | od -An -tx1 | tr -d ' \n' >"$DB_PASSWORD_FILE"
fi
DB_PASSWORD="$(tr -d '\n' <"$DB_PASSWORD_FILE")"
CATALOG_ROOT="$STATE/catalog-private"
mkdir -p "$CATALOG_ROOT"

BACKEND="$SNAPSHOT/backend"
ADMIN="$SNAPSHOT/admin-web"
CUSTOMER="$SNAPSHOT/customer-web"
SUPPLIER="$SNAPSHOT/supplier-web"

export APP_NAME='DentalShopPreview' APP_ENV='testing' APP_KEY="$APP_KEY"
export APP_DEBUG='false' APP_URL="http://127.0.0.1:$API_PORT" APP_LOCALE='ar' APP_FALLBACK_LOCALE='ar'
export DB_CONNECTION='mysql' DB_HOST='127.0.0.1' DB_PORT="$DB_PORT" DB_DATABASE='dental_shop_test'
export DB_USERNAME='dental_preview' DB_PASSWORD="$DB_PASSWORD" DB_URL='' DB_SOCKET=''
export CACHE_STORE='file' SESSION_DRIVER='array' QUEUE_CONNECTION='database' MAIL_MAILER='array'
export FILESYSTEM_DISK='local' LOG_CHANNEL='single' LOG_LEVEL='info'
export CATALOG_PRIVATE_ROOT="$CATALOG_ROOT" CATALOG_STORAGE_PROFILE="$PROJECT"
export ADMIN_IDENTITY_ENABLED='true' ADMIN_IDENTITY_OWNER_PREVIEW='true' ADMIN_IDENTITY_ORIGIN="http://127.0.0.1:$ADMIN_PORT"
export CUSTOMER_IDENTITY_ENABLED='true' CUSTOMER_WEB_ORIGIN="http://127.0.0.1:$CUSTOMER_PORT"
export ADMIN_IDENTITY_DEV_LOGIN='true' CUSTOMER_IDENTITY_DEV_LOGIN='true'
export CUSTOMER_IDENTITY_SECURE_COOKIES='true'
export FIREBASE_PROJECT_ID="$FIREBASE_PROJECT" FIREBASE_CREDENTIALS=''
# Only when an emulator is actually going to listen: 127.0.0.1:0 is not a "missing
# setting", it is a connection to port zero, and it hides the real message.
if [ "$AUTH_PORT" != "0" ]; then
    export FIREBASE_AUTH_EMULATOR_HOST="127.0.0.1:$AUTH_PORT"
    export VITE_FIREBASE_AUTH_EMULATOR="http://127.0.0.1:$AUTH_PORT"
fi
export DENTAL_PREVIEW_DB_PASSWORD="$DB_PASSWORD"
export API_PROXY_TARGET="http://127.0.0.1:$API_PORT"
export VITE_FIREBASE_API_KEY='demo-api-key'
export VITE_FIREBASE_AUTH_DOMAIN='demo-dental-owner-preview.example.test'
export VITE_FIREBASE_PROJECT_ID="$FIREBASE_PROJECT"
export VITE_FIREBASE_APP_ID='1:000000000000:web:synthetic'

{
    printf 'APP_NAME=%s\n' "$APP_NAME"
    printf 'APP_ENV=%s\n' "$APP_ENV"
    printf 'APP_KEY=%s\n' "$APP_KEY"
    printf 'APP_DEBUG=%s\n' "$APP_DEBUG"
    printf 'APP_URL=%s\n' "$APP_URL"
    printf 'APP_LOCALE=%s\n' "$APP_LOCALE"
    printf 'APP_FALLBACK_LOCALE=%s\n' "$APP_FALLBACK_LOCALE"
    printf 'DB_CONNECTION=%s\n' "$DB_CONNECTION"
    printf 'DB_HOST=%s\n' "$DB_HOST"
    printf 'DB_PORT=%s\n' "$DB_PORT"
    printf 'DB_DATABASE=%s\n' "$DB_DATABASE"
    printf 'DB_USERNAME=%s\n' "$DB_USERNAME"
    printf 'DB_PASSWORD=%s\n' "$DB_PASSWORD"
    printf 'CACHE_STORE=%s\n' "$CACHE_STORE"
    printf 'SESSION_DRIVER=%s\n' "$SESSION_DRIVER"
    printf 'QUEUE_CONNECTION=%s\n' "$QUEUE_CONNECTION"
    printf 'MAIL_MAILER=%s\n' "$MAIL_MAILER"
    printf 'FILESYSTEM_DISK=%s\n' "$FILESYSTEM_DISK"
    printf 'LOG_CHANNEL=%s\n' "$LOG_CHANNEL"
    printf 'LOG_LEVEL=%s\n' "$LOG_LEVEL"
    printf 'CATALOG_PRIVATE_ROOT=%s\n' "$CATALOG_PRIVATE_ROOT"
    printf 'CATALOG_STORAGE_PROFILE=%s\n' "$CATALOG_STORAGE_PROFILE"
    printf 'ADMIN_IDENTITY_ENABLED=%s\n' "$ADMIN_IDENTITY_ENABLED"
    printf 'ADMIN_IDENTITY_OWNER_PREVIEW=%s\n' "$ADMIN_IDENTITY_OWNER_PREVIEW"
    printf 'ADMIN_IDENTITY_ORIGIN=%s\n' "$ADMIN_IDENTITY_ORIGIN"
    printf 'ADMIN_IDENTITY_DEV_LOGIN=%s\n' "$ADMIN_IDENTITY_DEV_LOGIN"
    printf 'CUSTOMER_IDENTITY_ENABLED=%s\n' "$CUSTOMER_IDENTITY_ENABLED"
    printf 'CUSTOMER_IDENTITY_DEV_LOGIN=%s\n' "$CUSTOMER_IDENTITY_DEV_LOGIN"
    printf 'CUSTOMER_IDENTITY_SECURE_COOKIES=%s\n' "$CUSTOMER_IDENTITY_SECURE_COOKIES"
    printf 'CUSTOMER_WEB_ORIGIN=%s\n' "$CUSTOMER_WEB_ORIGIN"
    printf 'FIREBASE_PROJECT_ID=%s\n' "$FIREBASE_PROJECT_ID"
    printf 'FIREBASE_CREDENTIALS=\n'
    printf 'FIREBASE_AUTH_EMULATOR_HOST=%s\n' "${FIREBASE_AUTH_EMULATOR_HOST:-}"
} >"$BACKEND/.env.testing"
note "wrote $BACKEND/.env.testing"

say "Installing dependencies (once per snapshot)"
install_once "$BACKEND" '.preview-composer-ready' composer install --no-interaction --prefer-dist
install_once "$ADMIN" '.preview-npm-ready' npm ci --no-audit --no-fund
install_once "$CUSTOMER" '.preview-npm-ready' npm ci --no-audit --no-fund
install_once "$SUPPLIER" '.preview-npm-ready' npm ci --no-audit --no-fund

COMPOSE=(docker compose -p "$PROJECT" -f "$SNAPSHOT/compose.owner-preview.yml")
if [ "$RESET_DATABASE" = "1" ]; then
    say "Resetting the preview database (synthetic data only)"
    run "${COMPOSE[@]}" down -v --remove-orphans
fi
say "Starting the preview database on port $DB_PORT"
DB_STARTED=1
run "${COMPOSE[@]}" up -d --wait testing

say "Migrating and seeding the preview database"
cd "$BACKEND"
run php artisan config:clear --env=testing
if ! php artisan migrate --env=testing --force --no-interaction -v >"$LOGS/migrate.log" 2>&1; then
    tail -30 "$LOGS/migrate.log" >&2 || true
    REMEDY=""
    if grep -qi 'already exists' "$LOGS/migrate.log"; then
        REMEDY=$'\nOne or more tables this migration creates are already in the preview database, which usually means an earlier attempt stopped before its migration row was written. The preview database holds synthetic demo data only, so it can be recreated: run scripts/start-local.sh --reset-database.'
    fi
    die "Database migration failed. The failing migration and the driver error are in $LOGS/migrate.log.${REMEDY}"
fi
run php artisan catalog:bind-private-storage --env=testing --no-interaction

# The seed draws a placeholder photograph per product with GD, and composer.json now
# requires ext-gd, so composer install refuses first. This is the friendlier of the
# two checks: it names the extension, the file to edit, and that a rerun is safe.
# Only the last line is the answer: a startup warning on the same stream would
# otherwise turn "yes" into "Warning: ...yes" and be read as a missing extension.
GD_LOADED="$(php -r "echo extension_loaded('gd') ? 'yes' : 'no';" 2>&1 | tail -n 1)"
case "$GD_LOADED" in
    *yes*) : ;;
    *)
        die "This PHP has no GD extension, and the preview catalogue draws its placeholder product images with it. Install or enable the GD extension for this PHP, then run this script again. Migrations and the seed are idempotent, so rerunning loses nothing."
        ;;
esac
run php artisan catalog:seed-preview --env=testing --no-interaction

# Windows only, and only for previews that already hold catalogued files: it lifts the
# old per-snapshot storage into one stable root. A fresh database has nothing to lift.
note "Skipping the owner catalog storage migration: it is a PowerShell script that lifts files from earlier preview snapshots, and this snapshot has none."

STATUS_OUTPUT="$(php "$SNAPSHOT/scripts/owner-preview-status.php" 2>&1)" || STATUS_CODE=$?
STATUS_CODE=${STATUS_CODE:-0}
if [ "$STATUS_CODE" = "10" ] || printf '%s' "$STATUS_OUTPUT" | grep -q OWNER_ABSENT; then
    if [ "$CI_MODE" = "1" ] || [ ! -t 0 ]; then
        note "No synthetic owner yet. Skipping the interactive owner creation because this run has no terminal."
        note "Run scripts/start-local.sh in a terminal to create one."
    else
        say "Creating the synthetic owner account"
        run php artisan identity:bootstrap-owner --env=testing
    fi
elif [ "$STATUS_CODE" != "0" ]; then
    printf '%s\n' "$STATUS_OUTPUT" >&2
    die "Cannot inspect synthetic owner provisioning (status $STATUS_CODE). Existing data was preserved."
fi

php artisan identity:bootstrap-preview-staff --check --env=testing >/dev/null 2>&1 || STAFF_CODE=$?
STAFF_CODE=${STAFF_CODE:-0}
if [ "$STAFF_CODE" = "2" ]; then
    if [ "$CI_MODE" = "1" ] || [ ! -t 0 ]; then
        note "Preview staff accounts are missing. Skipping their interactive creation because this run has no terminal."
    else
        say "Creating the two synthetic preview staff accounts"
        run php artisan identity:bootstrap-preview-staff --env=testing
    fi
elif [ "$STAFF_CODE" != "0" ]; then
    die "Cannot inspect the synthetic preview staff accounts (status $STAFF_CODE). Existing data was preserved."
fi

if [ "$RESET_OWNER" = "1" ]; then
    say "Resetting the synthetic preview owner"
    RESET_OUTPUT="$(php artisan identity:reset-owner --env=testing --unattended 2>&1)" || die "Owner reset failed. The output above names the reason."
    printf '%s\n' "$RESET_OUTPUT"
    OWNER_USERNAME="$(printf '%s' "$RESET_OUTPUT" | sed -n 's/.*Sign in as \([^ ]*\) with the one-click.*/\1/p' | head -1)"
    [ -n "$OWNER_USERNAME" ] || die "Owner reset ran but printed no username. Inspect $LOGS."
fi
cd "$ROOT"

if [ "$SKIP_FIREBASE" = "0" ]; then
    say "Starting the Firebase Auth emulator on port $AUTH_PORT"
    cat >"$SNAPSHOT/.preview-firebase.json" <<EOF
{
  "emulators": {
    "auth": { "host": "127.0.0.1", "port": $AUTH_PORT },
    "hub": { "host": "127.0.0.1", "port": $HUB_PORT },
    "logging": { "host": "127.0.0.1", "port": $LOGGER_PORT },
    "ui": { "enabled": false }
  }
}
EOF
    FIREBASE_ARGS=(emulators:start --only auth --project "$FIREBASE_PROJECT" --config .preview-firebase.json)
    if [ -f "$STATE/firebase-auth/firebase-export-metadata.json" ]; then
        FIREBASE_ARGS+=(--import ../firebase-auth)
    fi
    start_background firebase "$SNAPSHOT" firebase "${FIREBASE_ARGS[@]}"
    wait_for_port "$AUTH_PORT" "Firebase Auth Emulator"
    EMULATOR_READY=1
fi

say "Starting the Laravel API on port $API_PORT"
start_background api "$BACKEND" php artisan serve --env=testing --host=127.0.0.1 --port "$API_PORT" --tries=1 --no-reload
wait_for_http "http://127.0.0.1:$API_PORT/up" "The API"

say "Starting the admin web app on port $ADMIN_PORT"
start_background admin "$ADMIN" npm run dev -- --host 127.0.0.1 --port "$ADMIN_PORT" --strictPort
wait_for_http "http://127.0.0.1:$ADMIN_PORT/" "The admin app"

say "Starting the storefront on port $CUSTOMER_PORT"
start_background customer "$CUSTOMER" npm run dev -- --host 127.0.0.1 --port "$CUSTOMER_PORT" --strictPort
wait_for_http "http://127.0.0.1:$CUSTOMER_PORT/" "The storefront"

say "Starting the supplier web app on port $SUPPLIER_PORT"
start_background supplier "$SUPPLIER" npm run dev -- --host 127.0.0.1 --port "$SUPPLIER_PORT" --strictPort
wait_for_http "http://127.0.0.1:$SUPPLIER_PORT/" "The supplier app"

printf '\nLOCAL SYNTHETIC PREVIEW - not a release or integration test\n'
printf 'Admin:    http://127.0.0.1:%s\n' "$ADMIN_PORT"
printf 'Customer: http://127.0.0.1:%s\n' "$CUSTOMER_PORT"
printf 'Supplier: http://127.0.0.1:%s\n' "$SUPPLIER_PORT"
printf 'API:      http://127.0.0.1:%s/up\n' "$API_PORT"
if [ "$SKIP_FIREBASE" = "0" ]; then
    printf 'Firebase: http://127.0.0.1:%s (local emulator only)\n' "$AUTH_PORT"
fi
printf 'One-click local sign-in (no password): http://127.0.0.1:%s/api/v1/dev/login\n' "$API_PORT"
if [ -n "$OWNER_USERNAME" ]; then
    printf 'Owner account: %s (created by --reset-owner)\n' "$OWNER_USERNAME"
fi
printf 'Use synthetic accounts only. Enroll the owner with the existing TOTP flow.\n'
printf 'Count workspace: sign in as preview.inventory to make a count and preview.checker to review, adjust and close it.\n'
printf 'For customer verification use the Auth Emulator verification link in its console, never real email.\n'

if [ "$SKIP_MOBILE" = "0" ]; then
    if command -v flutter >/dev/null 2>&1 && command -v adb >/dev/null 2>&1; then
        say "Starting the Flutter app on the single running Android emulator"
        DEVICE="$(adb devices | sed -n 's/^\(emulator-[0-9]*\)[[:space:]]*device$/\1/p')"
        if [ "$(printf '%s\n' "$DEVICE" | grep -c .)" != "1" ]; then
            note "Start exactly one Android emulator, then run this again for the mobile app. The web preview stays available."
        else
            adb -s "$DEVICE" reverse --no-rebind tcp:"$API_PORT" tcp:"$API_PORT" || die "Could not add the ADB reverse mapping for the API."
            if [ "$SKIP_FIREBASE" = "0" ]; then
                adb -s "$DEVICE" reverse --no-rebind tcp:"$AUTH_PORT" tcp:"$AUTH_PORT" || die "Could not add the ADB reverse mapping for the auth emulator."
            fi
            install_once "$SNAPSHOT/customer-mobile" '.preview-flutter-ready' flutter pub get --enforce-lockfile
            start_background mobile "$SNAPSHOT/customer-mobile" flutter run -d "$DEVICE" --debug \
                --dart-define=FIREBASE_AUTH_EMULATOR_HOST=127.0.0.1:"$AUTH_PORT" \
                --dart-define=FIREBASE_AUTH_EMULATOR_PROJECT="$FIREBASE_PROJECT" \
                --dart-define=CUSTOMER_API_BASE_URL="http://127.0.0.1:$API_PORT/api/v1" \
                --dart-define=CUSTOMER_USE_FAKE_DATA=false
            note "Android debug launch requested. Native startup and authentication must be verified by hand."
        fi
    else
        note "Flutter or adb is not installed, so the mobile app was not started. The web preview stays available."
    fi
fi

if [ "$CI_MODE" = "1" ]; then
    if [ "$KEEP_RUNNING" = "1" ]; then
        say "The stack is up and will be left running"
        exit 0
    fi
    say "The stack answered every check; shutting it down"
    exit 0
fi

if command -v xdg-open >/dev/null 2>&1; then
    xdg-open "http://127.0.0.1:$API_PORT/api/v1/dev/login" >/dev/null 2>&1 || true
elif command -v open >/dev/null 2>&1; then
    open "http://127.0.0.1:$API_PORT/api/v1/dev/login" >/dev/null 2>&1 || true
fi

printf '\nPress ENTER to stop only this preview and save emulator state.\n'
read -r _ || true
exit 0
