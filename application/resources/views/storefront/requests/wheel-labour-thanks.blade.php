<x-layouts.storefront :title="__('wheel_labour.thanks')" active-section="services">
    <section class="et-status-page">
        <div class="et-status-card">
            <div class="et-status-icon" aria-hidden="true">✓</div>
            <p class="et-eyebrow">EasyTire</p>
            <h1 class="et-h1 et-status-card__heading">{{ __('wheel_labour.thanks') }}</h1>
            <p class="et-lead et-status-card__lead">{{ __('wheel_labour.thanks_'.$position) }}</p>
            <div class="et-alert et-alert--info et-status-card__reference">
                <span class="et-alert__icon" aria-hidden="true">i</span>
                <div><strong>{{ __('booking.reference') }}</strong><br>{{ $reference }}</div>
            </div>
        </div>
    </section>
</x-layouts.storefront>
