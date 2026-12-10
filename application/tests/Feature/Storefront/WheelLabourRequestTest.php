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
    $body = wheelLabourPayload(WheelLabourBooking::MOUNTING, ['diameter' => 14, 'quote_min_minor' => 1]);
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
});

test('unsettled balancing is fixed at four wheels with a manual quote, not zero', function (): void {
    $body = wheelLabourPayload(WheelLabourBooking::BALANCING, ['wheel_count' => 2, 'wheel_position' => 'loose']);
    $receipt = $this->post('/tjenester/omlegging-balansering/foresporsel', $body)->assertSessionHasNoErrors()->assertRedirect()->getTargetUrl();
    $item = ServiceRequest::sole();
    expect($item->wheel_count)->toBe(4)->and($item->quote_min_minor)->toBeNull()->and($item->quote_currency)->toBeNull();
    $this->get($receipt)->assertOk()->assertSee('Du kan levere hjulene om morgenen på valgt dato');
    $this->withSession(['service_request_scope' => 'another-session'])->get($receipt)->assertNotFound();
});

test('repair photos are optional, validated, private and idempotent with operator-only download', function (): void {
    Storage::fake('local');
    Storage::fake('public');
    $url = '/tjenester/dekkreparasjon/foresporsel';
    $body = wheelLabourPayload(WheelLabourBooking::REPAIR, ['note' => 'Liten punktering']);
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
    $this->get($url)->assertOk()->assertSee('Ny norsk reparasjonstekst.')->assertDontSee('Уточнение редактора.');
    config(['storefront.ru_preview_enabled' => true]);
    $this->get('/ru'.$url)->assertOk()->assertSee('Уточнение редактора.')->assertDontSee('Ny norsk reparasjonstekst.');
    $this->postJson($url, wheelLabourPayload($repair, ['diameter' => 14, 'preferred_date' => null, 'registration_number' => null]))
        ->assertUnprocessable()->assertJsonValidationErrors(['diameter', 'preferred_date', 'registration_number']);
    $this->post($url, wheelLabourPayload($repair, ['diameter' => 16]))->assertSessionHasNoErrors()->assertRedirect();
    expect(ServiceRequest::sole()->wheel_labour_details['photo'])->toBeNull();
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
        'preferred_date' => now('Europe/Oslo')->addDays(3)->toDateString(),
        'consent' => 1,
        ...$overrides,
    ];
}
