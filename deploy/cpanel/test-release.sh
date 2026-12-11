#!/usr/bin/env bash
# Local checks for the cPanel release scripts. Uses a stub PHP binary.
set -euo pipefail

ROOT="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"
WORK="$(mktemp -d /home/ubuntu/cpanel-deploy-test.XXXXXX)"
trap 'rm -rf "${WORK}"' EXIT

PHP_STUB="${WORK}/php"
ARTISAN_LOG="${WORK}/artisan.log"
cat > "${PHP_STUB}" << 'EOF'
#!/usr/bin/env bash
if [[ "${1:-}" == "-r" ]]; then
  exit 0
fi
printf '%s\n' "$*" >> "${ARTISAN_LOG}"
exit 0
EOF
chmod 755 "${PHP_STUB}"

deploy_path() {
  printf '%s\n' "${WORK}/home/cpaneluser/dreamers-association"
}

make_release() {
  local id="$1"
  local release
  release="$(deploy_path)/releases/${id}"
  mkdir -p "${release}/deploy/cpanel" "${release}/public" "${release}/bootstrap/cache" "${release}/storage/fonts" "${release}/storage/app/public"
  printf '<?php\n' > "${release}/artisan"
  printf '<?php\n' > "${release}/deploy/cpanel/health-check.php"
  printf 'font\n' > "${release}/storage/fonts/NotoSans-Regular.ttf"
  printf '%s\n' "${id}" > "${release}/storage/app/public/from-release.txt"
}

BASE="$(deploy_path)"
mkdir -p "${BASE}/shared" "${BASE}/releases"
printf 'DB_CONNECTION=mysql\nDB_DATABASE=assoc_prod\n' > "${BASE}/shared/.env"
ENV_BEFORE="$(cksum "${BASE}/shared/.env")"
printf 'keep-me\n' > "${BASE}/shared-upload-marker"
mkdir -p "${BASE}/shared/storage/app/public"
printf 'existing-upload\n' > "${BASE}/shared/storage/app/public/existing.txt"

export PHP_BIN="${PHP_STUB}"
export ARTISAN_LOG

echo "rejects public_html"
if DEPLOY_PATH="/home/cpaneluser/public_html" RELEASE_ID="20261211120000-abc1234" bash "${ROOT}/activate.sh"; then
  echo "public_html path was accepted" >&2
  exit 1
fi

echo "rejects sqlite production env"
SQLITE_BASE="${WORK}/home/cpaneluser/sqlite-app"
mkdir -p "${SQLITE_BASE}/shared" "${SQLITE_BASE}/releases/20261211120000-abc1234/deploy/cpanel" "${SQLITE_BASE}/releases/20261211120000-abc1234/public"
printf '<?php\n' > "${SQLITE_BASE}/releases/20261211120000-abc1234/artisan"
printf '<?php\n' > "${SQLITE_BASE}/releases/20261211120000-abc1234/deploy/cpanel/health-check.php"
printf 'DB_CONNECTION=sqlite\n' > "${SQLITE_BASE}/shared/.env"
if DEPLOY_PATH="${SQLITE_BASE}" RELEASE_ID="20261211120000-abc1234" PHP_BIN="${PHP_STUB}" bash "${ROOT}/activate.sh"; then
  echo "sqlite .env was accepted" >&2
  exit 1
fi

echo "rejects a missing production env"
MISSING_BASE="${WORK}/home/cpaneluser/missing-env"
mkdir -p "${MISSING_BASE}/releases/20261211120000-abc1234/deploy/cpanel" "${MISSING_BASE}/releases/20261211120000-abc1234/public" "${MISSING_BASE}/shared"
printf '<?php\n' > "${MISSING_BASE}/releases/20261211120000-abc1234/artisan"
printf '<?php\n' > "${MISSING_BASE}/releases/20261211120000-abc1234/deploy/cpanel/health-check.php"
if DEPLOY_PATH="${MISSING_BASE}" RELEASE_ID="20261211120000-abc1234" PHP_BIN="${PHP_STUB}" bash "${ROOT}/activate.sh"; then
  echo "missing .env was accepted" >&2
  exit 1
fi

FIRST="20261211120000-abc1234"
SECOND="20261211120100-def5678"
THIRD="20261211120200-aaa1111"
FOURTH="20261211120300-bbb2222"

make_release "${FIRST}"
DEPLOY_PATH="${BASE}" RELEASE_ID="${FIRST}" PHP_BIN="${PHP_STUB}" bash "${ROOT}/activate.sh"

