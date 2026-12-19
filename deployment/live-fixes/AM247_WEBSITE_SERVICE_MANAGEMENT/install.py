#!/usr/bin/env python3
"""AM247 guarded website service catalog staging installer.
Usage: python3 install.py check|apply|verify /home/.../assam-erp-staging
No production writes. Backs up modified files outside public web root.
"""
from pathlib import Path
import datetime
import json
import os
import shutil
import subprocess
import sys
import tempfile

if len(sys.argv) != 3 or sys.argv[1] not in ("check", "apply", "verify"):
    raise SystemExit("Usage: install.py check|apply|verify STAGING_ERP_ROOT")
action = sys.argv[1]
root = Path(sys.argv[2]).expanduser().resolve()
here = Path(__file__).resolve().parent
marker = "AM247_WEBSITE_SERVICE_MANAGEMENT_V1"
if root.name != "assam-erp-staging" or not (root / "artisan").is_file():
    raise SystemExit("AM247_STOP_NOT_STAGING_LARAVEL")
if not (root / "app/Support/WebsitePdiPricing.php").is_file():
    raise SystemExit("AM247_STOP_EXISTING_PDI_MODULE_REQUIRED")

routes = root / "routes/web.php"
configuration = root / "resources/views/dashboard/configuration.blade.php"
pairs = [
    ("files/app/Support/WebsiteServiceCatalog.php", "app/Support/WebsiteServiceCatalog.php"),
    ("files/app/Http/Controllers/Web/AdminWebsiteServiceController.php", "app/Http/Controllers/Web/AdminWebsiteServiceController.php"),
    ("files/resources/views/dashboard/website-services.blade.php", "resources/views/dashboard/website-services.blade.php"),
    ("files/database/migrations/2026_12_20_010000_create_am247_website_services_tables.php",
     "database/migrations/2026_12_20_010000_create_am247_website_services_tables.php"),
]
legacy_roots = []
for candidate in (root / "public/legacy", root.parent / "public_html/staging/legacy"):
    if not candidate.is_dir():
        raise SystemExit("AM247_STOP_STAGING_LEGACY_DIRECTORY_MISSING")
    path = candidate.resolve()
    if not (path.is_relative_to((root / "public").resolve()) or
            path.is_relative_to((root.parent / "public_html/staging").resolve())):
        raise SystemExit("AM247_STOP_LEGACY_PATH_OUTSIDE_STAGING")
    if path not in legacy_roots:
        legacy_roots.append(path)

target_api = [legacy / "api/website-services.php" for legacy in legacy_roots]
anchor_route = ("    Route::post('/configuration/website-pdi-pricing', "
                "[\\App\\Http\\Controllers\\Web\\AdminWebsitePdiPricingController::class,'update'])"
                "->name('erp.website-pdi-pricing.update');")
anchor_tile = """<a class="module-tile" href="{{ route('erp.website-pdi-pricing.index') }}">"""
route_add = """
    // AM247_WEBSITE_SERVICE_MANAGEMENT_V1 - admin only, inside existing auth:web/EnsureErpAdmin group.
    Route::get('/configuration/website-services', [\\App\\Http\\Controllers\\Web\\AdminWebsiteServiceController::class,'index'])->name('erp.website-services.index');
    Route::post('/configuration/website-services', [\\App\\Http\\Controllers\\Web\\AdminWebsiteServiceController::class,'store'])->name('erp.website-services.store');
    Route::put('/configuration/website-services/{service}', [\\App\\Http\\Controllers\\Web\\AdminWebsiteServiceController::class,'update'])->where('service','[a-z0-9-]+')->name('erp.website-services.update');
    Route::post('/configuration/website-services/{service}/publish', [\\App\\Http\\Controllers\\Web\\AdminWebsiteServiceController::class,'publish'])->where('service','[a-z0-9-]+')->name('erp.website-services.publish');
    Route::post('/configuration/website-services/{service}/archive', [\\App\\Http\\Controllers\\Web\\AdminWebsiteServiceController::class,'archive'])->where('service','[a-z0-9-]+')->name('erp.website-services.archive');"""
tile = """{{-- AM247_WEBSITE_SERVICE_MANAGEMENT_V1 --}}
<a class="module-tile" href="{{ route('erp.website-services.index') }}">
  <div class="tile-icon">🌐</div>
  <h3>Website Service Management</h3>
  <p>Add, edit, price, hide and publish website services. PDI is linked to the existing pricing master.</p>
</a>
"""

# Production public_html is intentionally not an allowed target.
api = """<?php
// AM247_WEBSITE_SERVICE_MANAGEMENT_V1 - public read-only published catalog.
declare(strict_types=1);
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store, max-age=0');
if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'GET') {
    http_response_code(405);
    echo '{"error":"Method not allowed"}';
    exit;
}
$root = """ + json.dumps(str(root)) + """;
try {
    require $root . '/vendor/autoload.php';
    $app = require $root . '/bootstrap/app.php';
    $app->make(\\Illuminate\\Contracts\\Console\\Kernel::class)->bootstrap();
    echo json_encode(['version'=>1,
        'services'=>\\App\\Support\\WebsiteServiceCatalog::publicServices()], JSON_THROW_ON_ERROR);
} catch (\\Throwable $e) {
    error_log('AM247 public pricing API: ' . get_class($e));
    http_response_code(503);
    echo '{"error":"Website service pricing temporarily unavailable"}';
}
"""

def run(*args, timeout=90):
    return subprocess.run(args, cwd=root, text=True, capture_output=True, timeout=timeout)

