<?php

use App\Modules\Commerce\Models\PublicServicePrice;
use App\Modules\Content\Models\ServicePage;
use App\Modules\ServiceBooking\Models\ServiceRequest;
use Database\Seeders\OtherServiceFormSeeder;
use Database\Seeders\SeasonalExtrasSeeder;
use Database\Seeders\SeoServicePageSeeder;
use Database\Seeders\WheelLabourPriceSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;

uses(RefreshDatabase::class);

test('confirmed rates upgrade matching pilot data without restoring deleted rows or overwriting operator edits', function (): void {
    $this->seed([SeoServicePageSeeder::class, WheelLabourPriceSeeder::class, SeasonalExtrasSeeder::class, OtherServiceFormSeeder::class]);
    $rows = DB::table('public_service_prices');
    (clone $rows)->where('category_code', 'wheel-labour')->where('code', 'like', 'wheel-balance-set-%')->update(['is_active' => false]);
    (clone $rows)->where('code', 'wheel-own-one-21')->update(['is_active' => false]);
    (clone $rows)->whereIn('code', ['hotel-large-vehicle', 'hotel-six-wheels'])->update(['is_active' => false, 'price_minor' => 0]);

    (clone $rows)->where('code', 'wheel-balance-set-15')->update(['updated_at' => now()->addSecond()]);
    (clone $rows)->where('code', 'wheel-balance-set-17')->update(['price_minor' => 73500]);
    (clone $rows)->where('code', 'wheel-balance-set-18')->update(['title_nb' => 'Operatørvalgt tekst']);
    (clone $rows)->where('code', 'wheel-balance-set-20')->delete();
    (clone $rows)->where('code', 'hotel-six-wheels')->update(['price_minor' => 142500, 'is_active' => true]);
    $page = ServicePage::whereSlug('lyspaerer-viskerblad')->firstOrFail();
    $page->other_form = array_replace($page->other_form, [
        'name_nb' => 'Skifte av lyspærer og lykter', 'name_ru' => 'Название оператора',
        'intro_nb' => 'Beskriv hvilken lyspære eller lykt som må byttes.', 'intro_ru' => 'Укажите, какую лампу или фару нужно заменить.',
        'price' => 455, 'place' => 'workshop', 'questions' => [['nb' => 'Redigert spørsmål', 'ru' => 'Редактированный вопрос']],
    ]);
    $page->save();

    $booking = ServiceRequest::create([
        'reference' => 'SR-TEST-RATE-MIGRATION', 'locale' => 'nb', 'service_slug' => 'omlegging-balansering',
        'fulfilment' => 'workshop', 'name' => 'Example', 'phone' => '90000000', 'status' => 'new',
        'service_variant' => 'balancing_only', 'tire_size' => 'R16', 'wheel_count' => 4,
        'quote_min_minor' => 65000, 'quote_max_minor' => 65000, 'quote_currency' => 'NOK',
    ]);

    $migration = require database_path('migrations/2026_12_11_200000_publish_confirmed_service_rates.php');
    $migration->up();
    $after = $rows->orderBy('id')->get()->toArray();
    $migration->up();
    expect(DB::table('public_service_prices')->orderBy('id')->get()->toArray())->toEqual($after);

    $published = PublicServicePrice::query()->published()->pluck('price_minor', 'code')->all();
    expect($published)->toHaveKeys(['wheel-own-one-21', 'wheel-balance-set-16', 'hotel-large-vehicle', 'hotel-six-wheels']);
    foreach (['wheel-balance-set-15', 'wheel-balance-set-17', 'wheel-balance-set-18', 'wheel-balance-set-20'] as $code) {
        expect($published)->not->toHaveKey($code);
    }
    expect($published['wheel-own-one-21'])->toBe(53400)->and($published['wheel-balance-set-16'])->toBe(64000)
        ->and($published['hotel-large-vehicle'])->toBe(90000)->and($published['hotel-six-wheels'])->toBe(142500)
        ->and(PublicServicePrice::where('code', 'wheel-balance-set-17')->value('price_minor'))->toBe(73500)
        ->and(PublicServicePrice::where('code', 'wheel-balance-set-20')->exists())->toBeFalse()
        ->and($booking->fresh()->quote_min_minor)->toBe(65000);

    $form = $page->fresh()->other_form;
    expect($form['name_nb'])->toBe(trans('other.names.lights', locale: 'nb'))
        ->and($form['name_ru'])->toBe('Название оператора')
        ->and($form['intro_nb'])->toBe(trans('other.lights', locale: 'nb'))
        ->and($form['intro_ru'])->toBe(trans('other.lights', locale: 'ru'))
        ->and($form['price'])->toBe(455)->and($form['place'])->toBe('workshop')
        ->and($form['questions'])->toBe([['nb' => 'Redigert spørsmål', 'ru' => 'Редактированный вопрос']]);
});
