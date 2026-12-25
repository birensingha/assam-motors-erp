<?php
declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        if (Schema::hasTable('am290_purchase_paynow_requests')) return;
        Schema::create('am290_purchase_paynow_requests',function(Blueprint $t) {
            $t->id();
            $t->uuid('request_key')->unique();
            $t->enum('purchase_type',['PART','OSL']);
            $t->string('purchase_batch_no',100)->index();
            $t->unsignedBigInteger('first_purchase_id');
            $t->unsignedBigInteger('vendor_id')->index();
            $t->unsignedBigInteger('payment_voucher_id')->unique();
            $t->unsignedBigInteger('amount_cents');
            $t->string('created_by',180);
            $t->timestamp('created_at');
        });
    }
    public function down(): void
    {
        // Finance audit/idempotency records must never be silently dropped.
    }
};
