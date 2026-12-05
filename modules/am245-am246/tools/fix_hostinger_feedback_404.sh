#!/usr/bin/env bash
# AM245: fix misleading WhatsApp 404 after successful UI activation.
# Copy ONLY two reviewed module files. No route, config, provider, DB or
# Job Card page edits; fail closed if any installed module file differs.
set -euo pipefail
ROOT="${1:?Usage: fix_hostinger_feedback_404.sh /laravel/root --check|--apply}"
MODE="${2:---check}"
case "$MODE" in --check|--apply) ;; *) echo 'Use --check or --apply' >&2; exit 2;; esac
ROOT="$(cd "$ROOT" && pwd -P)"
MODULE="$(cd "$(dirname "$0")/.." && pwd -P)"
WORK="$(cd "$MODULE/../.." && pwd -P)"
OLD_REF="3e3dbf0"
cd "$ROOT"
fail() { echo "AM245_FIX_STOP: $*" >&2; exit 2; }
[[ -f artisan ]] || fail 'Laravel root does not contain artisan'
[[ -f storage/app/am245-activation-completed.marker ]] || fail 'AM245 activation is not confirmed'
[[ -f "$MODULE/app/Http/Controllers/Admin/AmFeedbackInvitationController.php" ]] || fail 'Missing updated module controller'
[[ -f "$MODULE/resources/views/admin/engagement/job-card-feedback-action.blade.php" ]] || fail 'Missing updated module UI'
git -C "$WORK" cat-file -e "$OLD_REF^{commit}" || fail 'Original installed Git commit not available; stop for review'

FILES=(
  app/Http/Controllers/Admin/AmFeedbackInvitationController.php
  resources/views/admin/engagement/job-card-feedback-action.blade.php
)
for rel in "${FILES[@]}"; do
  src="$MODULE/$rel"
  dst="$ROOT/$rel"
  [[ -f "$src" && -f "$dst" && ! -L "$src" && ! -L "$dst" ]] || fail "Missing or linked source: $rel"
  if cmp -s "$src" "$dst"; then
    echo "CURRENT: $rel"
  elif git -C "$WORK" show "$OLD_REF:modules/am245-am246/$rel" | cmp -s - "$dst"; then
    echo "UPDATE_READY: $rel"
  else
    fail "STAGING AM245 module file differs from reviewed original: $rel"
  fi
done
php -l "$MODULE/app/Http/Controllers/Admin/AmFeedbackInvitationController.php" >/dev/null
echo 'AM245_FIX_CHECK_PASS: pending-setup UX source validated, no DB edits required'
if [[ "$MODE" == '--check' ]]; then
  echo 'DRY_RUN_ONLY: no STAGING files changed'
  exit 0
fi

umask 077
BACKUP="$(mktemp -d "$ROOT/storage/app/am245-ux-backup-XXXXXXXX")"
modified=()
restore_on_error() {
  code=$?
  if [[ "$code" != 0 ]]; then
    for rel in "${modified[@]}"; do
      cp -p "$BACKUP/$rel" "$ROOT/$rel"
    done
    echo 'AM245_FIX_ROLLBACK: restored changed module files' >&2
  fi
}
trap restore_on_error EXIT
for rel in "${FILES[@]}"; do
  src="$MODULE/$rel"
  dst="$ROOT/$rel"
  if cmp -s "$src" "$dst"; then continue; fi
  mkdir -p "$BACKUP/$(dirname "$rel")"
  cp -p "$dst" "$BACKUP/$rel"
  modified+=("$rel")
  install -m 0640 "$src" "$dst"
  cmp -s "$src" "$dst" || fail "Copy verification failed: $rel"
done
php -l "$ROOT/app/Http/Controllers/Admin/AmFeedbackInvitationController.php" >/dev/null
trap - EXIT
echo 'AM245_FIX_INSTALLED: misleading 404 replaced by disabled Setup Pending action'
echo 'NO_WHATSAPP_SENT: customer consent/company scope still require verification'
echo "BACKUP_DIRECTORY: $BACKUP"
