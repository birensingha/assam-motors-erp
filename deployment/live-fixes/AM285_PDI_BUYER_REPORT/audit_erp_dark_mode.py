#!/usr/bin/env python3
"""Read-only audit for unexpected dark mode in the staging ERP."""
from pathlib import Path
import re
import sys

if len(sys.argv) != 2:
    raise SystemExit("Usage: audit_erp_dark_mode.py STAGING_ROOT")
root = Path(sys.argv[1]).expanduser().resolve()
if root.name != "assam-erp-staging" or not (root / "artisan").is_file():
    raise SystemExit("DARK_AUDIT_STOP_NOT_STAGING_ROOT")

targets = [
    root / "resources/views/layouts/erp.blade.php",
    root / "resources/views",
    root / "resources/css",
    root / "resources/js",
    root / "public/css",
    root / "public/js",
]
patterns = re.compile(
    r"dark|theme|color-scheme|prefers-color-scheme|localStorage|sessionStorage|"
    r"data-theme|data-bs-theme|background(?:-color)?\s*:|--(?:bg|background|surface|color)",
    re.I,
)
extensions = {".php", ".blade.php", ".css", ".js", ".html"}
seen = set()
matches = []
for target in targets:
    files = [target] if target.is_file() else (target.rglob("*") if target.exists() else [])
    for path in files:
        if not path.is_file() or path in seen:
            continue
        seen.add(path)
        if path.stat().st_size > 2_000_000:
            continue
        name = path.name.lower()
        if not (path.suffix.lower() in extensions or name.endswith(".blade.php")):
            continue
        try:
            text = path.read_text("utf-8", errors="replace")
        except OSError:
            continue
        rel = path.relative_to(root)
        for n, line in enumerate(text.splitlines(), 1):
            if patterns.search(line):
                matches.append((str(rel), n, line.strip()[:500]))

layout = root / "resources/views/layouts/erp.blade.php"
print("DARK_AUDIT_LAYOUT_EXISTS=" + ("YES" if layout.is_file() else "NO"))
print("DARK_AUDIT_MATCHES=" + str(len(matches)))
for rel, n, line in matches[:500]:
    print(f"MATCH {rel}:{n} {line}")
if len(matches) > 500:
    print("DARK_AUDIT_TRUNCATED=" + str(len(matches) - 500))

for relname, limit in [
    ("resources/views/layouts/erp.blade.php", 330),
    ("resources/views/layouts/erp-shell-fix50.blade.php", 240),\n    ("public/css/erp.css", 520),
]:
    path = root / relname
    print("DETAIL_BEGIN " + relname)
    if path.is_file():
        for n, line in enumerate(path.read_text("utf-8", errors="replace").splitlines(), 1):
            if n > limit:
                break
            print(f"DETAIL {relname}:{n} {line}")
    else:
        print("DETAIL_MISSING " + relname)
    print("DETAIL_END " + relname)

print("DARK_AUDIT_READ_ONLY_COMPLETE")
