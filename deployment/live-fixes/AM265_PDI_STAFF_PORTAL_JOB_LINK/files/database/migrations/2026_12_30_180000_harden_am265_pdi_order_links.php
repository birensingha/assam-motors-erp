<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        if (!Schema::hasTable('am265_pdi_orders')) {
            return;
        }

        if (!Schema::hasColumn('am265_pdi_orders', 'job_card_id')) {
            Schema::table('am265_pdi_orders', function (Blueprint $table): void {
                $table->unsignedBigInteger('job_card_id')->nullable()->after('vehicle_id')->index();
            });
        }

        if (!Schema::hasColumn('am265_pdi_orders', 'customer_name_snapshot')) {
            Schema::table('am265_pdi_orders', function (Blueprint $table): void {
                $table->string('customer_name_snapshot', 180)->nullable()->after('customer_id');
            });
        }
    }

    public function down(): void
    {
        // PDI history is evidence and is intentionally retained.
    }
};
