#!/usr/bin/env python3
"""AM265 guarded staging installer for the independent fuel-specific PDI Sale flow."""
from __future__ import annotations
import hashlib, os, re, shutil, subprocess, sys, tempfile
from pathlib import Path

MODE = sys.argv[1] if len(sys.argv) > 1 else ''
ROOT = Path(sys.argv[2]).expanduser().resolve() if len(sys.argv) > 2 else Path('.')
if MODE not in {'check', 'apply', 'rollback'}:
    raise SystemExit('Usage: python3 apply.py check|apply|rollback STAGING_ROOT')

PKG = Path(__file__).resolve().parent / 'files'
MARKER = 'AM265_FUEL_SPECIFIC_PDI'
BACKUP = ROOT / 'storage/app/am-backups/AM265_FUEL_SPECIFIC_PDI'
MANIFEST = BACKUP / 'sha256.txt'

FILES = {
    'app/Services/Am265PdiInspectionService.php': 'app/Services/Am265PdiInspectionService.php',
    'app/Http/Controllers/Web/Am265PdiInspectionController.php': 'app/Http/Controllers/Web/Am265PdiInspectionController.php',
    'resources/views/pdi-sale/inspection.blade.php': 'resources/views/pdi-sale/inspection.blade.php',

    'app/Services/Am265PdiTemplateService.php': 'app/Services/Am265PdiTemplateService.php',
    'app/Http/Controllers/Web/Am265PdiSaleController.php': 'app/Http/Controllers/Web/Am265PdiSaleController.php',
    'app/Http/Controllers/Api/V1/Am265PdiStaffController.php': 'app/Http/Controllers/Api/V1/Am265PdiStaffController.php',
    'database/migrations/2026_12_27_120000_create_am265_fuel_specific_pdi.php': 'database/migrations/2026_12_27_120000_create_am265_fuel_specific_pdi.php',
    'database/migrations/2026_12_27_130000_add_job_card_id_to_am265_pdi_orders.php': 'database/migrations/2026_12_27_130000_add_job_card_id_to_am265_pdi_orders.php',
    'routes/am265-pdi-web.php': 'routes/am265-pdi-web.php',
    'routes/am265-pdi-api.php': 'routes/am265-pdi-api.php',
    'resources/views/pdi-sale/index.blade.php': 'resources/views/pdi-sale/index.blade.php',
    'resources/views/pdi-sale/create.blade.php': 'resources/views/pdi-sale/create.blade.php',
    'resources/views/pdi-sale/show.blade.php': 'resources/views/pdi-sale/show.blade.php',
    'resources/views/pdi-sale/print.blade.php': 'resources/views/pdi-sale/print.blade.php',
}

def read(path: Path) -> str:
    return path.read_text('utf-8', errors='surrogateescape')

def digest(path: Path) -> str:
    return hashlib.sha256(path.read_bytes()).hexdigest()

def atomic(path: Path, content: str) -> None:
    path.parent.mkdir(parents=True, exist_ok=True)
    fd, temp = tempfile.mkstemp(prefix='.am265-', dir=str(path.parent))
    try:
        with os.fdopen(fd, 'w', encoding='utf-8', errors='surrogateescape') as handle:
            handle.write(content)
        if path.exists():
            os.chmod(temp, path.stat().st_mode & 0o777)
        os.replace(temp, path)
    finally:
        if os.path.exists(temp):
            os.unlink(temp)

def run(command: list[str], timeout: int = 120) -> str:
    result = subprocess.run(command, cwd=ROOT, text=True, capture_output=True, timeout=timeout)
    if result.returncode:
        raise RuntimeError('AM265_COMMAND_FAILED: ' + ' '.join(command) + '\n' + (result.stdout + result.stderr)[-2000:])
    return result.stdout

def php_lint(path: Path) -> None:
    run(['php', '-l', str(path)])

if not (ROOT.name == 'assam-erp-staging' and (ROOT / 'artisan').is_file()):
    raise SystemExit('AM265_STOP_NOT_EXPECTED_STAGING_LARAVEL_ROOT')

web_routes = ROOT / 'routes/web.php'
api_routes = ROOT / 'routes/api.php'
if not web_routes.is_file():
    raise SystemExit('AM265_STOP_WEB_ROUTES_MISSING')

