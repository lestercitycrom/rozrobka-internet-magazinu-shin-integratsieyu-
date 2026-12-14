<?php

namespace App\Modules\ServiceBooking;

use Illuminate\Support\Facades\DB;

final class WheelLabourBooking
{
    public const MOUNTING = 'mounting_balancing';

    public const BALANCING = 'balancing_only';

    public const REPAIR = 'puncture_repair';

    public const SLUGS = ['omlegging-balansering', 'dekkreparasjon'];

    public const VARIANTS = [
        self::MOUNTING => 'omlegging-balansering',
        self::BALANCING => 'omlegging-balansering',
        self::REPAIR => 'dekkreparasjon',
    ];

    public const POSITIONS = ['on_car', 'loose'];

    public const LOCALES = ['nb', 'ru'];

    public const PHOTO_DIRECTORY = 'wheel-labour-damage';

    public function settings(): array
    {
        $saved = DB::table('wheel_labour_settings')->where('id', 1)->value('content');
        $saved = is_string($saved) ? json_decode($saved, true, flags: JSON_THROW_ON_ERROR) : [];
        $settings = [];

        foreach (self::VARIANTS as $variant => $slug) {
            $settings[$variant] = [
                'diameters' => $saved[$variant]['diameters'] ?? range(14, 21),
            ];
            foreach (self::LOCALES as $locale) {
                foreach (['description', 'note'] as $field) {
                    $settings[$variant][$locale][$field] = $saved[$variant][$locale][$field]
                        ?? trans("wheel_labour.defaults.{$variant}.{$field}", locale: $locale);
                }
            }
        }

        return $settings;
    }

    public static function diameterFromStoredSize(mixed $size): ?int
    {
        return is_string($size) && preg_match('/^(?:\d{3}\/\d{2}\s*)?R(1[4-9]|2[01])$/Di', trim($size), $matches)
            ? (int) $matches[1]
            : null;
    }
}
