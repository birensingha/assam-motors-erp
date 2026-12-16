<?php
require 'vendor/autoload.php';$app=require 'bootstrap/app.php';$app->make(\Illuminate\Contracts\Console\Kernel::class)->bootstrap();
use Illuminate\Support\Facades\DB;
DB::statement('SET TRANSACTION READ ONLY');DB::beginTransaction();
try {
 $job=DB::table('job_cards')->where('id',78)->where('job_no','JC-20261207-00078')->first();
 if(!$job)throw new RuntimeException('Job fixture not found');
 $url=route('erp.job-cards.show',$job->id);
 if(!str_ends_with(parse_url($url,PHP_URL_PATH),'/job-cards/78'))throw new RuntimeException('Incorrect target path');
 $s=file_get_contents(resource_path('views/inspection-defects/index.blade.php'));
 $link="{{ route('erp.job-cards.show',\$job->id) }}";
 if(!str_contains($s,'class="btn am-inspection-back" href="'.$link.'"')||!str_contains($s,'class="am-inspection-job-link" href="'.$link.'"'))throw new RuntimeException('Header links missing');
 echo "INSPECTION_BACK_LINK_ROUTE_PASS; JOB_78; TWO_HEADER_LINKS; NO_DB_WRITES\n";
}finally{DB::rollBack();}