if [[ "$(cksum "${BASE}/shared/.env")" != "${ENV_BEFORE}" ]]; then
  echo "shared .env was modified" >&2
  exit 1
fi
if [[ "$(readlink -f "${BASE}/current")" != "${BASE}/releases/${FIRST}" ]]; then
  echo "current does not point at the first release" >&2
  exit 1
fi
if [[ ! -L "${BASE}/releases/${FIRST}/.env" ]]; then
  echo "release .env is not a symlink" >&2
  exit 1
fi
if [[ "$(readlink -f "${BASE}/releases/${FIRST}/.env")" != "$(readlink -f "${BASE}/shared/.env")" ]]; then
  echo "release .env does not point at shared .env" >&2
  exit 1
fi
if [[ "$(cat "${BASE}/shared/storage/app/public/existing.txt")" != "existing-upload" ]]; then
  echo "existing shared upload was overwritten" >&2
  exit 1
fi
if [[ "$(cat "${BASE}/shared/storage/fonts/NotoSans-Regular.ttf")" != "font" ]]; then
  echo "font was not copied into shared storage" >&2
  exit 1
fi
if [[ "$(cat "${BASE}/releases/${FIRST}/public/deploy-release.txt")" != "${FIRST}" ]]; then
  echo "release id file was not written" >&2
  exit 1
fi
if grep -Eq 'migrate|db:wipe|db:seed' "${ARTISAN_LOG}"; then
  echo "a database command was executed" >&2
  cat "${ARTISAN_LOG}" >&2
  exit 1
fi
if [[ -e "${WORK}/home/cpaneluser/public_html" ]]; then
  echo "public_html was created" >&2
  exit 1
fi

printf 'kept\n' > "${BASE}/shared/storage/fonts/NotoSans-Regular.ttf"
make_release "${SECOND}"
printf 'replaced\n' > "${BASE}/releases/${SECOND}/storage/fonts/NotoSans-Regular.ttf"
DEPLOY_PATH="${BASE}" RELEASE_ID="${SECOND}" PHP_BIN="${PHP_STUB}" bash "${ROOT}/activate.sh"
if [[ "$(cat "${BASE}/shared/storage/fonts/NotoSans-Regular.ttf")" != "kept" ]]; then
  echo "shared font was overwritten" >&2
  exit 1
fi
if [[ "$(readlink -f "${BASE}/current")" != "${BASE}/releases/${SECOND}" ]]; then
  echo "current did not move to the second release" >&2
  exit 1
fi
if [[ "$(tr -d '\n' < "${BASE}/shared/previous_release")" != "${BASE}/releases/${FIRST}" ]]; then
  echo "previous release was not recorded" >&2
  exit 1
fi

DEPLOY_PATH="${BASE}" bash "${ROOT}/rollback.sh" | grep -q "ROLLED_BACK ${FIRST}"
if [[ "$(readlink -f "${BASE}/current")" != "${BASE}/releases/${FIRST}" ]]; then
  echo "rollback did not restore the first release" >&2
  exit 1
fi

make_release "${THIRD}"
make_release "${FOURTH}"
DEPLOY_PATH="${BASE}" RELEASE_ID="${THIRD}" PHP_BIN="${PHP_STUB}" bash "${ROOT}/activate.sh"
DEPLOY_PATH="${BASE}" RELEASE_ID="${FOURTH}" PHP_BIN="${PHP_STUB}" bash "${ROOT}/activate.sh"
touch -d '2026-12-11 12:00:00' "${BASE}/releases/${FIRST}"
touch -d '2026-12-11 12:01:00' "${BASE}/releases/${SECOND}"
touch -d '2026-12-11 12:02:00' "${BASE}/releases/${THIRD}"
touch -d '2026-12-11 12:03:00' "${BASE}/releases/${FOURTH}"
DEPLOY_PATH="${BASE}" KEEP=2 bash "${ROOT}/prune.sh"
if [[ ! -d "${BASE}/releases/${FOURTH}" || ! -d "${BASE}/releases/${THIRD}" ]]; then
  echo "prune removed the live or previous release" >&2
  exit 1
fi
if [[ -d "${BASE}/releases/${FIRST}" ]]; then
  echo "prune kept an older release" >&2
  exit 1
fi

if grep -Eq 'artisan migrate|artisan db:' "${ROOT}/activate.sh" "${ROOT}/rollback.sh" "${ROOT}/prune.sh"; then
  echo "deploy scripts contain a database artisan command" >&2
  exit 1
fi

echo "cpanel release scripts passed"
