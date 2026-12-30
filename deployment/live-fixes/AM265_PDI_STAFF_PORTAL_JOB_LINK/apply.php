<?php
declare(strict_types=1);

/**
 * AM265 combined staging patch:
 * - stable Customer -> Job Card -> Vehicle selection
 * - legacy Job Cards whose vehicle_id is NULL can match by registration/chassis/engine identity
 * - browser Staff Portal "My PDI Work" using ErpAuthUser.id == inspector_id
 *
 * Usage:
 *   php apply.php check /home/.../assam-erp-staging
 *   php apply.php apply /home/.../assam-erp-staging
 *   php apply.php rollback /home/.../assam-erp-staging
 */
$mode = $argv[1] ?? '';
$rootArg = $argv[2] ?? '';
$root = $rootArg !== '' ? realpath($rootArg) : false;
if (!in_array($mode, ['check', 'apply', 'rollback'], true) || !$root) {
    fwrite(STDERR, "Usage: php apply.php check|apply|rollback STAGING_ROOT\n");
    exit(2);
}
$root = rtrim($root, DIRECTORY_SEPARATOR);
if (basename($root) !== 'assam-erp-staging' || !is_file($root . '/artisan')) {
    fwrite(STDERR, "AM265_STOP_NOT_EXPECTED_STAGING_ROOT\n");
    exit(2);
}

$package = __DIR__ . '/files';
$marker = 'AM265_PDI_STAFF_PORTAL_JOB_LINK_20261230';
$backupBase = $root . '/storage/app/am-backups/AM265_PDI_STAFF_PORTAL_JOB_LINK';
$manifestPath = $backupBase . '/last-install.json';

$payload = [
    'app/Http/Controllers/Web/StaffPdiWorkController.php',
    'resources/views/staff/pdi-work.blade.php',
    'database/migrations/2026_12_30_180000_harden_am265_pdi_order_links.php',
];
$existing = [
    'app/Http/Controllers/Web/StaffPortalController.php',
    'resources/views/staff/portal.blade.php',
    'app/Http/Controllers/Web/Am265PdiSaleController.php',
    'resources/views/pdi-sale/create.blade.php',
    'routes/web.php',
];

function am265_fail(string $message): never
{
    fwrite(STDERR, "AM265_STOP_" . $message . "\n");
    exit(2);
}
function am265_read(string $path): string
{
    $value = @file_get_contents($path);
    if ($value === false) am265_fail('READ_FAILED_' . basename($path));
    return $value;
}
function am265_write(string $path, string $value): void
{
    $dir = dirname($path);
    if (!is_dir($dir) && !@mkdir($dir, 0775, true) && !is_dir($dir)) {
        am265_fail('DIRECTORY_CREATE_FAILED_' . $dir);
    }
    $tmp = $path . '.am265-tmp-' . bin2hex(random_bytes(4));
    if (@file_put_contents($tmp, $value, LOCK_EX) === false) am265_fail('WRITE_FAILED_' . basename($path));
    if (is_file($path)) @chmod($tmp, fileperms($path) & 0777);
    if (!@rename($tmp, $path)) {
        @unlink($tmp);
        am265_fail('ATOMIC_RENAME_FAILED_' . basename($path));
    }
}
function am265_hash(string $path): string
{
    return is_file($path) ? (hash_file('sha256', $path) ?: 'HASH_FAILED') : 'MISSING';
}
function am265_backup_copy(string $from, string $to): void
{
    if (!is_dir(dirname($to)) && !@mkdir(dirname($to), 0700, true) && !is_dir(dirname($to))) {
        am265_fail('BACKUP_DIRECTORY_FAILED');
    }
    if (!@copy($from, $to)) am265_fail('BACKUP_COPY_FAILED_' . basename($from));
}
function am265_put_once(string $source, string $needle, string $replacement, string $label): string
{
    $count = substr_count($source, $needle);
    if ($count !== 1) am265_fail($label . '_ANCHOR_COUNT_' . $count);
    return str_replace($needle, $replacement, $source);
}

