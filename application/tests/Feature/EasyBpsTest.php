<?php

use App\Models\User;
use App\Modules\Content\EasyBps;
use App\Modules\ServiceBooking\Models\ServiceRequest;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->withoutVite();
    $this->payload = [
        'token' => (string) Str::uuid(), 'version' => EasyBps::version(EasyBps::catalog()),
        'service' => 'polishing', 'package' => 'one', 'category' => 'car', 'coating' => 'wax',
        'name' => 'Test', 'phone' => '+47 91234567', 'registration' => 'AB12345',
        'date' => now('Europe/Oslo')->addWeek()->nextWeekday()->toDateString(), 'address' => 'Testveien 1', 'consent' => 1,
    ];
});

test('EasyBPS rejects a closed Sunday even when submitted directly', function () {
    $this->postJson('/easybps', ['date' => now('Europe/Oslo')->next('Sunday')->toDateString()] + $this->payload)
        ->assertUnprocessable()->assertJsonValidationErrors('date')
        ->assertJsonPath('errors.date.0', 'Stengt på søndager. Velg en annen dag.');
    expect(ServiceRequest::count())->toBe(0);
});

test('EasyBPS renders both languages and the full comparison', function () {
    config(['storefront.ru_preview_enabled' => true]);
    $this->get('/easybps')->assertOk()->assertSee('Sammenlign pakkene')->assertSee('Detaljrengjøring av seteskinner');
    $this->get('/ru/easybps')->assertOk()->assertSee('Сравнить пакеты');
});

test('EasyBPS records a server priced enquiry once without claiming a slot', function () {
    $body = $this->payload + ['total' => 1];
    $reference = $this->postJson('/easybps', $body)->assertOk()->json('reference');
    $this->withCredentials()->withCookie(config('session.cookie'), session()->getId());
    $this->postJson('/easybps', $body)->assertOk()->assertJson(['reference' => $reference]);
    $item = ServiceRequest::sole();
    expect($item->quote_min_minor)->toBe(500000)->and($item->quote_max_minor)->toBe(500000)
        ->and($item->booking_slot_key)->toBeNull()->and($item->email)->toBeNull()
        ->and(json_decode($item->easybps_details, true)['warranty'])->toBe('6 måneders garanti');
});

test('EasyBPS rejects mismatched package, address, consent and date', function () {
    foreach (['package' => 'dent', 'address' => '', 'consent' => 0, 'date' => '2020-01-01', 'coating' => 'invalid', 'phone' => 'wrong'] as $key => $value) {
        $this->postJson('/easybps', [$key => $value] + $this->payload)->assertUnprocessable()->assertJsonValidationErrors($key);
    }
    expect(ServiceRequest::count())->toBe(0);
});

test('missing SUV prices remain enquiries and changed rates require a fresh review', function () {
    $body = ['category' => 'suv', 'coating' => 'ceramic'] + $this->payload;
    $this->postJson('/easybps', $body)->assertOk();
    $old = ServiceRequest::sole();
    expect($old->quote_min_minor)->toBeNull()->and(json_decode($old->easybps_details, true)['extra'])->toBe(5500);
    $this->actingAs(User::factory()->editor()->create())->get('/admin/easybps')->assertOk();
    $catalog = EasyBps::catalog();
    $catalog['prices']['one']['suv'] = 6000;
    $this->put('/admin/easybps', $catalog + ['version' => $body['version']])->assertSessionHasNoErrors();
    $body['token'] = (string) Str::uuid();
    $this->postJson('/easybps', $body)->assertJsonValidationErrors('version');
    $body['version'] = EasyBps::version(EasyBps::catalog());
    $this->postJson('/easybps', $body)->assertOk();
    expect(ServiceRequest::latest('id')->first()->quote_min_minor)->toBe(1150000)->and($old->fresh()->quote_min_minor)->toBeNull();
});

test('damage images are validated and restricted to request operators', function () {
    Storage::fake('local');
    $body = ['service' => 'repair', 'package' => 'dent'] + Arr::except($this->payload, ['category', 'coating', 'address']);
    $this->postJson('/easybps', $body + ['photos' => [UploadedFile::fake()->createWithContent('bad.jpg', 'not an image')]])->assertJsonValidationErrors('photos.0');
    $png = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+yRZkAAAAASUVORK5CYII=');
    $this->postJson('/easybps', $body + ['photos' => [UploadedFile::fake()->createWithContent('a.png', $png), UploadedFile::fake()->createWithContent('b.png', $png)]])->assertOk();
    $item = ServiceRequest::sole();
    expect($item->quote_min_minor)->toBe(199000)->and($item->quote_max_minor)->toBeNull();
    $paths = json_decode($item->easybps_details, true)['photos'];
    expect($paths)->toHaveCount(2);
    Storage::disk('local')->assertExists($paths);
    $url = route('admin.easybps.photo', [$item, 1]);
    $this->get($url)->assertRedirect();
    $this->actingAs(User::factory()->editor()->create())->get($url)->assertForbidden();
    $this->actingAs(User::factory()->operations()->create())->get('/admin/easybps')->assertForbidden();
    $this->get('/admin/service-requests/'.$item->id)->assertOk()->assertSee($url);
    $this->get('/admin/service-requests?service=easybps')->assertOk()->assertSee($item->reference);
    $this->get($url)->assertOk()->assertDownload();
    $this->get(route('admin.easybps.photo',[$item, 2]))->assertNotFound();
});

test('interior extras and pickup follow the same editor settings in both languages', function () {
    config(['storefront.ru_preview_enabled' => true]);
    $body = ['service' => 'interior', 'package' => 'basic'] + Arr::except($this->payload, ['address', 'coating']);
    $this->postJson('/easybps', $body + ['address' => 'Unexpected'])->assertJsonValidationErrors('address');
    $this->postJson('/easybps', $body + ['coating' => 'wax'])->assertJsonValidationErrors('coating');
    $this->postJson('/easybps', $body)->assertOk();
    expect(ServiceRequest::sole()->quote_min_minor)->toBe(119000);
    $this->actingAs(User::factory()->editor()->create());
    $catalog = EasyBps::catalog();
    $catalog['pickup']['basic'] = true;
    $catalog['ru']['basic'] = 'Базовая уборка';
    $this->put('/admin/easybps', $catalog + ['version' => $body['version']])->assertSessionHasNoErrors();
    $this->get('/ru/easybps')->assertSee('Базовая уборка');
    $body['version'] = EasyBps::version(EasyBps::catalog());
    $body['token'] = (string) Str::uuid();
    $this->postJson('/ru/easybps', $body)->assertJsonValidationErrors('address');
    $this->postJson('/ru/easybps', $body + ['address' => 'Testveien 2'])->assertOk();
    expect(ServiceRequest::latest('id')->first()->locale)->toBe('ru');
});
