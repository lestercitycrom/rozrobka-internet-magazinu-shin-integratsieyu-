<?php

use App\Modules\Content\Enums\ServicePagePublicationStatus;
use App\Modules\Content\Enums\ServiceRequestFlow;
use App\Modules\Content\Models\ServicePage;
use App\Modules\ServiceBooking\Enums\ServiceRequestStatus;
use App\Modules\ServiceBooking\Models\BookingBlackout;
use App\Modules\ServiceBooking\Models\BookingScheduleInterval;
use App\Modules\ServiceBooking\Models\ServiceRequest;
use Carbon\CarbonImmutable;
use Database\Seeders\StagingSeasonalScheduleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    CarbonImmutable::setTestNow(CarbonImmutable::parse('2026-08-12 06:00:00', 'Europe/Oslo'));
    ServicePage::query()->create([
        'slug' => 'calendar-seasonal',
        'sort_order' => 1,
        'publication_status' => ServicePagePublicationStatus::Published,
        'request_flow' => ServiceRequestFlow::Seasonal,
        'title_nb' => 'Sesongskift med kalender',
        'title_ru' => 'Сезонная замена по календарю',
    ]);
});

afterEach(fn () => CarbonImmutable::setTestNow());

function calendarDate(string $modifier = 'next monday'): CarbonImmutable
{
    return CarbonImmutable::parse($modifier, 'Europe/Oslo')->startOfDay();
}

function calendarInterval(CarbonImmutable $date, array $overrides = []): BookingScheduleInterval
{
    return BookingScheduleInterval::query()->create([
        'weekday' => $date->isoWeekday(),
        'location' => 'workshop',
        'start_time' => '09:00',
        'end_time' => '11:00',
        'slot_minutes' => 30,
        'capacity' => 1,
        'is_active' => true,
        ...$overrides,
    ]);
}

function calendarPayload(CarbonImmutable $date, array $overrides = []): array
{
    return [
        'seasonal_version' => app(\App\Modules\ServiceBooking\SeasonalQuoteCalculator::class)->tariffs()->signature(),
        'submission_token' => (string) Str::uuid(),
        'fulfilment' => 'workshop',
        'preferred_date' => $date->format('Y-m-d'),
        'preferred_window' => 'Ettermiddag',
        'car_count' => 1,
        'vehicle' => 'Volvo XC60',
        'registration_number' => 'AB12345',
        'vehicle_type' => 'passenger',
        'rim_band' => 'r16-r18',
        'storage_plan' => 'none',
        'name' => 'Calendar Buyer',
        'email' => 'calendar@example.test',
        'phone' => '90000000',
        'consent' => '1',
        ...$overrides,
    ];
}

test('seasonal Sundays stay closed for manual windows and configured slots, including direct posts', function (): void {
    $date = calendarDate('next sunday');
    $path = '/tjenester/calendar-seasonal/foresporsel';
    $availability = '/booking/availability?date='.$date->toDateString().'&fulfilment=';
    foreach (['mobile', 'workshop'] as $place) {
        $this->getJson($availability.$place.'&seasonal=1')->assertOk()->assertExactJson(['slots' => []]);
        $this->post($path, calendarPayload($date, [
            'fulfilment' => $place, 'address' => 'Example 1', 'seasonal_time' => '08:00-12:00',
        ]))->assertSessionHasErrors('preferred_date');
    }

    calendarInterval($date, ['location' => 'both', 'slot_minutes' => 20]);
    // Non-seasonal operations still use the editable calendar.
    $slot = $this->getJson($availability.'workshop')->assertOk()->assertJsonCount(6, 'slots')->json('slots.0.key');
    foreach (['mobile', 'workshop'] as $place) {
        $this->getJson($availability.$place.'&seasonal=1')->assertOk()->assertExactJson(['slots' => []]);
    }
    $this->post($path, calendarPayload($date, ['seasonal_time' => $slot]))->assertSessionHasErrors('preferred_date');
    $this->post($path, calendarPayload($date, [
        'fulfilment' => 'mobile', 'address' => 'Example 1', 'seasonal_time' => '09:00-11:00',
    ]))->assertSessionHasErrors('preferred_date');
    expect(ServiceRequest::count())->toBe(0);
});

