<?php

namespace App\Modules\ServiceBooking;

use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class OilCatalog
{
    private const FIELDS = ['id', 'make_id', 'model_id', 'make_name', 'model_name', 'type_name', 'engine_code', 'year_start', 'year_end', 'power_kw', 'fuel', 'service_fill_ml', 'estimated_fill_ml'];

    public static function makes(): Collection
    {
        return DB::table('oil_catalog_vehicles')->select('make_id as id', 'make_name as name')->distinct()->orderBy('name')->get();
    }

    public static function models(int $make): Collection
    {
        return DB::table('oil_catalog_vehicles')->where('make_id', $make)
            ->select('model_id as id', 'model_name as name')->distinct()->orderBy('name')->get();
    }

    public static function modifications(int $make, int $model): Collection
    {
        return DB::table('oil_catalog_vehicles')->where('make_id', $make)->where('model_id', $model)
            ->orderBy('type_name')->orderBy('year_start')->orderBy('engine_code')->orderBy('id')->get(self::FIELDS)
            ->map(function ($row) {
                $v = (array) $row;

                return ['id' => $v['id'], 'name' => self::description($v), 'ml' => $v['service_fill_ml'],
                    'estimated_ml' => $v['estimated_fill_ml'], 'version' => self::version($v)];
            });
    }

    public static function selected(array $data): ?array
    {
        if ($data['oil_make'] === 'manual') {
            return null;
        }
        $row = DB::table('oil_catalog_vehicles')->where('make_id', $data['oil_make'])->where('model_id', $data['oil_model'])
            ->where('id', $data['oil_vehicle'])->sharedLock()->first(self::FIELDS);
        if (! $row || self::version((array) $row) !== $data['oil_version']) {
            throw ValidationException::withMessages(['oil_vehicle' => __('other.oil_changed')]);
        }

        return (array) $row;
    }

    private static function version(array $vehicle): string
    {
        return hash('sha256', json_encode($vehicle, JSON_THROW_ON_ERROR));
    }

    public static function description(array $v): string
    {
        $years = ($v['year_start'] || $v['year_end']) ? ($v['year_start'] ?: '…').'–'.($v['year_end'] ?: '…') : null;

        return implode(' · ', array_filter([$v['type_name'], $years, $v['engine_code'], $v['power_kw'] ? $v['power_kw'].' kW' : null, $v['fuel']]));
    }

    public static function isEstimate(?array $quote): bool
    {
        return ! isset($quote['vehicle']['service_fill_ml']) && isset($quote['vehicle']['estimated_fill_ml']);
    }

    /** Operator-facing summary of the submitted snapshot; never re-read an imported row here. */
    public static function summary(array $quote, string $locale): string
    {
        $v = $quote['vehicle'] ?? null;
        $ml = $v['service_fill_ml'] ?? $v['estimated_fill_ml'] ?? null;
        $prefix = self::isEstimate($quote) ? __('other.oil_estimated_volume', [], $locale).': ' : '';
        $parts = [
            $v ? $v['make_name'].' '.$v['model_name'].' · '.self::description($v) : __('other.oil_manual', [], $locale),
            $ml ? $prefix.rtrim(rtrim(number_format($ml / 1000, 3, ',', ''), '0'), ',').' l' : __('other.oil_unknown', [], $locale),
            OtherRates::formatMinor($quote['rate_per_litre_minor']).' kr/l',
        ];

        return implode(' · ', $parts);
    }
}