if ($mode === 'rollback') {
    if (!is_file($manifestPath)) am265_fail('NO_ROLLBACK_MANIFEST');
    $manifest = json_decode(am265_read($manifestPath), true);
    if (!is_array($manifest) || empty($manifest['backup_dir']) || empty($manifest['after_hashes'])) {
        am265_fail('ROLLBACK_MANIFEST_INVALID');
    }
    foreach ($manifest['after_hashes'] as $relative => $expectedHash) {
        $actual = am265_hash($root . '/' . $relative);
        if (!hash_equals((string) $expectedHash, $actual)) {
            am265_fail('ROLLBACK_SOURCE_CHANGED_MANUAL_REVIEW_' . $relative);
        }
    }
    foreach ($manifest['originals'] as $relative => $existed) {
        $target = $root . '/' . $relative;
        if ($existed) {
            $saved = $manifest['backup_dir'] . '/' . $relative;
            if (!is_file($saved)) am265_fail('ROLLBACK_BACKUP_MISSING_' . $relative);
            am265_write($target, am265_read($saved));
        } else {
            @unlink($target);
        }
    }
    @unlink($manifestPath);
    echo "AM265_PDI_STAFF_PORTAL_JOB_LINK_ROLLED_BACK\n";
    echo "Database columns and PDI evidence are retained; no existing inspection data was deleted.\n";
    exit(0);
}

foreach ($payload as $relative) {
    if (!is_file($package . '/' . $relative)) am265_fail('PACKAGE_FILE_MISSING_' . $relative);
}
foreach ([
    'app/Http/Controllers/Web/StaffPortalController.php',
    'resources/views/staff/portal.blade.php',
    'app/Http/Controllers/Web/Am265PdiSaleController.php',
    'resources/views/pdi-sale/create.blade.php',
    'routes/web.php',
] as $relative) {
    if (!is_file($root . '/' . $relative)) am265_fail('STAGING_FILE_MISSING_' . $relative);
}
foreach ($payload as $relative) {
    if (is_file($root . '/' . $relative)) am265_fail('PAYLOAD_TARGET_ALREADY_EXISTS_' . $relative);
}

$staffControllerPath = $root . '/app/Http/Controllers/Web/StaffPortalController.php';
$staffViewPath = $root . '/resources/views/staff/portal.blade.php';
$pdiControllerPath = $root . '/app/Http/Controllers/Web/Am265PdiSaleController.php';
$pdiCreatePath = $root . '/resources/views/pdi-sale/create.blade.php';
$webRoutesPath = $root . '/routes/web.php';

$staffController = am265_read($staffControllerPath);
$staffView = am265_read($staffViewPath);
$pdiController = am265_read($pdiControllerPath);
$pdiCreate = am265_read($pdiCreatePath);
$webRoutes = am265_read($webRoutesPath);

if (str_contains($staffController, $marker) || str_contains($staffView, $marker) ||
    str_contains($pdiController, $marker) || str_contains($staffView, 'staff.pdi.show')) {
    am265_fail('PATCH_MARKER_ALREADY_PRESENT');
}
foreach (['id="customer_id"', 'id="job_card_id"', 'id="vehicle_id"'] as $requiredId) {
    if (!str_contains($pdiCreate, $requiredId)) am265_fail('PDI_FORM_MISSING_' . $requiredId);
}
if (!preg_match('/<script\b[^>]*>.*?<\/script>/is', $pdiCreate)) {
    am265_fail('PDI_FORM_SCRIPT_NOT_FOUND');
}
if (!str_contains($pdiController, '$jobCards = $this->jobCardRows();')) {
    am265_fail('PDI_CONTROLLER_JOB_CARD_ROWS_ANCHOR_MISSING');
}
if (!preg_match('/return\s+view\s*\(\s*[\'"]staff\.portal[\'"]\s*,\s*\[/s', $staffController)) {
    am265_fail('STAFF_PORTAL_VIEW_DATA_ANCHOR_MISSING');
}
if (preg_match_all('~[\\'"]assignedInspections[\\'"]\\s*=>\\s*\\$assignedInspections\\s*,~', $staffController) !== 1) {
    am265_fail('STAFF_PORTAL_ASSIGNED_INSPECTIONS_DATA_ANCHOR_MISSING');
}
if (!str_contains($staffView, '<nav class="am225-nav"') ||
    !str_contains($staffView, '{{-- P29_ACTIVE_STAFF_INSPECTION')) {
    am265_fail('STAFF_PORTAL_VIEW_INSERTION_ANCHOR_MISSING');
}
$routeAnchor = "    Route::get('/', [StaffPortalController::class,'index'])->name('staff.portal');";
if (substr_count($webRoutes, $routeAnchor) !== 1) am265_fail('STAFF_ROUTE_GROUP_ANCHOR_MISSING');

