<?php

use App\Models\User;
use App\Modules\Commerce\Models\PublicServicePrice;
use App\Modules\Content\Enums\ServicePagePublicationStatus;
use App\Modules\Content\Enums\ServiceRequestFlow;
use App\Modules\Content\Models\HomepagePromotion;
use App\Modules\Content\Models\ServicePage;
use App\Modules\Outbox\Models\OutboxMessage;
use App\Modules\ServiceBooking\Models\ServiceRequest;
use App\Modules\ServiceBooking\SeasonalQuoteCalculator;
use App\Modules\ServiceBooking\ServiceRequestCreator;
use Database\Seeders\HotelLocationPriceSeeder;
use Database\Seeders\PublicServicePriceSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;

uses(RefreshDatabase::class);

test('storage prices use the visit location, honour unpublished rows and never guess commercial storage', function (): void {
    $calculator = app(SeasonalQuoteCalculator::class);
    $car = ['vehicle_type' => 'passenger', 'rim_band' => 'r16-r18', 'storage_plan' => 'new'];
    expect($calculator->calculate('mobile', [$car])['min_minor'])->toBe(155000)
        ->and($calculator->calculate('workshop', [$car])['min_minor'])->toBe(140000)
        ->and($calculator->calculate('workshop', [[...$car, 'rim_band' => 'unknown']]))
        ->toBe(['min_minor' => 125000, 'max_minor' => 155000, 'currency' => 'NOK'])
        ->and($calculator->calculate('mobile', [[...$car, 'vehicle_type' => 'large_vehicle']])['min_minor'])->toBe(180000);
    $this->get('/priser')->assertOk()->assertSeeInOrder(['price-category-mobile', 'price-category-workshop', 'price-category-hotel', 'price-hotel-workshop-r16-r18', 'Priser på andre tjenester']);
    PublicServicePrice::where('code', 'hotel-workshop-r16-r18')->update(['is_active' => false]);
    expect($calculator->calculate('workshop', [$car]))->toBeNull()
        ->and($calculator->calculate('mobile', [$car])['min_minor'])->toBe(155000);
});

test('location rollout preserves a manually changed rate on rerun', function (): void {
    $rate = PublicServicePrice::where('code', 'hotel-workshop-r15')->firstOrFail();
    $rate->update(['price_minor' => 71500]);
    $this->seed(HotelLocationPriceSeeder::class);
    expect($rate->fresh()->price_minor)->toBe(71500);
});

beforeEach(function (): void {
    $this->seed(PublicServicePriceSeeder::class);
    ServicePage::create([
        'slug' => 'custom-seasonal',
        'sort_order' => 1,
        'publication_status' => ServicePagePublicationStatus::Published,
        'request_flow' => ServiceRequestFlow::Seasonal,
        'title_nb' => 'Sesongskift',
        'title_ru' => 'Сезонная замена',
    ]);
});

test('seasonal quote adds a new hotel period for stored tyres and supports two cars', function (): void {
    $quote = app(SeasonalQuoteCalculator::class)->calculate('mobile', [
        ['vehicle_type' => 'passenger', 'rim_band' => 'r16-r18', 'storage_plan' => 'renew'],
        ['vehicle_type' => 'passenger', 'rim_band' => 'r19', 'storage_plan' => 'none'],
    ]);

    expect($quote)->toBe(['min_minor' => 220000, 'max_minor' => 220000, 'currency' => 'NOK']);

    $range = app(SeasonalQuoteCalculator::class)->calculate('workshop', [
        ['vehicle_type' => 'passenger', 'rim_band' => 'unknown', 'storage_plan' => 'none'],
    ]);
    expect($range)->toBe(['min_minor' => 55000, 'max_minor' => 65000, 'currency' => 'NOK']);
});

test('seasonal form exposes up to five cars with public hotel options and an opt-in rim field', function (string $prefix, string $checkboxLabel, string $storageNote): void {
    config()->set('storefront.ru_preview_enabled', true);

    $this->get($prefix.'/tjenester/custom-seasonal/foresporsel?fulfilment=mobile')
        ->assertOk()
        ->assertSee('name="address"', false)
        ->assertDontSee('name="district"', false)
        ->assertSee('name="car_count"', false)
        ->assertSee('name="vehicles[4][registration_number]"', false)
        ->assertSeeInOrder(['data-large', 'data-wheels', 'name="vehicles[0][storage_plan]"', 'value="new"', 'value="none"', 'data-stored'], false)
        ->assertDontSee('value="last"', false)
        ->assertSee('type="checkbox" name="vehicles[0][known]" value="yes" data-known', false)
        ->assertSee('type="hidden" name="vehicles[0][known]" value="no" data-known-no', false)
        ->assertSee($checkboxLabel)
        ->assertDontSee($storageNote)
        ->assertSee('data-seasonal-prices=', false)
        ->assertSee('data-seasonal-quote', false);
})->with([
    'Norwegian' => ['', 'Jeg vet hjulstørrelsen', 'Siste uttak gir ingen ny lagringsperiode.'],
    'Russian' => ['/ru', 'Я знаю диаметр колёс', 'При последней выдаче новый период не начисляется.'],
]);

