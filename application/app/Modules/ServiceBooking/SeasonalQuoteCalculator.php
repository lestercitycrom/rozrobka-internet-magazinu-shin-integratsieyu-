<?php

namespace App\Modules\ServiceBooking;

use App\Modules\Commerce\Models\PublicServicePrice;

final class SeasonalQuoteCalculator
{
    /** @return array<string, int> */
    public function publicMatrix(bool $lock = false): array
    {
        return PublicServicePrice::query()
            ->published()
            ->whereIn('code', $this->supportedCodes())
            ->orderBy('code')
            ->when($lock, fn ($query) => $query->sharedLock())
            ->pluck('price_minor', 'code')
            ->map(fn ($price): int => (int) $price)
            ->all();
    }

    public function tariffs(bool $lock = false): SeasonalTariffs
    {
        return new SeasonalTariffs($this->publicMatrix($lock), SeasonalRules::current($lock));
    }

    /**
     * @param  list<array{rim_band: string, vehicle_type: string, storage_plan: string}>  $vehicles
     * @return array{min_minor: int, max_minor: int, currency: string}|null
     */
    public function calculate(string $fulfilment, array $vehicles, bool $evening = false, ?SeasonalTariffs $tariffs = null): ?array
    {
        if (! in_array($fulfilment, ['workshop', 'mobile'], true) || $vehicles === []) {
            return null;
        }

        $tariffs ??= $this->tariffs();
        $prices = $tariffs->prices;
        $rules = $tariffs->rules;
        $mobile = $fulfilment === 'mobile';
        $group = ! $mobile || count($vehicles) < 2 ? 0 : $rules[count($vehicles) === 2 ? 'pair' : 'group'];
        $early = $rules['active'] && ($mobile || $rules['early_workshop']);
        $minimum = 0;
        $maximum = 0;

        foreach ($vehicles as $vehicle) {
            $large = $vehicle['vehicle_type'] !== 'passenger';
            if ($large && (count($vehicles) > 1)) {
                // No agreed storage or mixed-fleet tariff. Leave the request open for assessment.
                return null;
            }
            $base = $this->baseRange($prices, $fulfilment, $vehicle['vehicle_type'], $vehicle['rim_band']);
            if ($base === null) {
                return null;
            }

            $hotel = ServiceRequestVehiclePayload::chargesNewStoragePeriod($vehicle['storage_plan']);
            $storage = [0, 0];
            if ($hotel && $large) {
                $price = $prices[$vehicle['vehicle_type'] === 'large_vehicle' ? 'hotel-large-vehicle' : 'hotel-six-wheels'] ?? null;
                if ($price === null) {
                    return null;
                }
                $storage = [$price, $price];
            } elseif ($hotel) {
                $storage = $this->rimRange($prices, $mobile ? 'hotel-' : 'hotel-workshop-', $vehicle['rim_band']);
                if ($storage === null) {
                    return null;
                }
            }
            $extras = 0;
            foreach ($vehicle['addons'] ?? [] as $addon) {
                if (! isset($prices['seasonal-'.$addon])) {
                    return null;
                }
                $extras += $prices['seasonal-'.$addon];
            }
            $discount = 100 * max($group, $early ? $rules[$hotel ? 'early_hotel' : 'early'] : 0);
            foreach ([0, 1] as $i) {
                $premium = $mobile && $evening ? (int) round($base[$i] * $rules['evening'] / 100) : 0;
                $base[$i] = max(0, $base[$i] - $discount) + $premium + $storage[$i] + $extras;
            }
            $minimum += $base[0];
            $maximum += $base[1];
        }

        return ['min_minor' => $minimum, 'max_minor' => $maximum, 'currency' => 'NOK'];
    }

    /** @param array<string, int> $prices @return array{int, int}|null */
    private function baseRange(array $prices, string $fulfilment, string $vehicleType, string $rimBand): ?array
    {
        if ($vehicleType !== 'passenger') {
            if ($fulfilment !== 'mobile') {
                return null;
            }

            $code = $vehicleType === 'large_vehicle' ? 'mobile-large-vehicle' : 'mobile-six-wheels';

            return isset($prices[$code]) ? [$prices[$code], $prices[$code]] : null;
        }

        return $this->rimRange($prices, $fulfilment.'-', $rimBand);
    }

    /** @param array<string, int> $prices @return array{int, int}|null */
    private function rimRange(array $prices, string $prefix, string $rimBand): ?array
    {
        $suffixes = $rimBand === 'unknown' ? ['r15', 'r16-r18', 'r19'] : [$rimBand];
        $values = collect($suffixes)
            ->map(fn (string $suffix) => $prices[$prefix.$suffix] ?? null)
            ->filter(fn ($value) => is_int($value))
            ->values();

        if ($values->count() !== count($suffixes)) {
            return null;
        }

        return [(int) $values->min(), (int) $values->max()];
    }

    /** @return list<string> */
    private function supportedCodes(): array
    {
        return [
            'workshop-r15', 'workshop-r16-r18', 'workshop-r19',
            'mobile-r15', 'mobile-r16-r18', 'mobile-r19', 'mobile-large-vehicle', 'mobile-six-wheels',
            'hotel-r15', 'hotel-r16-r18', 'hotel-r19',
            'hotel-workshop-r15', 'hotel-workshop-r16-r18', 'hotel-workshop-r19', 'hotel-large-vehicle', 'hotel-six-wheels', 'seasonal-wipers', 'seasonal-hubs',
        ];
    }
}
