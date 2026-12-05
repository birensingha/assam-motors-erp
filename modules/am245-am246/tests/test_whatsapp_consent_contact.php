<?php
namespace Illuminate\Support\Facades {
    class Crypt {
        public static function getKey(): string { return str_repeat('T', 32); }
    }
}
namespace {
    use App\Support\Am245WhatsAppContact;

    require_once __DIR__.'/../app/Support/Am245WhatsAppContact.php';
    function check(bool $ok, string $why): void {
        if (!$ok) throw new \RuntimeException($why);
    }

    $number = Am245WhatsAppContact::normalise('9876543210');
    check($number === '919876543210', 'normalise Indian phone');
    check(Am245WhatsAppContact::normalise('+91 (98765) 43210') === $number, 'country-code format');
    check(Am245WhatsAppContact::normalise('919876543210') === $number, 'already qualified');
    foreach (['1234567890', '00119876543210', '', '9876543210&foo=1', '987654321'] as $invalid) {
        check(Am245WhatsAppContact::normalise($invalid) === null, 'must reject invalid number');
    }
    $a = Am245WhatsAppContact::fingerprint($number);
    $b = Am245WhatsAppContact::fingerprint($number);
    check(strlen($a) === 64 && ctype_xdigit($a), 'fingerprint format');
    check(hash_equals($a, $b), 'stable fingerprint');
    check(!str_contains($a, $number), 'raw phone must not be stored');
    check(!hash_equals($a, hash('sha256', $number)), 'must use keyed digest');
    check(!hash_equals($a, Am245WhatsAppContact::fingerprint('918765432109')), 'phone change invalidates');
    echo "AM245 WhatsApp keyed-fingerprint tests PASSED\n";
}