test('seasonal checkbox payload requires a known rim, accepts no rim as a range, and preserves legacy LAST', function (): void {
    $url = '/tjenester/custom-seasonal/foresporsel';
    $payload = [
        'fulfilment' => 'mobile', 'address' => 'Example 1',
        'preferred_date' => now('Europe/Oslo')->addWeek()->nextWeekday()->toDateString(),
        'seasonal_time' => '12:00-17:00', 'name' => 'Example', 'phone' => '90000000', 'consent' => '1',
        'seasonal_version' => app(SeasonalQuoteCalculator::class)->tariffs()->signature(),
    ];
    $car = ['registration_number' => 'AB12345', 'vehicle_type' => 'passenger', 'storage_plan' => 'none'];

    $this->from($url)->post($url, [...$payload, 'vehicles' => [[...$car, 'known' => 'yes']]])
        ->assertRedirect($url)->assertSessionHasErrors('vehicles.0.rim_band');
    $this->get($url)->assertOk()->assertSee('data-known checked', false);

    $this->post($url, [...$payload, 'vehicles' => [[...$car, 'known' => 'no']]])
        ->assertSessionHasNoErrors()->assertRedirect();
    $request = ServiceRequest::sole();
    expect($request->vehicles[0]['rim_band'])->toBe('unknown')
        ->and($request->quote_min_minor)->toBe(65000)
        ->and($request->quote_max_minor)->toBe(75000);

    $this->post($url, [
        ...$payload, ...$car, 'car_count' => 1, 'vehicle' => 'Volvo', 'rim_band' => 'r16-r18', 'storage_plan' => 'last',
    ])->assertSessionHasNoErrors()->assertRedirect();
    $legacy = ServiceRequest::latest('id')->firstOrFail();
    expect($legacy->vehicles[0]['storage_plan'])->toBe('last')
        ->and($legacy->quote_min_minor)->toBe(70000)
        ->and($legacy->quote_max_minor)->toBe(70000);
});

test('seasonal request validates the second car and stores server calculated quote', function (): void {
    $base = [
        'fulfilment' => 'mobile',
        'preferred_date' => now('Europe/Oslo')->addWeek()->nextWeekday()->toDateString(),
        'seasonal_time' => '12:00-17:00',
        'seasonal_version' => app(SeasonalQuoteCalculator::class)->tariffs()->signature(),
        'car_count' => 2,
        'vehicle' => 'Tesla Model Y',
        'vehicle_type' => 'passenger',
        'rim_band' => 'r16-r18',
        'storage_plan' => 'renew',
        'registration_number' => 'EV12345',
        'name' => 'Buyer',
        'email' => 'buyer@example.test',
        'phone' => '90000000',
        'address' => 'Testvegen 1',
        'consent' => '1',
    ];

    $this->post('/tjenester/custom-seasonal/foresporsel', $base)
        ->assertSessionHasErrors(['vehicle_2', 'vehicle_type_2', 'rim_band_2', 'storage_plan_2']);

    $this->post('/tjenester/custom-seasonal/foresporsel', [
        ...$base,
        'vehicle_2' => 'Volvo XC60',
        'registration_number_2' => 'AB12345',
        'vehicle_type_2' => 'passenger',
        'rim_band_2' => 'r19',
        'storage_plan_2' => 'none',
    ])->assertRedirect();

    $stored = ServiceRequest::query()->latest('id')->firstOrFail();
    expect($stored->vehicles)->toHaveCount(2)
        ->and($stored->vehicles[0]['storage_plan'])->toBe('renew')
        ->and($stored->dekkhotell)->toBeTrue()
        ->and($stored->quote_min_minor)->toBe(220000)
        ->and($stored->quote_max_minor)->toBe(220000)
        ->and($stored->quote_currency)->toBe('NOK')
        ->and(OutboxMessage::query()->count())->toBe(1)
        ->and(OutboxMessage::query()->pluck('type')->all())->toContain('telegram.service_request_created')
        ->and(OutboxMessage::query()->pluck('type')->all())->not->toContain('notion.service_request_created')
        ->and(OutboxMessage::query()->firstOrFail()->getRawOriginal('payload_encrypted'))->not->toContain('buyer@example.test');

    $this->post('/tjenester/custom-seasonal/foresporsel', [
        ...$base,
        'car_count' => 1,
        'fulfilment' => 'workshop',
        'vehicle_type' => 'large_vehicle',
        'address' => null,
    ])->assertSessionHasErrors(['vehicle_type']);
});

