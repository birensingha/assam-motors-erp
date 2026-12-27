<?php
require getcwd().'/vendor/autoload.php';
$app = require getcwd().'/bootstrap/app.php';
$app->make(\Illuminate\Contracts\Console\Kernel::class)->bootstrap();
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
foreach (['am_customer_master','am_erp_customers','customer_master','customers','am_customers','am_vehicle_master','customer_vehicles','am_customer_vehicles','vehicles','job_cards'] as $table) {
    if (!Schema::hasTable($table)) { echo "ABSENT=$table\n"; continue; }
    echo 'TABLE='.$table.' COUNT='.DB::table($table)->count().' COLUMNS='.implode(',',Schema::getColumnListing($table))."\n";
}
echo "CANONICAL_CUSTOMER_SOURCE=am_customer_master\n";
foreach (['am_customer_master','am_erp_customers','customer_master','customers','am_customers'] as $table) {
    if (!Schema::hasTable($table)) continue;
    $cols=Schema::getColumnListing($table);
    $name=in_array('name',$cols)?'name':(in_array('customer_name',$cols)?'customer_name':null);
    if (!$name) continue;
    foreach (DB::table($table)->where($name,'like','%RANG BAHADUR%')->orWhere($name,'like','%PRABIR KUMAR MAZUMDAR%')->get() as $c) {
        echo 'TARGET_CUSTOMER='.json_encode(['table'=>$table,'id'=>$c->id,'name'=>$c->{$name}])."\n";
    }
}
$job=DB::table('job_cards')->where('job_no','JC-2026-0015')->first();
if ($job) {
    echo 'TARGET_JOB='.json_encode(array_intersect_key((array)$job,array_flip(['id','job_no','customer_id','customer_name','vehicle_id','vehicle_reg_no','created_at'])))."\n";
    foreach (['am_customer_master','am_erp_customers','customer_master','customers','am_customers'] as $table) {
        if (!Schema::hasTable($table)) continue;
        $c=DB::table($table)->where('id',$job->customer_id)->first();
        if (!$c) continue;
        $phone=fn($v)=>substr(preg_replace('/\D/','',(string)$v),-10);
        echo 'TARGET_ID_MAPPING='.json_encode(['table'=>$table,'id'=>$c->id,'name'=>$c->name??$c->customer_name??null,'phone_match'=>$phone($job->customer_phone??'')!==''&&$phone($job->customer_phone??'')===$phone($c->phone??'')])."\n";
    }
}

foreach (DB::table('am_customer_master')->where('name','like','%RANG BAHADUR%')->orWhere('name','like','%PRABIR KUMAR MAZUMDAR%')->get() as $c) {
    echo 'CANONICAL_LINKS='.json_encode(['id'=>$c->id,'name'=>$c->name,'vehicles'=>DB::table('am_vehicle_master')->where('customer_id',$c->id)->get(['id','registration_no']),'jobs'=>DB::table('job_cards')->where('customer_id',$c->id)->get(['id','job_no','customer_name','vehicle_id','vehicle_reg_no'])])."\n";
}
echo "AM265_AUDIT_READONLY_COMPLETE\n";
