<?php

namespace App\Modules\ServiceBooking;

final class OtherRates
{
    public static function version(?array $form, int $fee): string
    {
        // Forms loaded before estimate disclosure was introduced must be refreshed.
        $inputs = [$form, $fee];
        if (($form['type'] ?? null) === 'oil') {
            $inputs[] = 'oil-estimates-v1';
        }

        return hash('sha256', json_encode($inputs, JSON_THROW_ON_ERROR));
    }

    public static function formatMinor(int $minor): string
    {
        return number_format($minor / 100, $minor % 100 === 0 ? 0 : 2, ',', ' ');
    }

    // All arithmetic is in øre; round the whole oil line once, not each litre.
    public static function quote(array $form, int $fee, string $place, ?int $millilitres = null): array
    {
        $oil = $form['type'] === 'oil';
        $lines = [];
        if ($form['price'] !== null) {
            $lines[$oil ? 'work' : 'service'] = 100 * (int) $form['price'];
        }
        if ($oil) {
            $lines['filter'] = 100 * (int) $form['filter'];
            $rate = 100 * (int) $form['litre'];
            if ($millilitres > 0) {
                $lines['motor'] = intdiv($millilitres * $rate + 500, 1000);
            } else {
                $lines['per_litre'] = $rate;
            }
        }
        if ($place === 'mobile' && ! $form['includes_trip'] && $form['type'] !== 'unlock') {
            $lines['trip'] = 100 * $fee;
        }

        $total = $form['price'] === null || isset($lines['per_litre']) ? null : array_sum($lines);

        return ['lines_minor' => $lines, 'total_minor' => $total];
    }
}
