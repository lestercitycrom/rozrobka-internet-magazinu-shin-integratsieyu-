<?php

use App\Models\User;
use App\Modules\Commerce\Models\PublicServicePrice;
use App\Modules\Outbox\Models\OutboxMessage;
use App\Modules\ServiceBooking\Models\ServiceRequest;
use App\Modules\ServiceBooking\ServiceRequestCreator;
use App\Modules\ServiceBooking\WheelLabourBooking;
use Database\Seeders\SeoServicePageSeeder;
use Database\Seeders\WheelLabourPriceSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    $this->withoutVite();
    $this->seed([SeoServicePageSeeder::class, WheelLabourPriceSeeder::class]);
});

test('the old booking URLs select a wheel service in both languages, and repair has a direct request link', function (): void {
    $this->get('/tjenester/omlegging-balansering/foresporsel')->assertOk()
        ->assertSee('data-testid="wheel-booking"', false)
        ->assertSee('Montering og balansering')
        ->assertSee('Demontering av dekk fra felg, montering av dekk på felg og balansering av hjul.')
        ->assertSee('Se vårt dekkutvalg')
        ->assertDontSee('name="preferred_window"', false);
    $this->get('/tjenester/omlegging-balansering/foresporsel?variant=balancing_only')->assertOk()
        ->assertSee('name="service_variant" value="balancing_only"', false);
    $repair = '/tjenester/dekkreparasjon/foresporsel';
    foreach (['/dekkreparasjon-tromso', '/tjenester'] as $path) {
        $this->get($path)->assertOk()->assertSee($repair);
    }
    $this->get($repair)->assertOk()->assertSee('data-testid="wheel-booking"', false)
        ->assertSee('Om dekket kan repareres, avhenger av skadens type, størrelse og plassering. Dette vurderes på verkstedet.')
        ->assertSee('Verkstedet bekrefter prisen. Du kan fortsatt sende inn bestillingen.');

    config(['storefront.ru_preview_enabled' => true]);
    $this->get('/ru'.$repair)->assertOk()->assertSee('Ремонт прокола')->assertSee('Фото повреждения');
});

test('mounting uses the trusted set rate and preserves its quote after an unrelated CRM change', function (): void {
    $token = $this->get('/tjenester/omlegging-balansering/foresporsel')->assertOk()->viewData('submissionToken');
    $body = wheelLabourPayload(WheelLabourBooking::MOUNTING, ['submission_token' => $token, 'diameter' => 14, 'quote_min_minor' => 1]);
    $receipt = $this->post('/tjenester/omlegging-balansering/foresporsel', $body)->assertSessionHasNoErrors()->assertRedirect()->getTargetUrl();
    $item = ServiceRequest::sole();
    expect($item->quote_min_minor)->toBe(156500)
        ->and($item->quote_max_minor)->toBe(156500)
        ->and($item->booking_slot_key)->toBeNull()
        ->and($item->registration_number)->toBe('AB12345')
        ->and($item->tire_size)->toBe('R14')
        ->and($item->wheel_count)->toBe(4);
    $this->get($receipt)->assertOk()->assertSee('Vi sender deg en SMS med bekreftelse og nøyaktig tidspunkt for oppmøte på verkstedet.');

    $this->post('/tjenester/omlegging-balansering/foresporsel', $body)->assertRedirect($receipt);
    expect(ServiceRequest::count())->toBe(1);
    expect(OutboxMessage::query()->where('aggregate_type', 'service_request')->count())->toBe(1);

    PublicServicePrice::query()->where('code', 'wheel-own-set-14')->update(['price_minor' => 161000]);
    $updated = app(ServiceRequestCreator::class)->updateManual($item, [
        'service_slug' => $item->service_slug,
        'preferred_date' => now('Europe/Oslo')->addDays(5)->toDateString(),
        'expected_version' => $item->operation_version,
        'command_id' => (string) Str::uuid(),
    ], User::factory()->operations()->create());
    expect($updated->quote_min_minor)->toBe(156500)
        ->and($updated->wheel_labour_details['position'])->toBe('on_car');
    expect(OutboxMessage::query()->where('aggregate_type', 'service_request')->sole()->payload_encrypted['quote_min_minor'])->toBe(156500);
});

