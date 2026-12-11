<?php

namespace App\Modules\ServiceBooking;

use App\Modules\Commerce\Models\PublicServicePrice;
use Illuminate\Support\Collection;

final class WheelLabourRates
{
    public const BALANCING_FEE_MINOR = 20000;

    public function matrix(?Collection $published = null): array
    {
        $published ??= PublicServicePrice::query()->published()->where('category_code', 'wheel-labour')->get();
        $matrix = [];
        foreach ($published as $rate) {
            if (preg_match('/^wheel-(own-one|own-set|shop-one|shop-set|balance-set)-([1-9][0-9])$/D', $rate->code, $matches)) {
                $matrix[(int) $matches[2]][$matches[1]] = $rate->price_minor;
            }
        }
        ksort($matrix);

        return $matrix;
    }

    /** A missing rate is not a free service. Store purchases are quoted in the shop, not self-certified. */
    public function amount(array $matrix, string $variant, int $diameter, int $count): ?int
    {
        if ($count < 1 || $count > 4) {
            return null;
        }
        $band = $matrix[$diameter] ?? [];
        if ($variant === WheelLabourBooking::BALANCING) {
            $set = $band['balance-set'] ?? null;
            if ($set === null || $count === 4) {
                return $set;
            }
            if ($set < self::BALANCING_FEE_MINOR) {
                return null;
            }

            // The published four-wheel total includes one fee. Prorate only
            // labour and round the final amount to the nearest øre.
            $labour = $set - self::BALANCING_FEE_MINOR;

            return self::BALANCING_FEE_MINOR + intdiv($labour * $count + 2, 4);
        }
        if ($variant !== WheelLabourBooking::MOUNTING) {
            return null;
        }
        if ($count === 4) {
            return $band['own-set'] ?? null;
        }

        return isset($band['own-one']) ? $count * $band['own-one'] : null;
    }
}
