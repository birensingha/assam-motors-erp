<?php
/** AM265 guarded PHP fallback installer for Hostinger environments without Python. */
declare(strict_types=1);

$mode = $argv[1] ?? '';
$root = isset($argv[2]) ? realpath($argv[2]) : false;
if (!in_array($mode, ['check', 'apply', 'rollback'], true) || !$root) {
    fwrite(STDERR, "Usage: php apply.php check|apply|rollback STAGING_ROOT\n");
    exit(2);
}
$root = rtrim($root, DIRECTORY_SEPARATOR);
$package = __DIR__ . '/files';
$marker = 'AM265_FUEL_SPECIFIC_PDI';
$backup = $root . '/storage/app/am-backups/AM265_FUEL_SPECIFIC_PDI';
$manifest = $backup . '/sha256.txt';
$migration = 'database/migrations/2026_12_27_120000_create_am265_fuel_specific_pdi.php';
$files = [
    'app/Services/Am265PdiInspectionService.php',
    'app/Http/Controllers/Web/Am265PdiInspectionController.php',
    'resources/views/pdi-sale/inspection.blade.php',

    'app/Services/Am265PdiTemplateService.php',
    'app/Http/Controllers/Web/Am265PdiSaleController.php',
    'app/Http/Controllers/Api/V1/Am265PdiStaffController.php',
    $migration,
    'database/migrations/2026_12_27_130000_add_job_card_id_to_am265_pdi_orders.php',
    'routes/am265-pdi-web.php',
    'routes/am265-pdi-api.php',
    'resources/views/pdi-sale/index.blade.php',
    'resources/views/pdi-sale/create.blade.php',
    'resources/views/pdi-sale/show.blade.php',
    'resources/views/pdi-sale/print.blade.php',
];
$web = $root . '/routes/web.php';
$api = $root . '/routes/api.php';
$navCandidates = [
    $root . '/resources/views/layouts/erp.blade.php',
    $root . '/resources/views/layouts/new-admin.blade.php',
    $root . '/resources/views/layouts/partials/sidebar.blade.php',
    $root . '/resources/views/layouts/sidebar.blade.php',
    $root . '/resources/views/partials/sidebar.blade.php',
    $root . '/resources/views/admin/partials/sidebar.blade.php',
];
$navPath = null;
foreach ($navCandidates as $candidate) if (is_file($candidate)) { $navPath = $candidate; break; }

function stop265(string $message): never { fwrite(STDERR, "AM265_STOP_{$message}\n"); exit(2); }
function content265(string $path): string { $value = @file_get_contents($path); if ($value === false) stop265('READ_FAILED_' . basename($path)); return $value; }
function put265(string $path, string $value): void { if (@file_put_contents($path, $value) === false) stop265('WRITE_FAILED_' . basename($path)); }
function hash265(string $path): string { return hash_file('sha256', $path) ?: 'MISSING'; }
function copy265(string $from, string $to): void { if (!is_dir(dirname($to))) @mkdir(dirname($to), 0775, true); if (!@copy($from, $to)) stop265('COPY_FAILED_' . basename($to)); }

if (basename($root) !== 'assam-erp-staging' || !is_file($root . '/artisan')) stop265('NOT_EXPECTED_STAGING_LARAVEL_ROOT');
if (!is_file($web)) stop265('WEB_ROUTES_MISSING');
if (!$navPath) stop265('ADMIN_NAV_FILE_MISSING');
foreach ($files as $file) if (!is_file($package . '/' . $file)) stop265('PACKAGE_SOURCE_MISSING_' . $file);

if ($mode === 'rollback') {
    if (!is_file($manifest) || !is_file($backup . '/web.php.before')) stop265('NO_ROLLBACK_MANIFEST');
    $expected = array_values(array_filter(explode("\n", trim(content265($manifest))), 'strlen'));
    $currentPaths = [$web];
    if (is_file($api) && is_file($backup . '/api.php.before')) $currentPaths[] = $api;
    $savedNavPath = is_file($backup . '/nav.path') ? trim(content265($backup . '/nav.path')) : '';
    if ($savedNavPath !== '') $currentPaths[] = $root . '/' . $savedNavPath;
    foreach ($files as $file) $currentPaths[] = $root . '/' . $file;
    if (count($expected) === count($currentPaths) - 1) {
        $currentPaths = array_values(array_filter($currentPaths, static fn(string $path): bool => !str_ends_with($path, '/database/migrations/2026_12_27_130000_add_job_card_id_to_am265_pdi_orders.php')));
    }
    $actual = array_map(static fn(string $path): string => is_file($path) ? hash265($path) : 'MISSING', $currentPaths);
    if ($expected !== $actual) stop265('LATER_EDITS_OR_MISSING_FILES_MANUAL_REVIEW');
    copy265($backup . '/web.php.before', $web);
    if (is_file($api) && is_file($backup . '/api.php.before')) copy265($backup . '/api.php.before', $api);
    if ($savedNavPath !== '' && is_file($backup . '/nav.before')) copy265($backup . '/nav.before', $root . '/' . $savedNavPath);
    foreach ($files as $file) @unlink($root . '/' . $file);
    echo "AM265_ROUTES_RESTORED\nAM265_TABLES_AND_PDI_EVIDENCE_RETAINED\n";
    exit(0);
}

