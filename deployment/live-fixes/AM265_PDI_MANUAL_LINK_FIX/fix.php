<?php
declare(strict_types=1);

/**
 * AM265 manual same-customer Job Card / vehicle confirmation.
 * STAGING ONLY. Backs up both files and restores on any verification failure.
 */
$root = isset($argv[1]) ? realpath($argv[1]) : false;
if (!$root || basename($root) !== 'assam-erp-staging' || !is_file($root . '/artisan')) {
    fwrite(STDERR, "AM265_STOP_NOT_EXPECTED_STAGING_ROOT\n");
    exit(2);
}

$controllerRelative = 'app/Http/Controllers/Web/Am265PdiSaleController.php';
$viewRelative = 'resources/views/pdi-sale/create.blade.php';
$controllerPath = $root . '/' . $controllerRelative;
$viewPath = $root . '/' . $viewRelative;
foreach ([$controllerPath, $viewPath] as $file) {
    if (!is_file($file) || !is_writable($file)) {
        fwrite(STDERR, "AM265_STOP_FILE_MISSING_OR_NOT_WRITABLE\n");
        exit(2);
    }
}
$controller = file_get_contents($controllerPath);
$view = file_get_contents($viewPath);
if ($controller === false || $view === false) {
    fwrite(STDERR, "AM265_STOP_READ_FAILED\n");
    exit(2);
}
$marker = 'AM265_PDI_MANUAL_LINK_FIX_20261230';
if (str_contains($controller, $marker) || str_contains($view, $marker)) {
    fwrite(STDERR, "AM265_STOP_FIX_ALREADY_INSTALLED\n");
    exit(2);
}

$validationAnchor = "            'inspector_id' => ['nullable', 'integer'],";
$validationAddition = $validationAnchor . "\n" .
    "            'confirm_job_card_vehicle_link' => ['nullable', 'boolean'],\n" .
    "            'job_card_link_reason' => ['nullable', 'string', 'max:500'],";
if (substr_count($controller, $validationAnchor) !== 1) {
    fwrite(STDERR, "AM265_STOP_VALIDATION_ANCHOR_NOT_UNIQUE\n");
    exit(2);
}
$controllerNew = str_replace($validationAnchor, $validationAddition, $controller, $validationCount);

$identityBlock = <<<'PHP'
                if (!$this->am265VehicleIdentityMatches($job, $vehicle)) {
            throw ValidationException::withMessages([
                'vehicle_id' => 'Job Card and selected Vehicle do not match by vehicle ID, registration, chassis or engine number.',
            ]);
        }
PHP;
$identityReplacement = <<<'PHP'
        // AM265_PDI_MANUAL_LINK_FIX_20261230: explicit same-customer Admin confirmation when legacy vehicle identity is missing.
        $vehicleIdentityMatches = $this->am265VehicleIdentityMatches($job, $vehicle);
        $manualVehicleLinkConfirmed = (bool) ($data['confirm_job_card_vehicle_link'] ?? false);
        $manualVehicleLinkReason = trim((string) ($data['job_card_link_reason'] ?? ''));
        if (!$vehicleIdentityMatches) {
            if (!$manualVehicleLinkConfirmed || mb_strlen($manualVehicleLinkReason) < 10) {
                throw ValidationException::withMessages([
                    'vehicle_id' => 'Automatic vehicle identity match nahi mila. Same-customer vehicle ke liye Admin confirmation aur minimum 10-character reason required hai.',
                ]);
            }
            if (!$jobCustomerId || $jobCustomerId !== $selectedCustomerId ||
                !$vehicleCustomerId || $vehicleCustomerId !== $selectedCustomerId) {
                throw ValidationException::withMessages([
                    'vehicle_id' => 'Manual link is allowed only when Job Card and selected Vehicle both belong to the selected customer.',
                ]);
            }
        }
PHP;
if (substr_count($controllerNew, $identityBlock) !== 1) {
    fwrite(STDERR, "AM265_STOP_IDENTITY_VALIDATION_ANCHOR_NOT_UNIQUE\n");
    exit(2);
}
$controllerNew = str_replace($identityBlock, $identityReplacement, $controllerNew, $identityCount);