test('Sunday wheel requests are rejected without spending the submission token', function () {
    $url = '/tjenester/omlegging-balansering/foresporsel?variant=balancing_only';
    $body = wheelLabourPayload(WheelLabourBooking::BALANCING, [
        'submission_token' => $this->get($url)->viewData('submissionToken'),
    ]);
    $day = now('Europe/Oslo')->next('Sunday');
    $this->post($url, ['preferred_date' => $day->toDateString()] + $body)
        ->assertSessionHasErrors(['preferred_date' => 'Stengt på søndager. Velg en annen dag.']);
    expect(ServiceRequest::count())->toBe(0);
    $this->post($url, ['preferred_date' => $day->addDay()->toDateString()] + $body)->assertSessionHasNoErrors();
    expect(ServiceRequest::count())->toBe(1);
});

test('one to four balancing wheels receive the same server quote in either position', function (string $position, int $count, int $expected): void {
    $url = '/tjenester/omlegging-balansering/foresporsel';
    $opened = $this->get($url.'?variant=balancing_only')->assertOk()->assertSee('200 kr per bestilling');
    expect($opened->viewData('formState')['quotes'][WheelLabourBooking::BALANCING][16][$count])->toBe($expected);
    $body = wheelLabourPayload(WheelLabourBooking::BALANCING, [
        'submission_token' => $opened->viewData('submissionToken'), 'diameter' => 16, 'wheel_count' => $count,
        'wheel_position' => $position, 'quote_min_minor' => 1,
    ]);
    $receipt = $this->post($url, $body)->assertSessionHasNoErrors()->assertRedirect()->getTargetUrl();
    $item = ServiceRequest::sole();
    expect($item->wheel_count)->toBe($count)
        ->and($item->quote_min_minor)->toBe($expected)->and($item->quote_max_minor)->toBe($expected)
        ->and($item->quote_currency)->toBe('NOK')->and($item->wheel_labour_details['position'])->toBe($position);
    expect(OutboxMessage::query()->where('aggregate_type', 'service_request')->sole()->payload_encrypted['quote_min_minor'])->toBe($expected);
    $this->get($receipt)->assertOk()->assertSee($position === 'loose'
        ? 'Du kan levere hjulene om morgenen på valgt dato' : 'Vi sender deg en SMS');
    $this->withSession(['service_request_scope' => 'another-session'])->get($receipt)->assertNotFound();
})->with(['on_car', 'loose'])->with([[1, 31000], [2, 42000], [3, 53000], [4, 64000]]);

test('balancing requires a valid quantity and falls back to manual assessment for unpublished rates', function (): void {
    $url = '/tjenester/omlegging-balansering/foresporsel';
    PublicServicePrice::where('code', 'wheel-balance-set-17')->update(['is_active' => false]);
    $token = $this->get($url.'?variant=balancing_only')->assertOk()->viewData('submissionToken');
    $body = wheelLabourPayload(WheelLabourBooking::BALANCING, ['submission_token' => $token]);
    $this->postJson($url, [...$body, 'wheel_count' => null])->assertUnprocessable()->assertJsonValidationErrors('wheel_count');
    $this->postJson($url, [...$body, 'wheel_count' => 5])->assertUnprocessable()->assertJsonValidationErrors('wheel_count');
    $this->post($url, [...$body, 'wheel_count' => 3])->assertSessionHasNoErrors()->assertRedirect();
    $item = ServiceRequest::sole();
    expect($item->wheel_count)->toBe(3)->and($item->quote_min_minor)->toBeNull()->and($item->quote_currency)->toBeNull();
});

test('operators can change a legacy balancing quantity without silently repricing historical bookings', function (): void {
    $item = ServiceRequest::create([
        'reference' => 'SR-LEGACY-WHEEL', 'locale' => 'nb', 'service_slug' => 'omlegging-balansering',
        'service_variant' => WheelLabourBooking::BALANCING, 'fulfilment' => 'workshop',
        'name' => 'Legacy', 'phone' => '90000000', 'status' => 'new',
        'tire_size' => '205/55 R16', 'wheel_count' => 4, 'quote_min_minor' => 64500, 'quote_max_minor' => 64500, 'quote_currency' => 'NOK',
    ]);
    $operator = User::factory()->operations()->create();
    $this->actingAs($operator)->get(route('admin.service-requests.edit', $item))->assertOk()->assertSee('data-wheel-count', false);
    $change = fn (array $fields) => $this->put(route('admin.service-requests.update', $item), [
        'expected_version' => $item->fresh()->operation_version, 'command_id' => (string) Str::uuid(),
        'service_slug' => $item->service_slug, 'fulfilment' => 'workshop', 'booking_mode' => 'manual', ...$fields,
    ]);
    $change(['name' => 'Legacy updated'])->assertSessionHasNoErrors()->assertRedirect();
    expect($item->fresh()->wheel_count)->toBe(4)->and($item->fresh()->quote_min_minor)->toBe(64500);
    $change(['wheel_count' => 5])->assertSessionHasErrors('wheel_count');
    $change(['wheel_count' => 1])->assertSessionHasNoErrors()->assertRedirect();
    expect($item->fresh()->wheel_count)->toBe(1)->and($item->fresh()->quote_min_minor)->toBe(31000);
});

