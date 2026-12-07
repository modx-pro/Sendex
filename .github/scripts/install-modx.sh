#!/usr/bin/env bash
#
# Install MODX Revolution from an official release zip through the CLI setup.
#
# Shared by the release build (MODX 2.8.8) and by the integration matrix
# (MODX 2.8 / 3.x) so both run the exact same install path (#175).
#
# Required env:
#   MODX_VERSION   e.g. 2.8.8 or 3.2.4
#   MODX_DIR       target directory (wiped before the install)
# Optional env:
#   MODX_RELEASE   release suffix, default "pl"
#   MODX_ZIP       pre-downloaded zip to reuse instead of downloading
#   MODX_ZIP_URL   download URL override
#   PHP_BIN        php binary, default "php"
#   DB_HOST/DB_PORT/DB_NAME/DB_USER/DB_PASS/TABLE_PREFIX
#   ADMIN_USER/ADMIN_PASS/ADMIN_EMAIL

set -euo pipefail

PHP_BIN="${PHP_BIN:-php}"
MODX_VERSION="${MODX_VERSION:?MODX_VERSION is required (e.g. 2.8.8)}"
MODX_RELEASE="${MODX_RELEASE:-pl}"
MODX_DIR="${MODX_DIR:?MODX_DIR is required}"
MODX_ZIP_URL="${MODX_ZIP_URL:-https://modx.s3.amazonaws.com/releases/${MODX_VERSION}/modx-${MODX_VERSION}-${MODX_RELEASE}.zip}"

DB_HOST="${DB_HOST:-127.0.0.1}"
DB_PORT="${DB_PORT:-3306}"
DB_NAME="${DB_NAME:-modx}"
DB_USER="${DB_USER:-root}"
DB_PASS="${DB_PASS:-root}"
TABLE_PREFIX="${TABLE_PREFIX:-modx_}"
ADMIN_USER="${ADMIN_USER:-admin}"
ADMIN_PASS="${ADMIN_PASS:-AdminAdmin1}"
ADMIN_EMAIL="${ADMIN_EMAIL:-admin@example.com}"

workdir="$(mktemp -d)"
trap 'rm -rf "$workdir"' EXIT

zip="${MODX_ZIP:-}"
if [ -z "$zip" ]; then
    zip="$workdir/modx.zip"
    echo "==> Downloading MODX ${MODX_VERSION}-${MODX_RELEASE}"
    curl -fsSL -o "$zip" "$MODX_ZIP_URL"
fi
if [ ! -s "$zip" ]; then
    echo "MODX zip is missing or empty: $zip" >&2
    exit 1
fi

echo "==> Unpacking MODX into ${MODX_DIR}"
rm -rf "$MODX_DIR"
mkdir -p "$MODX_DIR"
unzip -q "$zip" -d "$workdir/unpacked"
extracted="$workdir/unpacked/modx-${MODX_VERSION}-${MODX_RELEASE}"
if [ ! -d "$extracted" ]; then
    echo "Unexpected zip layout, expected ${extracted}" >&2
    ls -la "$workdir/unpacked" >&2
    exit 1
fi
cp -R "$extracted/." "$MODX_DIR/"

xml_escape() {
    printf '%s' "$1" | sed -e 's/&/\&amp;/g' -e 's/</\&lt;/g' -e 's/>/\&gt;/g' -e 's/"/\&quot;/g' -e "s/'/\&apos;/g"
}

# MODX setup reads the port from `database_server` ("host:port"), not from a separate node.
cat > "$MODX_DIR/setup/config.xml" <<XML
<modx>
<database_type>mysql</database_type>
<database_server>$(xml_escape "${DB_HOST}:${DB_PORT}")</database_server>
<database>$(xml_escape "${DB_NAME}")</database>
<database_user>$(xml_escape "${DB_USER}")</database_user>
<database_password>$(xml_escape "${DB_PASS}")</database_password>
<database_connection_charset>utf8mb4</database_connection_charset>
<database_charset>utf8mb4</database_charset>
<database_collation>utf8mb4_unicode_ci</database_collation>
<table_prefix>$(xml_escape "${TABLE_PREFIX}")</table_prefix>
<https_port>443</https_port>
<http_host>localhost</http_host>
<inplace>0</inplace>
<unpacked>0</unpacked>
<language>en</language>
<cmsadmin>$(xml_escape "${ADMIN_USER}")</cmsadmin>
<cmspassword>$(xml_escape "${ADMIN_PASS}")</cmspassword>
<cmsadminemail>$(xml_escape "${ADMIN_EMAIL}")</cmsadminemail>
<core_path>$(xml_escape "${MODX_DIR}/core/")</core_path>
<context_mgr_path>$(xml_escape "${MODX_DIR}/manager/")</context_mgr_path>
<context_mgr_url>/manager/</context_mgr_url>
<context_connectors_path>$(xml_escape "${MODX_DIR}/connectors/")</context_connectors_path>
<context_connectors_url>/connectors/</context_connectors_url>
<context_web_path>$(xml_escape "${MODX_DIR}/")</context_web_path>
<context_web_url>/</context_web_url>
<remove_setup_directory>0</remove_setup_directory>
</modx>
XML

echo "==> Running MODX CLI setup"
(
    cd "$MODX_DIR"
    "$PHP_BIN" setup/index.php --installmode=new --config="$MODX_DIR/setup/config.xml"
)

if [ ! -f "$MODX_DIR/core/config/config.inc.php" ]; then
    echo "MODX setup finished without core/config/config.inc.php" >&2
    exit 1
fi

# The CLI setup writes a stub config.inc.php and still exits 0 when it cannot reach the
# database, so verify the schema really landed before callers build on top of it.
DB_HOST="$DB_HOST" DB_PORT="$DB_PORT" DB_NAME="$DB_NAME" DB_USER="$DB_USER" DB_PASS="$DB_PASS" \
    "$PHP_BIN" -r '
$dsn = sprintf("mysql:host=%s;port=%s;dbname=%s;charset=utf8mb4", getenv("DB_HOST"), getenv("DB_PORT"), getenv("DB_NAME"));
try {
    $pdo = new PDO($dsn, getenv("DB_USER"), getenv("DB_PASS"), array(PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION));
    $stmt = $pdo->query("SELECT COUNT(*) FROM information_schema.tables WHERE table_schema = " . $pdo->quote(getenv("DB_NAME")));
    $tables = (int) $stmt->fetchColumn();
} catch (Throwable $e) {
    fwrite(STDERR, "MODX install verification failed: " . $e->getMessage() . "\n");
    exit(1);
}
if ($tables < 10) {
    fwrite(STDERR, "MODX install verification failed: only {$tables} tables in " . getenv("DB_NAME") . "\n");
    exit(1);
}
echo "==> Verified {$tables} MODX tables in " . getenv("DB_NAME") . "\n";
'

echo "==> MODX ${MODX_VERSION}-${MODX_RELEASE} installed at ${MODX_DIR}"
