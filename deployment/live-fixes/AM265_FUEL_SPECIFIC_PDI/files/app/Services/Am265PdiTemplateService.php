<?php

namespace App\Services;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * AM265: independent PDI Sale template resolver.
 * Existing mechanic/job-card inspection is deliberately not consulted or changed.
 */
final class Am265PdiTemplateService
{
    public const DIESEL = 'DIESEL';
    public const PETROL_CNG = 'PETROL_CNG';
    public const EV = 'EV';

    public static function normalizeFuel(mixed $value): string
    {
        $fuel = strtoupper(trim((string) $value));
        $fuel = preg_replace('/[^A-Z0-9]+/', '_', $fuel) ?: '';
        $fuel = trim($fuel, '_');

        if ($fuel === '' || in_array($fuel, ['UNKNOWN', 'NA', 'N_A', 'NOT_SPECIFIED'], true)) {
            return 'UNKNOWN';
        }
        if (str_contains($fuel, 'HYBRID') || preg_match('/(?:^|_)(?:PHEV|HEV|MHEV|REEV|EREV)(?:_|$)/', $fuel)) {
            return 'HYBRID_REVIEW';
        }
        $electric = (bool) preg_match('/(?:^|_)(?:ELECTRIC|ELECTRICITY|BEV|EV)(?:_|$)/', $fuel);
        $combustion = (bool) preg_match('/(?:^|_)(?:DIESEL|PETROL|GASOLINE|CNG|LPG|GAS)(?:_|$)/', $fuel);
        if ($electric && $combustion) return 'HYBRID_REVIEW';
        if ($electric) {
            return self::EV;
        }
        if (str_contains($fuel, 'DIESEL')) {
            return self::DIESEL;
        }
        if (str_contains($fuel, 'PETROL') || str_contains($fuel, 'GASOLINE') ||
            str_contains($fuel, 'CNG') || str_contains($fuel, 'LPG') || str_contains($fuel, 'GAS')) {
            return self::PETROL_CNG;
        }
        return 'UNKNOWN';
    }

    public static function vehicleFuel(object $vehicle): string
    {
        $groups = [];
        foreach (['fuel_type', 'fuel', 'fuel_category', 'fuel_name', 'fuel_type_name', 'energy_type'] as $column) {
            if (isset($vehicle->{$column}) && trim((string) $vehicle->{$column}) !== '') {
                $group = self::normalizeFuel($vehicle->{$column});
                if ($group === 'HYBRID_REVIEW') return $group;
                if ($group !== 'UNKNOWN') $groups[] = $group;
            }
        }
        $groups = array_values(array_unique($groups));
        if (count($groups) > 1) return 'HYBRID_REVIEW';
        if ($groups) return $groups[0];

        // Older customer vehicles may store only a catalogue variant ID.
        // Resolve that exact ID; never infer fuel from the model's name.
        $variantId = $vehicle->variant_id ?? $vehicle->vehicle_variant_id ?? null;
        if ($variantId && Schema::hasTable('vehicle_variants') && Schema::hasColumn('vehicle_variants', 'fuel_type')) {
            return self::normalizeFuel(DB::table('vehicle_variants')->where('id', $variantId)->value('fuel_type'));
        }
        return 'UNKNOWN';
    }

    public static function vehicleCustomerId(object $vehicle): ?int
    {
        foreach (['customer_id', 'customerId', 'owner_customer_id', 'client_id'] as $column) {
            if (isset($vehicle->{$column}) && is_numeric($vehicle->{$column}) && (int) $vehicle->{$column} > 0) {
                return (int) $vehicle->{$column};
            }
        }
        return null;
    }

    public static function gasEquipped(object $vehicle): bool
    {
        $raw = strtolower(implode(' ', array_filter([
            $vehicle->fuel_type ?? null,
            $vehicle->fuel ?? null,
            $vehicle->fuel_category ?? null,
            $vehicle->fuel_name ?? null,
        ])));
        // Gasoline is petrol, not a CNG/LPG installation.
        if (preg_match('/\b(cng|lpg|gas)\b/i', $raw)) return true;
        if (trim($raw) !== '') return false;
        $variantId = $vehicle->variant_id ?? $vehicle->vehicle_variant_id ?? null;
        if ($variantId && Schema::hasTable('vehicle_variants') && Schema::hasColumn('vehicle_variants', 'fuel_type')) {
            return (bool) preg_match('/\b(cng|lpg|gas)\b/i', (string) DB::table('vehicle_variants')->where('id', $variantId)->value('fuel_type'));
        }
        return false;
    }

    public static function templateCodeForFuel(string $fuel): ?string
    {
        return match ($fuel) {
            self::DIESEL => self::DIESEL,
            self::PETROL_CNG => self::PETROL_CNG,
            self::EV => self::EV,
            default => null,
        };
    }

    public static function activeTemplates(): array
    {
        if (!Schema::hasTable('am265_pdi_templates')) {
            return [];
        }
        return DB::table('am265_pdi_templates')->where('is_active', 1)->orderBy('id')->get()->all();
    }

    public static function findActive(string $code): ?object
    {
        if (!Schema::hasTable('am265_pdi_templates')) {
            return null;
        }
        return DB::table('am265_pdi_templates')->where('code', $code)->where('is_active', 1)->first();
    }

    public static function points(object $template, bool $gasEquipped = false): array
    {
        $points = json_decode((string) $template->checklist_json, true);
        if (!is_array($points)) {
            return [];
        }
        return array_values(array_filter($points, static function (array $point) use ($gasEquipped): bool {
            if (($point['condition'] ?? null) !== 'gas_only') {
                return true;
            }
            return $gasEquipped;
        }));
    }
}
