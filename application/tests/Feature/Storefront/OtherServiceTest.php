<?php

use App\Modules\Content\Models\ServicePage;
use App\Modules\ServiceBooking\Models\ServiceRequest;
use App\Modules\Outbox\Models\OutboxMessage;
use App\Modules\ServiceBooking\OtherRates;
use Database\Seeders\OtherServiceFormSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Support\Str;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;

uses(RefreshDatabase::class);

test('garage copy upgrade keeps editorial additions and is reversible on populated pages', function () {
    $page = ServicePage::whereSlug('oljeskift')->firstOrFail();
    $nb = "Redigert intro\n\n## Oljeskift hjemme – når forholdene er egnet\n\nEgen tekst";
    $page->update(['body_nb' => $nb, 'body_ru' => 'Авторское описание']);
    $migration = require database_path('migrations/2026_12_10_190000_align_oil_garage_copy.php');
    $migration->up();
    expect($page->fresh()->body_nb)->toContain('Redigert intro', 'egen garasje', 'Egen tekst')
        ->and($page->fresh()->body_ru)->toBe('Авторское описание');
    $migration->down();
    expect($page->fresh()->body_nb)->toBe($nb);
});
beforeEach(function () {
    foreach (['oljeskift', 'bilbatteri', 'bildiagnose', 'lyspaerer-viskerblad'] as $slug) {
        ServicePage::create(['slug' => $slug, 'publication_status' => 'published', 'title_nb' => $slug, 'title_ru' => $slug, 'excerpt_nb' => 'intro', 'excerpt_ru' => 'intro', 'sort_order' => 1]);
    }
    $this->seed(OtherServiceFormSeeder::class);
    $this->payload = fn ($slug) => ['version' => OtherRates::version(ServicePage::whereSlug($slug)->first()->other_form, 500), 'submission_token' => Str::uuid()->toString(), 'name' => 'Test', 'phone' => '90000000', 'consent' => '1', 'registration_number' => 'TEST', 'preferred_date' => now('Europe/Oslo')->addWeek()->nextWeekday()->toDateString(), 'fulfilment' => 'mobile', 'address' => 'Test'];
});
test('manual oil assessment still observes the Sunday closure', function () {
    $data = ['preferred_date' => now('Europe/Oslo')->next('Sunday')->toDateString(), 'garage' => 'yes', 'oil_make' => 'manual'] + ($this->payload)('oljeskift');
    $this->post('/andre-tjenester/oljeskift', $data)
        ->assertSessionHasErrors(['preferred_date' => 'Stengt på søndager. Velg en annen dag.']);
    expect(ServiceRequest::count())->toBe(0);
});

test('other bookings validate conditional inputs, retain estimates, prevent duplicate submissions and allow missing oil volume', function () {
    $slug = 'oljeskift';
    $url = '/andre-tjenester/'.$slug;
    $this->get('/tjenester/oljeskift/foresporsel')->assertOk()->assertSee('Oljefilter');
    $data = ($this->payload)($slug);
    $this->post($url, $data + ['garage' => 'no'])->assertSessionHasErrors('garage');
    $data += ['garage' => 'yes', 'filters' => ['air'], 'total' => 1, 'oil_make' => 'manual'];
    $this->post($url, $data)->assertRedirect();
    $this->post($url, $data)->assertRedirect();
    $item = ServiceRequest::sole();
    expect($item->quote_min_minor)->toBeNull()->and($item->note)->toContain('luftfilter', '450 kr', '500 kr');
    $this->get(route('storefront.requests.thanks', $item->reference))->assertSee('Takk for bestillingen hos EasyTire!');
    $f = ServicePage::whereSlug($slug)->first()->other_form;
    expect(OtherRates::quote($f, 500, 'mobile', 5000)['total_minor'])->toBe(395000)->and(OtherRates::quote($f, 500, 'workshop', 5000)['total_minor'])->toBe(345000);
});

