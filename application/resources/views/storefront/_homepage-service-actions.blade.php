<div class="et-home-service-actions">
    @php($information = $actions['information'])
    @php($booking = $actions['booking'])
    <a class="et-action-link" data-testid="homepage-service-information" href="{{ $information['href'] }}" @if(\App\Support\PublicEditorialUrl::isExternal($information['href']) && ! str_starts_with($information['href'], url('/').'/')) target="_blank" rel="noopener" @endif aria-label="{{ $information['label'] }}: {{ $title }}">
        <span class="et-action-link__label">{{ $information['label'] }}</span><x-icon name="arrow" :size="16" />
    </a>
    @if ($booking !== null)
        <a class="et-btn et-btn--primary" data-testid="homepage-service-booking" href="{{ $booking['href'] }}" aria-label="{{ $booking['label'] }}: {{ $title }}">{{ $booking['label'] }}</a>
    @endif
</div>
