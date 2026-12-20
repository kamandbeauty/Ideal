#!/usr/bin/env bash
# Keep real WordPress symbols and standalone doubles out of each other's analysis.
# All tracked PHP remains subject to lint, PHPCS and level-5 PHPStan.
set -uo pipefail
ROOT="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
cd "$ROOT"
bin="tools/wp-quality/vendor/bin"
status=0
mapfile -d '' -t files < <(git ls-files -z '*.php')
wordpress_files=()
fixture_files=()
for file in "${files[@]}"; do
  php -l "$file" || status=1
  case "$file" in
    tests/apartano-wp-*.php) wordpress_files+=("$file") ;;
    tests/fixtures/*) ;; # Helper classes are analysed with their own entry script below.
    tests/*.php) fixture_files+=("$file") ;;
    *) wordpress_files+=("$file") ;;
  esac
done

printf '\n=== PHPCS: all tracked PHP ===\n'
"$bin/phpcs" --standard=tools/wp-quality/phpcs.xml.dist --extensions=php --report=full,summary -s "${files[@]}" || status=1

# Production and real WordPress smoke tests share actual WordPress type information.
printf '\n=== PHPStan: WordPress code and integration tests ===\n'
"$bin/phpstan" analyse --configuration=tools/wp-quality/phpstan.neon --no-progress "${wordpress_files[@]}" || status=1

# These executable regressions each define their own functions/classes. They are
# separate PHP processes at runtime, so analyze and execute each independently.
for file in "${fixture_files[@]}"; do
  printf '\n=== PHPStan fixture: %s ===\n' "$file"
  fixture_context=("$file")
  stem="$(basename "$file" .php)"
  for helper in "tests/fixtures/$stem/"*.php; do
    [ -f "$helper" ] && fixture_context+=("$helper")
  done
  case "$stem" in
    manager-workspace|wordpress-privacy|wordpress-recurring)
      fixture_context+=("tests/fixtures/shared/class-wp-error.php")
      ;;
  esac
  "$bin/phpstan" analyse --configuration=tools/wp-quality/phpstan-fixtures.neon --no-progress "${fixture_context[@]}" || status=1
  printf '\n=== Runtime fixture: %s ===\n' "$file"
  php -d error_reporting=E_ALL "$file" || status=1
done
exit "$status"
