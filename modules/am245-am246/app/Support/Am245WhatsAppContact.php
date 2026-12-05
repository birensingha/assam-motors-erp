<?php
namespace App\Support;

use Illuminate\Support\Facades\Crypt;

/**
 * One canonical recipient for invitations and consent proof.
 * Never store the raw phone in AM245 consent events.
 */
final class Am245WhatsAppContact
{
    public static function normalise(string $raw): ?string
    {
        $raw = trim($raw);
        if ($raw === '' || !preg_match('/\A[+0-9() .-]+\z/D', $raw)) return null;
        $digits = preg_replace('/\D+/', '', $raw);
        if (strlen($digits) === 10 && preg_match('/\A[6-9]/', $digits)) $digits = '91'.$digits;
        return preg_match('/\A91[6-9][0-9]{9}\z/D', $digits) ? $digits : null;
    }

    public static function fingerprint(string $normalised): string
    {
        if (!preg_match('/\A91[6-9][0-9]{9}\z/D', $normalised)) {
            throw new \InvalidArgumentException('Invalid Indian WhatsApp destination');
        }
        // Keyed fingerprint avoids making a short phone number searchable
        // via unsalted SHA-256 hashes if database records are exposed.
        return hash_hmac('sha256', 'am245.feedback.whatsapp:'.$normalised, Crypt::getKey());
    }
}