def lint(path):
    result = run("php", "-l", str(path), timeout=20)
    if result.returncode:
        raise RuntimeError("AM247_PHP_LINT_FAILED " + path.name + " " + result.stderr[:200])

current_routes = routes.read_text()
current_config = configuration.read_text()
if marker in current_routes or marker in current_config:
    if marker not in current_routes or marker not in current_config:
        raise SystemExit("AM247_STOP_PARTIAL_INSTALL_REVIEW_REQUIRED")
    if action == "apply":
        print("AM247_ALREADY_INSTALLED_VERIFY_INSTEAD")
        action = "verify"
else:
    if current_routes.count(anchor_route) != 1 or current_config.count(anchor_tile) != 1:
        raise SystemExit("AM247_STOP_CONFIG_OR_ROUTE_ANCHOR_CHANGED")
    if "Route::middleware(['auth:web', EnsureErpAdmin::class])->prefix('erp')->group" not in current_routes:
        raise SystemExit("AM247_STOP_ERP_ADMIN_GUARD_NOT_VERIFIED")
    if any((root / dst).exists() for _, dst in pairs) or any(p.exists() for p in target_api):
        raise SystemExit("AM247_STOP_EXISTING_TARGET_FILE_REVIEW_REQUIRED")

if action in ("check", "apply") and marker not in current_routes:
    with tempfile.TemporaryDirectory(prefix="am247-preflight-") as tmpdir:
        td = Path(tmpdir)
        staged_routes = td / "routes.php"
        staged_routes.write_text(current_routes.replace(anchor_route, anchor_route + route_add, 1))
        lint(staged_routes)
        for source, dest in pairs:
            p = here / source
            if not p.is_file():
                raise SystemExit("AM247_STOP_PACKAGED_FILE_MISSING " + source)
            if dest.endswith(".php"):
                lint(p)
        api_temp = td / "website-services.php"
        api_temp.write_text(api)
        lint(api_temp)
    print("AM247_PREFLIGHT_PASS", "STAGING_ONLY", len(legacy_roots), "LEGACY_ROOTS")
    if action == "check":
        raise SystemExit(0)

if action == "apply":
    originals = {}
    backup = root / "storage/app/am-backups" / (
        "am247-" + datetime.datetime.now(datetime.timezone.utc).strftime("%Y%m%dT%H%M%SZ"))
    backup.mkdir(parents=True, exist_ok=False)
    os.chmod(backup, 0o700)
    targets = [root / dst for _, dst in pairs] + [routes, configuration] + target_api

    for target in targets:
        originals[target] = target.read_bytes() if target.is_file() else None
        if originals[target] is not None:
            backup_file = backup / ("file-" + str(len(list(backup.iterdir()))))
            backup_file.write_bytes(originals[target])
            os.chmod(backup_file, 0o600)
    try:
        # Copy the additive migration and supporting source before running migrate.
        for source, dst in pairs:
            destination = root / dst
            destination.parent.mkdir(parents=True, exist_ok=True)
            shutil.copy2(here / source, destination)

        migration = pairs[-1][1]
        m = run("php", "artisan", "migrate", "--path=" + migration, "--force", timeout=120)
        if m.returncode:
            raise RuntimeError("AM247_STAGING_MIGRATION_FAILED " + m.stderr[-250:])

        routes.write_text(current_routes.replace(anchor_route, anchor_route + route_add, 1))
        configuration.write_text(current_config.replace(anchor_tile, tile + anchor_tile, 1))
        for endpoint in target_api:
            endpoint.parent.mkdir(parents=True, exist_ok=True)
            endpoint.write_text(api)
            os.chmod(endpoint, 0o644)

        for php_file in [routes] + [root / dst for _, dst in pairs if dst.endswith(".php")] + target_api:
            lint(php_file)
        clear = run("php", "artisan", "route:clear", timeout=40)
        if clear.returncode:
            raise RuntimeError("AM247_ROUTE_CACHE_CLEAR_FAILED")
        print("AM247_STAGING_FILES_INSTALLED", "BACKUP_DIRECTORY", backup.name)
        print("AM247_MIGRATION_ADDITIVE_EXISTING_TABLES_UNCHANGED")
    except Exception:
        # Restore source files. Additive DB tables are deliberately not dropped.
        for target, previous in originals.items():
            if previous is None:
                target.unlink(missing_ok=True)
            else:
                target.write_bytes(previous)
        print("AM247_SOURCE_ROLLED_BACK_ADD_TABLES_RETAINED")
        raise

if action in ("apply", "verify"):
    listed = run("php", "artisan", "route:list", "--path=erp/configuration/website-services", "-v")
    if listed.returncode or "erp.website-services.index" not in listed.stdout or "EnsureErpAdmin" not in listed.stdout:
        raise SystemExit("AM247_STOP_ADMIN_ROUTES_QA_FAILED")
    assert (root / pairs[0][1]).is_file(), "Missing catalog"
    assert all(x.is_file() and marker in x.read_text() for x in target_api), "Missing public catalog API"
    probe = run("php", str(target_api[0]), timeout=30)
    try:
        data = json.loads(probe.stdout)
    except Exception:
        raise SystemExit("AM247_STOP_PUBLIC_API_JSON_INVALID")
    if not isinstance(data.get("services"), list) or not any(
        s.get("service_key") == "pdi" for s in data["services"]):
        raise SystemExit("AM247_STOP_PDI_CATALOG_BRIDGE_MISSING")
    print("AM247_STAGING_ROUTES_AND_CATALOG_API_PASS")
    print("AM247_NOTE_PRODUCTION_WEBSITE_BINDING_NOT_DEPLOYED")
