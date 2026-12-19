<?php
declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('website_services', function (Blueprint $table) {
            $table->enum('price_mode', ['fixed', 'quote'])->default('fixed');
            $table->boolean('booking_enabled')->default(true);
            $table->string('image_path', 250)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('website_services', function (Blueprint $table) {
            $table->dropColumn(['price_mode', 'booking_enabled', 'image_path']);
        });
    }
};
