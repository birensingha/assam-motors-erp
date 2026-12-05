#!/usr/bin/env python3
"""Regression: AM245 consent staging resolves the renamed route from MODULE.

Runs --check on a synthetic temporary Laravel root; no real customer data,
no remote SSH, and no database access.
"""
import os
from pathlib import Path
import shutil
import subprocess
import tempfile

MODULE = Path(__file__).resolve().parents[1]
SCRIPT = MODULE / "tools/stage_hostinger_consent.sh"
STAGED_ROUTE = "routes/am245-feedback-invitations.php"
MODULE_ROUTE = "feedback-invitation-routes.php"

OLD_FILES = (
    "app/Support/Am245HostingerFeedbackInvitationSource.php",
    "app/Http/Controllers/Admin/AmFeedbackInvitationController.php",
    "resources/views/admin/engagement/job-card-feedback-action.blade.php",
    STAGED_ROUTE,
    "config/am245.php",
)
script = SCRIPT.read_text()
assert script.count('source_rel="feedback-invitation-routes.php"') == 2
assert (MODULE / MODULE_ROUTE).is_file()
assert not (MODULE / STAGED_ROUTE).exists()
assert 'Missing or linked installed STAGING file' in script

with tempfile.TemporaryDirectory(prefix="am245-consent-route-test-") as temp:
    root = Path(temp) / "laravel"
    root.mkdir()
    (root / "artisan").write_text("<?php\n")
    (root / ".env").write_text("DB_DATABASE=test_assam_staging\n")
    (root / "storage/app").mkdir(parents=True)
    (root / "storage/app/am245-activation-completed.marker").write_text("activated\n")
    (root / "storage/app/am245-stage-manifest.json").write_text('{"created":[]}\n')
    for rel in OLD_FILES:
        dst = root / rel
        dst.parent.mkdir(parents=True, exist_ok=True)
        src = MODULE / (MODULE_ROUTE if rel == STAGED_ROUTE else rel)
        shutil.copyfile(src, dst)

    bin_dir = Path(temp) / "bin"
    bin_dir.mkdir()
    fake_git = bin_dir / "git"
    fake_git.write_text('#!/bin/sh\n'
                        'if [ "$3" = cat-file ]; then exit 0; fi\n'
                        'echo unexpected-git-call >&2\nexit 2\n')
    fake_git.chmod(0o755)
    env = dict(os.environ, PATH=f"{bin_dir}:" + os.environ.get("PATH", ""))

    def check():
        return subprocess.run(["bash", str(SCRIPT), str(root), "--check"],
                              capture_output=True, text=True, env=env)
    ok = check()
    assert ok.returncode == 0, (ok.stdout, ok.stderr)
    assert "AM245_CONSENT_CHECK_PASS" in ok.stdout
    assert "DRY_RUN_ONLY" in ok.stdout

    route = root / STAGED_ROUTE
    route.unlink()
    missing = check()
    assert missing.returncode != 0, "Missing installed route must fail closed"
    assert "Missing or linked installed STAGING file" in missing.stderr
    route.symlink_to(MODULE / MODULE_ROUTE)
    linked = check()
    assert linked.returncode != 0, "Symlinked route must fail closed"
    route.unlink()

print("AM245 consent stage route mapping and fail-closed tests PASSED")
