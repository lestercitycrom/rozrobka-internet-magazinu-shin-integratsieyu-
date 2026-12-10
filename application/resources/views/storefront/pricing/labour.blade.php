<section class="et-labour" id="montering">
    <h2 class="et-h2">{{ __('public_pricing.labour') }}</h2>
    <p>{{ __('public_pricing.included') }}</p>
    <div class="et-labour-grid">
        @foreach (['own','shop','balance'] as $group)
            <article class="et-public-price-group">
                <h3 class="et-h3">{{ __('public_pricing.'.$group) }}</h3>
                @if ($group === 'balance' && !collect($matrix)->contains(fn ($row) => isset($row['balance-set'])))
                    <p>{{ __('public_pricing.confirm_set') }}</p>
                @else
                    <table>
                        <thead><tr><th>{{ __('public_pricing.rim') }}</th>@if($group !== 'balance')<th>{{ __('public_pricing.one') }}</th>@endif<th>{{ __('public_pricing.four') }}</th></tr></thead>
                        <tbody>
                        @foreach ($matrix as $diameter => $band)
                            <tr><th scope="row">{{ $diameter }}″</th>
                                @foreach ($group === 'balance' ? ['set'] : ['one','set'] as $unit)
                                    <td>
                                        @if(isset($band[$group.'-'.$unit]))
                                            <x-storefront-money :minor="$band[$group.'-'.$unit]" currency="NOK" :decimals="$band[$group.'-'.$unit] % 100 ? 2 : 0" />
                                        @else
                                            {{ __('public_pricing.ask') }}
                                        @endif
                                    </td>
                                @endforeach
                            </tr>
                        @endforeach
                        </tbody>
                    </table>
                @endif
                <a class="et-action-link" href="{{ $group === 'shop' ? url(($prefix === 'storefront.preview.' ? '/ru' : '').'/dekk') : route($prefix.'wheel-requests.create', ['wheelService'=>'omlegging-balansering', 'variant'=>$group === 'balance' ? 'balancing_only' : 'mounting_balancing']) }}">
                    {{ $group === 'shop' ? __('public_pricing.shop_link') : __('services.request_cta') }} <x-icon name="arrow" :size="16" />
                </a>
            </article>
        @endforeach
    </div>
</section>
