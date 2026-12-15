#!/usr/bin/env bash
set -euo pipefail
plugin="$(cd "$(dirname "${BASH_SOURCE[0]}")/restaurant-menu" && pwd)"
php_bin="${PHP_BINARY:-php}"
node_bin="${NODE_BINARY:-node}"
while IFS= read -r -d '' file; do
  "$php_bin" -l "$file" >/dev/null
done < <(find "$plugin" -type f -name '*.php' -print0)
for suite in "$plugin"/tests/*-test.php; do
  "$php_bin" "$suite"
done
for script in "$plugin"/assets/*.js; do
  "$node_bin" --check "$script"
done
