@props(['embedUrl', 'mapUrl', 'pinAddress', 'heading' => 'h2'])

<div class="et-map" data-map-card data-testid="map-card" tabindex="-1">
    <div class="et-map__card" data-map-fallback>
        <div class="et-map__pin" aria-hidden="true"><x-icon name="location" :size="24" /></div>
        <{{ $heading }} class="et-h3">{{ __('pro.content.map_title') }}</{{ $heading }}>
        <p class="et-map__address">{{ $pinAddress }}</p>
        <p>{{ $embedUrl !== null ? __('cookies.map_off') : __('pro.content.map_privacy') }}</p>
        <a class="et-btn et-btn--primary et-btn--full" href="{{ $mapUrl }}" target="_blank" rel="noopener noreferrer" data-testid="map-external-only">{{ __('pro.content.map_link') }}</a>
        @if ($embedUrl !== null)
            <button type="button" class="et-map__cookie-link" data-cookie-settings aria-controls="cookie-preferences" aria-expanded="false" hidden>{{ __('cookies.map_settings') }}</button>
        @endif
    </div>

    @if ($embedUrl !== null)
        {{-- Template content is inert; its Google URL becomes a request only after consent. --}}
        <template data-map-consent>
            <iframe class="et-map__frame" src="{{ $embedUrl }}" title="{{ __('pro.content.map_ready_title') }}" referrerpolicy="strict-origin-when-cross-origin" allowfullscreen data-testid="map-iframe"></iframe>
            <div class="et-map__loaded">
                <{{ $heading }} class="et-h3">{{ __('pro.content.map_ready_title') }}</{{ $heading }}>
                <p>{{ __('pro.content.map_ready_text') }}</p>
                <a class="et-btn et-btn--primary" href="{{ $mapUrl }}" target="_blank" rel="noopener noreferrer">{{ __('pro.content.map_link') }}</a>
            </div>
        </template>
    @endif
</div>
