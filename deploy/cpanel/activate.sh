#!/usr/bin/env bash
# Activate a release that is already uploaded to $DEPLOY_PATH/releases/$RELEASE_ID.
# Does not modify public_html, does not write the production .env, and does not
# run migrations or any other database-changing Artisan command.
set -euo pipefail

: "${DEPLOY_PATH:?DEPLOY_PATH is required}"
: "${RELEASE_ID:?RELEASE_ID is required}"

if [[ ! "$RELEASE_ID" =~ ^[0-9]{14}-[0-9a-f]{7,40}$ ]]; then
  echo "Invalid RELEASE_ID." >&2
  exit 1
fi

if [[ ! "$DEPLOY_PATH" =~ ^/home[0-9]*/[A-Za-z0-9._-]+/[A-Za-z0-9._/-]+$ ]]; then
  echo "DEPLOY_PATH must be an absolute directory under /home." >&2
  exit 1
fi

if [[ "$DEPLOY_PATH" == *..* || "$DEPLOY_PATH" == *public_html* ]]; then
  echo "DEPLOY_PATH must not contain '..' or public_html." >&2
  exit 1
fi

RELEASE="${DEPLOY_PATH}/releases/${RELEASE_ID}"
SHARED="${DEPLOY_PATH}/shared"
LOCK="${DEPLOY_PATH}/.deploy.lock"

if [[ ! -f "${RELEASE}/artisan" || ! -f "${RELEASE}/deploy/cpanel/health-check.php" ]]; then
  echo "Release ${RELEASE_ID} is not a complete application directory." >&2
  exit 1
fi

if [[ ! -f "${SHARED}/.env" ]]; then
  echo "Missing ${SHARED}/.env. Create the production .env on the server before deploying. This script will not create or replace it." >&2
  exit 1
fi

if ! grep -Eq '^DB_CONNECTION=["'\'']?mysql["'\'']?[[:space:]]*$' "${SHARED}/.env"; then
  echo "Refusing deploy: shared/.env must set DB_CONNECTION=mysql." >&2
  exit 1
fi

if ! mkdir "${LOCK}" 2>/dev/null; then
  echo "Another deploy holds ${LOCK}." >&2
  exit 1
fi
trap 'rmdir "${LOCK}"' EXIT

if [[ -n "${PHP_BIN:-}" ]]; then
  if [[ ! "${PHP_BIN}" =~ ^/[A-Za-z0-9._/-]+$ || ! -x "${PHP_BIN}" ]]; then
    echo "PHP_BIN must be an absolute executable path." >&2
    exit 1
  fi
  PHP="${PHP_BIN}"
elif [[ -x /usr/local/bin/ea-php83 ]]; then
  PHP=/usr/local/bin/ea-php83
elif command -v ea-php83 >/dev/null 2>&1; then
  PHP="$(command -v ea-php83)"
elif command -v php >/dev/null 2>&1; then
  PHP="$(command -v php)"
else
  echo "PHP 8.3 was not found. Set PHP_BIN to the cPanel ea-php83 binary." >&2
  exit 1
fi

if ! "${PHP}" -r 'exit(PHP_VERSION_ID >= 80300 && PHP_VERSION_ID < 80400 ? 0 : 1);'; then
  echo "Refusing deploy: ${PHP} is not PHP 8.3." >&2
  exit 1
fi

mkdir -p \
  "${SHARED}/storage/app/public" \
  "${SHARED}/storage/app/private" \
  "${SHARED}/storage/app/firebase" \
  "${SHARED}/storage/framework/cache/data" \
  "${SHARED}/storage/framework/sessions" \
  "${SHARED}/storage/framework/views" \
  "${SHARED}/storage/framework/testing" \
  "${SHARED}/storage/logs" \
  "${SHARED}/storage/fonts"

if [[ -d "${RELEASE}/storage/fonts" ]]; then
  while IFS= read -r -d '' font; do
    dest="${SHARED}/storage/fonts/$(basename "${font}")"
    if [[ ! -e "${dest}" ]]; then
      cp -a "${font}" "${dest}"
    fi
  done < <(find "${RELEASE}/storage/fonts" -maxdepth 1 -type f -print0)
fi

# Remove the release-local storage directory, never a symlink target.
if [[ -L "${RELEASE}/storage" ]]; then
  rm -f "${RELEASE}/storage"
elif [[ -e "${RELEASE}/storage" ]]; then
  rm -rf "${RELEASE}/storage"
fi
ln -s "${SHARED}/storage" "${RELEASE}/storage"

if [[ -e "${RELEASE}/.env" && ! -L "${RELEASE}/.env" ]]; then
  rm -f "${RELEASE}/.env"
fi
ln -sfn "${SHARED}/.env" "${RELEASE}/.env"

mkdir -p "${RELEASE}/bootstrap/cache"
chmod u+rwx "${RELEASE}/bootstrap/cache"
chmod -R u+rwX "${SHARED}/storage" "${RELEASE}/bootstrap/cache"

ENV_CHECKSUM="$(cksum "${SHARED}/.env")"

(
  cd "${RELEASE}"
  "${PHP}" artisan config:clear --ansi
  "${PHP}" artisan config:cache --ansi
  "${PHP}" artisan view:cache --ansi
  "${PHP}" artisan storage:link --ansi
  "${PHP}" deploy/cpanel/health-check.php
)

if [[ "$(cksum "${SHARED}/.env")" != "${ENV_CHECKSUM}" ]]; then
  echo "Refusing to continue: shared/.env changed during activation." >&2
  exit 1
fi

printf '%s\n' "${RELEASE_ID}" > "${RELEASE}/public/deploy-release.txt"

if [[ -L "${DEPLOY_PATH}/current" ]]; then
  readlink -f "${DEPLOY_PATH}/current" > "${SHARED}/previous_release"
fi

ln -sfn "${RELEASE}" "${DEPLOY_PATH}/current.next"
mv -Tf "${DEPLOY_PATH}/current.next" "${DEPLOY_PATH}/current"

echo "ACTIVATED ${RELEASE_ID}"
