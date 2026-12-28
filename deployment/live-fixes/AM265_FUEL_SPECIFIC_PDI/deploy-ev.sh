#!/usr/bin/env bash
set -euo pipefail
pdi_root="${1:?Staging root required}"
pdi_package="$(cd -- "$(dirname -- "${BASH_SOURCE[0]}")" && pwd)"
pdi_php="$(command -v php)"
"$pdi_php" -d display_errors=stderr "$pdi_package/upgrade.php" check "$pdi_root"
"$pdi_php" -d display_errors=stderr "$pdi_package/upgrade.php" apply "$pdi_root"
if ! (
  set -e
  cd "$pdi_root" || exit 1
  for file in "$pdi_package"/files/app/Services/*.php "$pdi_package"/files/app/Http/Controllers/Web/*.php "$pdi_package"/files/app/Http/Controllers/Api/V1/*.php "$pdi_package"/files/routes/*.php; do
    "$pdi_php" -l "$file" || exit 1
  done
  "$pdi_php" artisan optimize:clear || exit 1
  "$pdi_php" artisan view:cache || exit 1
  "$pdi_php" artisan route:list --path=erp/pdi-sale || exit 1
  "$pdi_php" artisan route:list --path=api/v1/staff/pdi || exit 1
  "$pdi_php" -d display_errors=stderr "$pdi_package/tests/staging.php" "$pdi_root" || exit 1
); then
  "$pdi_php" "$pdi_package/upgrade.php" rollback "$pdi_root"
  (cd "$pdi_root" && "$pdi_php" artisan optimize:clear)
  exit 1
fi
"$pdi_php" "$pdi_package/upgrade.php" finalize "$pdi_root"
