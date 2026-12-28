<?php
/** AM265 incremental staging upgrade; no route-shell rollback and no table deletion. */
declare(strict_types=1);
$mode = $argv[1] ?? '';
$root = realpath($argv[2] ?? '');
if (!in_array($mode, ['check', 'apply'], true) || !$root || basename($root) !== 'assam-erp-staging' || !is_file($root . '/artisan')) {
    throw new RuntimeException('AM265_UPGRADE_STAGING_ROOT_REQUIRED');
}
$lock = fopen($root . '/storage/app/am265-ev-upgrade.lock', 'c');
if (!$lock || !flock($lock, LOCK_EX | LOCK_NB)) throw new RuntimeException('AM265_UPGRADE_ALREADY_RUNNING');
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
function command265(string $root, array $args): void {
    $cmd = escapeshellarg(PHP_BINARY) . ' ' . implode(' ', array_map('escapeshellarg', $args));
    $process = proc_open($cmd, [0 => ['pipe','r'], 1 => STDOUT, 2 => STDERR], $pipes, $root);
    if (!is_resource($process)) throw new RuntimeException('COMMAND_START_FAILED');
    fclose($pipes[0]);
    if (proc_close($process) !== 0) throw new RuntimeException('COMMAND_FAILED: ' . implode(' ', $args));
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
    foreach ($baseline as $relative => $_) if (str_ends_with($relative, '.php')) command265($root, ['-l', $root . '/' . $relative]);
    command265($root, ['artisan', 'optimize:clear']);
    command265($root, ['artisan', 'view:cache']);
    command265($root, ['artisan', 'route:list', '--path=erp/pdi-sale']);
    command265($root, ['artisan', 'route:list', '--path=api/v1/staff/pdi']);
    command265($root, [__DIR__ . '/tests/staging.php', $root]);
    file_put_contents($root . '/storage/app/am265-ev-upgrade.json', json_encode(['backup' => $backup, 'installed' => array_map(static fn ($m) => $m['after'], $changes), 'verified_at' => gmdate('c')], JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR));
    echo "AM265_EV_UPGRADE_VERIFIED\n";
} catch (Throwable $error) {
    foreach (array_reverse($written) as $relative) {
        if (hash_file('sha256', $root . '/' . $relative) !== $changes[$relative]['after']) throw new RuntimeException('ROLLBACK_CONCURRENT_EDIT: ' . $relative, 0, $error);
        if ($changes[$relative]['before'] === null) unlink($root . '/' . $relative);
        else atomic265($root . '/' . $relative, file_get_contents($backup . '/' . $relative));
    }
    command265($root, ['artisan', 'optimize:clear']);
    echo "AM265_EV_UPGRADE_ROLLED_BACK\n";
    throw $error;
}
