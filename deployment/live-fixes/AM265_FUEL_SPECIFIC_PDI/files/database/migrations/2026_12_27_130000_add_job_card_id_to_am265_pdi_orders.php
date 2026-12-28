<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        if (Schema::hasTable('am265_pdi_orders')) {
            Schema::table('am265_pdi_orders', function (Blueprint $table): void {
                if (!Schema::hasColumn('am265_pdi_orders', 'job_card_id')) {
                    $table->unsignedBigInteger('job_card_id')->nullable()->after('vehicle_id')->index();
                }
                if (!Schema::hasColumn('am265_pdi_orders', 'customer_name_snapshot')) {
                    $table->string('customer_name_snapshot', 180)->nullable()->after('customer_id');
                }
            });
        }
    }

    public function down(): void
    {
        // PDI evidence is retained; column removal is intentionally not automatic.
    }
};
