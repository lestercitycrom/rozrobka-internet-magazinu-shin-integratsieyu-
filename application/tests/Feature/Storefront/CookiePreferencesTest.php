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
        ->assertSeeInOrder(['Tilpass', 'Avvis', 'Aksepter alt'])
        ->assertSee('Tillat innebygd Google Maps (valgfritt)')
        ->assertSee('Lagre valget');

    $this->get('/ru/informasjonskapsler')
        ->assertOk()
        ->assertSee('Файлы cookie на EasyTire')
        ->assertSeeInOrder(['Настроить', 'Отклонить', 'Принять все'])
        ->assertSee('Разрешить встроенную карту Google Maps (необязательно)')
        ->assertSee('Сохранить выбор');

    $this->get('/admin/login')->assertOk()->assertDontSee('id="cookie-preferences"', false);
});
