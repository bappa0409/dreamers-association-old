#!/usr/bin/env bash
# Delete old release directories after a successful activation.
# Never deletes the live release, the recorded previous release, or shared data.
set -euo pipefail

: "${DEPLOY_PATH:?DEPLOY_PATH is required}"
KEEP="${KEEP:-5}"

if [[ ! "$KEEP" =~ ^[0-9]+$ || "$KEEP" -lt 2 ]]; then
  echo "KEEP must be an integer of at least 2." >&2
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

CURRENT=""
PREVIOUS=""
if [[ -L "${DEPLOY_PATH}/current" ]]; then
  CURRENT="$(readlink -f "${DEPLOY_PATH}/current")"
fi
if [[ -f "${DEPLOY_PATH}/shared/previous_release" ]]; then
  PREVIOUS="$(tr -d '\r\n' < "${DEPLOY_PATH}/shared/previous_release")"
fi

mapfile -t RELEASES < <(find "${DEPLOY_PATH}/releases" -mindepth 1 -maxdepth 1 -type d -printf '%T@ %p\n' | sort -nr | awk '{print $2}')

if [[ "${#RELEASES[@]}" -eq 0 ]]; then
  exit 0
fi

INDEX=0
for RELEASE in "${RELEASES[@]}"; do
  INDEX=$((INDEX + 1))
  if [[ "$INDEX" -le "$KEEP" || "$RELEASE" == "$CURRENT" || "$RELEASE" == "$PREVIOUS" ]]; then
    continue
  fi
  rm -rf "${RELEASE}"
  echo "PRUNED $(basename "${RELEASE}")"
done