$closureAnchor = 'DB::transaction(function () use ($data, $vehicle, $customerId, $customerName, $fuel, $automatic, $code, $template, $actor) {';
$closureReplacement = 'DB::transaction(function () use ($data, $vehicle, $customerId, $customerName, $fuel, $automatic, $code, $template, $actor, $vehicleIdentityMatches, $manualVehicleLinkReason) {';
if (substr_count($controllerNew, $closureAnchor) !== 1) {
    fwrite(STDERR, "AM265_STOP_TRANSACTION_CLOSURE_ANCHOR_NOT_UNIQUE\n");
    exit(2);
}
$controllerNew = str_replace($closureAnchor, $closureReplacement, $controllerNew, $closureCount);

$templateAuditBlock = <<<'PHP'
            DB::table('am265_pdi_template_audit')->insert([
                'pdi_order_id' => $id, 'event' => $automatic === $code ? 'AUTO_SELECTED' : 'OVERRIDE_SELECTED',
                'from_template_code' => $automatic, 'to_template_code' => $code,
                'reason' => ($data['template_override'] ?? null) ? ($data['override_reason'] ?? null) : 'Fuel-based automatic selection',
                'actor_id' => $actor, 'context_json' => json_encode(['fuel' => $fuel]), 'created_at' => now(),
            ]);
PHP;
$templateAuditReplacement = $templateAuditBlock . <<<'PHP'

            if (!$vehicleIdentityMatches) {
                DB::table('am265_pdi_template_audit')->insert([
                    'pdi_order_id' => $id,
                    'event' => 'JOB_CARD_VEHICLE_MANUAL_LINK',
                    'from_template_code' => $code,
                    'to_template_code' => $code,
                    'reason' => $manualVehicleLinkReason,
                    'actor_id' => $actor,
                    'context_json' => json_encode([
                        'job_card_id' => (int) $data['job_card_id'],
                        'vehicle_id' => (int) $vehicle->id,
                        'customer_id' => (int) $customerId,
                        'link_method' => 'ADMIN_CONFIRMED_SAME_CUSTOMER',
                    ], JSON_UNESCAPED_UNICODE),
                    'created_at' => now(),
                ]);
            }
PHP;
if (substr_count($controllerNew, $templateAuditBlock) !== 1) {
    fwrite(STDERR, "AM265_STOP_TEMPLATE_AUDIT_BLOCK_NOT_UNIQUE\n");
    exit(2);
}
$controllerNew = str_replace($templateAuditBlock, $templateAuditReplacement, $controllerNew, $templateAuditCount);


