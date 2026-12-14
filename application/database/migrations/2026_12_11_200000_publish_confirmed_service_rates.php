<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::transaction(function (): void {
            // Match only untouched pilot rows. Neither operator edits nor removed
            // rows should be replaced by the release defaults.
            $this->publish('wheel-own-one-21', 'wheel-labour', 'Medbrakte dekk · 1', 'Свои шины · 1', '21″', '21″', 508, 53400, 53400);
            foreach ([560, 600, 640, 700, 740, 790, 850, 890] as $index => $total) {
                $rim = 14 + $index;
                $this->publish("wheel-balance-set-$rim", 'wheel-labour', 'Kun balansering · 4', 'Балансировка · 4', $rim.'″', $rim.'″', 533 + $index, 100 * $total, 100 * $total);
            }
            $this->publish('hotel-large-vehicle', 'hotel', 'Dekkhotell per sesong', 'Хранение колёс за сезон', 'Bobil / stor varebil, 4 hjul', 'Автодом / фургон, 4 колеса', 370, 0, 90000);
            $this->publish('hotel-six-wheels', 'hotel', 'Dekkhotell per sesong', 'Хранение колёс за сезон', 'Bobil / stor varebil, 6 hjul', 'Автодом / фургон, 6 колёс', 380, 0, 135000);

            $page = DB::table('service_pages')->where('slug', 'lyspaerer-viskerblad')->lockForUpdate()->first(['id', 'other_form']);
            $saved = $page?->other_form;
            $form = is_string($saved) ? json_decode($saved, true, flags: JSON_THROW_ON_ERROR) : null;
            if (($form['type'] ?? null) !== 'lights') {
                return;
            }

            $copy = [
                'name_nb' => ['Skifte av lyspærer og lykter', 'Bytte av lyspærer, lykter og viskerblad'],
                'name_ru' => ['Замена ламп и фар', 'Замена ламп, фар и щёток стеклоочистителей'],
                'intro_nb' => ['Beskriv hvilken lyspære eller lykt som må byttes.', 'Beskriv hvilken lyspære, lykt eller hvilket viskerblad som må byttes. Du kan også bestille bare viskerblad.'],
                'intro_ru' => ['Укажите, какую лампу или фару нужно заменить.', 'Укажите, какую лампу, фару или щётку нужно заменить. Щётки стеклоочистителей можно заказать отдельно.'],
            ];
            $changed = false;
            foreach ($copy as $key => [$old, $new]) {
                if (($form[$key] ?? null) === $old) {
                    $form[$key] = $new;
                    $changed = true;
                }
            }
            if ($changed) {
                DB::table('service_pages')->where('id', $page->id)->update([
                    'other_form' => json_encode($form, JSON_THROW_ON_ERROR),
                    'updated_at' => now(),
                ]);
            }
        });
    }

    private function publish(string $code, string $category, string $categoryNb, string $categoryRu, string $nb, string $ru, int $order, int $before, int $after): void
    {
        DB::table('public_service_prices')->where([
            'code' => $code,
            'category_code' => $category,
            'category_title_nb' => $categoryNb,
            'category_title_ru' => $categoryRu,
            'title_nb' => $nb,
            'title_ru' => $ru,
            'sort_order' => $order,
            'currency' => 'NOK',
            'price_minor' => $before,
            'is_active' => false,
        ])->whereNull(['description_nb', 'description_ru', 'manifest_hash'])
            ->whereColumn('created_at', 'updated_at')
            ->update(['price_minor' => $after, 'is_active' => true, 'updated_at' => now()]);
    }

    public function down(): void
    {
        // Confirmed commercial rates and operator copy should not be unpublished
        // or reverted during an application rollback.
    }
};
