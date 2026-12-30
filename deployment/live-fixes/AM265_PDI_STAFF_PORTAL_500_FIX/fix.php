<?php
declare(strict_types=1);

/**
 * AM265 Staff Portal Blade syntax hotfix.
 * Staging-only, creates a backup and restores automatically if compiled PHP lint fails.
 */
$root = isset($argv[1]) ? realpath($argv[1]) : false;
if (!$root || basename($root) !== 'assam-erp-staging' || !is_file($root . '/artisan')) {
    fwrite(STDERR, "AM265_STOP_NOT_EXPECTED_STAGING_ROOT\n");
    exit(2);
}

$relative = 'resources/views/staff/portal.blade.php';
$view = $root . '/' . $relative;
if (!is_file($view) || !is_writable($view)) {
    fwrite(STDERR, "AM265_STOP_STAFF_PORTAL_VIEW_MISSING_OR_NOT_WRITABLE\n");
    exit(2);
}

$old = '@if(($assignedPdiOrders??collect())->isNotEmpty())';
$new = '@if(isset($assignedPdiOrders) && count($assignedPdiOrders) > 0)';
$source = file_get_contents($view);
if ($source === false) {
    fwrite(STDERR, "AM265_STOP_STAFF_PORTAL_VIEW_READ_FAILED\n");
    exit(2);
}
$count = substr_count($source, $old);
$oldCustomerFallback = "{{ $pdiTask->customer_name_snapshot ?? ('Customer #'.$pdiTask->customer_id) }}";
$newCustomerFallback = "{{ isset($pdiTask->customer_name_snapshot) ? $pdiTask->customer_name_snapshot : ('Customer #'.$pdiTask->customer_id) }}";
$fallbackCount = substr_count($source, $oldCustomerFallback);
if ($count < 1 || $count > 2 || $fallbackCount !== 1) {
    fwrite(STDERR, "AM265_STOP_UNEXPECTED_BLADE_CONDITION_COUNT_" . $count . "_CUSTOMER_FALLBACK_COUNT_" . $fallbackCount . "\n");
    exit(2);
}

$backupDir = $root . '/storage/app/am-backups/AM265_PDI_STAFF_PORTAL_JOB_LINK';
if (!is_dir($backupDir) && !mkdir($backupDir, 0700, true) && !is_dir($backupDir)) {
    fwrite(STDERR, "AM265_STOP_BACKUP_DIRECTORY_FAILED\n");
    exit(2);
}
$backup = $backupDir . '/staff-portal-blade-before-500-fix-' . date('Ymd-His') . '.bak';
if (!copy($view, $backup)) {
    fwrite(STDERR, "AM265_STOP_BACKUP_FAILED\n");
    exit(2);
}

$updated = str_replace($old, $new, $source, $replaced);
$updated = str_replace($oldCustomerFallback, $newCustomerFallback, $updated, $fallbackReplaced);
if ($replaced !== $count || $fallbackReplaced !== $fallbackCount || file_put_contents($view, $updated, LOCK_EX) === false) {
    copy($backup, $view);
    fwrite(STDERR, "AM265_STOP_SOURCE_PATCH_FAILED\n");
    exit(2);
}

try {
    require_once $root . '/vendor/autoload.php';
    $app = require $root . '/bootstrap/app.php';
    $kernel = $app->make(Illuminate\Contracts\Console\Kernel::class);
    $kernel->bootstrap();

    Illuminate\Support\Facades\Artisan::call('view:clear');

    $compiler = app('blade.compiler');
    $compiler->compile($view);
    $compiled = $compiler->getCompiledPath($view);

    $compiledSource = file_get_contents($compiled);
    if ($compiledSource === false) {
        throw new RuntimeException('Compiled Staff Portal view could not be read.');
    }
    try {
        token_get_all($compiledSource, TOKEN_PARSE);
    } catch (ParseError $parseError) {
        $compiledLines = explode("\n", $compiledSource);
        $lineNumber = $parseError->getLine();
        for ($line = max(1, $lineNumber - 2); $line <= min(count($compiledLines), $lineNumber + 2); $line++) {
            fwrite(STDERR, "COMPILED_VIEW_LINE_" . $line . ": " . $compiledLines[$line - 1] . "\n");
        }
        throw new RuntimeException('Compiled Staff Portal view has invalid PHP syntax: ' . $parseError->getMessage());
    }

    echo "AM265_STAFF_PORTAL_BLADE_500_FIXED\n";
    echo "Replaced conditions: " . $replaced . "\n";
    echo "Compiled view PHP lint: PASS\n";
    echo "Backup: " . $backup . "\n";
} catch (Throwable $e) {
    if (is_file($backup)) {
        copy($backup, $view);
        try { Illuminate\Support\Facades\Artisan::call('view:clear'); } catch (Throwable $ignored) {}
    }
    fwrite(STDERR, "AM265_STAFF_PORTAL_BLADE_FIX_FAILED: " . $e->getMessage() . "\n");
    exit(1);
}
