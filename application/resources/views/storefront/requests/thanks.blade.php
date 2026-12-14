<x-layouts.storefront :title="__('booking.thanks_title')" active-section="services">
    <section class="et-status-page">
        <div class="et-status-card">
            <div class="et-status-icon" aria-hidden="true">✓</div>
            <p class="et-eyebrow">EasyTire</p>
            @if($otherBooking ?? false)
                <h1 class="et-h1 et-status-card__heading">{{ __('other.thanks') }}</h1>
                <p class="et-lead">{{ __('other.sms') }}</p>
            @elseif($seasonalBooking)
                <h1 class="et-h1 et-status-card__heading">{{ __('seasonal.thanks_'.$seasonalBooking->fulfilment) }}</h1>
                @if($seasonalBooking->status === \App\Modules\ServiceBooking\Enums\ServiceRequestStatus::Cancelled)
                    <p>{{ __('seasonal.cancelled') }}</p>
                @elseif($seasonalBooking->fulfilment === 'workshop' && $seasonalBooking->booking_starts_at)
                    <p class="et-lead">{{ __('seasonal.arrival',['time'=>$seasonalBooking->booking_starts_at->setTimezone('Europe/Oslo')->format('d.m.Y H:i')]) }}</p>
                @else
                    <p class="et-lead">{{ __('seasonal.pending') }}</p>
                @endif
                <p class="et-form-error"><small>{{ __('seasonal.terms') }}</small></p>
            @else
            <h1 class="et-h1 et-status-card__heading">{{ __('booking.thanks_title') }}</h1>
            <p class="et-lead et-status-card__lead">{{ __('booking.thanks_text') }}</p>
            @endif
            <div class="et-alert et-alert--info et-status-card__reference"><span class="et-alert__icon" aria-hidden="true">i</span><div><strong>{{ __('booking.reference') }}</strong><br>{{ $reference }}</div></div>
        </div>
    </section>
</x-layouts.storefront>