$jobMismatchPattern = '~if\s*\(\s*\(int\)\s*\(\s*\$job->vehicle_id\s*\?\?\s*0\s*\)\s*!==\s*\(int\)\s*\$vehicle->id\s*\)\s*\{\s*throw\s+ValidationException::withMessages\(\s*\[\s*[\'"]vehicle_id[\'"]\s*=>\s*[\'"]Job Card and Vehicle do not match\.[\'"]\s*\]\s*\);\s*\}~s';
if (preg_match_all($jobMismatchPattern, $pdiController) !== 1) {
    am265_fail('STRICT_JOB_VEHICLE_CHECK_ANCHOR_NOT_UNIQUE');
}

if ($mode === 'check') {
    echo "AM265_TARGET_STAGING_ROOT_PASS\n";
    echo "AM265_STAFF_PORTAL_AND_PDI_FORM_ANCHORS_PASS\n";
    echo "AM265_CASH_CUSTOMER_IDENTITY_FALLBACK_PREFLIGHT_PASS\n";
    echo "AM265_READ_ONLY_CHECK_COMPLETE\n";
    exit(0);
}

/* Build all edits in memory before writing anything. */
$staffQuery = <<<'PHP'
        // AM265_PDI_STAFF_PORTAL_JOB_LINK_20261230: inspector_id uses ErpAuthUser.id, not staff_id.
        $assignedPdiOrders = \Illuminate\Support\Facades\Schema::hasTable('am265_pdi_orders')
            ? DB::table('am265_pdi_orders')
                ->where('inspector_id', (int) $user->id)
                ->orderByRaw("CASE WHEN status IN ('ASSIGNED','IN_PROGRESS') THEN 0 WHEN status='SUBMITTED' THEN 1 ELSE 2 END")
                ->orderByDesc('updated_at')
                ->limit(75)
                ->get()
            : collect();

PHP;
$staffControllerNew = preg_replace(
    '/(?=        return\s+view\s*\(\s*[\'"]staff\.portal[\'"]\s*,\s*\[)/s',
    $staffQuery,
    $staffController,
    1,
    $staffQueryCount
);
if ($staffControllerNew === null || $staffQueryCount !== 1) am265_fail('STAFF_QUERY_INSERT_FAILED');
$assignedDataPattern = '~([\\'"]assignedInspections[\\'"]\\s*=>\\s*\\$assignedInspections\\s*,)~';
$staffControllerNew = preg_replace_callback(
    $assignedDataPattern,
    static fn (array $match): string => $match[1] . "\\n            'assignedPdiOrders'=>\\$assignedPdiOrders,",
    $staffControllerNew,
    1,
    $assignedDataCount
);
if ($staffControllerNew === null || $assignedDataCount !== 1) am265_fail('STAFF_VIEW_DATA_INSERT_FAILED');

