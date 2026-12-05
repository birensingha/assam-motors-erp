#!/usr/bin/env bash
# STAGING ONLY: adds Google Review link + optional read-only Google reviews page.
# No database migration, OAuth secret exposure, auto-send or production change.
set -euo pipefail
ROOT="${1:?Usage: stage_hostinger_google_reviews.sh /laravel/root --check|--apply}"
MODE="${2:---check}"
case "$MODE" in --check|--apply) ;; *) echo 'Use --check or --apply' >&2; exit 2;; esac
ROOT="$(cd "$ROOT" && pwd -P)"
MODULE="$(cd "$(dirname "$0")/.." && pwd -P)"
WORK="$(cd "$MODULE/../.." && pwd -P)"
OLD_REF="5b3cefb"
cd "$ROOT"
fail() { echo "AM245_GOOGLE_STOP: $*" >&2; exit 2; }
[[ -f artisan && -f storage/app/am245-activation-completed.marker ]] ||
  fail 'AM245 is not activated on this Laravel root'
[[ -f storage/app/am245-consent-stage-complete.marker ]] ||
  fail 'Consent code staging has not completed'
grep -Eq '^DB_DATABASE=[[:alnum:]_]+_assam_staging$' .env ||
  fail 'Unexpected DB target; staging expected'
! compgen -G 'bootstrap/cache/routes-*.php' >/dev/null ||
  fail 'Existing Laravel route cache requires independent review'
git -C "$WORK" cat-file -e "$OLD_REF^{commit}" ||
  fail 'Reviewed consent-stage code revision unavailable'

TARGETS=(
  app/Support/Am245HostingerFeedbackInvitationSource.php
  config/am245.php
  app/Support/AmJobCardFeedbackInvite.php
  app/Http/Controllers/Admin/AmFeedbackInvitationController.php
  routes/am245-feedback.php
  resources/views/admin/engagement/index.blade.php
  resources/views/admin/engagement/public-feedback.blade.php
)
SOURCES=(
  app/Support/Am245HostingerFeedbackInvitationSource.php
  config/am245.php
  app/Support/AmJobCardFeedbackInvite.php
  app/Http/Controllers/Admin/AmFeedbackInvitationController.php
  feedback-only-routes.php
  resources/views/admin/engagement/index.blade.php
  resources/views/admin/engagement/public-feedback.blade.php
)
NEW=(
  app/Support/Am245GoogleReviews.php
  app/Http/Controllers/Admin/Am245GoogleReviewsController.php
  resources/views/admin/engagement/google-reviews.blade.php
)

for i in "${!TARGETS[@]}"; do
  target="${TARGETS[$i]}"
  source="${SOURCES[$i]}"
  src="$MODULE/$source"
  dst="$ROOT/$target"
  [[ -f "$src" && -f "$dst" && ! -L "$src" && ! -L "$dst" ]] ||
    fail "Missing/linked reviewed module file: $target"
  if ! cmp -s "$src" "$dst"; then
    git -C "$WORK" show "$OLD_REF:modules/am245-am246/$source" | cmp -s - "$dst" ||
      fail "STAGING code modified since consent-stage review: $target"
  fi
  [[ "$src" != *.php ]] || php -l "$src" >/dev/null ||
    fail "PHP validation failed: $source"
done
for rel in "${NEW[@]}"; do
  src="$MODULE/$rel"
  dst="$ROOT/$rel"
  [[ -f "$src" && ! -L "$src" && ! -L "$dst" ]] ||
    fail "Unsafe new module file: $rel"
  if [[ -e "$dst" ]]; then
    cmp -s "$src" "$dst" || fail "New Google module file already modified: $rel"
  fi
  [[ "$rel" != *.php ]] || php -l "$src" >/dev/null ||
    fail "PHP validation failed: $rel"
done
# Preserve server-side fail-closed consent protection.
grep -Fq "'verified_single_company_scope' => false" "$MODULE/config/am245.php" ||
  fail 'Unsafe company scope config'
grep -Fq "'verified_whatsapp_consent_source' => null" "$MODULE/config/am245.php" ||
  fail 'Unsafe consent source config'

echo 'AM245_GOOGLE_CHECK_PASS: reviewed source files and Google link verified'
if [[ "$MODE" == '--check' ]]; then
  echo 'DRY_RUN_ONLY: STAGING and database unchanged'
  exit 0
fi

umask 077
BACKUP="$(mktemp -d "$ROOT/storage/app/am245-google-backup-XXXXXXXX")"
modified=()
created=()
restore_on_error() {
  code=$?
  if [[ "$code" != 0 ]]; then
    for rel in "${modified[@]}"; do cp -p "$BACKUP/$rel" "$ROOT/$rel"; done
    for rel in "${created[@]}"; do rm -f "$ROOT/$rel"; done
    echo 'AM245_GOOGLE_ROLLBACK: original files restored' >&2
  fi
}
trap restore_on_error EXIT

for i in "${!TARGETS[@]}"; do
  target="${TARGETS[$i]}"
  source="${SOURCES[$i]}"
  if cmp -s "$MODULE/$source" "$ROOT/$target"; then continue; fi
  mkdir -p "$BACKUP/$(dirname "$target")"
  cp -p "$ROOT/$target" "$BACKUP/$target"
  modified+=("$target")
  install -m 0640 "$MODULE/$source" "$ROOT/$target"
done
for rel in "${NEW[@]}"; do
  [[ -e "$ROOT/$rel" ]] && continue
  mkdir -p "$(dirname "$ROOT/$rel")"
  install -m 0640 "$MODULE/$rel" "$ROOT/$rel"
  created+=("$rel")
done

php artisan route:list --json | python3 -c '
import json,sys
routes=json.load(sys.stdin)
names={r.get("name"):r for r in routes}
name="am.customer-engagement.google-reviews"
r=names.get(name)
if not r or "GET" not in r.get("method","") or "erp/admin/customer-engagement/google-reviews" not in r.get("uri",""):
    sys.exit("AM245_GOOGLE_STOP: reviewed Google reviews route missing")
for mandatory in ("am.feedback.invitations.open","am.feedback.invitations.consent","am.feedback.public.show","am.feedback.public.submit"):
    if mandatory not in names: sys.exit("AM245_GOOGLE_STOP: missing existing route "+mandatory)
print("AM245_GOOGLE_ROUTE_OK: Google Reviews read-only Admin route registered")'
printf 'staged; Google Business Profile OAuth connection still pending\n' \
  > storage/app/am245-google-review-stage-complete.marker
trap - EXIT
echo 'AM245_GOOGLE_STAGED: Google URL and read-only ERP review page installed'
echo 'GOOGLE_API_NOT_CONNECTED: private OAuth settings are still required'
echo 'WHATSAPP_STILL_BLOCKED: company scope and opt-in checks remain'
echo "BACKUP_DIRECTORY: $BACKUP"