$js = <<<'JS'
<script>
(() => {
  // AM265_PDI_MANUAL_LINK_FIX_20261230
  const customer = document.getElementById('customer_id');
  const jobCard = document.getElementById('job_card_id');
  const vehicle = document.getElementById('vehicle_id');
  if (!customer || !jobCard || !vehicle) return;

  const form = customer.closest('form');
  const previewUrl = @json(route('erp.am265.pdi-sale.preview'));
  const notice = document.getElementById('auto') || document.getElementById('am265-link-status');

  const norm = value => String(value || '').toUpperCase().replace(/[^A-Z0-9]/g, '');
  const optionOwner = option => option?.dataset?.customer || option?.getAttribute('data-customer-id') || '';
  const positiveId = value => {
    const n = Number(String(value || '').trim());
    return Number.isFinite(n) && n > 0 ? String(n) : '';
  };
  const jobVehicleId = option => positiveId(option?.dataset?.vehicleId || option?.getAttribute('data-vehicle-id') || '');
  const jobReg = option => option?.dataset?.reg || option?.getAttribute('data-reg') || '';
  const vehicleReg = option => option?.dataset?.reg || option?.getAttribute('data-reg') || '';

  function say(message, warning = false) {
    if (!notice) return;
    notice.className = warning ? 'notice warning' : 'notice';
    notice.textContent = message;
  }

  // A legacy Job Card may have vehicle_id = NULL. Never treat the string "0" as a linked vehicle.
  const manualPanel = document.createElement('section');
  manualPanel.id = 'am265-manual-vehicle-link';
  manualPanel.className = 'notice warning';
  manualPanel.style.display = 'none';
  manualPanel.style.marginTop = '12px';
  const heading = document.createElement('strong');
  heading.textContent = 'Manual Job Card–Vehicle confirmation required';
  const explanation = document.createElement('p');
  explanation.textContent = 'Is Job Card ka vehicle ID / registration / chassis / engine number Vehicle Master se automatically match nahi hua. Sirf tab confirm kijiye jab aapne records dekhkar verify kar liya ho ki selected vehicle isi Job Card ka hai.';
  const confirmLabel = document.createElement('label');
  confirmLabel.style.display = 'flex';
  confirmLabel.style.alignItems = 'flex-start';
  confirmLabel.style.gap = '8px';
  confirmLabel.style.fontWeight = '700';
  const confirm = document.createElement('input');
  confirm.type = 'checkbox';
  confirm.name = 'confirm_job_card_vehicle_link';
  confirm.value = '1';
  confirm.style.width = 'auto';
  confirm.style.marginTop = '2px';
  const confirmText = document.createElement('span');
  confirmText.textContent = 'I confirm that this selected vehicle belongs to this Job Card and the same customer.';
  confirmLabel.append(confirm, confirmText);
  const reasonLabel = document.createElement('label');
  reasonLabel.textContent = 'Confirmation reason (minimum 10 characters)';
  reasonLabel.style.display = 'block';
  reasonLabel.style.marginTop = '10px';
  const reason = document.createElement('textarea');
  reason.name = 'job_card_link_reason';
  reason.rows = 2;
  reason.maxLength = 500;
  reason.placeholder = 'Example: VIN verified from the physical vehicle / customer documents.';
  reason.style.width = '100%';
  reason.style.boxSizing = 'border-box';
  reason.style.marginTop = '5px';
  reasonLabel.append(reason);
  manualPanel.append(heading, explanation, confirmLabel, reasonLabel);
  if (notice?.parentNode) notice.parentNode.insertBefore(manualPanel, notice.nextSibling);
  else if (form) form.prepend(manualPanel);

  function hideManualPanel(clear = true) {
    manualPanel.style.display = 'none';
    if (clear) {
      confirm.checked = false;
      reason.value = '';
    }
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
      if (select.selectedOptions.length && select.selectedOptions[0].disabled) select.value = '';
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

  function identityMatchesSelected(jobOption, vehicleOption) {
    const identity = norm(jobReg(jobOption));
    const selectedIdentity = norm(vehicleReg(vehicleOption));
    return Boolean(identity && selectedIdentity && identity === selectedIdentity);
  }

  function checkPair(showMessage = true) {
    const jobOption = jobCard.selectedOptions[0];
    const vehicleOption = vehicle.selectedOptions[0];
    if (!jobCard.value || !vehicle.value || !jobOption || !vehicleOption) return false;

    const linkedId = jobVehicleId(jobOption);
    if (linkedId && linkedId === vehicle.value) {
      hideManualPanel();
      return true;
    }
    if (identityMatchesSelected(jobOption, vehicleOption)) {
      hideManualPanel();
      return true;
    }

    manualPanel.style.display = 'block';
    const sameCustomer = optionOwner(jobOption) === customer.value &&
      optionOwner(vehicleOption) === customer.value && Boolean(customer.value);
    if (!sameCustomer) {
      if (showMessage) say('Manual link allowed nahi hai: Job Card aur Vehicle dono selected customer ke hone chahiye.', true);
      return false;
    }
    const reasonOkay = reason.value.trim().length >= 10;
    if (!confirm.checked || !reasonOkay) {
      if (showMessage) say('Job Card ka automatic vehicle link available nahi hai. Neeche Admin confirmation tick kijiye aur reason likhiye.', true);
      return false;
    }
    if (showMessage) say('Admin confirmation recorded for this same-customer Job Card–Vehicle selection.', false);
    return true;
  }

  async function previewVehicle() {
    if (!vehicle.value) return;
    try {
      const response = await fetch(previewUrl + '?vehicle_id=' + encodeURIComponent(vehicle.value), {
        headers: {'Accept': 'application/json'}
      });
      const data = await response.json();
      if (!response.ok) throw new Error(data.message || 'Vehicle preview unavailable.');
      const message = (data.template_name || 'Manual technical review required') +
        ' · Fuel: ' + (data.fuel || 'UNKNOWN') + ' · ' + (data.message || '');
      if (notice && !manualPanel.contains(document.activeElement)) {
        notice.textContent = message;
      }
    } catch (error) {
      say('Checklist preview unavailable. Server will validate the selected vehicle before saving.', true);
    }
  }

  customer.addEventListener('change', () => {
    jobCard.value = '';
    vehicle.value = '';
    hideManualPanel();
    filterForCustomer();
    say('Customer changed. Ab us customer ka Job Card aur linked Vehicle select kijiye.');
  });

  jobCard.addEventListener('change', () => {
    const selected = jobCard.selectedOptions[0];
    hideManualPanel();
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
      // Keep the user's vehicle selection and allow an explicit Admin confirmation for same-customer legacy records.
      checkPair(true);
    }
  });

  vehicle.addEventListener('change', () => {
    hideManualPanel();
    checkPair(true);
    previewVehicle();
  });

  confirm.addEventListener('change', () => checkPair(true));
  reason.addEventListener('input', () => {
    if (confirm.checked && reason.value.trim().length >= 10) checkPair(false);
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
  if (jobCard.value && vehicle.value) checkPair(false);
})();
</script>
JS;

$scriptPattern = '~<script\b[^>]*>.*?</script>~is';
$viewNew = preg_replace($scriptPattern, $js, $view, 1, $scriptCount);
if ($viewNew === null || $scriptCount !== 1) {
    fwrite(STDERR, "AM265_STOP_FORM_SCRIPT_ANCHOR_FAILED\n");
    exit(2);
}

// Verify all in-memory replacements occurred exactly once.
if ($validationCount !== 1 || $identityCount !== 1 || $closureCount !== 1 || $templateAuditCount !== 1) {
    fwrite(STDERR, "AM265_STOP_INCOMPLETE_CONTROLLER_PATCH\n");
    exit(2);
}

$backupDir = $root . '/storage/app/am-backups/AM265_PDI_MANUAL_LINK_FIX';
if (!is_dir($backupDir) && !mkdir($backupDir, 0700, true) && !is_dir($backupDir)) {
    fwrite(STDERR, "AM265_STOP_BACKUP_DIRECTORY_FAILED\n");
    exit(2);
}
$backupSuffix = date('Ymd-His');
$controllerBackup = $backupDir . '/Am265PdiSaleController-before-' . $backupSuffix . '.bak';
$viewBackup = $backupDir . '/pdi-sale-create-before-' . $backupSuffix . '.bak';
if (!copy($controllerPath, $controllerBackup) || !copy($viewPath, $viewBackup)) {
    fwrite(STDERR, "AM265_STOP_BACKUP_FAILED\n");
    exit(2);
}

try {
    if (file_put_contents($controllerPath, $controllerNew, LOCK_EX) === false ||
        file_put_contents($viewPath, $viewNew, LOCK_EX) === false) {
        throw new RuntimeException('Could not write patched controller/view.');
    }

    token_get_all(file_get_contents($controllerPath), TOKEN_PARSE);
    require_once $root . '/vendor/autoload.php';
    $app = require $root . '/bootstrap/app.php';
    $kernel = $app->make(Illuminate\Contracts\Console\Kernel::class);
    $kernel->bootstrap();
    Illuminate\Support\Facades\Artisan::call('view:clear');
    $compiler = app('blade.compiler');
    $compiler->compile($viewPath);
    $compiled = file_get_contents($compiler->getCompiledPath($viewPath));
    if ($compiled === false) throw new RuntimeException('Compiled PDI create view unavailable.');
    token_get_all($compiled, TOKEN_PARSE);

    echo "AM265_PDI_MANUAL_LINK_FIX_APPLIED\n";
    echo "Controller replacements: validation={$validationCount}, identity={$identityCount}, closure={$closureCount}, audit={$templateAuditCount}\n";
    echo "Compiled PDI Sale Blade PHP lint: PASS\n";
    echo "Backup controller: {$controllerBackup}\n";
    echo "Backup view: {$viewBackup}\n";
} catch (Throwable $error) {
    @copy($controllerBackup, $controllerPath);
    @copy($viewBackup, $viewPath);
    try { Illuminate\Support\Facades\Artisan::call('view:clear'); } catch (Throwable $ignored) {}
    fwrite(STDERR, "AM265_PDI_MANUAL_LINK_FIX_FAILED: " . $error->getMessage() . "\n");
    exit(1);
}
