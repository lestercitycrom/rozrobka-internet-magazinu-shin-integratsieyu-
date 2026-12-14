@if(isset($request->other_quote['rate_per_litre_minor']))
    <div class="mt-4 border-t border-easytire-border pt-3 text-sm">
        <strong>{{ __('other.oil_snapshot') }}</strong>
        <p>{{ \App\Modules\ServiceBooking\OilCatalog::summary($request->other_quote, app()->getLocale()) }}</p>
        <p>{{ __('other.'.($request->other_quote['place'] ?? 'workshop')) }} ·
            @if($request->other_quote['total_minor'] !== null && \App\Modules\ServiceBooking\OilCatalog::isEstimate($request->other_quote))
                <strong>{{ __('other.oil_estimated_total') }}:</strong>
            @endif
            {{ $request->other_quote['total_minor'] === null ? __('other.manual') : \App\Modules\ServiceBooking\OtherRates::formatMinor($request->other_quote['total_minor']).' NOK' }}
        </p>
    </div>
@endif
