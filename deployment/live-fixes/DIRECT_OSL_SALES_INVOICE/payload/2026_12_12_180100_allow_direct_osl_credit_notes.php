<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        if(!Schema::hasTable('invoice_credit_notes'))throw new RuntimeException('Missing invoice_credit_notes');
        $column=DB::selectOne("SHOW COLUMNS FROM invoice_credit_notes LIKE 'job_card_id'");
        if(!$column || strtolower($column->Type)!=='bigint(20) unsigned')
            throw new RuntimeException('Unexpected credit note job_card_id schema; stop.');
        if($column->Null==='YES')return;
        // Only relax existing FK/reference nullability; do not rewrite historical rows.
        DB::statement('ALTER TABLE invoice_credit_notes MODIFY job_card_id BIGINT UNSIGNED NULL');
    }
    public function down(): void
    {
        throw new RuntimeException('Do not tighten nullability while Direct OSL credit notes can exist.');
    }
};
