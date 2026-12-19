<?php
require 'vendor/autoload.php';$app=require 'bootstrap/app.php';$app->make(\Illuminate\Contracts\Console\Kernel::class)->bootstrap();
use Illuminate\Support\Facades\Schema;
use Illuminate\Database\Schema\Blueprint;
if(basename(getcwd())!=='assam-erp-staging')throw new RuntimeException('Staging only');
if(!Schema::hasTable('customer_journal_vouchers'))Schema::create('customer_journal_vouchers',function(Blueprint $t){
 $t->bigIncrements('id');$t->string('voucher_no',40)->unique();$t->uuid('request_key')->unique();$t->date('entry_date')->index();
 $t->unsignedBigInteger('debit_customer_id')->index();$t->unsignedBigInteger('credit_customer_id')->index();$t->string('debit_name');$t->string('credit_name');
 $t->decimal('amount',12,2);$t->string('narration',1000);$t->string('status',20);$t->string('created_by');$t->string('reversal_no',40)->nullable()->unique();
 $t->date('reversal_date')->nullable();$t->string('reversal_reason',1000)->nullable();$t->string('reversed_by')->nullable();$t->timestamps();
});
foreach(['customer_journal_vouchers','customer_ledger','am_customer_master'] as $t){
 $row=\Illuminate\Support\Facades\DB::selectOne("SELECT ENGINE AS e FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME=?",[$t]);
 if(!$row||strtoupper($row->e)!=='INNODB')throw new RuntimeException('Nontransactional table '.$t);
 if(\Illuminate\Support\Facades\DB::select("SELECT TRIGGER_NAME FROM information_schema.TRIGGERS WHERE TRIGGER_SCHEMA=DATABASE() AND EVENT_OBJECT_TABLE=?",[$t]))throw new RuntimeException('Unreviewed trigger '.$t);
}
echo "CUSTOMER_JOURNAL_SCHEMA_PASS\n";
