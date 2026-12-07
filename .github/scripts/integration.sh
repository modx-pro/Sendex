#!/usr/bin/env bash
#
# Real MODX integration scenarios for Sendex (#175).
#
#   fresh           install -> cron -> all connector actions -> reinstall (migration idempotency)
#   upgrade-1.1.3   legacy 1.1.3 fixture -> upgrade -> dedupe / remap / chunk / CSRF checks
#   upgrade-2.0.2   v2.0.2 package -> data -> upgrade -> data intact -> cron + connector
#
# Every scenario starts from an empty database and a fresh MODX install and ends with a log
# gate that fails on Sendex owned PHP deprecations and on Sendex errors in the MODX log.
#
# Required env: MODX_VERSION (e.g. 2.8.8 or 3.2.4)
# Optional env: PHP_BIN, SENDEX_IT_* (see tests/Integration/lib.php), SENDEX_IT_SCENARIOS

set -euo pipefail

REPO_ROOT="$(cd "$(dirname "${BASH_SOURCE[0]}")/../.." && pwd)"
cd "$REPO_ROOT"

PHP_BIN="${PHP_BIN:-php}"
MODX_VERSION="${MODX_VERSION:?MODX_VERSION is required (e.g. 2.8.8 or 3.2.4)}"

WORK_DIR="${SENDEX_IT_WORK_DIR:-${RUNNER_TEMP:-/tmp}/sendex-it-${MODX_VERSION}}"
MODX_DIR="${SENDEX_IT_MODX_DIR:-$WORK_DIR/modx}"
MODX_ZIP="${SENDEX_IT_MODX_ZIP:-$WORK_DIR/modx-${MODX_VERSION}-pl.zip}"

DB_HOST="${SENDEX_IT_DB_HOST:-127.0.0.1}"
DB_PORT="${SENDEX_IT_DB_PORT:-3306}"
DB_NAME="${SENDEX_IT_DB_NAME:-modx}"
DB_USER="${SENDEX_IT_DB_USER:-root}"
DB_PASS="${SENDEX_IT_DB_PASS:-root}"
TABLE_PREFIX="${SENDEX_IT_PREFIX:-modx_}"
ADMIN_USER="${SENDEX_IT_ADMIN_USER:-admin}"
ADMIN_PASS="${SENDEX_IT_ADMIN_PASS:-AdminAdmin1}"
ADMIN_EMAIL="${SENDEX_IT_ADMIN_EMAIL:-admin@example.com}"

HTTP_PORT="${SENDEX_IT_HTTP_PORT:-8080}"
SMTP_PORT="${SENDEX_IT_SMTP_PORT:-1025}"
MAIL_DIR="${SENDEX_IT_MAIL_DIR:-$WORK_DIR/mail}"
DEPRECATION_LOG="$WORK_DIR/deprecations.jsonl"
PHP_ERROR_LOG="$WORK_DIR/php-error.log"

export SENDEX_IT_MODX_DIR="$MODX_DIR"
export SENDEX_IT_PREFIX="$TABLE_PREFIX"
export SENDEX_IT_DB_HOST="$DB_HOST"
export SENDEX_IT_DB_PORT="$DB_PORT"
export SENDEX_IT_DB_NAME="$DB_NAME"
export SENDEX_IT_DB_USER="$DB_USER"
export SENDEX_IT_DB_PASS="$DB_PASS"
export SENDEX_IT_ADMIN_USER="$ADMIN_USER"
export SENDEX_IT_ADMIN_PASS="$ADMIN_PASS"
export SENDEX_IT_HTTP_PORT="$HTTP_PORT"
export SENDEX_IT_SMTP_PORT="$SMTP_PORT"
export SENDEX_IT_MAIL_DIR="$MAIL_DIR"
export SENDEX_IT_DEPRECATION_LOG="$DEPRECATION_LOG"
export SENDEX_IT_PHP_ERROR_LOG="$PHP_ERROR_LOG"

PHP_FLAGS=(
    -d error_reporting=E_ALL
    -d display_errors=0
    -d log_errors=1
    -d "error_log=$PHP_ERROR_LOG"
    -d "auto_prepend_file=$REPO_ROOT/tests/Integration/deprecation-prepend.php"
)

WEB_PID=""
SMTP_PID=""
WORKTREE_DIR=""

php_run() {
    "$PHP_BIN" "${PHP_FLAGS[@]}" "$@"
}

stop_services() {
    local pid
    for pid in "$WEB_PID" "$SMTP_PID"; do
        if [ -n "$pid" ] && kill "$pid" >/dev/null 2>&1; then
            wait "$pid" 2>/dev/null || true
        fi
    done
    WEB_PID=""
    SMTP_PID=""
}

cleanup() {
    stop_services
    if [ -n "$WORKTREE_DIR" ] && [ -d "$WORKTREE_DIR" ]; then
        git worktree remove --force "$WORKTREE_DIR" >/dev/null 2>&1 || true
    fi
}
trap cleanup EXIT