test('repair photos are optional, validated, private and idempotent with operator-only download', function (): void {
    Storage::fake('local');
    Storage::fake('public');
    $url = '/tjenester/dekkreparasjon/foresporsel';
    $token = $this->get($url)->assertOk()->viewData('submissionToken');
    $body = wheelLabourPayload(WheelLabourBooking::REPAIR, ['submission_token' => $token, 'note' => 'Liten punktering']);
    $this->postJson($url, [...$body, 'damage_photo' => UploadedFile::fake()->createWithContent('a.jpg', 'Not an image')])
        ->assertUnprocessable()->assertJsonValidationErrors('damage_photo');
    $png = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+yRZkAAAAASUVORK5CYII=');
    $receipt = $this->post($url, [...$body, 'damage_photo' => UploadedFile::fake()->createWithContent('a.png', $png)])
        ->assertSessionHasNoErrors()->assertRedirect()->getTargetUrl();
    $item = ServiceRequest::sole();
    expect($item->wheel_count)->toBeNull()->and($item->quote_min_minor)->toBeNull();
    $privatePath = $item->wheel_labour_details['photo'];
    Storage::disk('local')->assertExists($privatePath);
    Storage::disk('public')->assertMissing($privatePath);
    $this->post($url, [...$body, 'damage_photo' => UploadedFile::fake()->createWithContent('b.png', $png)])->assertRedirect($receipt);
    expect(Storage::disk('local')->allFiles(WheelLabourBooking::PHOTO_DIRECTORY))->toBe([$privatePath]);
    $this->get($receipt)->assertOk()->assertDontSee($privatePath);

    $download = route('admin.service-requests.wheel-damage', $item);
    $this->get($download)->assertRedirect(route('admin.login'));
    $this->actingAs(User::factory()->editor()->create())->get($download)->assertForbidden();
    $this->actingAs(User::factory()->operations()->create())->get($download)->assertOk()->assertDownload();
    $this->get(route('admin.service-requests.show', $item))->assertOk()->assertSee($download)->assertSee('Hjulene sitter på bilen');
    expect(OutboxMessage::query()->firstOrFail()->payload_encrypted)->not->toHaveKey('photo');
});

test('admin sizes and locale-specific text constrain the form and server validation', function (): void {
    $settings = app(WheelLabourBooking::class)->settings();
    $repair = WheelLabourBooking::REPAIR;
    $settings[$repair]['diameters'] = [16, 18];
    $settings[$repair]['nb']['description'] = 'Ny norsk reparasjonstekst.';
    $settings[$repair]['ru']['note'] = 'Уточнение редактора.';

    $this->actingAs(User::factory()->owner()->create())->get(route('admin.wheel-labour-settings.edit'))->assertOk();
    $this->put(route('admin.wheel-labour-settings.update'), compact('settings'))->assertSessionHasNoErrors()->assertRedirect();

    $url = '/tjenester/dekkreparasjon/foresporsel';
    $token = $this->get($url)->assertOk()->assertSee('Ny norsk reparasjonstekst.')->assertDontSee('Уточнение редактора.')->viewData('submissionToken');
    config(['storefront.ru_preview_enabled' => true]);
    $this->get('/ru'.$url)->assertOk()->assertSee('Уточнение редактора.')->assertDontSee('Ny norsk reparasjonstekst.');
    $this->postJson($url, wheelLabourPayload($repair, ['submission_token' => $token, 'diameter' => 14, 'preferred_date' => null, 'registration_number' => null]))
        ->assertUnprocessable()->assertJsonValidationErrors(['diameter', 'preferred_date', 'registration_number']);
    $this->post($url, wheelLabourPayload($repair, ['submission_token' => $token, 'diameter' => 16]))->assertSessionHasNoErrors()->assertRedirect();
    expect(ServiceRequest::sole()->wheel_labour_details['photo'])->toBeNull();
});

