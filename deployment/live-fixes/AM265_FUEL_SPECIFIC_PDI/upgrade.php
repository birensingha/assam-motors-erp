<?php
/** AM265 incremental staging upgrade; no route-shell rollback and no table deletion. */
declare(strict_types=1);
set_exception_handler(static function (Throwable $error): void { fwrite(STDERR, 'AM265_UPGRADE_ERROR: ' . $error->getMessage() . "\n"); exit(1); });
$mode = $argv[1] ?? '';
$root = realpath($argv[2] ?? '');
if (!in_array($mode, ['check', 'apply', 'rollback', 'finalize'], true) || !$root || basename($root) !== 'assam-erp-staging' || !is_file($root . '/artisan')) {
    throw new RuntimeException('AM265_UPGRADE_STAGING_ROOT_REQUIRED');
}
$lock = fopen($root . '/storage/app/am265-ev-upgrade.lock', 'c');
if (!$lock || !flock($lock, LOCK_EX | LOCK_NB)) throw new RuntimeException('AM265_UPGRADE_ALREADY_RUNNING');
$receiptPath = $root . '/storage/app/am265-ev-upgrade.json';
if (in_array($mode, ['rollback', 'finalize'], true)) {
    $receipt = json_decode(file_get_contents($receiptPath), true, 512, JSON_THROW_ON_ERROR);
    $backup = realpath($receipt['backup']);
    if (!$backup || !str_starts_with($backup, $root . '/storage/app/am-backups/AM265_EV_') || ($receipt['status'] ?? '') !== 'PENDING') throw new RuntimeException('NO_PENDING_UPGRADE');
    $installed = $receipt['files'];
    // Check every path first; never partially restore over a concurrent edit.
    foreach ($installed as $relative => $meta) {
        if (!is_file($root . '/' . $relative) || hash_file('sha256', $root . '/' . $relative) !== $meta['after']) throw new RuntimeException('CONCURRENT_EDIT: ' . $relative);
    }
    if ($mode === 'rollback') {
        foreach (array_reverse($installed, true) as $relative => $meta) {
            if ($meta['before'] === null) unlink($root . '/' . $relative);
            else atomic265($root . '/' . $relative, file_get_contents($backup . '/' . $relative));
        }
        $receipt['status'] = 'ROLLED_BACK';
        echo "AM265_EV_UPGRADE_ROLLED_BACK\n";
    } else {
        $receipt['status'] = 'VERIFIED'; $receipt['verified_at'] = gmdate('c');
        echo "AM265_EV_UPGRADE_VERIFIED\n";
    }
    file_put_contents($receiptPath, json_encode($receipt, JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR));
    exit(0);
}
if (is_file($receiptPath)) {
    $previous = json_decode(file_get_contents($receiptPath), true, 512, JSON_THROW_ON_ERROR);
    if (($previous['status'] ?? '') === 'PENDING') throw new RuntimeException('PREVIOUS_UPGRADE_PENDING_VERIFY_OR_ROLLBACK');
}
$baseline = json_decode(file_get_contents(__DIR__ . '/upgrade-baseline.json'), true, 512, JSON_THROW_ON_ERROR);
$changes = [];
foreach ($baseline as $relative => $expected) {
    $source = __DIR__ . '/files/' . $relative;
    $target = $root . '/' . $relative;
    if (!is_file($source)) throw new RuntimeException('AM265_UPGRADE_SOURCE_MISSING: ' . $relative);
    $sourceHash = hash_file('sha256', $source);
    $current = is_file($target) ? hash_file('sha256', $target) : null;
    if ($current === $sourceHash) continue;
    if ($current !== $expected) throw new RuntimeException('AM265_UPGRADE_CONFLICT: ' . $relative);
    $changes[$relative] = ['before' => $current, 'after' => $sourceHash];
}
echo 'AM265_UPGRADE_PREFLIGHT_PASS files=' . count($changes) . "\n";
if ($mode === 'check') exit(0);
$backup = $root . '/storage/app/am-backups/AM265_EV_' . gmdate('YmdHis') . '_' . bin2hex(random_bytes(3));
if (!mkdir($backup, 0700, true)) throw new RuntimeException('AM265_UPGRADE_BACKUP_FAILED');
function atomic265(string $target, string $content): void {
    if (!is_dir(dirname($target)) && !mkdir(dirname($target), 0755, true)) throw new RuntimeException('MKDIR_FAILED');
    $tmp = tempnam(dirname($target), '.am265-');
    try {
        if ($tmp === false || file_put_contents($tmp, $content) !== strlen($content)) throw new RuntimeException('WRITE_FAILED');
        chmod($tmp, is_file($target) ? (fileperms($target) & 0777) : 0644);
        if (!rename($tmp, $target)) throw new RuntimeException('RENAME_FAILED');
    } finally { if ($tmp && is_file($tmp)) unlink($tmp); }
}
foreach ($changes as $relative => $meta) {
    if ($meta['before'] !== null) {
        $dest = $backup . '/' . $relative;
        if (!is_dir(dirname($dest))) mkdir(dirname($dest), 0700, true);
        if (!copy($root . '/' . $relative, $dest)) throw new RuntimeException('BACKUP_FAILED: ' . $relative);
    }
}
file_put_contents($backup . '/manifest.json', json_encode($changes, JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR));
$written = [];
try {
    foreach ($changes as $relative => $meta) {
        // Recheck just before changing a file, in case another task edited it.
        $current = is_file($root . '/' . $relative) ? hash_file('sha256', $root . '/' . $relative) : null;
        if ($current !== $meta['before']) throw new RuntimeException('CONCURRENT_EDIT: ' . $relative);
        atomic265($root . '/' . $relative, file_get_contents(__DIR__ . '/files/' . $relative));
        $written[] = $relative;
    }
    file_put_contents($receiptPath, json_encode(['backup' => $backup, 'status' => 'PENDING', 'files' => $changes], JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR));
    echo "AM265_EV_UPGRADE_INSTALLED_PENDING_VERIFICATION\n";
} catch (Throwable $error) {
    foreach (array_reverse($written) as $relative) {
        if (hash_file('sha256', $root . '/' . $relative) !== $changes[$relative]['after']) throw new RuntimeException('ROLLBACK_CONCURRENT_EDIT: ' . $relative, 0, $error);
        if ($changes[$relative]['before'] === null) unlink($root . '/' . $relative);
        else atomic265($root . '/' . $relative, file_get_contents($backup . '/' . $relative));
    }
    echo "AM265_EV_UPGRADE_ROLLED_BACK\n";
    throw $error;
}