test('availability follows weekday location and blackout ranges', function (): void {
    $date = calendarDate();
    calendarInterval($date);
    BookingBlackout::query()->create([
        'location' => 'workshop',
        'starts_at' => $date->setTime(9, 30)->utc(),
        'ends_at' => $date->setTime(10, 30)->utc(),
        'reason' => 'Intern test',
        'is_active' => true,
    ]);

    $response = $this->getJson('/booking/availability?date='.$date->format('Y-m-d').'&fulfilment=workshop')
        ->assertOk()
        ->assertJsonPath('configured', true)
        ->assertJsonCount(2, 'slots');

    expect($response->json('slots.*.label'))->toBe(['09:00–09:30', '10:30–11:00']);

    $this->getJson('/booking/availability?date='.$date->addDay()->format('Y-m-d').'&fulfilment=workshop')
        ->assertOk()->assertJsonPath('configured', true)->assertJsonCount(0, 'slots');
    $this->getJson('/booking/availability?date='.$date->format('Y-m-d').'&fulfilment=mobile')
        ->assertOk()->assertJsonPath('configured', false)->assertJsonCount(0, 'slots');
});

test('a claimed slot cannot exceed capacity and cancelling releases it', function (): void {
    $date = calendarDate();
    calendarInterval($date, ['slot_minutes' => 20]);
    $slot = $this->getJson('/booking/availability?date='.$date->format('Y-m-d').'&fulfilment=workshop')->json('slots.0');

    $this->post('/tjenester/calendar-seasonal/foresporsel', calendarPayload($date, [
        'seasonal_time' => $slot['key'],
        'preferred_window' => null,
    ]))->assertRedirect();

    $stored = ServiceRequest::query()->firstOrFail();
    expect($stored->booking_slot_key)->toBe($slot['key'])
        ->and($stored->booking_starts_at->utc()->format('Y-m-d H:i'))->toBe($date->setTime(9, 0)->utc()->format('Y-m-d H:i'))
        ->and($stored->preferred_window)->toBe('09:00–09:20');

    $this->post('/tjenester/calendar-seasonal/foresporsel', calendarPayload($date, [
        'seasonal_time' => $slot['key'],
        'preferred_window' => null,
    ]))->assertSessionHasErrors('booking_slot_key');
    expect(ServiceRequest::query()->count())->toBe(1);

    $this->get(route('storefront.requests.thanks', $stored->reference))->assertOk()->assertSee('Ringvegen 200')->assertSee('10–15')->assertSee('50 %');
    $stored->update(['status' => ServiceRequestStatus::Cancelled]);
    $this->getJson('/booking/availability?date='.$date->format('Y-m-d').'&fulfilment=workshop')
        ->assertOk()->assertJsonPath('slots.0.key', $slot['key']);
});

test('forged or omitted slots are rejected whenever that location has a configured calendar', function (): void {
    $date = calendarDate();
    calendarInterval($date);

    $this->post('/tjenester/calendar-seasonal/foresporsel', calendarPayload($date, [
        'seasonal_time' => null,
    ]))->assertSessionHasErrors('seasonal_time');

    $this->post('/tjenester/calendar-seasonal/foresporsel', calendarPayload($date, [
        'seasonal_time' => 'b1-999-'.$date->format('Ymd').'-0900',
        'preferred_window' => null,
    ]))->assertSessionHasErrors('booking_slot_key');

    expect(ServiceRequest::query()->count())->toBe(0);
});

test('without a configured calendar the request offers a structured unconfirmed period', function (): void {
    $date = calendarDate();

    $this->get('/tjenester/calendar-seasonal/foresporsel')
        ->assertOk()
        ->assertSee('name="seasonal_time"', false);

    $this->post('/tjenester/calendar-seasonal/foresporsel', calendarPayload($date, [
        'seasonal_time' => '12:00-15:00',
    ]))->assertSessionHasErrors('seasonal_time');

    $this->post('/tjenester/calendar-seasonal/foresporsel', calendarPayload($date, [
        'seasonal_time' => '12:00-17:00',
    ]))
        ->assertRedirect();
    expect(ServiceRequest::query()->firstOrFail()->booking_slot_key)->toBeNull()
        ->and(ServiceRequest::query()->firstOrFail()->preferred_window)->toBe('12:00–17:00');
});

