<?php
declare(strict_types=1);
/**
 * AM247: one-time reversible-by-ERP homepage featured-chip mapping.
 * Imports the actual website "Repair & Replacement" service in quotation mode.
 * Existing rates, names, descriptions, published state, images and booking settings
 * are preserved; only initial featured flag and display order are set.
 * Idempotent using audit action IMPORT_WORKSHOP_BANNER_V1.
 */
if ($argc !== 2) { fwrite(STDERR, "Usage: php import_workshop_banner.php STAGING_ROOT\n"); exit(2); }
$root = realpath($argv[1]);
if (!$root || basename($root) !== 'assam-erp-staging' || !is_file($root.'/artisan')) {
    fwrite(STDERR, "AM247_BANNER_IMPORT_STOP_WRONG_ERP_ROOT\n"); exit(2);
}
$public = dirname($root).'/public_html/index.html';
$html = @file_get_contents($public);
$names = ['General Service', 'Diagnostics', 'Repair & Replacement', 'AC Service', 'Wheel Alignment'];
if ($html === false) {
    fwrite(STDERR,"AM247_BANNER_IMPORT_STOP_PUBLIC_HOME_MISSING\n"); exit(2);
}
foreach ($names as $name) {
    if (substr_count($html,'data-service="'.htmlspecialchars($name,ENT_QUOTES|ENT_HTML5,'UTF-8').'"') !== 1
        && substr_count($html,'data-service="'.$name.'"') !== 1) {
        // The public website source must match our actual observed banner.
        fwrite(STDERR,"AM247_BANNER_IMPORT_STOP_SITE_CHIP_NOT_FOUND ".json_encode($name)."\n"); exit(2);
    }
}
require $root.'/vendor/autoload.php';
$app=require $root.'/bootstrap/app.php';
$app->make(\Illuminate\Contracts\Console\Kernel::class)->bootstrap();
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
if (!Schema::hasColumn('website_services','show_in_banner')) {
    fwrite(STDERR,"AM247_BANNER_IMPORT_STOP_MIGRATION_MISSING\n"); exit(2);
}
$mapping = [
    'general-service' => ['General Service', 'Periodic Service', 10],
    'diagnostics' => ['Diagnostics', 'Diagnostics', 20],
    'repair-replacement' => ['Repair & Replacement', 'Mechanical Repair', 30],
    'ac-service' => ['AC Service', 'AC Service', 40],
    'wheel-alignment' => ['Wheel Alignment', 'Wheel & Tyre', 50],
];
DB::transaction(function () use ($mapping): void {
    foreach ($mapping as $key => [$name,$category,$sort]) {
        $record=DB::table('website_services')->where('service_key',$key)->lockForUpdate()->first();
        if (!$record) {
            if ($key !== 'repair-replacement') {
                throw new RuntimeException('AM247_BANNER_IMPORT_STOP_PREVIOUS_MASTER_MISSING '.$key);
            }
            $stamp=now();
            $recordData=[
                'service_key'=>$key, 'name'=>$name, 'category'=>$category,
                'description'=>'', 'regular_paise'=>0, 'discount_bps'=>0,
                'price_mode'=>'quote', 'booking_enabled'=>true,
                'show_in_banner'=>true, 'image_path'=>null,
                'offer_enabled'=>false, 'is_visible'=>true,'is_published'=>true,
                'is_archived'=>false,'sort_order'=>$sort,
                'revision'=>1,'updated_by'=>null,'created_at'=>$stamp,'updated_at'=>$stamp
            ];
            $id=(int)DB::table('website_services')->insertGetId($recordData);
            DB::table('website_service_change_audits')->insert([
                'website_service_id'=>$id,'action'=>'IMPORT_WORKSHOP_BANNER_V1',
                'admin_id'=>0,'before_json'=>null,
                'after_json'=>json_encode($recordData,JSON_THROW_ON_ERROR),
                'created_at'=>$stamp
            ]);
            echo "AM247_BANNER_IMPORTED_QUOTE_SERVICE ".$key."\n";
            continue;
        }
        $already=DB::table('website_service_change_audits')
            ->where('website_service_id',$record->id)
            ->where('action','IMPORT_WORKSHOP_BANNER_V1')->exists();
        if ($already) {
            echo "AM247_BANNER_PRESERVED_EXISTING_CONFIGURATION ".$key."\n";
            continue;
        }
        if ($record->is_archived) {
            echo "AM247_BANNER_PRESERVED_ARCHIVED_SERVICE ".$key."\n";
            continue;
        }
        $changes=[
            'show_in_banner'=>true,'revision'=>(int)$record->revision+1,
            'updated_at'=>now()
        ];
        // Preserve owner-customized order, but reorder unmodified original
        // importer order to match the five chips observed in production.
        $initialOrder = [
            'general-service'=>10,'diagnostics'=>70,'ac-service'=>30,
            'wheel-alignment'=>50
        ];
        if (array_key_exists($key,$initialOrder) &&
            (int)$record->sort_order === $initialOrder[$key]) {
            $changes['sort_order']=$sort;
        }
        DB::table('website_services')->where('id',$record->id)->update($changes);
        DB::table('website_service_change_audits')->insert([
            'website_service_id'=>$record->id,
            'action'=>'IMPORT_WORKSHOP_BANNER_V1',
            'admin_id'=>0,
            'before_json'=>json_encode((array)$record,JSON_THROW_ON_ERROR),
            'after_json'=>json_encode(array_merge((array)$record,$changes),JSON_THROW_ON_ERROR),
            'created_at'=>now()
        ]);
        echo "AM247_BANNER_ENABLED ".$key."\n";
    }
});
echo "AM247_BANNER_FIVE_SERVICES_CONNECTED_WITHOUT_CHANGING_RATES\n";
