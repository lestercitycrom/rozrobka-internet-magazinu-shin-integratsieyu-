<?php

use App\Modules\Commerce\Models\PublicServicePrice;
use App\Modules\ServiceBooking\WheelLabourRates;
use Database\Seeders\WheelLabourPriceSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

test('published wheel rates keep explicit bundles and quote every approved quantity of separate balancing', function () {
    $this->seed(WheelLabourPriceSeeder::class);
    $rates = new WheelLabourRates;
    $matrix = $rates->matrix();
    expect($rates->amount($matrix, 'mounting_balancing', 14, 4))->toBe(156500)
        ->and($rates->amount($matrix, 'mounting_balancing', 14, 2))->toBe(78200)
        ->and(array_map(fn ($count) => $rates->amount($matrix, 'mounting_balancing', 21, $count), range(1, 4)))
        ->toBe([53400, 106800, 160200, 213500]);
    $expected = [
        14 => [29000, 38000, 47000, 56000],
        15 => [30000, 40000, 50000, 60000],
        16 => [31000, 42000, 53000, 64000],
        17 => [32500, 45000, 57500, 70000],
        18 => [33500, 47000, 60500, 74000],
        19 => [34750, 49500, 64250, 79000],
        20 => [36250, 52500, 68750, 85000],
        21 => [37250, 54500, 71750, 89000],
    ];
    foreach ($expected as $diameter => $amounts) {
        expect(array_map(fn ($count) => $rates->amount($matrix, 'balancing_only', $diameter, $count), range(1, 4)))->toBe($amounts);
    }
    expect($rates->amount($matrix, 'balancing_only', 17, 0))->toBeNull()
        ->and($rates->amount($matrix, 'balancing_only', 17, 5))->toBeNull()
        ->and($rates->amount($matrix, 'puncture_repair', 17, 4))->toBeNull();

    $this->get('/priser')->assertOk()->assertSee('Priser på dekkomlegging')->assertSee('200 kr per bestilling')
        ->assertSee('534 kr')->assertSee('347,50 kr')
        ->assertSee('/tjenester/omlegging-balansering/foresporsel?variant=balancing_only', false);
    config(['storefront.ru_preview_enabled' => true]);
    $this->get('/ru/priser')->assertOk()->assertSee('200 крон за заказ')->assertSee('3 колеса');
    PublicServicePrice::where('code', 'wheel-balance-set-17')->update(['price_minor' => 73502]);
    $this->seed(WheelLabourPriceSeeder::class);
    expect($rates->amount($rates->matrix(), 'balancing_only', 17, 1))->toBe(33376)
        ->and($rates->amount($rates->matrix(), 'balancing_only', 17, 4))->toBe(73502);
    $this->get('/priser')->assertOk()->assertSee('735,02 kr');
    PublicServicePrice::where('code', 'wheel-balance-set-17')->update(['is_active' => false]);
    expect($rates->amount($rates->matrix(), 'balancing_only', 17, 4))->toBeNull();
});
