<?php
declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('website_services', function (Blueprint $table) {
            $table->id();
            $table->string('service_key', 100)->unique();
            $table->string('name', 180);
            $table->string('category', 100)->default('General');
            $table->text('description')->nullable();
            $table->unsignedInteger('regular_paise');
            $table->unsignedSmallInteger('discount_bps')->default(0);
            $table->boolean('offer_enabled')->default(false);
            $table->boolean('is_visible')->default(true);
            $table->boolean('is_published')->default(false);
            $table->boolean('is_archived')->default(false);
            $table->unsignedSmallInteger('sort_order')->default(100);
            $table->unsignedInteger('revision')->default(1);
            $table->unsignedBigInteger('updated_by')->nullable();
            $table->timestamps();
        });
        Schema::create('website_service_change_audits', function (Blueprint $table) {
            $table->id();
            $table->foreignId('website_service_id')->constrained('website_services');
            $table->string('action', 30);
            $table->unsignedBigInteger('admin_id');
            $table->json('before_json')->nullable();
            $table->json('after_json')->nullable();
            $table->timestamp('created_at')->useCurrent();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('website_service_change_audits');
        Schema::dropIfExists('website_services');
    }
};