function syntheticOilVehicle(array $overrides = []): array
{
    return $overrides + ['id' => 'qa-1', 'make_id' => 17, 'make_name' => 'QA Motors', 'model_id' => 21,
        'model_name' => 'Example', 'type_name' => '1.6', 'year_start' => 2004, 'year_end' => 2007,
        'engine_code' => 'QA-16', 'power_kw' => 94, 'fuel' => 'Diesel', 'service_fill_ml' => 4255];
}

test('catalog limits dependent options and calculates a server-owned oil snapshot', function (?int $ml, string $place, ?int $total) {
    Http::preventStrayRequests();
    DB::table('oil_catalog_vehicles')->insert([
        syntheticOilVehicle(['service_fill_ml' => $ml]),
        syntheticOilVehicle(['id' => 'qa-2', 'model_id' => 22, 'model_name' => 'Other']),
        syntheticOilVehicle(['id' => 'qa-3', 'make_id' => 18, 'make_name' => 'Another make']),
    ]);
    $this->get('/tjenester/oljeskift/foresporsel')->assertOk()->assertSee('QA Motors')->assertDontSee('QA-16');
    $this->getJson('/booking/oil-catalog/17')->assertJsonCount(2);
    $options = $this->getJson('/booking/oil-catalog/17/21')->assertJsonCount(1)->json('0');
    expect($options['name'])->toContain('2004–2007', 'QA-16', '94 kW');
    $data = ['fulfilment' => $place, 'garage' => 'yes', 'oil_make' => '17', 'oil_model' => '21',
        'oil_vehicle' => $options['id'], 'oil_version' => $options['version'],
        'litres' => 1, 'service_fill_ml' => 1, 'total_minor' => 1, 'rate_per_litre_minor' => 1] + ($this->payload)('oljeskift');
    $this->post('/andre-tjenester/oljeskift', $data)->assertSessionHasNoErrors()->assertRedirect();
    $item = ServiceRequest::sole();
    $quote = $item->other_quote;
    expect($item->quote_min_minor)->toBe($total)->and($item->quote_max_minor)->toBe($total)
        ->and($quote['vehicle']['id'])->toBe('qa-1')->and($quote['vehicle']['service_fill_ml'])->toBe($ml)
        ->and($quote['rate_per_litre_minor'])->toBe(45000)->and($quote['total_minor'])->toBe($total);
    $message = OutboxMessage::where('type', 'telegram.service_request_created')->sole();
    expect($message->payload_encrypted['other_quote'])->toBe($quote)
        ->and($message->payload_encrypted)->not->toHaveKey('registration_number');
    DB::table('oil_catalog_vehicles')->where('id', 'qa-1')->delete();
    $this->post('/andre-tjenester/oljeskift', $data)->assertSessionHasNoErrors()
        ->assertRedirect(route('storefront.requests.thanks', $item->reference));
    expect(ServiceRequest::sole()->other_quote)->toBe($quote);
    Http::assertNothingSent();
})->with([[4255, 'mobile', 361475], [4255, 'workshop', 311475], [null, 'workshop', null]]);