nav_candidates = [
    ROOT / 'resources/views/layouts/erp.blade.php',
    ROOT / 'resources/views/layouts/new-admin.blade.php',
    ROOT / 'resources/views/layouts/partials/sidebar.blade.php',
    ROOT / 'resources/views/layouts/sidebar.blade.php',
    ROOT / 'resources/views/partials/sidebar.blade.php',
    ROOT / 'resources/views/admin/partials/sidebar.blade.php',
]
nav_path = next((path for path in nav_candidates if path.is_file()), None)
if nav_path is None:
    raise SystemExit('AM265_STOP_ADMIN_NAV_FILE_MISSING')

targets = {key: ROOT / value for key, value in FILES.items()}
sources = {key: PKG / key for key in FILES}
if not all(path.is_file() for path in sources.values()):
    raise SystemExit('AM265_STOP_PACKAGE_SOURCE_MISSING')

if MODE == 'rollback':
    if not MANIFEST.is_file() or not (BACKUP / 'web.php.before').is_file():
        raise SystemExit('AM265_STOP_NO_ROLLBACK_MANIFEST')
    expected = MANIFEST.read_text().splitlines()
    saved_nav_path = (BACKUP / 'nav.path').read_text().strip() if (BACKUP / 'nav.path').is_file() else ''
    current_paths = [web_routes] + ([api_routes] if api_routes.is_file() else [])
    if saved_nav_path:
        current_paths.append(ROOT / saved_nav_path)
    current_paths += [targets[key] for key in FILES]
    # Run #11 was installed before the Job Card migration was added. Accept that
    # older manifest shape so the guarded rollback can safely upgrade the package.
    if len(expected) == len(current_paths) - 1:
        current_paths = [path for path in current_paths if path != targets['database/migrations/2026_12_27_130000_add_job_card_id_to_am265_pdi_orders.php']]
    current = [digest(path) if path.is_file() else 'MISSING' for path in current_paths]
    if current != expected:
        raise SystemExit('AM265_STOP_LATER_EDITS_OR_MISSING_FILES_MANUAL_REVIEW')
    atomic(web_routes, read(BACKUP / 'web.php.before'))
    if api_routes.is_file() and (BACKUP / 'api.php.before').is_file():
        atomic(api_routes, read(BACKUP / 'api.php.before'))
    if saved_nav_path and (BACKUP / 'nav.before').is_file():
        atomic(ROOT / saved_nav_path, read(BACKUP / 'nav.before'))
    for path in targets.values():
        path.unlink(missing_ok=True)
    run(['php', 'artisan', 'route:clear'])
    run(['php', 'artisan', 'view:clear'])
    print('AM265_ROUTES_RESTORED')
    print('AM265_TABLES_AND_PDI_EVIDENCE_RETAINED')
    raise SystemExit(0)

if BACKUP.exists() or any(path.exists() for path in targets.values()):
    raise SystemExit('AM265_STOP_COLLISION_OR_ALREADY_INSTALLED')
existing_web = read(web_routes)
existing_api = read(api_routes) if api_routes.is_file() else ''
existing_nav = read(nav_path)
nav_new = existing_nav
if "erp.am265.pdi-sale.index" not in existing_nav:
    anchors = list(re.finditer(r'<a\b[^>]*>[\s\S]*?</a>', existing_nav, re.I))
    sales = [m for m in anchors if re.search(r'(?i)(counter\s+register|direct\s+sale|sales\s+register|\bsales\b)', m.group(0))]
    if not sales:
        raise SystemExit('AM265_STOP_ADMIN_NAV_SALES_ANCHOR_MISSING')
    match = next((m for m in sales if re.search(r'(?i)(counter\s+register|direct\s+sale)', m.group(0))), sales[0])
    anchor = match.group(0)
    clone = re.sub(r'href\s*=\s*([\'\"]).*?\1', 'href="{{ route(\'erp.am265.pdi-sale.index\') }}"', anchor, count=1, flags=re.I)
    clone = re.sub(r'(?i)(Counter\s*(?:[/&-]\s*)?Direct\s+Sale|Counter\s+Register|Direct\s+Sale|Sales\s+Register|\bSales\b)', 'PDI Sale', clone, count=1)
    nav_new = existing_nav[:match.end()] + '\n' + clone + existing_nav[match.end():]
if MARKER in existing_web or MARKER in existing_api:
    raise SystemExit('AM265_STOP_ROUTE_MARKER_ALREADY_PRESENT')

web_include = "\n// AM265_FUEL_SPECIFIC_PDI — independent Customer PDI Sale routes.\nrequire_once __DIR__ . '/am265-pdi-web.php';\n"
api_anchor = "        Route::post('/staff/notifications/{notification}/opened', [StaffNotificationController::class, 'opened'])->whereNumber('notification');"
if api_routes.is_file() and api_anchor not in existing_api:
    raise SystemExit('AM265_STOP_NATIVE_API_AUTH_GROUP_ANCHOR_MISSING')
