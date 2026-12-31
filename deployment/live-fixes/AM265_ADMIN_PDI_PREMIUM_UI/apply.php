<?php
declare(strict_types=1);

/**
 * Premium Admin PDI detail UI, aligned with the Staff PDI workspace.
 * STAGING ONLY. Backs up controller and Blade, validates compilation, auto-restores on failure.
 */
$root = isset($argv[1]) ? realpath($argv[1]) : false;
if (!$root || basename($root) !== 'assam-erp-staging' || !is_file($root . '/artisan')) {
    fwrite(STDERR, "AM265_STOP_NOT_EXPECTED_STAGING_ROOT\n");
    exit(2);
}

$viewRelative = 'resources/views/pdi-sale/show.blade.php';
$controllerRelative = 'app/Http/Controllers/Web/Am265PdiSaleController.php';
$viewPath = $root . '/' . $viewRelative;
$controllerPath = $root . '/' . $controllerRelative;
$packageView = __DIR__ . '/files/' . $viewRelative;
$marker = 'AM265_ADMIN_PDI_PREMIUM_UI_20261231';

foreach ([$viewPath, $controllerPath, $packageView] as $file) {
    if (!is_file($file) || (!str_ends_with($file, 'show.blade.php') && !is_writable($file))) {
        fwrite(STDERR, "AM265_STOP_REQUIRED_FILE_MISSING_OR_NOT_WRITABLE\n");
        exit(2);
    }
}
if (!is_writable($viewPath)) {
    fwrite(STDERR, "AM265_STOP_ADMIN_PDI_VIEW_NOT_WRITABLE\n");
    exit(2);
}

$viewSource = file_get_contents($packageView);
$currentView = file_get_contents($viewPath);
$controllerSource = file_get_contents($controllerPath);
if ($viewSource === false || $currentView === false || $controllerSource === false ||
    !str_contains($viewSource, $marker)) {
    fwrite(STDERR, "AM265_STOP_READ_OR_PACKAGE_MARKER_FAILED\n");
    exit(2);
}

$viewAlreadyInstalled = str_contains($currentView, $marker);
$controllerMarker = 'AM265_ADMIN_PDI_PHOTO_EVIDENCE_BINDING_20261231';
$controllerAlreadyInstalled = str_contains($controllerSource, $controllerMarker);
if ($viewAlreadyInstalled !== $controllerAlreadyInstalled) {
    fwrite(STDERR, "AM265_STOP_PARTIAL_INSTALL_REQUIRES_MANUAL_REVIEW\n");
    exit(2);
}

$controllerNew = $controllerSource;
if (!$controllerAlreadyInstalled) {
    $returnAnchor = "        return view('pdi-sale.show', compact('pdi', 'answers', 'staff', 'jobCard'));";
    if (substr_count($controllerSource, $returnAnchor) !== 1) {
        fwrite(STDERR, "AM265_STOP_ADMIN_PDI_SHOW_RETURN_ANCHOR_NOT_UNIQUE\n");
        exit(2);
    }
    $controllerReplacement = <<<'PHP'
        // AM265_ADMIN_PDI_PHOTO_EVIDENCE_BINDING_20261231: show staff-uploaded evidence beside each checklist point.
        $photosByPoint = Schema::hasTable('am265_pdi_photos')
            ? DB::table('am265_pdi_photos')->where('pdi_order_id', $order)->orderBy('id')->get()->groupBy('point_key')
            : collect()->groupBy('point_key');

        return view('pdi-sale.show', compact('pdi', 'answers', 'staff', 'jobCard', 'photosByPoint'));
PHP;
    $controllerNew = str_replace($returnAnchor, $controllerReplacement, $controllerSource, $controllerCount);
    if ($controllerCount !== 1) {
        fwrite(STDERR, "AM265_STOP_CONTROLLER_PHOTO_BINDING_FAILED\n");
        exit(2);
    }
} else {
    $controllerNew = $controllerSource;
}

$backupDir = $root . '/storage/app/am-backups/AM265_ADMIN_PDI_PREMIUM_UI';
if (!is_dir($backupDir) && !mkdir($backupDir, 0700, true) && !is_dir($backupDir)) {
    fwrite(STDERR, "AM265_STOP_BACKUP_DIRECTORY_FAILED\n");
    exit(2);
}
$backupSuffix = date('Ymd-His');
$viewBackup = null;
$controllerBackup = null;

if (!$viewAlreadyInstalled) {
    $viewBackup = $backupDir . '/admin-pdi-show-before-premium-ui-' . $backupSuffix . '.bak';
    $controllerBackup = $backupDir . '/admin-pdi-controller-before-photo-binding-' . $backupSuffix . '.bak';
    if (!copy($viewPath, $viewBackup) || !copy($controllerPath, $controllerBackup)) {
        fwrite(STDERR, "AM265_STOP_BACKUP_FAILED\n");
        exit(2);
    }
}

try {
    if (!$viewAlreadyInstalled) {
        if (file_put_contents($controllerPath, $controllerNew, LOCK_EX) === false ||
            file_put_contents($viewPath, $viewSource, LOCK_EX) === false) {
            throw new RuntimeException('Could not write Admin PDI UI files.');
        }
    }

    token_get_all(file_get_contents($controllerPath), TOKEN_PARSE);
    require_once $root . '/vendor/autoload.php';
    $app = require $root . '/bootstrap/app.php';
    $kernel = $app->make(Illuminate\Contracts\Console\Kernel::class);
    $kernel->bootstrap();
    Illuminate\Support\Facades\Artisan::call('view:clear');

    $compiler = app('blade.compiler');
    $compiler->compile($viewPath);
    $compiledPath = $compiler->getCompiledPath($viewPath);
    $compiledSource = file_get_contents($compiledPath);
    if ($compiledSource === false) {
        throw new RuntimeException('Compiled Admin PDI Blade view could not be read.');
    }
    token_get_all($compiledSource, TOKEN_PARSE);

    echo "AM265_ADMIN_PDI_PREMIUM_UI_VERIFIED\n";
    echo "View source: " . ($viewAlreadyInstalled ? 'ALREADY_INSTALLED' : 'UPDATED') . "\n";
    echo "Controller photo evidence binding: " . ($controllerAlreadyInstalled ? 'ALREADY_INSTALLED' : 'ADDED') . "\n";
    echo "Compiled Admin PDI Blade PHP lint: PASS\n";
    if ($viewBackup) echo "Backup view: " . $viewBackup . "\n";
    if ($controllerBackup) echo "Backup controller: " . $controllerBackup . "\n";
} catch (Throwable $error) {
    if ($viewBackup && is_file($viewBackup)) @copy($viewBackup, $viewPath);
    if ($controllerBackup && is_file($controllerBackup)) @copy($controllerBackup, $controllerPath);
    try { Illuminate\Support\Facades\Artisan::call('view:clear'); } catch (Throwable $ignored) {}
    fwrite(STDERR, "AM265_ADMIN_PDI_PREMIUM_UI_FAILED: " . $error->getMessage() . "\n");
    exit(1);
}
