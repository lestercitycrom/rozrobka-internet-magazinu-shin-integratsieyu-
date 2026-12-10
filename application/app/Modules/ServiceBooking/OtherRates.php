<?php

namespace App\Modules\ServiceBooking;

final class OtherRates
{
    public static function version(?array $form, int $fee): string
    {
        return hash('sha256', json_encode([$form, $fee], JSON_THROW_ON_ERROR));
    }

    // Amounts in whole NOK. An unknown oil volume must never become zero litres.
    public static function quote(array $form, int $fee, string $place, ?float $litres = null): array
    {
        $oil = $form['type'] === 'oil';
        $lines = [];
        if ($form['price'] !== null) {
            $lines[$oil ? 'work' : 'service'] = (int) $form['price'];
        }
        if ($oil) {
            $lines['filter'] = (int) $form['filter'];
            if ($litres > 0) {
                $lines['motor'] = (int) round($litres * $form['litre']);
            } else {
                $lines['per_litre'] = (int) $form['litre'];
            }
        }
        if ($place === 'mobile' && ! $form['includes_trip']) {
            $lines['trip'] = $fee;
        }

        return ['lines' => $lines, 'total' => $form['price'] === null || isset($lines['per_litre']) ? null : array_sum($lines)];
    }
}
