#!/usr/bin/env bash
# AM245: consent-audit files only, for an already activated STAGING ERP.
# NO migration, no config toggle, no customer contact and no financial routes.
set -euo pipefail
ROOT="${1:?Usage: stage_hostinger_consent.sh /laravel/root --check|--apply}"
MODE="${2:---check}"
case "$MODE" in --check|--apply) ;; *) echo 'Use --check or --apply' >&2; exit 2;; esac
ROOT="$(cd "$ROOT" && pwd -P)"
MODULE="$(cd "$(dirname "$0")/.." && pwd -P)"
WORK="$(cd "$MODULE/../.." && pwd -P)"
OLD_REF="c12d3e0"
cd "$ROOT"
fail() { echo "AM245_CONSENT_STOP: $*" >&2; exit 2; }
[[ -f artisan && -f storage/app/am245-activation-completed.marker ]] || fail 'AM245 UI not activated'
[[ -f storage/app/am245-stage-manifest.json ]] || fail 'Prior AM245 stage manifest missing'
grep -Eq '^DB_DATABASE=[[:alnum:]_]+_assam_staging$' .env || fail 'Expected a staging database; review private DB target before migration'
[[ ! -e storage/app/am245-consent-stage-complete.marker ]] || fail 'Consent module already staged'
! compgen -G 'bootstrap/cache/routes-*.php' >/dev/null || fail 'Routes cached; review before updating'

OLD_FILES=(
  app/Support/Am245HostingerFeedbackInvitationSource.php
  app/Http/Controllers/Admin/AmFeedbackInvitationController.php
  resources/views/admin/engagement/job-card-feedback-action.blade.php
  routes/am245-feedback-invitations.php
  config/am245.php
)
NEW_FILES=(
  app/Support/Am245WhatsAppContact.php
  app/Http/Controllers/Admin/Am245WhatsAppConsentController.php
  database/migrations/2026_12_05_010000_create_am245_whatsapp_consent_events.php
)

git -C "$WORK" cat-file -e "$OLD_REF^{commit}" || fail 'Original installed Git version not available'
MISSING_REVIEWED_ROUTE=false
ROUTE_REL="routes/am245-feedback-invitations.php"
for rel in "${OLD_FILES[@]}"; do
  src="$MODULE/$rel"
  dst="$ROOT/$rel"
  # Hostinger routes/am245-feedback-invitations.php was originally staged
  # from the module's feedback-invitation-routes.php (different source path).
  old_source="$rel"
  [[ "$rel" == "$ROUTE_REL" ]] && old_source="feedback-invitation-routes.php"
  [[ -f "$src" && ! -L "$src" && ! -L "$dst" ]] ||
    fail "Missing source or symlink detected: $rel"
  if [[ ! -f "$dst" ]]; then
    # Only a previously staged AM245 route may be restored. Never create
    # arbitrary missing application files or bypass an intentionally removed
    # route group. Validate both the current web.php include and manifest SHA.
    [[ "$rel" == "$ROUTE_REL" && ! -e "$dst" ]] ||
      fail "Missing or non-file STAGING target; manual review required: $rel"
    [[ -d "$ROOT/routes" && ! -L "$ROOT/routes" ]] ||
      fail 'Routes directory missing or symlinked'
    grep -Fq "require __DIR__.'/am245-feedback-invitations.php';" "$ROOT/routes/web.php" ||
      fail 'AM245 invitation route not mounted in web.php; refusing recovery'
    grep -Fq 'AM245_FEEDBACK_INTEGRATION' "$ROOT/routes/web.php" ||
      fail 'Reviewed AM245 route marker absent; refusing recovery'
    old_sha="$(git -C "$WORK" show "$OLD_REF:modules/am245-am246/$old_source" | sha256sum | cut -d' ' -f1)"
    python3 - "$ROOT/storage/app/am245-stage-manifest.json" "$rel" "$old_sha" <<'PY'
import json, sys
manifest, rel, sha = sys.argv[1:]
with open(manifest, encoding='utf-8') as fp:
    doc = json.load(fp)
entries = doc.get('created', [])
if not isinstance(entries, list) or not any(
    isinstance(item, dict) and item.get('path') == rel and item.get('sha256') == sha
    for item in entries
):
    sys.exit('AM245_CONSENT_STOP: Missing route not proven to belong to reviewed staging')
