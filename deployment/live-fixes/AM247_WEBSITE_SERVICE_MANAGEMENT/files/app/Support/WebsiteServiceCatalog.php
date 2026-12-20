<?php
declare(strict_types=1);

namespace App\Support;

use Illuminate\Support\Facades\DB;

final class WebsiteServiceCatalog
{
    public static function decimalToHundredths(string $value, int $maxWhole = 1000000): int
    {
        if (!preg_match('/^\d{1,7}(?:\.\d{1,2})?$/D', $value)) {
            throw new \InvalidArgumentException('Enter a nonnegative amount with at most two decimals.');
        }
        [$whole, $fraction] = array_pad(explode('.', $value, 2), 2, '');
        $result = ((int) $whole * 100) + (int) str_pad($fraction, 2, '0');
        if ($result > $maxWhole * 100) {
            throw new \InvalidArgumentException('Amount exceeds the permitted maximum.');
        }
        return $result;
    }

    public static function payable(int $regularPaise, int $discountBasisPoints, bool $offerEnabled): int
    {
        if ($regularPaise < 100 || $regularPaise > 100000000
            || $discountBasisPoints < 0 || $discountBasisPoints > 9999) {
            throw new \InvalidArgumentException('Invalid regular price or discount.');
        }
        $bps = $offerEnabled ? $discountBasisPoints : 0;
        return intdiv($regularPaise * (10000 - $bps) + 5000, 10000);
    }

    public static function pdi(): array
    {
        // PDI stays tied to the existing AM PDI pricing helper, not a second editable record.
        $pdi = WebsitePdiPricing::forApp()->publicRate();
        return [
            'service_key' => 'pdi',
            'name' => 'Pre-Delivery Inspection (PDI)',
            'category' => 'Inspection',
            'description' => 'Pre-delivery vehicle inspection',
            'regular_paise' => $pdi['regular_paise'],
            'discount_bps' => $pdi['discount_bps'],
            'effective_discount_bps' => $pdi['effective_discount_bps'],
            'payable_paise' => $pdi['payable_paise'],
            'offer_enabled' => $pdi['offer_enabled'],
            'is_visible' => true,
            'sort_order' => 0,
            'revision' => $pdi['revision'],
            'source' => 'existing_pdi_pricing',
            'price_mode' => 'fixed',
            'booking_enabled' => true,
            'show_in_banner' => false,
            'image_url' => null,
        ];
    }

    public static function publicServices(): array
    {
        $results = [self::pdi()];
        $rows = DB::table('website_services')
            ->where('is_published', 1)
            ->where('is_visible', 1)
            ->where('is_archived', 0)
            ->orderBy('sort_order')
            ->orderBy('id')
            ->get();

        foreach ($rows as $row) {
            // Fail closed: a legacy invalid fixed-price record must not crash all
            // website services or advertise a ₹0 booking.
            if ($row->price_mode === 'fixed' && (int) $row->regular_paise < 100) {
                continue;
            }
            $regular = (int) $row->regular_paise;
            $bps = (int) $row->discount_bps;
            $offer = (bool) $row->offer_enabled;
            $results[] = [
                'service_key' => (string) $row->service_key,
                'name' => (string) $row->name,
                'category' => (string) $row->category,
                'description' => (string) ($row->description ?? ''),
                'regular_paise' => $regular,
                'price_mode' => $row->price_mode === 'quote' ? 'quote' : 'fixed',
                'booking_enabled' => (bool) $row->booking_enabled,
                'show_in_banner' => (bool) $row->show_in_banner,
                'image_url' => ($row->image_path && preg_match('#^/uploads/website-services/[a-f0-9]{32}\.(?:jpg|png|webp)$#D', $row->image_path))
                    ? $row->image_path : null,
                'discount_bps' => $bps,
                'effective_discount_bps' => ($row->price_mode === 'fixed' && $offer) ? $bps : 0,
                'payable_paise' => ($row->price_mode === 'quote') ? 0 : self::payable($regular, $bps, $offer),
                'offer_enabled' => $offer,
                'is_visible' => true,
                'sort_order' => (int) $row->sort_order,
                'revision' => (int) $row->revision,
                'source' => 'website_service_master',
            ];
        }
        return $results;
    }
}
