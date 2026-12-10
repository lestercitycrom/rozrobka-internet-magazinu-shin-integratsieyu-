<?php

use App\Modules\Commerce\Models\PublicServicePrice;
use App\Modules\ServiceBooking\WheelLabourRates;
use Database\Seeders\WheelLabourPriceSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

test('published wheel rates use explicit set amounts and withhold disputed estimates', function () {
    $this->seed(WheelLabourPriceSeeder::class);
    $rates = new WheelLabourRates;
    $matrix = $rates->matrix();
    expect($rates->amount($matrix, 'mounting_balancing', 14, 4))->toBe(156500)
        ->and($rates->amount($matrix, 'mounting_balancing', 14, 2))->toBe(78200)
        ->and($rates->amount($matrix, 'mounting_balancing', 21, 1))->toBeNull()
        ->and($rates->amount($matrix, 'balancing_only', 17, 4))->toBeNull();
    $this->get('/priser')->assertOk()->assertSee('Priser på dekkomlegging')->assertSee('Avtales')
        ->assertSee('/tjenester/omlegging-balansering/foresporsel?variant=balancing_only', false);
    PublicServicePrice::where('code', 'wheel-balance-set-17')->update(['price_minor' => 73500, 'is_active' => true]);
    $this->seed(WheelLabourPriceSeeder::class);
    expect($rates->amount($rates->matrix(), 'balancing_only', 17, 4))->toBe(73500);
    $this->get('/priser')->assertOk()->assertSee('735 kr');
});