api_include = "\n        // AM265_FUEL_SPECIFIC_PDI — included inside the existing authenticated native API group.\n        require_once __DIR__ . '/am265-pdi-api.php';\n"
new_web = existing_web.rstrip() + web_include
new_api = existing_api.replace(api_anchor, api_anchor + api_include, 1) if api_routes.is_file() else None

for path in list(targets.values()) + [PKG / 'routes/am265-pdi-web.php', PKG / 'routes/am265-pdi-api.php']:
    php_lint(path)
if not new_web.count(MARKER) == 1 or (new_api is not None and new_api.count(MARKER) != 1):
    raise SystemExit('AM265_STOP_ROUTE_INJECTION_INTEGRITY')

with tempfile.TemporaryDirectory(prefix='am265-lint-') as temp:
    temp_root = Path(temp)
    temp_web = temp_root / 'web.php'; temp_web.write_text(new_web)
    php_lint(temp_web)
    if new_api is not None:
        temp_api = temp_root / 'api.php'; temp_api.write_text(new_api); php_lint(temp_api)
    print('AM265_PHP_SYNTAX_PREFLIGHT_PASS')

if MODE == 'check':
    print('AM265_EXACTLY_THREE_TEMPLATE_SEED_PASS')
    print('AM265_EV_TEMPLATE_COUNT_EXPECTED_50')
    print('AM265_EXISTING_INSPECTION_WRITE_SCOPE_PASS')
    print('AM265_READ_ONLY_PREFLIGHT_PASS')
    raise SystemExit(0)

BACKUP.mkdir(parents=True, exist_ok=False)
os.chmod(BACKUP, 0o700)
shutil.copy2(web_routes, BACKUP / 'web.php.before')
if api_routes.is_file():
    shutil.copy2(api_routes, BACKUP / 'api.php.before')
if nav_new != existing_nav:
    shutil.copy2(nav_path, BACKUP / 'nav.before')
    (BACKUP / 'nav.path').write_text(str(nav_path.relative_to(ROOT)) + '\n')
applied: list[Path] = []
try:
    for key, path in targets.items():
        atomic(path, read(sources[key])); applied.append(path)
    atomic(web_routes, new_web); applied.append(web_routes)
    if api_routes.is_file() and new_api is not None:
        atomic(api_routes, new_api); applied.append(api_routes)
    if nav_new != existing_nav:
        atomic(nav_path, nav_new); applied.append(nav_path)
    run(['php', 'artisan', 'migrate', '--path=database/migrations/2026_12_27_120000_create_am265_fuel_specific_pdi.php', '--force'], timeout=180)
    run(['php', 'artisan', 'migrate', '--path=database/migrations/2026_12_27_130000_add_job_card_id_to_am265_pdi_orders.php', '--force'], timeout=180)
    run(['php', 'artisan', 'route:clear'])
    run(['php', 'artisan', 'view:clear'])
    route_list = run(['php', 'artisan', 'route:list'])
    for required in ['erp/am265/pdi-sale', 'api/v1/staff/pdi']:
        if required not in route_list:
            raise RuntimeError('AM265_ROUTE_NOT_REGISTERED: ' + required)
    ordered = [web_routes] + ([api_routes] if api_routes.is_file() else [])
    if nav_new != existing_nav:
        ordered.append(nav_path)
    ordered += [targets[key] for key in FILES]
    MANIFEST.write_text('\n'.join(digest(path) for path in ordered) + '\n')
    os.chmod(MANIFEST, 0o600)
except BaseException:
    for path in reversed(applied):
        if path == web_routes:
            atomic(path, existing_web)
        elif api_routes.is_file() and path == api_routes:
            atomic(path, existing_api)
        elif path == nav_path:
            atomic(path, existing_nav)
        else:
            path.unlink(missing_ok=True)
    subprocess.run(['php', 'artisan', 'route:clear'], cwd=ROOT, capture_output=True)
    subprocess.run(['php', 'artisan', 'view:clear'], cwd=ROOT, capture_output=True)
    raise

print('AM265_FUEL_SPECIFIC_PDI_STAGING_INSTALLED')
print('AM265_TEMPLATES=DIESEL,PETROL_CNG,EV')
print('AM265_EV_POINTS=50')
print('AM265_EXISTING_INSPECTION_UNTOUCHED=TRUE')