test('seasonal public request accepts no email without weakening consent or external routing', function (): void {
    $operations = User::factory()->operations()->create();
    $payload = [
        'fulfilment' => 'workshop',
        'preferred_date' => now('Europe/Oslo')->addWeek()->nextWeekday()->toDateString(),
        'seasonal_time' => '12:00-17:00',
        'seasonal_version' => app(SeasonalQuoteCalculator::class)->tariffs()->signature(),
        'car_count' => 1,
        'vehicle' => 'Tesla Model Y',
        'vehicle_type' => 'passenger',
        'rim_band' => 'r19',
        'storage_plan' => 'none',
        'registration_number' => 'AB12345',
        'name' => 'Seasonal no email',
        'phone' => '92222222',
    ];

    $this->post('/tjenester/custom-seasonal/foresporsel', $payload)
        ->assertSessionHasErrors('consent');

    $this->post('/tjenester/custom-seasonal/foresporsel', [...$payload, 'consent' => '1'])
        ->assertSessionHasNoErrors()
        ->assertRedirect();

    $stored = ServiceRequest::query()->sole();
    expect($stored->email)->toBeNull()
        ->and($stored->consent_at)->not->toBeNull()
        ->and($stored->quote_min_minor)->toBe(65000)
        ->and(OutboxMessage::query()->pluck('type')->all())->toBe(['telegram.service_request_created'])
        ->and(OutboxMessage::query()->pluck('type')->all())->not->toContain('notion.service_request_created');

    $this->actingAs($operations)->get('/admin/service-requests?q=Seasonal+no+email')
        ->assertOk()
        ->assertSee($stored->reference)
        ->assertSee('Seasonal no email');
});

test('seasonal mobile stores individual extras and renewal, charges evening on labour and takes one discount', function (): void {
    $today = now('Europe/Oslo')->toDateString();
    $promo = HomepagePromotion::create([
        'content_key' => 'issue-46-offer-early-booking', 'publication_status' => 'published',
        'starts_on' => $today, 'ends_on' => $today, 'sort_order' => 1,
        'title_nb' => 'Test', 'title_ru' => 'Test', 'body_nb' => 'Test', 'body_ru' => 'Test',
        'short_body_nb' => 'Bestill dekkskift hjemme før 25. september.',
        'cta_label_nb' => 'Test', 'cta_label_ru' => 'Test', 'cta_url' => '/priser',
    ]);
    expect($promo->publicExcerpt('nb'))->toContain(now('Europe/Oslo')->format('d.m.Y'));
    $car = ['registration_number' => 'AB12345', 'known' => 'yes', 'rim_band' => 'r16-r18', 'storage_plan' => 'none', 'vehicle_type' => 'passenger'];
    $payload = [
        'fulfilment' => 'mobile', 'address' => 'Example 1', 'preferred_date' => now('Europe/Oslo')->addWeek()->nextWeekday()->toDateString(),
        'seasonal_time' => '17:00-20:00', 'name' => 'Example', 'phone' => '90000000', 'consent' => '1',
        'seasonal_version' => app(SeasonalQuoteCalculator::class)->tariffs()->signature(),
        'vehicles' => [$car, [...$car, 'registration_number' => 'AB12346', 'storage_plan' => 'new', 'stored' => '1', 'addons' => ['wipers', 'hubs']]],
    ];
    $url = '/tjenester/custom-seasonal/foresporsel';
    $this->post($url, [...$payload, 'vehicles' => [$car, $car]])->assertSessionHasErrors('vehicles.1.registration_number');
    $this->post($url, $payload)->assertSessionHasNoErrors()->assertRedirect();
    $request = ServiceRequest::sole();
    expect($request->vehicles[0])->not->toHaveKey('addons')
        ->and($request->vehicles[1]['storage_plan'])->toBe('renew')
        ->and($request->vehicles[1]['addons'])->toBe(['wipers', 'hubs'])
        ->and($request->quote_min_minor)->toBe(343000)
        ->and($request->booking_slot_key)->toBeNull();
    $this->get(route('storefront.requests.thanks', $request->reference))->assertSee('SMS')->assertSee('50 %');
    // No database edit: the deadline itself passes while the browser is open.
    $this->travelTo(now('Europe/Oslo')->addDay()->startOfDay()->addMinute());
    $this->post($url, $payload)->assertSessionHasErrors('seasonal_version');
    expect(ServiceRequest::count())->toBe(1);
    expect(app(SeasonalQuoteCalculator::class)->calculate('mobile', $request->vehicles, true)['min_minor'])->toBe(348000);

    $edited = $request->vehicles;
    unset($edited[1]['addons']); // Existing CRM form posts identity and warehouse fields.
    $edited[1]['storage_number'] = 'A-122';
    app(ServiceRequestCreator::class)->updateManual(
        $request,
        versionedServiceRequestPayload($request, ['service_slug' => $request->service_slug, 'vehicles' => $edited]),
        User::factory()->operations()->create(),
    );
    expect($request->refresh()->quote_min_minor)->toBe(343000)
        ->and($request->vehicles[1]['storage_number'])->toBe('A-122')
        ->and($request->vehicles[1]['addons'])->toBe(['wipers', 'hubs']);
});