$staffNavStart = strpos($staffView, '<nav class="am225-nav"');
$staffNavClose = $staffNavStart === false ? false : strpos($staffView, '</nav>', $staffNavStart);
if ($staffNavClose === false) am265_fail('STAFF_NAV_CLOSE_NOT_FOUND');
$staffViewNew = substr_replace(
    $staffView,
    "\n@if(($assignedPdiOrders??collect())->isNotEmpty())<a href=\"#am265-my-pdi\">🧾 My PDI Work</a>@endif\n",
    $staffNavClose,
    0
);

$pdiSection = <<<'BLADE'
{{-- AM265_PDI_STAFF_PORTAL_JOB_LINK_20261230: customer PDI Sale tasks, separate from Job Card inspection. --}}
@if(($assignedPdiOrders??collect())->isNotEmpty())
<section class="staff-panel am225-inspections" id="am265-my-pdi" style="border-left:5px solid #1769aa">
  <div class="panel-head"><h2>🧾 My PDI Work</h2><span>{{ $assignedPdiOrders->count() }} assigned / recent</span></div>
  <div class="inspection-review-list">
    @foreach($assignedPdiOrders as $pdiTask)
      <article class="inspection-review-row">
        <div>
          <strong>{{ $pdiTask->order_no }}</strong> · {{ $pdiTask->vehicle_label_snapshot }}
          <p>{{ $pdiTask->customer_name_snapshot ?? ('Customer #'.$pdiTask->customer_id) }}
            · Job Card: <b>{{ $pdiTask->job_card_id ? ('JC #'.$pdiTask->job_card_id) : 'Not linked' }}</b></p>
          <small>{{ $pdiTask->template_code }} · {{ $pdiTask->delivery_condition }} · Status: <b>{{ str_replace('_',' ',$pdiTask->status) }}</b></small>
        </div>
        <a class="staff-primary-link" href="{{ route('staff.pdi.show',$pdiTask->id) }}">Open PDI Checklist →</a>
      </article>
    @endforeach
  </div>
</section>
@endif

BLADE;
$sectionAnchor = '{{-- P29_ACTIVE_STAFF_INSPECTION';
$staffViewNew = am265_put_once($staffViewNew, $sectionAnchor, $pdiSection . $sectionAnchor, 'STAFF_PDI_SECTION');

$routeAddition = $routeAnchor . "\n" .
    "    Route::get('/pdi/{id}', [\\\\App\\\\Http\\\\Controllers\\\\Web\\\\StaffPdiWorkController::class,'show'])->whereNumber('id')->name('staff.pdi.show');\n" .
    "    Route::post('/pdi/{id}/save', [\\\\App\\\\Http\\\\Controllers\\\\Web\\\\StaffPdiWorkController::class,'save'])->whereNumber('id')->name('staff.pdi.save');\n" .
    "    Route::post('/pdi/{id}/submit', [\\\\App\\\\Http\\\\Controllers\\\\Web\\\\StaffPdiWorkController::class,'submit'])->whereNumber('id')->name('staff.pdi.submit');";
$webRoutesNew = am265_put_once($webRoutes, $routeAnchor, $routeAddition, 'STAFF_PDI_ROUTES');