test('an estimated oil quote is server priced, versioned and labelled in the stored snapshot', function (string $place, int $total) {
    Http::preventStrayRequests();
    $table = DB::table('oil_catalog_vehicles');
    $table->insert(syntheticOilVehicle(['service_fill_ml'=>null, 'estimated_fill_ml'=>5400]));
    $option = $this->getJson('/booking/oil-catalog/17/21')->json('0');
    expect($option['ml'])->toBeNull()->and($option['estimated_ml'])->toBe(5400);
    $data = ['fulfilment'=>$place, 'garage'=>'yes', 'oil_make'=>'17', 'oil_model'=>'21', 'oil_vehicle'=>'qa-1',
        'oil_version'=>$option['version'], 'estimated_fill_ml'=>1, 'service_fill_ml'=>1, 'total_minor'=>1] + ($this->payload)('oljeskift');
    $table->update(['estimated_fill_ml'=>null, 'service_fill_ml'=>5400]);
    $this->post('/andre-tjenester/oljeskift', $data)->assertSessionHasErrors('oil_vehicle');
    $table->update(['estimated_fill_ml'=>5400, 'service_fill_ml'=>null]);
    $this->post('/andre-tjenester/oljeskift', $data)->assertSessionHasNoErrors()->assertRedirect();
    $item = ServiceRequest::sole();
    expect($item->quote_min_minor)->toBe($total)->and($item->other_quote['total_minor'])->toBe($total)
        ->and($item->other_quote['vehicle']['estimated_fill_ml'])->toBe(5400)
        ->and($item->other_quote['vehicle']['service_fill_ml'])->toBeNull()
        ->and($item->note)->toContain('Anslått oljemengde: 5,4 l', 'Anslått pris inkl. mva.');
    $table->delete();
    $this->view('admin.requests.partials.oil-quote', ['request'=>$item])->assertSee('Anslått pris inkl. mva.');
    expect(OutboxMessage::where('type', 'telegram.service_request_created')->sole()->payload_encrypted['other_quote'])->toBe($item->other_quote);
    Http::assertNothingSent();
})->with([['workshop', 363000], ['mobile', 413000]]);

test('oil rejects incomplete, mixed, stale and contradictory selections before creating a request', function () {
    $this->withoutMiddleware(ThrottleRequests::class);
    DB::table('oil_catalog_vehicles')->insert(syntheticOilVehicle());
    $v = $this->getJson('/booking/oil-catalog/17/21')->json('0.version');
    $data = ['garage' => 'yes', 'oil_make' => '17', 'oil_model' => '21', 'oil_vehicle' => 'qa-1', 'oil_version' => $v] + ($this->payload)('oljeskift');
    $url = '/andre-tjenester/oljeskift';
    foreach (['oil_model' => '', 'oil_vehicle' => '', 'oil_make' => '', 'oil_version' => '', 'registration_number' => ''] as $k => $invalid) {
        $this->post($url, [$k => $invalid] + $data)->assertSessionHasErrors($k);
    }
    $this->post($url, ['oil_make' => 'manual'] + $data)->assertSessionHasErrors('oil_vehicle');
    $this->post($url, ['oil_model' => '22'] + $data)->assertSessionHasErrors('oil_vehicle');
    DB::table('oil_catalog_vehicles')->where('id', 'qa-1')->update(['service_fill_ml' => null]);
    $this->post($url, $data)->assertSessionHasErrors('oil_vehicle');
    DB::table('service_travel_fees')->where('id', 1)->update(['amount' => 501]);
    $this->post($url, $data)->assertSessionHasErrors('version');
    expect(ServiceRequest::count())->toBe(0);
});
test('other services enforce type, price, version and location', function () {
    $this->withoutMiddleware(ThrottleRequests::class);
    foreach (['bilbatteri', 'bildiagnose', 'lyspaerer-viskerblad', 'utelasing-bil'] as $slug) {
        $this->get("/tjenester/$slug/foresporsel")->assertOk();
        $data = ($this->payload)($slug);
        $url = "/andre-tjenester/$slug";
        if ($slug !== 'utelasing-bil') {
            $this->post($url, $data)->assertSessionHasErrors('detail');
        } else {
            $this->post($url, ['fulfilment' => 'workshop'] + $data)->assertSessionHasErrors('fulfilment');
        }
        $data += ['detail' => 'test'];
        $this->post($url, ['version' => 'obsolete'] + $data)->assertSessionHasErrors('version');
        $this->post($url, ['phone' => '12'] + $data)->assertSessionHasErrors('phone');
        $this->post($url, $data)->assertSessionHasNoErrors()->assertRedirect();
        expect(ServiceRequest::whereServiceSlug($slug)->sole()->quote_min_minor)->toBe(match ($slug) {
            'bildiagnose' => 150000,'utelasing-bil' => 250000,default => null
        });
    }
});
