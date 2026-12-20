<?php
declare(strict_types=1);
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void {
        Schema::table('website_services', function (Blueprint $table) {
            $table->boolean('show_in_banner')->default(false);
        });
    }
    public function down(): void {
        Schema::table('website_services', function (Blueprint $table) {
            $table->dropColumn('show_in_banner');
        });
    }
};
