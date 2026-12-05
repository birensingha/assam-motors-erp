#!/usr/bin/env python3
"""Regression checks for strict-context AM245 patch against a changed Job Card page.

Uses ONLY the public diff's preimage context: never publishes a private ERP source.
"""
from pathlib import Path
import subprocess
import tempfile

MODULE = Path(__file__).resolve().parents[1]
PATCH = (MODULE / "hostinger-am245-integration.patch").read_bytes()

def seed_patch_preimage(root: Path):
    """Derive minimal synthetic originals from the review patch."""
    path = None
    lines = []
    def flush():
        if path is None:
            return
        p = root / path
        p.parent.mkdir(parents=True, exist_ok=True)
        p.write_bytes(b"".join(lines))
    for line in PATCH.splitlines(keepends=True):
        if line.startswith(b"--- a/"):
            flush()
            path = line[len(b"--- a/"):].strip().decode("ascii")
            lines = []
        elif line.startswith(b"+++ b/") or line.startswith(b"@@"):
            continue
        elif path is not None and line.startswith((b" ", b"-")):
            lines.append(line[1:])
        elif path is not None and line.startswith(b"+"):
            continue
    flush()

def patch(root, dry_run):
    cmd = ["patch", "--batch", "--forward", "--fuzz=0", "-p1"]
    if dry_run:
        cmd.insert(1, "--dry-run")
    return subprocess.run(cmd, cwd=root, input=PATCH, capture_output=True)

with tempfile.TemporaryDirectory(prefix="am245-source-patch-") as folder:
    root = Path(folder)
    seed_patch_preimage(root)
    show = root / "resources/views/job-cards/show.blade.php"
    original = show.read_bytes()
    unrelated = b"{{-- unrelated December Job Card adjustment --}}\n"
    show.write_bytes(unrelated + original)
    assert patch(root, True).returncode == 0, "Changed Job Card view must match full patch context"
    assert patch(root, False).returncode == 0, "Strict patch apply should succeed"
    current = show.read_bytes()
    assert current.startswith(unrelated), "Unrelated December edit must remain untouched"
    assert b"job-card-feedback-action" in current, "Feedback button missing after patch"
    assert b"AM245_FEEDBACK_INTEGRATION" in (root / "routes/web.php").read_bytes()
    assert b"Customer Reviews &amp; Feedback" in (root / "resources/views/layouts/erp.blade.php").read_bytes()
    assert patch(root, True).returncode != 0, "Second patch must refuse duplicate application"

with tempfile.TemporaryDirectory(prefix="am245-source-patch-bad-") as folder:
    root = Path(folder)
    seed_patch_preimage(root)
    show = root / "resources/views/job-cards/show.blade.php"
    show.write_bytes(show.read_bytes().replace(b"Job Card Summary", b"DIFFERENT QUICK ACTION"))
    before = show.read_bytes()
    assert patch(root, True).returncode != 0, "Changed action context must be rejected"
    assert show.read_bytes() == before, "Dry-run must leave source untouched"

print("AM245 strict-context changed-source patch safety tests PASSED")
