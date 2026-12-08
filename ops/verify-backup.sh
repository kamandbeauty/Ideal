#!/usr/bin/env bash
# Verify a trusted backup before any manual restore. Does not overwrite a site.
# Usage: bash verify-backup.sh archive.tar.age /private/age-identity /private/verify-dir
set -euo pipefail
umask 077
[[ $# == 3 ]] || { echo "Usage: verify-backup.sh ARCHIVE AGE_IDENTITY PRIVATE_VERIFY_DIR" >&2; exit 64; }
for bin in age tar realpath mktemp sha256sum stat; do command -v "$bin" >/dev/null || exit 69; done
archive=$(realpath -e -- "$1")
identity=$(realpath -e -- "$2")
out=$(realpath -e -- "$3")
[[ -f "$archive" && -f "$identity" && -d "$out" && "$out" != "/" ]] || exit 64
[[ -O "$out" && "$(stat -c %a -- "$out")" == 700 ]] || { echo "Verification directory must be owned by this user and mode 0700." >&2; exit 64; }
stage=$(mktemp -d "$out/.mcp-verify.XXXXXXXX")
trap 'rm -rf -- "$stage"' EXIT
age -d -i "$identity" -o "$stage/payload.tar" "$archive"
# Extract exactly expected regular file contents to fixed destination paths;
# do not unpack arbitrary archive member paths or follow archived symlinks.
for member in manifest.txt SHA256SUMS database.sql wp-config.php wordpress-files.tar; do
  tar -xOf "$stage/payload.tar" -- "$member" > "$stage/$member"
  [[ -s "$stage/$member" ]] || exit 65
done
grep -qx 'format=mcp-wordpress-backup-v1' "$stage/manifest.txt"
# Do not let a malicious checksum manifest select arbitrary host paths.
for f in database.sql wp-config.php wordpress-files.tar manifest.txt; do
  expected=$(awk -v file="$f" '$2==file && NF==2 {print $1}' "$stage/SHA256SUMS")
  [[ "$expected" =~ ^[0-9a-f]{64}$ ]] || exit 65
  actual=$(sha256sum "$stage/$f"); [[ "${actual%% *}" == "$expected" ]] || exit 65
done
tar -tf "$stage/wordpress-files.tar" >/dev/null
echo "Archive decrypted and checksums verified. No site files or database modified."
