#!/usr/bin/env bash
# Run by the site owner from a trusted host shell, not via MCP.
# Usage: bash backup.sh /absolute/wordpress/root /private/backups age1...
set -euo pipefail
umask 077
if [[ $# != 3 ]]; then echo "Usage: backup.sh WP_ROOT PRIVATE_BACKUP_DIR AGE_PUBLIC_RECIPIENT" >&2; exit 64; fi
for bin in wp age tar realpath mktemp sha256sum stat flock; do command -v "$bin" >/dev/null || { echo "Missing dependency: $bin" >&2; exit 69; }; done
root=$(realpath -e -- "$1")
out=$(realpath -e -- "$2")
recipient="$3"
[[ -d "$root" && -d "$out" && "$root" != "/" && "$out" != "/" ]] || exit 64
[[ -O "$out" && "$(stat -c %a -- "$out")" == 700 ]] || { echo "Backup directory must be owned by this user and mode 0700." >&2; exit 64; }
[[ "$out/" != "$root/"* && "$root/" != "$out/"* ]] || { echo "Backup directory must be separate from WordPress root." >&2; exit 64; }
[[ "$recipient" =~ ^age1[0-9a-z]+$ ]] || { echo "Provide an age public recipient, not a private key." >&2; exit 64; }
[[ -f "$root/wp-load.php" ]] || { echo "WordPress root invalid." >&2; exit 64; }
# The permanent lock path is not a marker of ownership; the kernel releases
# flock after all owning descriptors close, including after process death.
[[ ! -L "$out/.mcp-backup.lock" ]] || exit 64
exec 9>"$out/.mcp-backup.lock"
flock -n 9 || { echo "Another backup is running." >&2; exit 75; }
# wp-config.php can be one directory above root; capture it separately.
config=$(wp --path="$root" --skip-plugins --skip-themes config path)
config=$(realpath -e -- "$config")
[[ -f "$config" ]] || exit 65
stage=$(mktemp -d "$out/.mcp-backup.XXXXXXXX")
trap 'rm -rf -- "$stage"' EXIT
stamp=$(date -u +%Y%m%dT%H%M%SZ)
base="wordpress-$stamp-$(basename "$stage")"
mkdir -p "$stage/payload"
wp --path="$root" --skip-plugins --skip-themes db export "$stage/payload/database.sql" --single-transaction --quick
[[ -s "$stage/payload/database.sql" ]] || { echo "Empty SQL export." >&2; exit 65; }
cp -- "$config" "$stage/payload/wp-config.php"
# Include all root files, including uploads and hidden files. Symlinks are
# recorded as links, never followed; external storage needs its own backup.
tar -C "$root" -cf "$stage/payload/wordpress-files.tar" .
printf 'format=mcp-wordpress-backup-v1\ncreated_utc=%s\nconfig_location=%s\n' "$stamp" "$([[ "$config" == "$root/wp-config.php" ]] && echo root || echo external)" > "$stage/payload/manifest.txt"
(cd "$stage/payload"; sha256sum database.sql wp-config.php wordpress-files.tar manifest.txt > SHA256SUMS)
tar -C "$stage/payload" -cf - database.sql wp-config.php wordpress-files.tar manifest.txt SHA256SUMS | age -r "$recipient" -o "$stage/$base.tar.age"
[[ -s "$stage/$base.tar.age" ]] || exit 65
mv -- "$stage/$base.tar.age" "$out/$base.tar.age"
printf 'Encrypted archive: %s\n' "$out/$base.tar.age"
printf 'Keep the private identity offline. Test restoration on a disposable site.\n'
