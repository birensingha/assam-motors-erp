<?php
declare(strict_types=1);
// Run without Laravel against the catalog's pure money arithmetic.
// php verify_synthetic.php /path/to/WebsiteServiceCatalog.php
require $argv[1] ?? __DIR__ . '/files/app/Support/WebsiteServiceCatalog.php';
use App\Support\WebsiteServiceCatalog as C;
function check(bool $ok, string $name): void {
    if (!$ok) throw new RuntimeException($name);
    echo "PASS $name\n";
}
check(C::decimalToHundredths('2500.00') === 250000, 'regular price parses to paise');
check(C::decimalToHundredths('10', 100) === 1000, 'percent parses to basis points');
check(C::payable(250000, 1000, true) === 225000, 'PDI illustration ₹2500 less 10%');
check(C::payable(250000, 1000, false) === 250000, 'offer disabled uses regular');
check(C::payable(199999, 1234, true) === 175319, 'integer paise rounding');
try { C::decimalToHundredths('-1'); throw new RuntimeException('negative accepted'); }
catch (InvalidArgumentException $e) { check(true, 'negative invalid'); }
try { C::payable(100, 10000, true); throw new RuntimeException('100% accepted'); }
catch (InvalidArgumentException $e) { check(true, 'invalid discount rejected'); }
echo "AM247_SYNTHETIC_TESTS_PASS\n";