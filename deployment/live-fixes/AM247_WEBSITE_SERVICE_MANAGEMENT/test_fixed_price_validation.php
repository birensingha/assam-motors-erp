<?php
declare(strict_types=1);
/**
 * Read-only regression checks. Invokes the private input validator without
 * calling save(), DB::update(), authentication, checkout or any customer API.
 * php test_fixed_price_validation.php /.../assam-erp-staging
 */
$root=realpath($argv[1]??'');
if (!$root || basename($root)!=='assam-erp-staging' || !is_file($root.'/artisan')) {
    fwrite(STDERR,"AM247_PRICE_TEST_BAD_ROOT\n");exit(2);
}
require $root.'/vendor/autoload.php';
$app=require $root.'/bootstrap/app.php';
$app->make(\Illuminate\Contracts\Console\Kernel::class)->bootstrap();
$controller=new \App\Http\Controllers\Web\AdminWebsiteServiceController();
$method=new ReflectionMethod($controller,'input');
$fields=[
    'name'=>'Oil Change',
    'category'=>'Periodic Service',
    'price_mode'=>'fixed',
    'regular_price'=>'0.00',
    'discount_pct'=>'0.00',
    'offer_enabled'=>'0',
    'is_visible'=>'1',
    'booking_enabled'=>'1',
    'show_in_banner'=>'0',
    'sort_order'=>'20',
    'revision'=>'4',
];
$request=fn($input)=>\Illuminate\Http\Request::create('/erp/configuration/website-services/oil-change','PUT',$input);
try {
    $method->invoke($controller,$request($fields),false);
    throw new RuntimeException('ZERO_FIXED_PRICE_WAS_ACCEPTED');
} catch(\Illuminate\Validation\ValidationException $ex) {
    if (!isset($ex->errors()['regular_price'])) throw new RuntimeException('NO_VISIBLE_REGULAR_PRICE_ERROR');
    echo "AM247_ZERO_FIXED_PRICE_RETURNS_VALIDATION_ERROR_PASS\n";
}
$fields['regular_price']='700.00';
$input=$method->invoke($controller,$request($fields),false);
if ($input['regular_paise'] !== 70000 || $input['discount_bps'] !== 0 || $input['price_mode']!=='fixed') {
    throw new RuntimeException('FIXED_PRICE_PARSING_FAILED');
}
echo "AM247_VALID_FIXED_PRICE_PAISE_PASS\n";
$fields['price_mode']='quote';
unset($fields['regular_price']);
$input=$method->invoke($controller,$request($fields),false);
if ($input['regular_paise'] !== 0 || $input['price_mode'] !== 'quote') {
    throw new RuntimeException('QUOTE_PRICE_REGRESSION');
}
echo "AM247_QUOTATION_SERVICE_NO_PRICE_REQUIRED_PASS\n";
echo "AM247_ALL_PRICE_SAVE_VALIDATION_TESTS_PASS\n";
