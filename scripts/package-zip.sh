#!/usr/bin/env bash
set -euo pipefail

SCRIPT_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"
REPO_ROOT="$(cd "${SCRIPT_DIR}/.." && pwd)"
OUT_DIR="${REPO_ROOT}/release"

EXPECTED_VERSION=""
while [[ $# -gt 0 ]]; do
  case "$1" in
    --version)
      EXPECTED_VERSION="${2#v}"
      shift 2
      ;;
    *)
      echo "Unknown argument: $1" >&2
      exit 1
      ;;
  esac
done

VERSION="$(tr -d '[:space:]' < "${REPO_ROOT}/VERSION")"
if [ -z "${VERSION}" ]; then
  echo "ERROR: VERSION file is empty" >&2
  exit 1
fi

CONST_VERSION="$(sed -nE "s/^[[:space:]]*public const VERSION = '([^']+)';/\1/p" "${REPO_ROOT}/src/SeopulGuestPost.php")"
if [ "${CONST_VERSION}" != "${VERSION}" ]; then
  echo "ERROR: Version drift detected: VERSION='${VERSION}' vs SeopulGuestPost::VERSION='${CONST_VERSION}'" >&2
  exit 1
fi

if [[ -n "${EXPECTED_VERSION}" && "${EXPECTED_VERSION}" != "${VERSION}" ]]; then
  echo "ERROR: Requested version '${EXPECTED_VERSION}' does not match VERSION '${VERSION}'" >&2
  exit 1
fi

mkdir -p "${OUT_DIR}"
rm -f "${OUT_DIR}"/seopul-laravel-sdk-*.zip "${OUT_DIR}/SHA256SUMS.txt"

ZIP_NAME="seopul-laravel-sdk-v${VERSION}.zip"
LATEST_NAME="seopul-laravel-sdk-latest.zip"
ZIP_PATH="${OUT_DIR}/${ZIP_NAME}"
LATEST_PATH="${OUT_DIR}/${LATEST_NAME}"

STAGE_ROOT="$(mktemp -d)"
trap 'rm -rf "${STAGE_ROOT}"' EXIT

STAGE_DIR="${STAGE_ROOT}/seopul-laravel-sdk"
mkdir -p "${STAGE_DIR}"

cp "${REPO_ROOT}/composer.json" "${STAGE_DIR}/"
cp "${REPO_ROOT}/VERSION" "${STAGE_DIR}/"
cp "${REPO_ROOT}/README.md" "${STAGE_DIR}/"
cp "${REPO_ROOT}/LICENSE" "${STAGE_DIR}/"
cp -R "${REPO_ROOT}/config" "${STAGE_DIR}/"
cp -R "${REPO_ROOT}/resources" "${STAGE_DIR}/"
cp -R "${REPO_ROOT}/src" "${STAGE_DIR}/"

find "${STAGE_DIR}" \( -name '.DS_Store' -o -name '.gitkeep' \) -delete

(cd "${STAGE_ROOT}" && zip -rq "${ZIP_PATH}" "seopul-laravel-sdk")
cp -f "${ZIP_PATH}" "${LATEST_PATH}"

(
  cd "${OUT_DIR}"
  if command -v sha256sum >/dev/null 2>&1; then
    sha256sum "${ZIP_NAME}" "${LATEST_NAME}" > SHA256SUMS.txt
  else
    shasum -a 256 "${ZIP_NAME}" "${LATEST_NAME}" > SHA256SUMS.txt
  fi
)

cat "${OUT_DIR}/SHA256SUMS.txt"
