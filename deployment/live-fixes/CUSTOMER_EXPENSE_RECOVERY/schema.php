<?php
require 'vendor/autoload.php';$app=require 'bootstrap/app.php';$app->make(\Illuminate\Contracts\Console\Kernel::class)->bootstrap();
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Database\Schema\Blueprint;
if(basename(getcwd())!=='assam-erp-staging')throw new RuntimeException('Staging only');
foreach(['workshop_expenses','workshop_payment_vouchers','am_customer_master','customer_ledger'] as $t){
 $row=DB::selectOne("SELECT ENGINE AS e FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME=?",[$t]);
 if(!$row||strtoupper($row->e)!=='INNODB')throw new RuntimeException('Nontransactional source '.$t);
 if(DB::select("SELECT TRIGGER_NAME FROM information_schema.TRIGGERS WHERE TRIGGER_SCHEMA=DATABASE() AND EVENT_OBJECT_TABLE=?",[$t]))throw new RuntimeException('Unreviewed trigger '.$t);
}
if(!Schema::hasTable('customer_expense_recovery_vouchers'))Schema::create('customer_expense_recovery_vouchers',function(Blueprint $t){
 $t->id();$t->string('voucher_no',40)->unique();$t->uuid('request_key')->unique();$t->date('entry_date')->index();
 $t->unsignedBigInteger('expense_id')->index();$t->string('expense_no',40);$t->string('expense_category',60);$t->string('expense_label',140);$t->string('expense_against',20);
 $t->unsignedBigInteger('customer_id')->index();$t->string('customer_name',255);$t->decimal('amount',12,2);$t->string('narration',1000);
 $t->string('tax_review_note',1000);$t->decimal('expense_credit',12,2)->nullable();$t->decimal('recovery_margin',12,2)->nullable();$t->string('status',20)->index();$t->string('created_by',255);
 $t->string('reversal_no',40)->nullable()->unique();$t->date('reversal_date')->nullable();$t->string('reversal_reason',1000)->nullable();$t->string('reversed_by',255)->nullable();$t->timestamps();
});
if(Schema::hasTable('customer_expense_recovery_vouchers'))foreach(['expense_credit','recovery_margin'] as $col)if(!Schema::hasColumn('customer_expense_recovery_vouchers',$col))Schema::table('customer_expense_recovery_vouchers',function(Blueprint $t)use($col){$t->decimal($col,12,2)->nullable();});
if(!Schema::hasTable('expense_recovery_ledger'))Schema::create('expense_recovery_ledger',function(Blueprint $t){
 $t->id();$t->unsignedBigInteger('journal_id');$t->unsignedBigInteger('expense_id')->index();$t->string('expense_category',60)->index();$t->string('expense_against',20);
 $t->string('entry_type',20);$t->date('entry_date')->index();$t->string('reference_no',40);$t->decimal('debit',12,2)->default(0);$t->decimal('credit',12,2)->default(0);$t->timestamp('created_at')->nullable();
 $t->unique(['journal_id','entry_type'],'expense_recovery_ledger_journal_type_unique');
});
foreach(['customer_expense_recovery_vouchers','expense_recovery_ledger'] as $t){
 $row=DB::selectOne("SELECT ENGINE AS e FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME=?",[$t]);
 if(!$row||strtoupper($row->e)!=='INNODB')throw new RuntimeException('Nontransactional recovery table');
}
echo "EXPENSE_RECOVERY_SCHEMA_PASS\n";
