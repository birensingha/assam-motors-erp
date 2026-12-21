<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** AM285_POWERTRAIN_PDI_V1 — additive Buyer PDI results; original inspection table untouched. */
return new class extends Migration {
    public function up(): void
    {
        if (!Schema::hasTable('am285_buyer_reports')) return;
        $needsTransmission=!Schema::hasColumn('am285_buyer_reports','transmission_type');
        $needsChecks=!Schema::hasColumn('am285_buyer_reports','powertrain_checks_json');
        if (!$needsTransmission && !$needsChecks) return;
        Schema::table('am285_buyer_reports', function (Blueprint $t) use ($needsTransmission,$needsChecks) {
            if ($needsTransmission) {
                $t->string('transmission_type',20)->nullable()->after('buyer_verdict');
            }
            if ($needsChecks) {
                $after=$needsTransmission?'transmission_type':'buyer_verdict';
                $t->longText('powertrain_checks_json')->nullable()->after($after);
            }
        });
    }

    public function down(): void
    {
        // Deliberately retain customer-facing PDI results. Removal requires audited archival.
    }
};
