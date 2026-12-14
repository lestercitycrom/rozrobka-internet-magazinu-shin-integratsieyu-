<div class="et-storage-rates">
    @foreach (['mobile', 'workshop'] as $place)
        @php($bands = $rates->filter(fn ($rate) => $rate->storageLocation() === $place))
        @continue($bands->isEmpty())
        <div>
            <h4 class="et-h3">{{ __('public_pricing.'.$place) }}</h4>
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
            <footer class="et-rate-action">
                <p class="et-copy" id="price-hotel-booking-{{ $place }}">{{ __('public_pricing.hotel_booking_note') }}</p>
                <a class="et-action-link" href="{{ route($prefix.'requests.create', ['slug' => 'dekkhotell', 'fulfilment' => $place]) }}" aria-describedby="price-hotel-booking-{{ $place }}">
                    <span class="et-action-link__label">{{ __('public_pricing.hotel_booking_cta') }}</span> <x-icon name="arrow" :size="16" />
                </a>
            </footer>
        </div>
    @endforeach
</div>
<p class="et-storage-note">{{ __('public_pricing.season') }}</p>
