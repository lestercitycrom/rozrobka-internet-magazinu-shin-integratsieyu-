<?php

use App\Models\User;
use App\Modules\Content\Models\ServicePage;
use App\Modules\ServiceBooking\OtherRates;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->withoutVite();
    $this->page = ServicePage::create([
        'slug' => 'custom-care', 'sort_order' => 1, 'title_nb' => 'Bilpleie', 'title_ru' => 'Уход', 'publication_status' => 'draft',
    ]);
    $this->url = route('admin.other.edit', $this->page);
    $this->data = [
        'version' => OtherRates::version(null, 500), 'name_nb' => 'Bilpleie', 'name_ru' => 'Уход',
        'intro_nb' => 'Beskrivelse', 'intro_ru' => 'Описание', 'place' => 'both', 'price' => null, 'fee' => 600,
        'includes_trip' => 0, 'questions' => [['nb' => null, 'ru' => null], ['nb' => 'Hvilken bil?', 'ru' => 'Какой автомобиль?']],
    ];
});

test('owners create custom service forms from eligible pages and stale shared fees are rejected', function () {
    $this->actingAs(User::factory()->owner()->create());
    $this->get(route('admin.services.edit', $this->page))->assertOk()->assertSee($this->url);
    $this->get($this->url)->assertOk()->assertSee('Felles utkjøringsgebyr');
    $this->put($this->url, $this->data)->assertSessionHasNoErrors();
    $form = $this->page->fresh()->other_form;
    expect($form['type'])->toBe('custom')->and($form['price'])->toBeNull()
        ->and($form['questions'])->toBe([$this->data['questions'][1]])->and($form['includes_trip'])->toBeFalse();
    expect(DB::table('service_travel_fees')->value('amount'))->toBe(600);
    $this->data['version'] = OtherRates::version($form, 600);
    DB::table('service_travel_fees')->update(['amount' => 700]);
    $this->put($this->url, $this->data)->assertSessionHasErrors('version');
    expect(DB::table('service_travel_fees')->value('amount'))->toBe(700);
});

test('editor and operations cannot change form rates and wheel pages are excluded', function () {
    $this->actingAs(User::factory()->editor()->create());
    $this->get(route('admin.services.edit', $this->page))->assertDontSee($this->url);
    $this->get($this->url)->assertForbidden();
    $this->actingAs(User::factory()->operations()->create())->put($this->url, $this->data)->assertForbidden();
    $this->actingAs(User::factory()->owner()->create());
    $this->page->update(['slug' => 'dekkreparasjon']);
    $this->get($this->url)->assertNotFound();
    $this->put($this->url, $this->data)->assertNotFound();
    $this->page->update(['slug' => 'custom-care', 'request_flow' => 'seasonal']);
    $this->get($this->url)->assertNotFound();
});

test('specialized forms preserve their type, location constraints and bilingual questions', function () {
    $this->actingAs(User::factory()->owner()->create());
    $this->page->other_form = ['type' => 'oil'];
    $this->page->save();
    $data = ['version' => OtherRates::version($this->page->other_form, 500), 'filter' => 345, 'litre' => 410, 'price' => 900] + $this->data;
    $this->put($this->url, ['place' => 'mobile', 'type' => 'custom', 'questions' => [['nb' => 'Only']]] + $data)->assertSessionHasErrors(['type', 'place']);
    $this->put($this->url, ['questions' => [['nb' => 'Only']]] + $data)->assertSessionHasErrors('questions.0');
    $this->put($this->url, $data)->assertSessionHasNoErrors();
    $form = $this->page->fresh()->other_form;
    expect($form['type'])->toBe('oil')->and($form['filter'])->toBe(345)->and($form['litre'])->toBe(410)->and($form['price'])->toBe(900);
    $this->page->other_form = ['type' => 'unlock'];
    $this->page->save();
    $this->put($this->url, ['version' => OtherRates::version($this->page->other_form, 600)] + $this->data)->assertSessionHasErrors('place');
});