test('changed displayed prices require a fresh review and completed retries retain the accepted quote', function (): void {
    $url = '/tjenester/omlegging-balansering/foresporsel';
    $opened = $this->get($url)->assertOk();
    expect($opened->viewData('formState')['quotes'][WheelLabourBooking::MOUNTING][14][4])->toBe(156500);
    $token = $opened->viewData('submissionToken');
    $payload = wheelLabourPayload(WheelLabourBooking::MOUNTING, ['submission_token' => $token, 'diameter' => 14, 'note' => 'Behold dette.']);
    PublicServicePrice::query()->where('code', 'wheel-own-set-14')->update(['price_minor' => 161000]);

    $this->from('/')->post($url, $payload)
        ->assertRedirect($url)
        ->assertSessionHasErrors(['quote_version' => __('wheel_labour.quote_changed')]);
    $this->assertDatabaseCount('service_requests', 0);
    $this->assertDatabaseCount('outbox_messages', 0);

    $refreshed = $this->get($url)->assertOk()->assertSee(__('wheel_labour.quote_changed'))->assertSee('Behold dette.')->assertSee('1 610 kr');
    $replacement = $refreshed->viewData('submissionToken');
    expect($replacement)->not->toBe($token);
    $this->postJson($url, $payload)->assertUnprocessable()->assertJsonValidationErrors('quote_version');

    $accepted = [...$payload, 'submission_token' => $replacement];
    $receipt = $this->post($url, $accepted)->assertSessionHasNoErrors()->assertRedirect()->getTargetUrl();
    PublicServicePrice::query()->where('code', 'wheel-own-set-14')->update(['price_minor' => 170000]);
    $this->post($url, $accepted)->assertRedirect($receipt);
    expect(ServiceRequest::sole()->quote_min_minor)->toBe(161000);
    $this->assertDatabaseCount('outbox_messages', 1);
});

test('unopened forms and changed size settings reject before storing a repair photo', function (): void {
    config(['storefront.ru_preview_enabled' => true]);
    Storage::fake('local');
    $url = '/ru/tjenester/dekkreparasjon/foresporsel';
    $payload = wheelLabourPayload(WheelLabourBooking::REPAIR);
    $message = trans('wheel_labour.quote_changed', locale: 'ru');
    $this->postJson($url, $payload)->assertUnprocessable()->assertJsonValidationErrors(['quote_version' => $message]);

    $token = $this->get($url)->assertOk()->viewData('submissionToken');
    $settings = app(WheelLabourBooking::class)->settings();
    $settings[WheelLabourBooking::REPAIR]['diameters'] = [14, 15];
    DB::table('wheel_labour_settings')->insert(['id' => 1, 'content' => json_encode($settings, JSON_THROW_ON_ERROR)]);
    $png = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+yRZkAAAAASUVORK5CYII=');
    $this->post($url, [...$payload, 'submission_token' => $token, 'damage_photo' => UploadedFile::fake()->createWithContent('a.png', $png)])
        ->assertRedirect($url)->assertSessionHasErrors(['quote_version' => $message]);
    expect(Storage::disk('local')->allFiles(WheelLabourBooking::PHOTO_DIRECTORY))->toBe([]);
    $refreshed = $this->get($url)->assertOk()->assertSee($message);
    expect($refreshed->viewData('activeSettings')['diameters'])->toBe([14, 15]);
    $this->assertDatabaseCount('service_requests', 0);
});

function wheelLabourPayload(string $variant, array $overrides = []): array
{
    return [
        'submission_token' => (string) Str::uuid(),
        'service_variant' => $variant,
        'diameter' => 17,
        'wheel_count' => 4,
        'wheel_position' => 'on_car',
        'name' => 'Test Person',
        'phone' => '91234567',
        'registration_number' => 'ab12345',
        'preferred_date' => now('Europe/Oslo')->addWeek()->nextWeekday()->toDateString(),
        'consent' => 1,
        ...$overrides,
    ];
}
