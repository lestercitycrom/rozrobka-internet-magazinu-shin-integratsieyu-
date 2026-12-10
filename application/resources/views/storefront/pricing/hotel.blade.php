<div class="et-storage-rates">
    @foreach (['mobile', 'workshop'] as $place)
        @php($bands = $rates->filter(fn ($rate) => $rate->storageLocation() === $place))
        @continue($bands->isEmpty())
        <div>
            <h3 class="et-h3">{{ __('public_pricing.'.$place) }}</h3>
            @foreach ($bands as $rate)
                <div class="et-public-price-row" id="price-{{ $rate->code }}" data-testid="public-price-row">
                    <div>
                        <strong>{{ $rate->localized('title', app()->getLocale()) }}</strong>
                        @if (($description = $rate->localized('description', app()->getLocale())) && ! in_array($description, ['Vask, luftkontroll og lagring i opptil 6 måneder. Dekkskift kommer i tillegg.', 'Мойка, проверка давления и хранение до 6 месяцев. Замена колёс оплачивается отдельно.'], true))
                            <p>{{ $description }}</p>
                        @endif
                    </div>
                    <strong class="et-public-price-row__amount"><x-storefront-money :minor="$rate->price_minor" :currency="$rate->currency" :decimals="$rate->price_minor % 100 ? 2 : 0" /></strong>
                </div>
            @endforeach
            <a class="et-action-link" href="{{ route($prefix.'requests.create', ['slug' => 'dekkhotell', 'fulfilment' => $place]) }}">
                {{ __('services.request_cta') }} <x-icon name="arrow" :size="16" />
            </a>
        </div>
    @endforeach
</div>
<p class="et-storage-note">{{ __('public_pricing.season') }}</p>
