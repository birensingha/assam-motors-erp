<?php
require 'vendor/autoload.php';$app=require 'bootstrap/app.php';$app->make(\Illuminate\Contracts\Console\Kernel::class)->bootstrap();
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\DB;
use Illuminate\Database\Schema\Blueprint;
if(basename(getcwd())!=='assam-erp-staging')throw new RuntimeException('Staging only');
if(!Schema::hasTable('customer_journal_allocations'))Schema::create('customer_journal_allocations',function(Blueprint $t){
 $t->bigIncrements('id');$t->unsignedBigInteger('journal_id')->index();$t->unsignedBigInteger('invoice_id')->index();$t->decimal('amount',12,2);$t->string('status',20);$t->string('reason',1000);$t->string('created_by');$t->dateTime('reversed_at')->nullable();$t->string('reversed_by')->nullable();$t->string('reversal_reason',1000)->nullable();$t->timestamps();
});
foreach(['customer_journal_allocations','customer_journal_vouchers','customer_ledger','invoices','customer_payment_allocations'] as $t){
 $row=DB::selectOne("SELECT ENGINE AS e FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME=?",[$t]);
 if(!$row||strtoupper($row->e)!=='INNODB')throw new RuntimeException('Nontransactional table '.$t);
 if(DB::select("SELECT TRIGGER_NAME FROM information_schema.TRIGGERS WHERE TRIGGER_SCHEMA=DATABASE() AND EVENT_OBJECT_TABLE=?",[$t]))throw new RuntimeException('Unreviewed trigger '.$t);
}
echo "JOURNAL_MATCH_SCHEMA_PASS\n";
