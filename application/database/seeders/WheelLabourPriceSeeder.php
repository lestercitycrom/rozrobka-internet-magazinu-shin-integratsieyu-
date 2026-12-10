<?php

namespace Database\Seeders;

use App\Modules\Commerce\Models\PublicServicePrice;
use Illuminate\Database\Seeder;

final class WheelLabourPriceSeeder extends Seeder
{
    public function run(): void
    {
        // Keep the quoted set amounts, including the supplier's rounding.
        // Conflicting single R21 and balancing prices remain unpublished.
        $groups = [
            'own-one' => ['Medbrakte dekk · 1', 'Свои шины · 1', [391, 409, 422, 439, 450, 467, 505, 534]],
            'own-set' => ['Medbrakte dekk · 4', 'Свои шины · 4', [1565, 1635, 1688, 1756, 1800, 1868, 2020, 2135]],
            'shop-one' => ['Kjøpt hos oss · 1', 'Куплены здесь · 1', [313, 327, 338, 351, 360, 374, 404, 427]],
            'shop-set' => ['Kjøpt hos oss · 4', 'Куплены здесь · 4', [1252, 1308, 1352, 1404, 1440, 1496, 1616, 1708]],
            'balance-set' => ['Kun balansering · 4', 'Балансировка · 4', [560, 600, 640, 700, 740, 790, 850, 890]],
        ];
        $order = 500;
        foreach ($groups as $key => [$nb,$ru,$prices]) {
            foreach ($prices as $offset => $amount) {
                $size = 14 + $offset;
                PublicServicePrice::firstOrCreate(['code' => "wheel-$key-$size"], [
                    'category_code' => 'wheel-labour',
                    'category_title_nb' => $nb, 'category_title_ru' => $ru,
                    'title_nb' => $size.'″', 'title_ru' => $size.'″',
                    'price_minor' => 100 * $amount, 'currency' => 'NOK',
                    'is_active' => $key !== 'balance-set' && ! ($key === 'own-one' && $size === 21),
                    'sort_order' => ++$order,
                ]);
            }
        }
    }
}
