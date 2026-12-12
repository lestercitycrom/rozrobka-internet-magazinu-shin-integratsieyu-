@use(App\Modules\ServiceBooking\WheelLabourBooking)
@use(App\Modules\ServiceBooking\WheelLabourRates)

<section class="et-labour" id="montering">
    <h2 class="et-h2">{{ __('public_pricing.labour') }}</h2>
    <p>{{ __('public_pricing.included') }}</p>
    <div class="et-labour-grid">
        @foreach (['own','shop','balance'] as $group)
            <article class="et-public-price-group">
                <h3 class="et-h3" id="labour-{{ $group }}">{{ __('public_pricing.'.$group) }}</h3>
                @if ($group === 'balance')
                    <p>{{ __('wheel_labour.balancing_fee') }}</p>
                @endif
                @if ($group !== 'balance' || collect($matrix)->contains(fn ($row) => isset($row['balance-set'])))
                    @php($quantities = $group === 'balance' ? [1,2,3,4] : [1,4])
                    <div class="et-rate-table" tabindex="0" role="region" aria-labelledby="labour-{{ $group }}"><table aria-labelledby="labour-{{ $group }}">
                        <thead><tr><th>{{ __('public_pricing.rim') }}</th>@foreach($quantities as $quantity)<th>{{ __('public_pricing.wheels.'.$quantity) }}</th>@endforeach</tr></thead>
                        <tbody>
                        @foreach ($matrix as $diameter => $band)
                            <tr><th scope="row">{{ $diameter }}″</th>
                                @foreach ($quantities as $quantity)
                                    @php($amount = $group === 'balance'
                                        ? app(WheelLabourRates::class)->amount($matrix, WheelLabourBooking::BALANCING, $diameter, $quantity)
                                        : ($band[$group.($quantity === 1 ? '-one' : '-set')] ?? null))
                                    <td>
                                        @if($amount !== null)
                                            <x-storefront-money :minor="$amount" currency="NOK" :decimals="$amount % 100 ? 2 : 0" />
                                        @else
                                            {{ __('public_pricing.ask') }}
                                        @endif
                                    </td>
                                @endforeach
                            </tr>
                        @endforeach
                        </tbody>
                    </table></div>
                @else
                    <p>{{ __('wheel_labour.quote_manual') }}</p>
                @endif
                <a class="et-action-link" href="{{ $group === 'shop' ? url(($prefix === 'storefront.preview.' ? '/ru' : '').'/dekk') : route($prefix.'wheel-requests.create', ['wheelService'=>'omlegging-balansering', 'variant'=>$group === 'balance' ? 'balancing_only' : 'mounting_balancing']) }}">
                    <span class="et-action-link__label">{{ $group === 'shop' ? __('public_pricing.shop_link') : __('services.request_cta') }}</span> <x-icon name="arrow" :size="16" />
                </a>
            </article>
        @endforeach
    </div>
</section>