$helper = <<<'PHP'
    private function am265ResolveVehicleForJobCard(object $job): ?object
    {
        if (!Schema::hasTable('am_vehicle_master')) {
            return null;
        }

        $customerId = (int) ($job->customer_id ?? 0);
        if ($customerId < 1) {
            return null;
        }

        $jobVehicleId = (int) ($job->vehicle_id ?? 0);
        if ($jobVehicleId > 0) {
            $direct = DB::table('am_vehicle_master')
                ->where('id', $jobVehicleId)
                ->where('customer_id', $customerId)
                ->first();
            if ($direct) {
                return $direct;
            }
        }

        $identifiers = array_values(array_unique(array_filter(array_map('trim', [
            (string) ($job->vehicle_reg_no ?? ''),
            (string) ($job->vehicle_chassis_no ?? ''),
            (string) ($job->vehicle_engine_no ?? ''),
        ]))));

        if (!$identifiers) {
            return null;
        }

        return DB::table('am_vehicle_master')
            ->where('customer_id', $customerId)
            ->where(function ($query) use ($identifiers): void {
                $query->whereIn('registration_no', $identifiers)
                    ->orWhereIn('chassis_no', $identifiers)
                    ->orWhereIn('engine_no', $identifiers);
            })
            ->orderBy('id')
            ->first();
    }

    private function am265VehicleIdentityMatches(object $job, object $vehicle): bool
    {
        if ((int) ($job->vehicle_id ?? 0) > 0 && (int) $job->vehicle_id === (int) $vehicle->id) {
            return true;
        }

        $normalise = static function ($value): string {
            return preg_replace('/[^A-Z0-9]/', '', strtoupper(trim((string) $value))) ?: '';
        };

        $jobIdentifiers = array_values(array_unique(array_filter(array_map($normalise, [
            $job->vehicle_reg_no ?? null,
            $job->vehicle_chassis_no ?? null,
            $job->vehicle_engine_no ?? null,
        ]))));
        $vehicleIdentifiers = array_values(array_unique(array_filter(array_map($normalise, [
            $vehicle->registration_no ?? null,
            $vehicle->chassis_no ?? null,
            $vehicle->engine_no ?? null,
        ]))));

        return count(array_intersect($jobIdentifiers, $vehicleIdentifiers)) > 0;
    }

PHP;
$storeAnchor = '    public function store(Request $request)';
if (substr_count($pdiController, $storeAnchor) !== 1) am265_fail('PDI_STORE_METHOD_ANCHOR_MISSING');
$pdiControllerNew = am265_put_once($pdiController, $storeAnchor, $helper . $storeAnchor, 'PDI_IDENTITY_HELPER');

$pdiControllerNew = preg_replace_callback(
    $jobMismatchPattern,
    static function (): string {
        return <<<'PHP'
        if (!$this->am265VehicleIdentityMatches($job, $vehicle)) {
            throw ValidationException::withMessages([
                'vehicle_id' => 'Job Card and selected Vehicle do not match by vehicle ID, registration, chassis or engine number.',
            ]);
        }
PHP;
    },
    $pdiControllerNew,
    1,
    $jobMismatchCount
);
if ($pdiControllerNew === null || $jobMismatchCount !== 1) am265_fail('PDI_IDENTITY_CHECK_REPLACEMENT_FAILED');

$jobRowsAnchor = '$jobCards = $this->jobCardRows();';
$jobRowsAddition = $jobRowsAnchor . <<<'PHP'

        // AM265_PDI_STAFF_PORTAL_JOB_LINK_20261230: legacy Job Cards may have NULL vehicle_id.
        foreach ($jobCards as $jobCardRow) {
            if ((int) ($jobCardRow->am265_vehicle_id ?? 0) < 1) {
                $matchedVehicle = $this->am265ResolveVehicleForJobCard($jobCardRow);
                if ($matchedVehicle) {
                    $jobCardRow->am265_vehicle_id = (int) $matchedVehicle->id;
                }
            }
        }
PHP;
$pdiControllerNew = am265_put_once($pdiControllerNew, $jobRowsAnchor, $jobRowsAddition, 'PDI_JOB_CARD_VEHICLE_MAPPING');

