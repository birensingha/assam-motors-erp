<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
return new class extends Migration {
    public function up(): void {
        Schema::create('direct_osl_invoice_details',function(Blueprint $t){
            $t->unsignedBigInteger('invoice_id')->primary();
            $t->string('vehicle_reg_no',40);
            $t->string('vehicle_make',100)->nullable();
            $t->string('vehicle_model',100)->nullable();
            $t->string('vehicle_variant',100)->nullable();
            $t->unsignedInteger('odometer_km')->nullable();
            $t->timestamp('created_at');
        });
        Schema::create('direct_osl_invoice_lines',function(Blueprint $t){
            $t->bigIncrements('id');
            $t->unsignedBigInteger('invoice_id')->index();
            $t->unsignedInteger('osl_master_id')->index();
            $t->string('osl_code',50);$t->string('osl_name',220);$t->string('sac_code',6);
            $t->decimal('qty',12,3);$t->decimal('rate',12,2);$t->decimal('discount_percent',6,2);
            $t->decimal('gross_amount',12,2);$t->decimal('discount_amount',12,2);
            $t->decimal('taxable_amount',12,2);$t->decimal('gst_percent',6,2);
            $t->decimal('gst_amount',12,2);$t->decimal('total_amount',12,2);
            $t->timestamp('created_at');
        });
    }
    public function down(): void {
        throw new RuntimeException('Financial snapshots must not be dropped automatically.');
    }
};
