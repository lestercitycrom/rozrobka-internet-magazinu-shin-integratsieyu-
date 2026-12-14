<?php

namespace Database\Seeders;

use App\Modules\Commerce\Models\PublicServicePrice;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

final class HotelLocationPriceSeeder extends Seeder
{
    public function run(): void
    {
        DB::transaction(function (): void {
            // The former shared band was reduced by the homepage campaign.
            // Restore only that known adjustment, never an editor's price.
            $old = PublicServicePrice::query()->where('code', 'hotel-r15')->lockForUpdate()->first();
            $history = $old?->customer_homepage_composition_manifest;
            if ($old?->price_minor === 70000 && $old->currency === 'NOK' && $old->manifest_hash
                && ($history['release'] ?? '') === 'issue-47-v1' && ($history['state'] ?? '') === 'applied'
                && ($history['changes']['price_minor'] ?? null) == ['original' => 75000, 'applied' => 70000]) {
                $old->update(['price_minor' => 75000, 'manifest_hash' => null]);
            }

            foreach ([
                ['r15', 'Til og med R15', 'До R15 включительно', 70000],
                ['r16-r18', 'R16–R18', 'R16–R18', 80000],
                ['r19', 'R19 eller større', 'R19 и больше', 90000],
            ] as $index => [$band, $nb, $ru, $amount]) {
                $source = PublicServicePrice::query()->where('code', 'hotel-'.$band)->first();
                if (! $source) {
                    continue;
                }
                PublicServicePrice::query()->firstOrCreate(['code' => 'hotel-workshop-'.$band], [
                    'category_code' => 'hotel', 'category_title_nb' => 'Dekkhotell per sesong',
                    'category_title_ru' => 'Хранение колёс за сезон',
                    'title_nb' => $nb, 'title_ru' => $ru, 'currency' => 'NOK',
                    'price_minor' => $amount, 'sort_order' => 340 + 10 * $index,
                    'is_active' => $source->is_active && $source->currency === 'NOK',
                ]);
            }
        });
    }
}
