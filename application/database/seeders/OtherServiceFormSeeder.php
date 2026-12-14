<?php

namespace Database\Seeders;

use App\Modules\Content\Models\ServicePage;
use Illuminate\Database\Seeder;

class OtherServiceFormSeeder extends Seeder
{
    public function run(): void
    {
        ServicePage::firstOrCreate(['slug' => 'utelasing-bil'], [
            'publication_status' => 'published', 'sort_order' => 160,
            'title_nb' => 'Utelåsing – åpning av bil', 'title_ru' => 'Открытие автомобиля',
            'excerpt_nb' => __('other.unlock', [], 'nb'), 'excerpt_ru' => __('other.unlock', [], 'ru'),
        ]);
        foreach (['oljeskift' => 'oil', 'bilbatteri' => 'battery', 'bildiagnose' => 'diagnosis', 'lyspaerer-viskerblad' => 'lights', 'utelasing-bil' => 'unlock'] as $slug => $type) {
            $page = ServicePage::where('slug', $slug)->first();
            if (! $page || $page->other_form !== null) {
                continue;
            }
            $page->other_form = [
                'type' => $type, 'place' => $type === 'unlock' ? 'mobile' : 'both',
                'price' => match ($type) {
                    'oil' => 900,'diagnosis' => 1000,'unlock' => 2500,default => null
                },
                'filter' => 300, 'litre' => 450, 'includes_trip' => $type === 'unlock',
                'questions' => [],
                'name_nb' => __('other.names.'.$type, [], 'nb'), 'name_ru' => __('other.names.'.$type, [], 'ru'),
                'intro_nb' => __('other.'.$type, [], 'nb'), 'intro_ru' => __('other.'.$type, [], 'ru'),
            ];
            $page->save();
        }
    }
}
