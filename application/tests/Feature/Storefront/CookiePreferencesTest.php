<?php

use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

test('storefront publishes a localized cookie policy and admin login has no storefront banner', function (): void {
    config(['storefront.ru_preview_enabled' => true]);

    $this->get('/informasjonskapsler')
        ->assertOk()
        ->assertSee('Informasjonskapsler på EasyTire')
        ->assertSee(config('session.cookie'))
        ->assertSee('XSRF-TOKEN')
        ->assertSee('easytire-cookie-preferences-v1')
        ->assertSee('Tillat kartet')
        ->assertSee('Avvis kartet');

    $this->get('/ru/informasjonskapsler')
        ->assertOk()
        ->assertSee('Файлы cookie на EasyTire')
        ->assertSee('Разрешить карту')
        ->assertSee('Отклонить карту');

    $this->get('/admin/login')->assertOk()->assertDontSee('id="cookie-preferences"', false);
});
