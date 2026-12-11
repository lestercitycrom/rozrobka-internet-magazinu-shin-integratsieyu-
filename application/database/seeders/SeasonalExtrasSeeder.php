<?php

namespace Database\Seeders;

use App\Modules\Commerce\Models\PublicServicePrice;
use Illuminate\Database\Seeder;

final class SeasonalExtrasSeeder extends Seeder
{
    public function run(): void
    {
        foreach ([
            ['hotel-large-vehicle', 'Bobil / stor varebil, 4 hjul', 'Автодом / фургон, 4 колеса', 90000, true],
            ['hotel-six-wheels', 'Bobil / stor varebil, 6 hjul', 'Автодом / фургон, 6 колёс', 135000, true],
            ['seasonal-wipers', 'Nye vindusviskere', 'Новые дворники', 70000, false],
            ['seasonal-hubs', 'Rengjøring av hjulnav', 'Очистка ступиц', 35000, false],
        ] as $i => [$code, $nb, $ru, $amount, $hotel]) {
            PublicServicePrice::firstOrCreate(['code' => $code], [
                'category_code' => $hotel ? 'hotel' : 'seasonal-extras',
                'category_title_nb' => $hotel ? 'Dekkhotell per sesong' : 'Tillegg ved dekkskift',
                'category_title_ru' => $hotel ? 'Хранение колёс за сезон' : 'Дополнения к замене колёс',
                'title_nb' => $nb, 'title_ru' => $ru, 'currency' => 'NOK',
                'price_minor' => $amount, 'sort_order' => 370 + 10 * $i, 'is_active' => true,
            ]);
        }
    }
}