test('the same submission token is idempotent and consumes capacity only once', function (): void {
    $date = calendarDate();
    calendarInterval($date, ['capacity' => 1, 'slot_minutes' => 20]);
    $slotKey = $this->getJson('/booking/availability?date='.$date->format('Y-m-d').'&fulfilment=workshop')->json('slots.0.key');
    $token = (string) Str::uuid();
    $payload = calendarPayload($date, ['submission_token' => $token, 'seasonal_time' => $slotKey, 'preferred_window' => null]);

    $first = $this->post('/tjenester/calendar-seasonal/foresporsel', $payload)->assertRedirect();
    $second = $this->post('/tjenester/calendar-seasonal/foresporsel', $payload)->assertRedirect();

    expect($second->headers->get('Location'))->toBe($first->headers->get('Location'))
        ->and(ServiceRequest::query()->count())->toBe(1)
        ->and(ServiceRequest::query()->firstOrFail()->submission_token)->toBe($token);
});

test('availability and manual fallback are translated in the Russian QA route', function (): void {
    config()->set('storefront.ru_preview_enabled', true);
    $date = calendarDate();
    calendarInterval($date);

    $this->get('/ru/tjenester/calendar-seasonal/foresporsel')
        ->assertOk()
        ->assertSee('Свободное время')
        ->assertSee('data-seasonal-availability', false);
    $this->getJson('/ru/booking/availability?date='.$date->format('Y-m-d').'&fulfilment=workshop')
        ->assertOk()->assertJsonPath('configured', true)->assertJsonCount(4, 'slots');
});

test('staging hours are editable, never reseeded over edits and closures cannot be bypassed', function (): void {
    $this->seed(StagingSeasonalScheduleSeeder::class);
    $date = calendarDate();
    $url = '/booking/availability?seasonal=1&date='.$date->toDateString().'&fulfilment=';
    $this->getJson($url.'workshop')->assertJsonCount(24, 'slots')->assertJsonPath('slots.12.label', '13:00–13:20');
    $this->getJson($url.'mobile')->assertJsonCount(3, 'slots')->assertJsonPath('slots.2.label', '17:00–20:00 · +20 % Kveldstillegg');
    BookingScheduleInterval::where('weekday', 1)->where('location', 'workshop')->update(['is_active' => false]);
    $this->seed(StagingSeasonalScheduleSeeder::class);
    expect(BookingScheduleInterval::count())->toBe(25);
    $this->getJson($url.'workshop')->assertJsonCount(0, 'slots');
    $this->post('/tjenester/calendar-seasonal/foresporsel', calendarPayload($date, ['seasonal_time' => '08:00-12:00']))
        ->assertSessionHasErrors('seasonal_time');
    BookingBlackout::create(['location' => 'mobile', 'is_active' => true, 'reason' => 'Closed',
        'starts_at' => $date->setTime(17, 0)->utc(), 'ends_at' => $date->setTime(20, 0)->utc()]);
    $this->getJson($url.'mobile')->assertJsonCount(2, 'slots');
    $this->post('/tjenester/calendar-seasonal/foresporsel', calendarPayload($date, [
        'fulfilment' => 'mobile', 'address' => 'Example 1', 'seasonal_time' => '17:00-20:00',
    ]))->assertSessionHasErrors('seasonal_time');
    expect(ServiceRequest::count())->toBe(0);
});

test('replacing workshop hours cannot reopen an overlapping appointment', function (): void {
    $date = calendarDate();
    $old = calendarInterval($date, ['slot_minutes' => 20]);
    $url = '/booking/availability?seasonal=1&fulfilment=workshop&date='.$date->toDateString();
    $slot = $this->getJson($url)->json('slots.0.key');
    $this->post('/tjenester/calendar-seasonal/foresporsel', calendarPayload($date, ['seasonal_time' => $slot]))->assertSessionHasNoErrors();
    $old->update(['is_active' => false]);
    $replacement = calendarInterval($date, ['start_time' => '09:10', 'slot_minutes' => 20]);
    $this->getJson($url)->assertJsonPath('slots.0.label', '09:30–09:50');
    $forged = 'b1-'.$replacement->id.'-'.$date->format('Ymd').'-0910';
    $this->post('/tjenester/calendar-seasonal/foresporsel', calendarPayload($date,['seasonal_time' => $forged]))->assertSessionHasErrors('booking_slot_key');
});