$js = <<<'JS'
<script>
(() => {
  const customer = document.getElementById('customer_id');
  const jobCard = document.getElementById('job_card_id');
  const vehicle = document.getElementById('vehicle_id');
  if (!customer || !jobCard || !vehicle) return;

  const form = customer.closest('form');
  const previewUrl = @json(route('erp.am265.pdi-sale.preview'));
  let notice = document.getElementById('am265-link-status') ||
    document.getElementById('auto') ||
    document.getElementById('template-preview') ||
    document.getElementById('templatePreview');

  if (!notice) {
    notice = document.createElement('div');
    notice.id = 'am265-link-status';
    notice.className = 'notice';
    const actions = form ? form.querySelector('.actions, button[type="submit"]') : null;
    if (actions && actions.parentNode) actions.parentNode.insertBefore(notice, actions);
    else if (form) form.appendChild(notice);
  }

  const norm = value => String(value || '').toUpperCase().replace(/[^A-Z0-9]/g, '');
  const optionOwner = option => option.dataset.customer || option.dataset.customerId || option.getAttribute('data-customer-id') || '';
  const jobVehicleId = option => option.dataset.vehicleId || option.getAttribute('data-vehicle-id') || '';
  const jobReg = option => option.dataset.reg || option.dataset.registration || option.getAttribute('data-reg') || '';
  const vehicleReg = option => option.dataset.reg || option.dataset.registration || option.getAttribute('data-reg') || '';

  function say(message, warning = false) {
    notice.className = warning ? 'notice warning' : 'notice';
    notice.textContent = message;
  }

  function filterForCustomer() {
    const cid = customer.value;
    [jobCard, vehicle].forEach(select => {
      Array.from(select.options).forEach((option, index) => {
        if (index === 0 || !option.value) {
          option.hidden = false;
          option.disabled = false;
          return;
        }
        const owner = optionOwner(option);
        const mismatch = Boolean(cid && owner && owner !== cid);
        option.hidden = mismatch;
        option.disabled = mismatch;
      });
      if (select.selectedOptions.length && select.selectedOptions[0].disabled) {
        select.value = '';
      }
    });
  }

  function findLinkedVehicle(jobOption) {
    const linkedId = jobVehicleId(jobOption);
    if (linkedId) {
      const exact = Array.from(vehicle.options).find(option => option.value === linkedId && !option.disabled);
      if (exact) return exact;
    }

    const identity = norm(jobReg(jobOption));
    if (identity) {
      return Array.from(vehicle.options).find(option =>
        option.value && !option.disabled && norm(vehicleReg(option)) === identity
      ) || null;
    }
    return null;
  }

  function checkPair(showMismatch = true) {
    const jobOption = jobCard.selectedOptions[0];
    if (!jobCard.value || !vehicle.value || !jobOption) return true;

    const linkedId = jobVehicleId(jobOption);
    if (linkedId && linkedId !== vehicle.value) {
      if (showMismatch) say('Selected Job Card ka linked vehicle alag hai. Job Card se auto-selected vehicle hi choose kijiye. Job Card selection ko clear nahi kiya gaya hai.', true);
      return false;
    }
    return true;
  }

  async function previewVehicle() {
    if (!vehicle.value) {
      say('Customer, Job Card aur linked Vehicle select kijiye.');
      return;
    }
    if (!checkPair(false)) {
      say('Vehicle aur Job Card match nahi kar rahe. Sahi linked vehicle select kijiye.', true);
      return;
    }
    try {
      const response = await fetch(previewUrl + '?vehicle_id=' + encodeURIComponent(vehicle.value), {
        headers: {'Accept': 'application/json'}
      });
      const data = await response.json();
      if (!response.ok) throw new Error(data.message || 'Vehicle preview unavailable.');
      say((data.template_name || 'Manual technical review required') + ' · Fuel: ' + (data.fuel || 'UNKNOWN') + ' · ' + (data.message || ''));
    } catch (error) {
      say('Checklist preview unavailable. Server will validate the selected vehicle before saving.', true);
    }
  }

  customer.addEventListener('change', () => {
    // Customer change clears dependent choices; Vehicle changes never hide Job Cards.
    jobCard.value = '';
    vehicle.value = '';
    filterForCustomer();
    say('Customer changed. Ab us customer ka Job Card aur linked Vehicle select kijiye.');
  });

  jobCard.addEventListener('change', () => {
    const selected = jobCard.selectedOptions[0];
    if (!selected || !jobCard.value) {
      vehicle.value = '';
      say('Job Card select kijiye.');
      return;
    }
    const linked = findLinkedVehicle(selected);
    if (linked) {
      vehicle.value = linked.value;
      say('Job Card ke saath linked vehicle automatically select ho gaya.');
      previewVehicle();
    } else {
      // Keep the Job Card selected. The server performs exact identity matching.
      say('Is Job Card ka direct vehicle ID available nahi hai. Customer ka exact linked vehicle choose kijiye; server registration/chassis/engine match verify karega.', true);
    }
  });

  vehicle.addEventListener('change', () => {
    // Intentionally do not filter, hide or reset the selected Job Card on vehicle change.
    if (!checkPair(true)) return;
    previewVehicle();
  });

  if (form) {
    form.addEventListener('submit', event => {
      if (!customer.value || !jobCard.value || !vehicle.value) {
        event.preventDefault();
        say('PDI Sale save karne se pehle Customer, Job Card aur Vehicle teeno select kijiye.', true);
        return;
      }
      if (!checkPair(true)) event.preventDefault();
    });
  }

  filterForCustomer();
})();
</script>
JS;