test('large storage is a separate published seasonal tariff and mixed groups stay manual', function (): void {
    $car = ['vehicle_type' => 'six_wheels', 'rim_band' => 'unknown', 'storage_plan' => 'new'];
    $calc = app(SeasonalQuoteCalculator::class);
    expect($calc->calculate('mobile', [[...$car, 'storage_plan' => 'none']])['min_minor'])->toBe(120000)
        ->and($calc->calculate('mobile', [$car])['min_minor'])->toBe(255000)
        ->and($calc->calculate('mobile', [[...$car, 'storage_plan' => 'renew']])['min_minor'])->toBe(255000)
        ->and($calc->calculate('mobile', [[...$car, 'storage_plan' => 'last']])['min_minor'])->toBe(120000)
        ->and($calc->calculate('workshop', [$car]))->toBeNull();
    $this->get('/priser')->assertOk()->assertSee('price-hotel-large-vehicle', false)->assertSee('price-hotel-six-wheels', false)
        ->assertSee('1 350 kr');
    PublicServicePrice::where('code', 'hotel-six-wheels')->update(['is_active' => false]);
    expect($calc->calculate('mobile', [$car]))->toBeNull();
    PublicServicePrice::where('code', 'hotel-six-wheels')->update(['price_minor' => 110000, 'is_active' => true]);
    expect($calc->calculate('mobile', [$car])['min_minor'])->toBe(230000)
        ->and($calc->calculate('mobile', [$car, $car]))->toBeNull();
});

test('a stale or stripped browser tariff signature cannot save a changed rate without fresh review', function (): void {
    $url = '/tjenester/custom-seasonal/foresporsel';
    $version = function (string $html): string {
        expect(preg_match('/name="seasonal_version" value="([a-f0-9]{64})"/', $html, $matches))->toBe(1);

        return $matches[1];
    };
    $original = $version($this->get($url)->assertOk()->getContent());
    $payload = [
        'submission_token' => (string) Str::uuid(),
        'fulfilment' => 'mobile', 'address' => 'Example 1', 'preferred_date' => now('Europe/Oslo')->addWeek()->nextWeekday()->toDateString(),
        'seasonal_time' => '12:00-17:00', 'name' => 'Example', 'phone' => '90000000', 'consent' => '1',
        'vehicles' => [['registration_number' => 'AB12345', 'known' => 'yes', 'rim_band' => 'r16-r18', 'storage_plan' => 'none', 'vehicle_type' => 'passenger']],
    ];
    PublicServicePrice::where('code', 'mobile-r16-r18')->update(['price_minor' => 74500]);
    $this->from($url)->post($url, $payload)->assertSessionHasErrors('seasonal_version');
    $this->from($url)->post($url, [...$payload, 'seasonal_version' => $original])
        ->assertRedirect($url)->assertSessionHasErrors(['seasonal_version' => __('seasonal.changed')]);
    expect(ServiceRequest::count())->toBe(0)->and(OutboxMessage::count())->toBe(0);
    $this->assertDatabaseCount('service_request_submissions', 0);
    $review = $this->get($url)->assertOk()->assertSee(__('seasonal.changed'))->assertSee('AB12345')
        ->assertDontSee('name="consent" type="checkbox" value="1" checked', false);
    $fresh = $version($review->getContent());
    expect($fresh)->not->toBe($original);
    $accepted = [...$payload, 'seasonal_version' => $fresh];
    $response = $this->post($url, $accepted)->assertSessionHasNoErrors()->assertRedirect();
    PublicServicePrice::where('code', 'mobile-r16-r18')->update(['price_minor' => 80000]);
    $this->post($url, $accepted)->assertSessionHasNoErrors()->assertRedirect($response->headers->get('Location'));
    expect(ServiceRequest::sole()->quote_min_minor)->toBe(74500)->and(OutboxMessage::count())->toBe(1);
});
