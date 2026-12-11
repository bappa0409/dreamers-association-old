#!/usr/bin/env bash
# Point current at the previously activated release. Does not touch public_html,
# shared/.env, or the database.
set -euo pipefail

: "${DEPLOY_PATH:?DEPLOY_PATH is required}"

if [[ ! "$DEPLOY_PATH" =~ ^/home[0-9]*/[A-Za-z0-9._-]+/[A-Za-z0-9._/-]+$ ]]; then
  echo "DEPLOY_PATH must be an absolute directory under /home." >&2
  exit 1
fi

if [[ "$DEPLOY_PATH" == *..* || "$DEPLOY_PATH" == *public_html* ]]; then
  echo "DEPLOY_PATH must not contain '..' or public_html." >&2
  exit 1
fi

SHARED="${DEPLOY_PATH}/shared"
PREVIOUS_FILE="${SHARED}/previous_release"
LOCK="${DEPLOY_PATH}/.deploy.lock"

if [[ ! -f "${PREVIOUS_FILE}" ]]; then
  echo "No previous release is recorded. current was left unchanged." >&2
  exit 1
fi

PREVIOUS="$(tr -d '\r\n' < "${PREVIOUS_FILE}")"
PREVIOUS_ID="$(basename "${PREVIOUS}")"

if [[ "${PREVIOUS}" != "${DEPLOY_PATH}/releases/${PREVIOUS_ID}" || ! "${PREVIOUS_ID}" =~ ^[0-9]{14}-[0-9a-f]{7,40}$ || ! -f "${PREVIOUS}/artisan" ]]; then
  echo "Recorded previous release is not a valid release directory." >&2
  exit 1
fi

if ! mkdir "${LOCK}" 2>/dev/null; then
  echo "Another deploy holds ${LOCK}." >&2
  exit 1
fi
trap 'rmdir "${LOCK}"' EXIT

LEFT_BEHIND=""
if [[ -L "${DEPLOY_PATH}/current" ]]; then
  LEFT_BEHIND="$(readlink -f "${DEPLOY_PATH}/current")"
fi

ln -sfn "${PREVIOUS}" "${DEPLOY_PATH}/current.next"
mv -Tf "${DEPLOY_PATH}/current.next" "${DEPLOY_PATH}/current"

if [[ -n "${LEFT_BEHIND}" && "${LEFT_BEHIND}" != "${PREVIOUS}" ]]; then
  printf '%s\n' "${LEFT_BEHIND}" > "${PREVIOUS_FILE}"
fi

RELEASE_ID="$(basename "${PREVIOUS}")"
echo "ROLLED_BACK ${RELEASE_ID}"