$scriptPattern = '~<script\b[^>]*>.*?</script>~is';
$pdiCreateNew = preg_replace($scriptPattern, $js, $pdiCreate, 1, $scriptCount);
if ($pdiCreateNew === null || $scriptCount !== 1) am265_fail('PDI_FORM_SCRIPT_REPLACEMENT_FAILED');

$allEdits = [
    'app/Http/Controllers/Web/StaffPortalController.php' => $staffControllerNew,
    'resources/views/staff/portal.blade.php' => $staffViewNew,
    'app/Http/Controllers/Web/Am265PdiSaleController.php' => $pdiControllerNew,
    'resources/views/pdi-sale/create.blade.php' => $pdiCreateNew,
    'routes/web.php' => $webRoutesNew,
];

$backupDir = $backupBase . '/backup-' . date('Ymd-His');
if (is_dir($backupDir)) am265_fail('BACKUP_COLLISION');
if (!@mkdir($backupDir, 0700, true) && !is_dir($backupDir)) am265_fail('BACKUP_CREATE_FAILED');

$originals = [];
$afterHashes = [];
try {
    foreach ($existing as $relative) {
        am265_backup_copy($root . '/' . $relative, $backupDir . '/' . $relative);
        $originals[$relative] = true;
    }
    foreach ($payload as $relative) {
        $target = $root . '/' . $relative;
        $originals[$relative] = false;
        if (is_file($target)) am265_fail('NEW_TARGET_COLLISION_' . $relative);
        am265_write($target, am265_read($package . '/' . $relative));
    }
    foreach ($allEdits as $relative => $content) {
        am265_write($root . '/' . $relative, $content);
    }
    foreach ($payload as $relative) $afterHashes[$relative] = am265_hash($root . '/' . $relative);
    foreach (array_keys($allEdits) as $relative) $afterHashes[$relative] = am265_hash($root . '/' . $relative);

    $manifest = [
        'marker' => $marker,
        'backup_dir' => $backupDir,
        'originals' => $originals,
        'after_hashes' => $afterHashes,
        'created_at' => date(DATE_ATOM),
    ];
    am265_write($manifestPath, json_encode($manifest, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES) . "\n");
    @chmod($manifestPath, 0600);
} catch (Throwable $error) {
    foreach ($originals as $relative => $existed) {
        $target = $root . '/' . $relative;
        if ($existed) {
            $saved = $backupDir . '/' . $relative;
            if (is_file($saved)) @copy($saved, $target);
        } else {
            @unlink($target);
        }
    }
    throw $error;
}

echo "AM265_PDI_STAFF_PORTAL_JOB_LINK_APPLIED\n";
echo "Backup: " . $backupDir . "\n";
echo "Next: php artisan migrate --force; artisan route:clear; artisan view:clear; verify staff/pdi routes.\n";