print('AM245_MISSING_ROUTE_VERIFIED: restoring only the manifest-authenticated route')
PY
    MISSING_REVIEWED_ROUTE=true
    echo "AM245_CONSENT_RESTORE_READY: $rel"
  elif ! cmp -s "$src" "$dst"; then
    git -C "$WORK" show "$OLD_REF:modules/am245-am246/$old_source" | cmp -s - "$dst" ||
      fail "Existing AM245 file changed; refusing overwrite: $rel"
  fi
  php -l "$src" >/dev/null || fail "PHP lint failed: $rel"
done
for rel in "${NEW_FILES[@]}"; do
  src="$MODULE/$rel"
  dst="$ROOT/$rel"
  [[ -f "$src" && ! -L "$src" && ! -L "$dst" ]] || fail "Unsafe new file source/target: $rel"
  if [[ -e "$dst" ]]; then
    cmp -s "$src" "$dst" || fail "New file already exists with changes: $rel"
  fi
  php -l "$src" >/dev/null || fail "PHP lint failed: $rel"
done
echo 'AM245_CONSENT_CHECK_PASS: originals match; new consent files safe to stage'
if [[ "$MODE" == '--check' ]]; then
  echo 'DRY_RUN_ONLY: no STAGING changes and no database migration'
  exit 0
fi

umask 077
BACKUP="$(mktemp -d "$ROOT/storage/app/am245-consent-backup-XXXXXXXX")"
modified=()
created=()
restore() {
  status=$?
  if [[ "$status" -ne 0 ]]; then
    for rel in "${modified[@]}"; do cp -p "$BACKUP/$rel" "$ROOT/$rel"; done
    for rel in "${created[@]}"; do rm -f "$ROOT/$rel"; done
    echo 'AM245_CONSENT_ROLLBACK: restored original code; no database changes' >&2
  fi
}
trap restore EXIT

for rel in "${OLD_FILES[@]}"; do
  old_source="$rel"
  [[ "$rel" == "$ROUTE_REL" ]] && old_source="feedback-invitation-routes.php"
  if [[ "$rel" == "$ROUTE_REL" && "$MISSING_REVIEWED_ROUTE" == true ]]; then
    # Atomic create-if-absent: never overwrite another process's route file.
    temp_route="$(mktemp "$ROOT/routes/.am245-route-XXXXXXXX")"
    git -C "$WORK" show "$OLD_REF:modules/am245-am246/$old_source" > "$temp_route"
    chmod 0640 "$temp_route"
    ln "$temp_route" "$ROOT/$rel" || fail 'Route restored concurrently; refusing overwrite'
    rm -f "$temp_route"
    created+=("$rel")
    echo "AM245_REVIEWED_ROUTE_RECOVERED: $rel"
  fi
  if cmp -s "$MODULE/$rel" "$ROOT/$rel"; then continue; fi
  mkdir -p "$BACKUP/$(dirname "$rel")"
  cp -p "$ROOT/$rel" "$BACKUP/$rel"
  modified+=("$rel")
  install -m 0640 "$MODULE/$rel" "$ROOT/$rel"
done
for rel in "${NEW_FILES[@]}"; do
  if [[ -e "$ROOT/$rel" ]]; then continue; fi
  mkdir -p "$(dirname "$ROOT/$rel")"
  install -m 0640 "$MODULE/$rel" "$ROOT/$rel"
  created+=("$rel")
done

php artisan route:list --json | python3 -c '
import json,sys
routes=json.load(sys.stdin)
by_name={r.get("name"):r for r in routes}
name="am.feedback.invitations.consent"
if name not in by_name: sys.exit("AM245 consent route not registered")
r=by_name[name]
if "POST" not in r.get("method",""): sys.exit("Consent route not POST")
if "erp/admin/customer-engagement/consent" not in r.get("uri",""): sys.exit("Consent path mismatch")
print("AM245_CONSENT_ROUTE_OK: authenticated feedback consent endpoint")'
php -l "$ROOT/routes/am245-feedback-invitations.php" >/dev/null
printf 'staged; feature flags remain disabled; migration pending\n' > storage/app/am245-consent-stage-complete.marker
trap - EXIT
echo 'AM245_CONSENT_STAGED: audit code installed, no database migrations run'
echo 'WHATSAPP_STILL_BLOCKED: scope, consent event migration and test are pending'
echo "BACKUP_DIRECTORY: $BACKUP"