start_services() {
    mkdir -p "$MAIL_DIR"

    "$PHP_BIN" "$REPO_ROOT/tests/Integration/smtp-sink.php" "$SMTP_PORT" "$MAIL_DIR" \
        >"$WORK_DIR/smtp.log" 2>&1 &
    SMTP_PID=$!

    "$PHP_BIN" "${PHP_FLAGS[@]}" -S "127.0.0.1:$HTTP_PORT" -t "$MODX_DIR" \
        >"$WORK_DIR/web.log" 2>&1 &
    WEB_PID=$!

    SENDEX_IT_SMTP_PORT="$SMTP_PORT" "$PHP_BIN" -r '
        $port = (int) getenv("SENDEX_IT_SMTP_PORT");
        for ($i = 0; $i < 60; $i++) {
            $socket = @fsockopen("127.0.0.1", $port, $errno, $errstr, 1);
            if ($socket) {
                fclose($socket);
                exit(0);
            }
            usleep(500000);
        }
        exit(1);
    ' || {
        echo "SMTP sink did not start on port $SMTP_PORT" >&2
        cat "$WORK_DIR/smtp.log" >&2 || true
        return 1
    }

    local attempt status
    for attempt in $(seq 1 60); do
        status="$(curl -s -o /dev/null -w '%{http_code}' \
            "http://127.0.0.1:$HTTP_PORT/connectors/index.php?action=security/login" || true)"
        if [ -n "$status" ] && [ "$status" != "000" ]; then
            return 0
        fi
        sleep 0.5
    done

    echo "Web server did not become ready on port $HTTP_PORT" >&2
    cat "$WORK_DIR/web.log" >&2 || true
    return 1
}

begin_scenario() {
    echo "### Scenario: $1 (MODX ${MODX_VERSION})"
    stop_services
    rm -rf "$MAIL_DIR"
    mkdir -p "$MAIL_DIR"
    : >"$DEPRECATION_LOG"
    : >"$PHP_ERROR_LOG"
}

reset_db() {
    php_run "$REPO_ROOT/tests/Integration/reset-db.php"
}

install_modx() {
    MODX_VERSION="$MODX_VERSION" \
    MODX_DIR="$MODX_DIR" \
    MODX_ZIP="$MODX_ZIP" \
    PHP_BIN="$PHP_BIN" \
    DB_HOST="$DB_HOST" \
    DB_PORT="$DB_PORT" \
    DB_NAME="$DB_NAME" \
    DB_USER="$DB_USER" \
    DB_PASS="$DB_PASS" \
    TABLE_PREFIX="$TABLE_PREFIX" \
    ADMIN_USER="$ADMIN_USER" \
    ADMIN_PASS="$ADMIN_PASS" \
    ADMIN_EMAIL="$ADMIN_EMAIL" \
        "$REPO_ROOT/.github/scripts/install-modx.sh"
}

# Build the transport package from a source tree and install it (PKG_AUTO_INSTALL).
# Prints the produced zip path on stdout, everything else goes to stderr.
build_package() {
    local source_dir="$1"
    local label
    label="$(basename "$source_dir")"
    echo "==> Building transport package from $source_dir" >&2

    if ! (cd "$source_dir" && MODX_BASE_PATH="$MODX_DIR/" php_run _build/build.transport.php) \
        >"$WORK_DIR/build-$label.log" 2>&1; then
        cat "$WORK_DIR/build-$label.log" >&2
        return 1
    fi

    local zip
    zip="$(ls -t "$MODX_DIR/core/packages"/sendex-*.transport.zip 2>/dev/null | head -n 1 || true)"
    if [ -z "$zip" ]; then
        echo "No transport zip was produced in $MODX_DIR/core/packages" >&2
        tail -n 40 "$WORK_DIR/build-$label.log" >&2 || true
        return 1
    fi

    echo "$zip"
}

install_package() {
    php_run "$REPO_ROOT/tests/Integration/install-package.php" "$1"
}

# Run the installed cron twice: with the config path argument and with MODX_CONFIG_CORE.
run_cron() {
    local cron="$MODX_DIR/core/components/sendex/cron/send.php"
    if [ ! -f "$cron" ]; then
        echo "Installed cron script not found: $cron" >&2
        return 1
    fi

    local exit_arg=0
    local exit_env=0
    php_run "$cron" "$MODX_DIR/config.core.php" >"$WORK_DIR/cron-arg.log" 2>&1 || exit_arg=$?
    MODX_CONFIG_CORE="$MODX_DIR/config.core.php" php_run "$cron" \
        >"$WORK_DIR/cron-env.log" 2>&1 || exit_env=$?

    cat "$WORK_DIR/cron-arg.log" "$WORK_DIR/cron-env.log" >&2 || true

    SENDEX_IT_CRON_EXIT="$exit_arg" \
    SENDEX_IT_CRON_ENV_EXIT="$exit_env" \
    SENDEX_IT_CRON_OUTPUT="$WORK_DIR/cron-arg.log" \
    SENDEX_IT_CRON_OUTPUT_ENV="$WORK_DIR/cron-env.log" \
        php_run "$REPO_ROOT/tests/Integration/assert-cron.php"
}

