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
        if (str_contains($fuel, 'HYBRID')) {
            return 'HYBRID_REVIEW';
        }
        if (str_contains($fuel, 'ELECTRIC') || str_contains($fuel, 'BEV') || $fuel === 'EV') {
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
        foreach (['fuel_type', 'fuel', 'fuel_category', 'fuel_name', 'fuel_type_name', 'energy_type'] as $column) {
            if (isset($vehicle->{$column}) && trim((string) $vehicle->{$column}) !== '') {
                return self::normalizeFuel($vehicle->{$column});
            }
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
        return str_contains($raw, 'cng') || str_contains($raw, 'lpg') || str_contains($raw, 'gas');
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
