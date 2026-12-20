<?php
declare(strict_types=1);
// One-time import of actual named existing services from the public website.
// Does not invent any pricing, update existing rows, or create bookings.
if ($argc !== 2) { fwrite(STDERR,"Usage: php import_existing_site_services.php STAGING_ROOT\n"); exit(2); }
$root = realpath($argv[1]);
if (!$root || basename($root) !== 'assam-erp-staging' || !is_file($root.'/artisan')) {
    fwrite(STDERR,"AM247_IMPORT_STOP_WRONG_ERP_ROOT\n"); exit(2);
}
$htmlPath = dirname($root).'/public_html/index.html';
$html = @file_get_contents($htmlPath);
if ($html === false || !preg_match('/<select\b[^>]*\bid="bService"[^>]*>(.*?)<\/select>/si', $html, $section)) {
    fwrite(STDERR,"AM247_IMPORT_STOP_PUBLIC_SERVICE_SELECT_MISSING\n"); exit(2);
}
preg_match_all('/<option\b[^>]*>(.*?)<\/option>/si',$section[1],$matches);
$names = array_map(fn($s) => trim(html_entity_decode(strip_tags($s),ENT_QUOTES|ENT_HTML5,'UTF-8')),$matches[1]);
$expected = [
    'General Service' => ['general-service','Periodic Service'],
    'Oil Change' => ['oil-change','Periodic Service'],
    'AC Service' => ['ac-service','AC Service'],
    'Brake Repair' => ['brake-repair','Mechanical Repair'],
    'Wheel Alignment' => ['wheel-alignment','Wheel & Tyre'],
    'Denting / Painting' => ['denting-painting','Body & Paint'],
    'Diagnostics' => ['diagnostics','Diagnostics'],
];
foreach (array_keys($expected) as $name) {
    if (!in_array($name,$names,true)) {
        fwrite(STDERR,"AM247_IMPORT_STOP_WEBSITE_SERVICE_MISMATCH ".json_encode($name)."\n"); exit(2);
    }
}
require $root.'/vendor/autoload.php';
$app = require $root.'/bootstrap/app.php';
$app->make(\Illuminate\Contracts\Console\Kernel::class)->bootstrap();
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
if (!Schema::hasColumn('website_services','price_mode') || !Schema::hasColumn('website_services','booking_enabled')) {
    fwrite(STDERR,"AM247_IMPORT_STOP_SCHEMA_V2_MISSING\n"); exit(2);
}
DB::transaction(function () use ($expected): void {
    $sort=10;
    foreach ($expected as $name=>[$key,$category]) {
        $old=DB::table('website_services')->where('service_key',$key)->lockForUpdate()->first();
        if ($old) {
            echo "AM247_IMPORT_PRESERVE_EXISTING ".$key."\n";
            $sort+=10;
            continue;
        }
        // Existing website listed these services without a fixed published price.
        // Preserve "estimate after inspection" until owner sets a rate in ERP.
        $now=now();
        $row=[
            'service_key'=>$key,'name'=>$name,'category'=>$category,
            'description'=>'','regular_paise'=>0,'discount_bps'=>0,
            'price_mode'=>'quote','booking_enabled'=>true,'image_path'=>null,
            'offer_enabled'=>false,'is_visible'=>true,'is_published'=>true,
            'is_archived'=>false,'sort_order'=>$sort,'revision'=>1,'updated_by'=>null,
            'created_at'=>$now,'updated_at'=>$now,
        ];
        $id=DB::table('website_services')->insertGetId($row);
        DB::table('website_service_change_audits')->insert([
            'website_service_id'=>$id,'action'=>'IMPORT_EXISTING',
            'admin_id'=>0,'before_json'=>null,
            'after_json'=>json_encode($row,JSON_THROW_ON_ERROR),
            'created_at'=>$now,
        ]);
        echo "AM247_IMPORT_ADDED_QUOTE_SERVICE ".$key."\n";
        $sort+=10;
    }
});
echo "AM247_EXISTING_WEBSITE_SERVICES_IMPORTED_WITHOUT_PRICES\n";
