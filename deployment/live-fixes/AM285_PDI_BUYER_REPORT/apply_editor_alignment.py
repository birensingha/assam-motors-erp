#!/usr/bin/env python3
"""AM285 buyer PDI: align Admin Review editor with printed report preview.

Usage: python3 apply_editor_alignment.py check|apply|verify STAGING_ROOT
Only inserts a scoped, screen-only CSS rule into the existing Blade view.
Does not change inspection/valuation fields, Admin approval, print/PDF or any DB data.
"""
from pathlib import Path
import datetime
import hashlib
import os
import subprocess
import sys
import tempfile

if len(sys.argv) != 3 or sys.argv[1] not in ("check", "apply", "verify"):
    raise SystemExit("Usage: apply_editor_alignment.py check|apply|verify STAGING_ROOT")

mode = sys.argv[1]
root = Path(sys.argv[2]).expanduser().resolve()
view = root / "resources/views/buyer-pdi/report.blade.php"
marker = "AM285_BUYER_PDI_EDITOR_WIDTH_MATCH_V1"
anchor = "</style>"
css = """
/* AM285_BUYER_PDI_EDITOR_WIDTH_MATCH_V1
   Align the Admin Review form's left/right outer edges exactly with the
   Buyer PDI report preview (both share a 960px content-width limit).
   Screen only: the customer print/PDF report remains unchanged. */
@media screen {
  .am285 > .am285-card.am285-editor {
    max-width: 960px;
    margin: 13px auto 0;
  }
}
"""

def check_root() -> None:
    if root.name != "assam-erp-staging" or not (root / "artisan").is_file():
        raise SystemExit("AM285_ALIGN_STOP_NOT_STAGING_ERP")
    if view.is_symlink() or not view.is_file():
        raise SystemExit("AM285_ALIGN_STOP_VIEW_MISSING_OR_SYMLINK")

def run(*args, timeout=120) -> str:
    result = subprocess.run(args, cwd=root, capture_output=True, text=True, timeout=timeout)
    if result.returncode:
        raise RuntimeError("AM285_ALIGN_COMMAND_FAILED "
                           + str(args[:3]) + " " + (result.stdout + result.stderr)[-550:])
    return result.stdout

def assertions(text: str, installed: bool) -> None:
    required = [
        ".am285-report{max-width:960px;margin:18px auto",
        '<section class="am285-card am285-editor am285-no-print">',
        "class=\"am285-fieldgrid\"",
        "@media print",
    ]
    if not all(value in text for value in required):
        raise RuntimeError("AM285_ALIGN_STOP_VIEW_STRUCTURE_CHANGED")
    if installed:
        if text.count(marker) != 1 or css.strip() not in text:
            raise RuntimeError("AM285_ALIGN_STOP_CSS_MARKER_INCOMPLETE")
    elif marker in text:
        raise RuntimeError("AM285_ALIGN_STOP_PARTIAL_INSTALL_REVIEW_REQUIRED")

def test_blade() -> None:
    # Compile all Blade views without touching data. Existing Laravel app provides
    # route/view infrastructure. Ensures the patch did not introduce bad Blade syntax.
    run("php", "artisan", "view:clear")
    run("php", "artisan", "view:cache")
    run("php", "artisan", "view:clear")
    print("AM285_EDITOR_ALIGNMENT_BLADE_COMPILE_PASS", flush=True)

def put(content: bytes) -> None:
    fd, path = tempfile.mkstemp(prefix=".am285_align_", dir=view.parent)
    try:
        with os.fdopen(fd, "wb") as fp:
            fp.write(content)
        os.chmod(path, view.stat().st_mode & 0o777)
        os.replace(path, view)
    finally:
        if os.path.exists(path):
            os.unlink(path)

check_root()
old = view.read_text("utf-8", errors="surrogateescape")
if mode == "verify":
    assertions(old, installed=True)
    test_blade()
    print("AM285_EDITOR_REPORT_WIDTH=960px")
    print("AM285_EDITOR_ALIGNMENT_STAGING_VERIFIED")
    raise SystemExit(0)

if marker in old:
    assertions(old, installed=True)
    print("AM285_EDITOR_ALIGNMENT_ALREADY_INSTALLED")
    raise SystemExit(0)

assertions(old, installed=False)
if old.count(anchor) != 1:
    raise SystemExit("AM285_ALIGN_STOP_STYLE_ANCHOR_CHANGED")
new = old.replace(anchor, css + "\n" + anchor, 1)
assertions(new, installed=True)
print("AM285_EDITOR_ALIGNMENT_PREFLIGHT_PASS", flush=True)
if mode == "check":
    raise SystemExit(0)

backup = (root / "storage/app/am-backups" /
          ("am285-editor-alignment-" + datetime.datetime.now(
              datetime.timezone.utc).strftime("%Y%m%dT%H%M%SZ")))
backup.mkdir(parents=True, exist_ok=False, mode=0o700)
saved = view.read_bytes()
before = backup / "buyer-pdi-report.before.blade.php"
before.write_bytes(saved)
os.chmod(before, 0o600)
(backup / "before.sha256").write_text(hashlib.sha256(saved).hexdigest() + "\n")
try:
    if view.read_bytes() != saved:
        raise RuntimeError("AM285_ALIGN_STOP_CONCURRENT_VIEW_CHANGE")
    put(new.encode("utf-8", errors="surrogateescape"))
    test_blade()
    assertions(view.read_text("utf-8", errors="surrogateescape"), installed=True)
except BaseException:
    put(saved)
    try:
        run("php", "artisan", "view:clear", timeout=40)
    except Exception:
        pass
    print("AM285_EDITOR_ALIGNMENT_SOURCE_RESTORED", flush=True)
    raise

print("AM285_EDITOR_ALIGNMENT_STAGING_INSTALLED")
print("AM285_REPORT_AND_ADMIN_EDITOR_WIDTH_MATCH_960px")
print("AM285_PRINT_AND_DATABASE_UNCHANGED")
