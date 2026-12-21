#!/usr/bin/env bash
set -euo pipefail

cd "$(dirname "$0")/.."
project="$PWD"
test -f wordpress-plugin/assets/app/.vite/manifest.json
temp="$(mktemp -d)"
trap 'rm -rf "$temp"' EXIT
mkdir -p "$temp/medbooking" dist
cp -R wordpress-plugin/medbooking.php wordpress-plugin/src wordpress-plugin/assets "$temp/medbooking/"
cp docs/Vazirmatn-LICENSE "$temp/medbooking/assets/"
(
  cd "$temp"
  zip -q -r "$temp/medbooking-plugin-alpha.zip" medbooking
)
mv "$temp/medbooking-plugin-alpha.zip" "$project/dist/"
unzip -tq "$project/dist/medbooking-plugin-alpha.zip"
