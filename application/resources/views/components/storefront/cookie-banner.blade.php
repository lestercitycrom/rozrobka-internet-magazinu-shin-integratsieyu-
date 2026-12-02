@props(['policyUrl'])

<section class="et-cookie-banner" id="cookie-preferences" aria-labelledby="cookie-preferences-title" data-testid="cookie-banner" hidden>
    <h2 class="et-h3" id="cookie-preferences-title" tabindex="-1">{{ __('cookies.title') }}</h2>
    <p>{{ __('cookies.summary') }}</p>
    <a href="{{ $policyUrl }}">{{ __('cookies.details_link') }}</a>
    <p class="et-cookie-banner__status" data-cookie-status="allow" hidden>{{ __('cookies.allowed_status') }}</p>
    <p class="et-cookie-banner__status" data-cookie-status="deny" hidden>{{ __('cookies.denied_status') }}</p>
    <p class="et-cookie-banner__status" data-cookie-error data-message="{{ __('cookies.storage_error') }}" role="status"></p>
    <div class="et-cookie-banner__actions">
        <button class="et-btn et-btn--light" type="button" data-cookie-choice="deny">{{ __('cookies.deny') }}</button>
        <button class="et-btn et-btn--light" type="button" data-cookie-choice="allow">{{ __('cookies.allow') }}</button>
    </div>
</section>
