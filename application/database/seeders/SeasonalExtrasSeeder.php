<?php

namespace Database\Seeders;

use App\Modules\Commerce\Models\PublicServicePrice;
use Illuminate\Database\Seeder;

final class SeasonalExtrasSeeder extends Seeder
{
    public function run(): void
    {
        foreach ([
            ['hotel-large-vehicle', 'Bobil / stor varebil, 4 hjul', 'Автодом / фургон, 4 колеса', null],
            ['hotel-six-wheels', 'Bobil / stor varebil, 6 hjul', 'Автодом / фургон, 6 колёс', null],
            ['seasonal-wipers', 'Nye vindusviskere', 'Новые дворники', 70000],
            ['seasonal-hubs', 'Rengjøring av hjulnav', 'Очистка ступиц', 35000],
        ] as $i => [$code,$nb,$ru,$amount]) {
            PublicServicePrice::firstOrCreate(['code' => $code], [
                'category_code' => $amount ? 'seasonal-extras' : 'hotel',
                'category_title_nb' => $amount ? 'Tillegg ved dekkskift' : 'Dekkhotell per sesong',
                'category_title_ru' => $amount ? 'Дополнения к замене колёс' : 'Хранение колёс за сезон',
                'title_nb' => $nb, 'title_ru' => $ru, 'currency' => 'NOK',
                'price_minor' => $amount ?? 0, 'sort_order' => 370 + 10 * $i, 'is_active' => $amount !== null,
            ]);
        }
    }
}
