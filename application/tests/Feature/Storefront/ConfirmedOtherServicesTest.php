<?php

use App\Modules\Content\Models\ServicePage;
use App\Modules\ServiceBooking\Models\ServiceRequest;
use App\Modules\ServiceBooking\OtherRates;
use Database\Seeders\OtherServiceFormSeeder;
use Database\Seeders\SeoServicePageSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    $this->withoutVite();
    $this->seed([SeoServicePageSeeder::class, OtherServiceFormSeeder::class]);
    config(['storefront.ru_preview_enabled' => true]);
});

test('a standalone wiper request uses the bilingual lights form and does not add the seasonal wiper rate', function (): void {
    $slug = 'lyspaerer-viskerblad';
    $url = '/tjenester/'.$slug.'/foresporsel';
    $this->get('/tjenester')->assertOk()->assertSee('Bytte av lyspærer, lykter og viskerblad');
    $this->get('/ru/tjenester')->assertOk()->assertSee('Замена ламп, фар и дворников');
    $this->get('/bytte-lyspaerer-viskerblad-tromso')->assertOk()->assertSee($url)->assertSee('Kan dere bytte viskerblad hjemme?');
    $shown = $this->get('/ru'.$url)->assertOk()->assertSee('Замена ламп, фар и щёток стеклоочистителей')
        ->assertSee('Щётки стеклоочистителей можно заказать отдельно.');
    $this->post('/ru/andre-tjenester/'.$slug, [
        ...confirmedOtherServicePayload($shown->viewData('version')), 'fulfilment' => 'workshop', 'detail' => 'Только передние дворники',
    ])->assertSessionHasNoErrors()->assertRedirect();
    $stored = ServiceRequest::sole();
    expect($stored->quote_min_minor)->toBeNull()->and($stored->note)->toContain('Только передние дворники')
        ->and($stored->other_quote['lines_minor'])->toBe([]);
});

test('lockout remains mobile-only and its 2500 price is not charged a second call-out fee', function (): void {
    $slug = 'utelasing-bil';
    $page = ServicePage::whereSlug($slug)->firstOrFail();
    $page->other_form = [...$page->other_form, 'includes_trip' => false]; // legacy editor value
    $page->save();
    DB::table('service_travel_fees')->where('id', 1)->update(['amount' => 725]);

    foreach (['' => 'Utrykning er inkludert i prisen.', '/ru' => 'Выезд уже включён в стоимость.'] as $prefix => $text) {
        $this->get($prefix.'/tjenester/'.$slug.'/foresporsel')->assertOk()->assertSee('2 500 kr')->assertSee($text)
            ->assertDontSee('725 kr')->assertDontSee('<option value="workshop"', false);
    }
    $version = OtherRates::version($page->fresh()->other_form, 725);
    $url = '/andre-tjenester/'.$slug;
    $this->post($url, [...confirmedOtherServicePayload($version), 'fulfilment' => 'workshop'])->assertSessionHasErrors('fulfilment');
    $this->post($url, [...confirmedOtherServicePayload($version), 'fulfilment' => 'mobile', 'address' => 'Testvegen 1'])
        ->assertSessionHasNoErrors()->assertRedirect();
    $stored = ServiceRequest::sole();
    expect($stored->fulfilment)->toBe('mobile')->and($stored->quote_min_minor)->toBe(250000)
        ->and($stored->other_quote['lines_minor'])->toBe(['service' => 250000]);
});

function confirmedOtherServicePayload(string $version): array
{
    return ['version' => $version, 'submission_token' => (string) Str::uuid(), 'name' => 'Test', 'phone' => '90000000',
        'consent' => '1', 'registration_number' => 'AB12345', 'preferred_date' => now('Europe/Oslo')->addWeek()->nextWeekday()->toDateString()];
}