$existingWeb = content265($web);
$existingApi = is_file($api) ? content265($api) : '';
$existingNav = content265($navPath);
$navNew = $existingNav;
if (!str_contains($existingNav, "erp.am265.pdi-sale.index")) {
    $matches = [];
    preg_match_all('/<a\b[^>]*>.*?<\/a>/is', $existingNav, $matches);
    $sales = array_values(array_filter($matches[0] ?? [], static fn(string $anchor): bool => (bool) preg_match('/counter\s+register|direct\s+sale|sales\s+register|\bsales\b/i', $anchor)));
    if (!$sales) stop265('ADMIN_NAV_SALES_ANCHOR_MISSING');
    $anchor = $sales[0];
    foreach ($sales as $candidate) {
        if (preg_match('/counter\s+register|direct\s+sale/i', $candidate)) { $anchor = $candidate; break; }
    }
    $clone = preg_replace('/href\s*=\s*([\'\"]).*?\1/i', 'href="{{ route(\'erp.am265.pdi-sale.index\') }}"', $anchor, 1);
    $clone = preg_replace('/Counter\s*(?:[\/&-]\s*)?Direct\s+Sale|Counter\s+Register|Direct\s+Sale|Sales\s+Register|\bSales\b/i', 'PDI Sale', $clone, 1);
    $navNew = str_replace($anchor, $anchor . "\n" . $clone, $existingNav, $count);
    if ($count !== 1) stop265('ADMIN_NAV_LINK_INJECTION_FAILED');
}
if (is_dir($backup) || array_filter($files, static fn(string $file): bool => is_file($root . '/' . $file))) stop265('COLLISION_OR_ALREADY_INSTALLED');
if (str_contains($existingWeb, $marker) || str_contains($existingApi, $marker)) stop265('ROUTE_MARKER_ALREADY_PRESENT');
$apiAnchor = "        Route::post('/staff/notifications/{notification}/opened', [StaffNotificationController::class, 'opened'])->whereNumber('notification');";
if (is_file($api) && !str_contains($existingApi, $apiAnchor)) stop265('NATIVE_API_AUTH_GROUP_ANCHOR_MISSING');

if ($mode === 'check') {
    echo "AM265_PHP_FALLBACK_PREFLIGHT_PASS\nAM265_EXISTING_INSPECTION_WRITE_SCOPE_PASS\n";
    exit(0);
}

@mkdir($backup, 0700, true);
if (!is_dir($backup)) stop265('BACKUP_CREATE_FAILED');
copy265($web, $backup . '/web.php.before');
if (is_file($api)) copy265($api, $backup . '/api.php.before');
if ($navNew !== $existingNav) { copy265($navPath, $backup . '/nav.before'); put265($backup . '/nav.path', ltrim(str_replace($root, '', $navPath), DIRECTORY_SEPARATOR) . "\n"); }
$applied = [];
try {
    foreach ($files as $file) { copy265($package . '/' . $file, $root . '/' . $file); $applied[] = $root . '/' . $file; }
    $webNew = rtrim($existingWeb) . "\n// {$marker} — independent Customer PDI Sale routes.\nrequire_once __DIR__ . '/am265-pdi-web.php';\n";
    put265($web, $webNew); $applied[] = $web;
    if (is_file($api)) {
        $apiNew = str_replace($apiAnchor, $apiAnchor . "\n        // {$marker} — existing authenticated native API group.\n        require_once __DIR__ . '/am265-pdi-api.php';", $existingApi, $count);
        if ($count !== 1) stop265('API_ROUTE_INJECTION_FAILED');
        put265($api, $apiNew); $applied[] = $api;
    }
    if ($navNew !== $existingNav) { put265($navPath, $navNew); $applied[] = $navPath; }
    $paths = [$web]; if (is_file($api)) $paths[] = $api; if ($navNew !== $existingNav) $paths[] = $navPath; foreach ($files as $file) $paths[] = $root . '/' . $file;
    put265($manifest, implode("\n", array_map('hash265', $paths)) . "\n"); @chmod($manifest, 0600);
    echo "AM265_PHP_FALLBACK_INSTALLED\nAM265_TEMPLATES=DIESEL,PETROL_CNG,EV\nAM265_EV_POINTS=50\n";
} catch (Throwable $e) {
    put265($web, $existingWeb);
    if (is_file($api)) put265($api, $existingApi);
    if ($navNew !== $existingNav) put265($navPath, $existingNav);
    foreach ($applied as $path) if ($path !== $web && $path !== $api && $path !== $navPath) @unlink($path);
    throw $e;
}
