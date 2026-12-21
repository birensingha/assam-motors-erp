<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** AM285_POWERTRAIN_PDI_V1 — additive Buyer PDI results; original inspection table untouched. */
return new class extends Migration {
    public function up(): void
    {
        if (!Schema::hasTable('am285_buyer_reports')) return;
        Schema::table('am285_buyer_reports', function (Blueprint $t) {
            if (!Schema::hasColumn('am285_buyer_reports','transmission_type')) {
                $t->string('transmission_type',20)->nullable()->after('buyer_verdict');
            }
            if (!Schema::hasColumn('am285_buyer_reports','powertrain_checks_json')) {
                $t->longText('powertrain_checks_json')->nullable()->after('transmission_type');
            }
        });
    }

    public function down(): void
    {
        // Deliberately retain customer-facing PDI results. Removal requires audited archival.
    }
};
