#!/usr/bin/env python3
"""Regression checks for safe Google review STAGING installer."""
from pathlib import Path
import os
import shutil
import subprocess
import tempfile

ROOT = Path(__file__).resolve().parents[1]
SCRIPT = ROOT / "tools/stage_hostinger_google_reviews.sh"
s = SCRIPT.read_text()
assert "OLD_REF=\"5b3cefb\"" in s
assert "feedback-only-routes.php" in s
assert "routes/am245-feedback.php" in s
assert "am245-activation-completed.marker" in s
assert "am245-consent-stage-complete.marker" in s
assert "AM245_GOOGLE_CHECK_PASS" in s
assert "'verified_single_company_scope' => false" in s
assert "'verified_whatsapp_consent_source' => null" in s
assert "WHATSAPP_STILL_BLOCKED" in s
assert "DRY_RUN_ONLY" in s
assert "php artisan route:list --json" in s

target = [
    "app/Support/Am245HostingerFeedbackInvitationSource.php",
    "config/am245.php",
    "app/Support/AmJobCardFeedbackInvite.php",
    "app/Http/Controllers/Admin/AmFeedbackInvitationController.php",
    "routes/am245-feedback.php",
    "resources/views/admin/engagement/index.blade.php",
    "resources/views/admin/engagement/public-feedback.blade.php",
]
source = target.copy()
source[4] = "feedback-only-routes.php"

with tempfile.TemporaryDirectory(prefix="am245-google-stage-test-") as temp:
    server = Path(temp) / "staging"
    server.mkdir()
    (server / "artisan").write_text("<?php\n")
    (server / ".env").write_text("DB_DATABASE=example_assam_staging\n")
    (server / "storage/app").mkdir(parents=True)
    (server / "storage/app/am245-activation-completed.marker").touch()
    (server / "storage/app/am245-consent-stage-complete.marker").touch()
    for dest, original in zip(target, source):
        p = server / dest
        p.parent.mkdir(parents=True, exist_ok=True)
        shutil.copyfile(ROOT / original, p)

    bin_dir = Path(temp) / "bin"
    bin_dir.mkdir()
    git = bin_dir / "git"
    git.write_text('#!/bin/sh\n'
                   'if [ "$3" = cat-file ]; then exit 0; fi\n'
                   'echo "Not a reviewed baseline" >&2\nexit 2\n')
    git.chmod(0o755)
    env = dict(os.environ, PATH=str(bin_dir)+os.pathsep+os.environ.get('PATH',''))

    def check():
        return subprocess.run(["bash", str(SCRIPT), str(server), "--check"],
                              env=env, text=True, capture_output=True)
    ok = check()
    assert ok.returncode == 0, (ok.stdout, ok.stderr)
    assert "AM245_GOOGLE_CHECK_PASS" in ok.stdout
    assert "DRY_RUN_ONLY" in ok.stdout
    missing_route = server / "routes/am245-feedback.php"
    missing_route.unlink()
    bad = check()
    assert bad.returncode != 0 and "Missing/linked reviewed module file" in bad.stderr
    missing_route.symlink_to(ROOT / "feedback-only-routes.php")
    symlink = check()
    assert symlink.returncode != 0
    missing_route.unlink()
    shutil.copyfile(ROOT / "feedback-only-routes.php", missing_route)
    (server / ".env").write_text("DB_DATABASE=production_db\n")
    bad_db = check()
    assert bad_db.returncode != 0 and "Unexpected DB target" in bad_db.stderr

print("AM245 Google Review staging path/DB fail-closed tests PASSED")
