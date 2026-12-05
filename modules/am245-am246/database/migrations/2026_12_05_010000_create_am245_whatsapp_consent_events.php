<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        // Append-only audit. No alteration to the existing Customer Master.
        Schema::create('am245_whatsapp_consent_events', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('customer_id');
            $t->unsignedBigInteger('job_card_id');
            $t->string('channel', 32)->default('service_feedback');
            $t->string('action', 16); // grant / revoke
            $t->string('method', 32)->nullable();
            $t->string('evidence_reference', 200)->nullable();
            $t->char('phone_fingerprint', 64);
            $t->unsignedBigInteger('recorded_by');
            $t->timestamp('created_at')->useCurrent();
            $t->index(['customer_id', 'channel', 'id'], 'am245_consent_customer_channel_idx');
            $t->index(['job_card_id', 'id'], 'am245_consent_job_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('am245_whatsapp_consent_events');
    }
};