scenario_fresh() {
    begin_scenario "fresh install + reinstall"
    reset_db
    install_modx

    local zip
    zip="$(build_package "$REPO_ROOT")"

    php_run "$REPO_ROOT/tests/Integration/assert-schema.php" --mode=fresh
    php_run "$REPO_ROOT/tests/Integration/seed-baseline.php"
    php_run "$REPO_ROOT/tests/Integration/prepare-cron-queue.php"

    start_services
    run_cron
    php_run "$REPO_ROOT/tests/Integration/connector-smoke.php"
    stop_services

    # Reinstall the same zip: migrations must stay idempotent and the data must survive.
    install_package "$zip"
    php_run "$REPO_ROOT/tests/Integration/assert-schema.php" --mode=fresh
    php_run "$REPO_ROOT/tests/Integration/assert-data-intact.php" --expect-queue=empty

    start_services
    php_run "$REPO_ROOT/tests/Integration/connector-health.php"
    stop_services

    php_run "$REPO_ROOT/tests/Integration/assert-logs.php"
}

scenario_upgrade_legacy() {
    begin_scenario "upgrade from 1.1.3"
    reset_db
    install_modx
    php_run "$REPO_ROOT/tests/Integration/fixtures/legacy-1.1.3.php"

    build_package "$REPO_ROOT" >/dev/null

    php_run "$REPO_ROOT/tests/Integration/assert-schema.php" --mode=upgrade
    php_run "$REPO_ROOT/tests/Integration/assert-upgrade-legacy.php"

    php_run "$REPO_ROOT/tests/Integration/seed-baseline.php"
    start_services
    php_run "$REPO_ROOT/tests/Integration/connector-smoke.php"
    stop_services

    php_run "$REPO_ROOT/tests/Integration/assert-logs.php"
}

scenario_upgrade_202() {
    begin_scenario "upgrade from 2.0.2"
    reset_db
    install_modx

    WORKTREE_DIR="$WORK_DIR/sendex-2.0.2"
    rm -rf "$WORKTREE_DIR"
    git worktree add --detach "$WORKTREE_DIR" v2.0.2 >&2
    (
        cd "$WORKTREE_DIR/core/components/sendex"
        composer install --no-interaction --no-dev --prefer-dist --no-progress >&2
    )

    build_package "$WORKTREE_DIR" >/dev/null

    php_run "$REPO_ROOT/tests/Integration/seed-baseline.php"
    php_run "$REPO_ROOT/tests/Integration/prepare-cron-queue.php"

    # The 2.0.2 baseline may emit its own deprecations/warnings; the gate applies to the
    # upgrade to the current code and to the post-upgrade operations.
    : >"$DEPRECATION_LOG"
    : >"$PHP_ERROR_LOG"
    rm -f "$MODX_DIR"/core/cache/logs/*.log "$MODX_DIR"/core/logs/*.log 2>/dev/null || true

    build_package "$REPO_ROOT" >/dev/null

    php_run "$REPO_ROOT/tests/Integration/assert-schema.php" --mode=upgrade
    php_run "$REPO_ROOT/tests/Integration/assert-data-intact.php" --expect-queue=present

    start_services
    run_cron
    php_run "$REPO_ROOT/tests/Integration/connector-smoke.php"
    stop_services

    php_run "$REPO_ROOT/tests/Integration/assert-logs.php"

    git worktree remove --force "$WORKTREE_DIR" >&2 || true
    WORKTREE_DIR=""
}

mkdir -p "$WORK_DIR"

if [ ! -s "$MODX_ZIP" ]; then
    echo "==> Downloading MODX ${MODX_VERSION}-pl"
    curl -fsSL -o "$MODX_ZIP" \
        "https://modx.s3.amazonaws.com/releases/${MODX_VERSION}/modx-${MODX_VERSION}-pl.zip"
fi

if [ ! -f "$REPO_ROOT/core/components/sendex/vendor/autoload.php" ]; then
    (
        cd "$REPO_ROOT/core/components/sendex"
        composer install --no-interaction --no-dev --prefer-dist --no-progress
    )
fi

SCENARIOS="${SENDEX_IT_SCENARIOS:-fresh upgrade-1.1.3 upgrade-2.0.2}"
for scenario in $SCENARIOS; do
    case "$scenario" in
        fresh)
            scenario_fresh
            ;;
        upgrade-1.1.3)
            scenario_upgrade_legacy
            ;;
        upgrade-2.0.2)
            scenario_upgrade_202
            ;;
        *)
            echo "Unknown scenario: $scenario" >&2
            exit 1
            ;;
    esac
done

echo "All integration scenarios passed for MODX ${MODX_VERSION}"
