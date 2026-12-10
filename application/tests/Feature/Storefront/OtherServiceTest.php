<?php

use App\Modules\Content\Models\ServicePage;
use App\Modules\ServiceBooking\Models\ServiceRequest;
use App\Modules\ServiceBooking\OtherRates;
use Database\Seeders\OtherServiceFormSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Support\Str;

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
    $this->payload = fn ($slug) => ['version' => OtherRates::version(ServicePage::whereSlug($slug)->first()->other_form, 500), 'submission_token' => Str::uuid()->toString(), 'name' => 'Test', 'phone' => '90000000', 'consent' => '1', 'registration_number' => 'TEST', 'preferred_date' => now()->addDays(2)->toDateString(), 'fulfilment' => 'mobile', 'address' => 'Test'];
});
test('other bookings validate conditional inputs, retain estimates, prevent duplicate submissions and allow missing oil volume', function () {
    $slug = 'oljeskift';
    $url = '/andre-tjenester/'.$slug;
    $this->get('/tjenester/oljeskift/foresporsel')->assertOk()->assertSee('Oljefilter');
    $data = ($this->payload)($slug);
    $this->post($url, $data + ['garage' => 'no'])->assertSessionHasErrors('garage');
    $data += ['garage' => 'yes', 'filters' => ['air'], 'total' => 1];
    $this->post($url, $data)->assertRedirect();
    $this->post($url, $data)->assertRedirect();
    $item = ServiceRequest::sole();
    expect($item->quote_min_minor)->toBeNull()->and($item->note)->toContain('luftfilter', '450 kr', '500 kr');
    $this->get(route('storefront.requests.thanks', $item->reference))->assertSee('Takk for bestillingen hos EasyTire!');
    $f = ServicePage::whereSlug($slug)->first()->other_form;
    expect(OtherRates::quote($f, 500, 'mobile', 5)['total'])->toBe(3950)->and(OtherRates::quote($f, 500, 'workshop', 5)['total'])->toBe(3450);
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
