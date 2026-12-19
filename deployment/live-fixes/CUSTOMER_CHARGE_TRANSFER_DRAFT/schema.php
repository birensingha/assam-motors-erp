<?php
require 'vendor/autoload.php';$app=require 'bootstrap/app.php';$app->make(\Illuminate\Contracts\Console\Kernel::class)->bootstrap();
use Illuminate\Support\Facades\Schema;
use Illuminate\Database\Schema\Blueprint;
if(basename(getcwd())!=='assam-erp-staging')throw new RuntimeException('Staging only');
if(!Schema::hasTable('customer_charge_transfer_drafts')){
 Schema::create('customer_charge_transfer_drafts',function(Blueprint $t){
  $t->bigIncrements('id');$t->string('voucher_no',40)->unique();$t->unsignedBigInteger('job_card_id')->index();$t->unsignedBigInteger('labour_id')->index();
  $t->unsignedBigInteger('from_customer_id');$t->unsignedBigInteger('to_customer_id');$t->string('from_name',255);$t->string('to_name',255);
  $t->string('job_no',80);$t->string('vehicle_reg_no',40)->nullable();$t->text('description')->nullable();$t->string('rot_code',40)->nullable();
  $t->decimal('taxable',12,2);$t->decimal('gst',12,2);$t->decimal('amount',12,2);$t->string('reason',1000);$t->string('status',20)->default('DRAFT');
  $t->string('created_by',255);$t->string('cancelled_by',255)->nullable();$t->string('cancel_reason',1000)->nullable();$t->dateTime('cancelled_at')->nullable();$t->timestamps();
 });
}
foreach(['voucher_no','job_card_id','labour_id','from_customer_id','to_customer_id','amount','status','cancel_reason'] as $c)if(!Schema::hasColumn('customer_charge_transfer_drafts',$c))throw new RuntimeException('Incompatible draft schema');
echo "CUSTOMER_TRANSFER_DRAFT_SCHEMA_PASS; NO_LEDGER_WRITES\n";
