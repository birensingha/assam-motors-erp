<?php
declare(strict_types=1);

/**
 * Premium branded Staff PDI checklist UI.
 * Guarded to the Assam Motors staging root only.
 * Backs up the existing Blade before writing and automatically restores on failure.
 */
$root = isset($argv[1]) ? realpath($argv[1]) : false;
if (!$root || basename($root) !== 'assam-erp-staging' || !is_file($root . '/artisan')) {
    fwrite(STDERR, "AM265_STOP_NOT_EXPECTED_STAGING_ROOT\n");
    exit(2);
}

$relative = 'resources/views/staff/pdi-work.blade.php';
$target = $root . '/' . $relative;
$package = __DIR__ . '/files/' . $relative;
$marker = 'AM265_STAFF_PDI_PREMIUM_UI_20261231';

if (!is_file($package) || !is_file($target) || !is_writable($target)) {
    fwrite(STDERR, "AM265_STOP_PACKAGE_OR_STAFF_PDI_VIEW_MISSING\n");
    exit(2);
}
$source = file_get_contents($package);
$current = file_get_contents($target);
if ($source === false || $current === false || !str_contains($source, $marker)) {
    fwrite(STDERR, "AM265_STOP_PACKAGE_VIEW_MARKER_OR_READ_FAILED\n");
    exit(2);
}
$alreadyInstalled = str_contains($current, $marker);
$backup = null;

if (!$alreadyInstalled) {
    $backupDir = $root . '/storage/app/am-backups/AM265_STAFF_PDI_PREMIUM_UI';
    if (!is_dir($backupDir) && !mkdir($backupDir, 0700, true) && !is_dir($backupDir)) {
        fwrite(STDERR, "AM265_STOP_BACKUP_DIRECTORY_FAILED\n");
        exit(2);
    }
    $backup = $backupDir . '/staff-pdi-work-before-premium-ui-' . date('Ymd-His') . '.bak';
    if (!copy($target, $backup)) {
        fwrite(STDERR, "AM265_STOP_BACKUP_FAILED\n");
        exit(2);
    }
    if (file_put_contents($target, $source, LOCK_EX) === false) {
        @copy($backup, $target);
        fwrite(STDERR, "AM265_STOP_VIEW_WRITE_FAILED\n");
        exit(2);
    }
}

try {
    require_once $root . '/vendor/autoload.php';
    $app = require $root . '/bootstrap/app.php';
    $kernel = $app->make(Illuminate\Contracts\Console\Kernel::class);
    $kernel->bootstrap();

    Illuminate\Support\Facades\Artisan::call('view:clear');

    $compiler = app('blade.compiler');
    $compiler->compile($target);
    $compiledPath = $compiler->getCompiledPath($target);
    $compiledSource = file_get_contents($compiledPath);
    if ($compiledSource === false) {
        throw new RuntimeException('Compiled Staff PDI Blade view could not be read.');
    }
    token_get_all($compiledSource, TOKEN_PARSE);

    echo "AM265_STAFF_PDI_PREMIUM_UI_VERIFIED\n";
    echo "Source: " . ($alreadyInstalled ? 'ALREADY_INSTALLED' : 'UPDATED') . "\n";
    echo "Compiled Staff PDI Blade PHP lint: PASS\n";
    if ($backup) echo "Backup: " . $backup . "\n";
} catch (Throwable $error) {
    if ($backup && is_file($backup)) {
        @copy($backup, $target);
        try { Illuminate\Support\Facades\Artisan::call('view:clear'); } catch (Throwable $ignored) {}
    }
    fwrite(STDERR, "AM265_STAFF_PDI_PREMIUM_UI_FAILED: " . $error->getMessage() . "\n");
    exit(1);
}
