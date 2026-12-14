#!/usr/bin/env bash
# Run from any working directory; do not stop after the first failed check.
set -u
ROOT="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
cd "$ROOT"
mkdir -p .cache/apartano-quality
status=0
run() {
  local name="$1"; shift
  printf '\n=== %s ===\n' "$name"
  "$@" > ".cache/apartano-quality/$name.log" 2>&1
  local code=$?
  cat ".cache/apartano-quality/$name.log"
  printf '%s: exit=%s\n' "$name" "$code" | tee -a .cache/apartano-quality/status.txt
  if [ "$code" -ne 0 ]; then status=1; fi
}
: > .cache/apartano-quality/status.txt
run php-lint bash -c 'find wordpress/ideal-core -name "*.php" -print0 | xargs -0 -n1 php -l'
run js-lint node --check wordpress/ideal-core/ideal.js
for file in tests/charges.php tests/community.php tests/manager-workspace.php tests/payments.php tests/plans.php tests/wordpress-*.php; do
  [ -f "$file" ] || continue
  run "$(basename "$file" .php)" php -d error_reporting=E_ALL "$file"
done
for file in tests/wordpress-*.mjs; do
  [ -f "$file" ] || continue
  run "$(basename "$file" .mjs)" node "$file"
done
run build npm run build
run ui npm run test:ui
if [ -x tools/wp-quality/vendor/bin/phpcs ]; then
  run phpcs tools/wp-quality/vendor/bin/phpcs --standard=tools/wp-quality/phpcs.xml.dist --report=json --report-file=.cache/apartano-quality/phpcs.json
  if [ -f .cache/apartano-quality/phpcs.json ]; then
    php -r '$report=json_decode(file_get_contents($argv[1]),true); echo "WPCS totals: ".json_encode($report["totals"]??[]).PHP_EOL; $counts=[];foreach($report["files"]??[] as $file=>$entry)foreach($entry["messages"]??[] as $m){$k=$m["source"];$counts[$k]=($counts[$k]??0)+1;echo "WPCS finding: ".basename($file).":".$m["line"].":".$m["column"]." ".$m["type"]." ".$k." ".$m["message"].PHP_EOL;}arsort($counts);echo "WPCS by source: ".json_encode($counts).PHP_EOL;' .cache/apartano-quality/phpcs.json
  fi
else
  printf '%s\n' 'phpcs: unavailable' | tee -a .cache/apartano-quality/status.txt
  status=1
fi
if [ -x tools/wp-quality/vendor/bin/phpstan ]; then
  run phpstan tools/wp-quality/vendor/bin/phpstan analyse --configuration=tools/wp-quality/phpstan.neon --error-format=json --no-progress
else
  printf '%s\n' 'phpstan: unavailable' | tee -a .cache/apartano-quality/status.txt
  status=1
fi
cat .cache/apartano-quality/status.txt
exit "$status"
