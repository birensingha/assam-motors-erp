<?php
declare(strict_types=1);
$root=$argv[1];
require $root.'/app/Support/WebsitePdiPricing.php';
use App\Support\WebsitePdiPricing;
function check(bool $ok,string $name):void { if(!$ok)throw new RuntimeException($name);echo "PASS $name\n"; }
$tmp=sys_get_temp_dir().'/am-pdi-test-'.bin2hex(random_bytes(12)).'.json';
try{
    $s=new WebsitePdiPricing($tmp);
    $a=$s->publicRate();
    check($a['regular_paise']===150000 && $a['effective_discount_bps']===2500 && $a['payable_paise']===112500,'default original price preserved');
    $s->save(200000,2500,true,1,0);
    check($s->bookingAmount(150000)==='1500.00','new price applies to future booking');
    try{$s->bookingAmount(112500);throw new RuntimeException('stale price accepted');}catch(DomainException){check(true,'stale quote rejected');}
    try{$s->save(100000,0,false,1,0);throw new RuntimeException('concurrent overwrite');}catch(DomainException){check(true,'concurrent revision protected');}
    $s->save(200000,2500,false,1,1);
    check($s->bookingAmount(200000)==='2000.00','offer disabled uses regular price');
    check(count($s->read()['history'])===2,'audit history saved privately');
    check(!array_key_exists('history',$s->publicRate()),'public response excludes history');
    check(WebsitePdiPricing::calculate(199999,1234,true)['payable_paise']===175319,'integer paise rounding');
    check(WebsitePdiPricing::forApp()->publicRate()['payable_paise']>0,'current live rate valid');
    echo "PDI_PRICING_SYNTHETIC_TESTS_PASS\n";
}finally{@unlink($tmp);@unlink($tmp.'.lock');}
