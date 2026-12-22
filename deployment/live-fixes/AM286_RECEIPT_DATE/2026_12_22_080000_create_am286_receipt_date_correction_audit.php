<?php
declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Append-only audit for user-authorized receipt accounting date corrections. */
return new class extends Migration {
    public function up(): void {
        Schema::create('am286_receipt_date_correction_audit',function(Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('receipt_id')->index();
            $t->string('receipt_no',50);
            $t->unsignedBigInteger('ledger_id');
            $t->date('old_receipt_date');
            $t->date('new_receipt_date');
            $t->date('old_ledger_date');
            $t->date('new_ledger_date');
            $t->dateTime('original_posted_at');
            $t->string('reason',255);
            $t->string('request_source',100);
            $t->dateTime('corrected_at');
            $t->json('before_snapshot');
            $t->json('after_snapshot');
        });
    }
    public function down(): void {
        // Never remove financial correction audit information through rollback.
    }
};