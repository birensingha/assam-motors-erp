<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * AM285 PDI buyer-facing valuation snapshots.
 * Existing 10/20/30-point inspection and job cards are NEVER changed.
 */
return new class extends Migration {
    public function up(): void
    {
        if (Schema::hasTable('am285_buyer_reports')) return;
        Schema::create('am285_buyer_reports', function(Blueprint $t) {
            $t->bigIncrements('id');
            $t->unsignedBigInteger('job_card_id');
            $t->unsignedSmallInteger('revision');
            $t->string('status',18)->default('DRAFT');
            $t->json('inspection_snapshot')->nullable();
            $t->char('inspection_hash',64)->nullable();
            $t->unsignedSmallInteger('observed_score')->nullable();
            $t->unsignedSmallInteger('observed_count')->default(0);
            $t->string('structural_status',25)->default('NOT_TESTED');
            $t->string('flood_status',25)->default('NOT_TESTED');
            $t->string('odometer_status',25)->default('NOT_VERIFIED');
            $t->string('documents_status',25)->default('NOT_VERIFIED');
            $t->string('road_test_status',25)->default('NOT_TESTED');
            $t->string('buyer_verdict',25)->default('REVIEW_REQUIRED');
            $t->decimal('market_low',13,2)->nullable();
            $t->decimal('market_high',13,2)->nullable();
            $t->decimal('repair_estimate',13,2)->nullable();
            $t->decimal('indicative_low',13,2)->nullable();
            $t->decimal('indicative_high',13,2)->nullable();
            $t->decimal('approved_low',13,2)->nullable();
            $t->decimal('approved_high',13,2)->nullable();
            $t->string('valuation_basis',250)->nullable();
            $t->text('buyer_summary')->nullable();
            $t->text('critical_findings')->nullable();
            $t->text('valuation_reason')->nullable();
            $t->string('inspector_name',160)->nullable();
            $t->unsignedBigInteger('approved_by')->nullable();
            $t->timestamp('approved_at')->nullable();
            $t->unsignedBigInteger('created_by')->nullable();
            $t->timestamps();
            $t->unique(['job_card_id','revision'],'am285_job_revision_uq');
            $t->index(['job_card_id','status'],'am285_job_status_idx');
        });
    }

    public function down(): void
    {
        // Financial/user-facing reports must never be silently deleted on rollback.
        // Deliberately retained; removal requires manual audited archival procedure.
    }
};
