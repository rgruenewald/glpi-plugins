# shellcheck shell=bash
# Source only after the plugin's package verifier has succeeded.
extract_package() {
  local archive=$1 destination=$2 checksum
  checksum=$(sha256sum "$archive")
  if [[ -n ${RELEASE_ARCHIVE_HASHES:-} ]]; then
    grep -Fxq -- "$checksum" "$RELEASE_ARCHIVE_HASHES" || {
      echo "Archive differs from CI build: $archive" >&2
      return 1
    }
  fi
  echo "Extracting SHA-256: $checksum"
  tar -xzf "$archive" -C "$destination"
}
