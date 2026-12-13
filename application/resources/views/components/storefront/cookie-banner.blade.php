@props(['policyUrl'])

<section class="et-cookie-banner" id="cookie-preferences" aria-labelledby="cookie-preferences-title" data-testid="cookie-banner" hidden>
    <h2 id="cookie-preferences-title" tabindex="-1" data-settings-title="{{ __('cookies.settings') }}">{{ __('cookies.banner_title') }}</h2>
    <p data-cookie-summary>{{ __('cookies.summary') }}</p>

    <form id="cookie-preference-form" class="et-cookie-banner__details" hidden>
        <div class="et-cookie-banner__category">
            <h3>{{ __('cookies.necessary_label') }}</h3>
            <p>{{ __('cookies.necessary_description') }}</p>
        </div>
        <div class="et-cookie-banner__category">
            <label class="et-cookie-banner__option">
                <input type="checkbox" data-cookie-map aria-describedby="cookie-map-description">
                <span>{{ __('cookies.map_label') }}</span>
            </label>
            <p id="cookie-map-description">{{ __('cookies.map_description') }}</p>
            <p class="et-cookie-banner__status" data-cookie-status="allow" hidden>{{ __('cookies.allowed_status') }}</p>
            <p class="et-cookie-banner__status" data-cookie-status="deny" hidden>{{ __('cookies.denied_status') }}</p>
        </div>
    </form>

    <a class="et-cookie-banner__policy" href="{{ $policyUrl }}">{{ __('cookies.details_link') }}</a>
    <p class="et-cookie-banner__error" data-cookie-error data-message="{{ __('cookies.storage_error') }}" role="status"></p>
    <div class="et-cookie-banner__actions" data-cookie-quick-actions>
        <button class="et-cookie-banner__button" type="button" data-cookie-customize aria-controls="cookie-preference-form" aria-expanded="false">{{ __('cookies.customize') }}</button>
        <button class="et-cookie-banner__button et-cookie-banner__button--choice" type="button" data-cookie-choice="deny">{{ __('cookies.deny') }}</button>
        <button class="et-cookie-banner__button et-cookie-banner__button--choice" type="button" data-cookie-choice="allow">{{ __('cookies.allow') }}</button>
    </div>
    <div class="et-cookie-banner__actions et-cookie-banner__actions--details" data-cookie-detail-actions hidden>
        <button class="et-cookie-banner__button" type="button" data-cookie-back>{{ __('cookies.back') }}</button>
        <button class="et-cookie-banner__button et-cookie-banner__button--choice" type="submit" form="cookie-preference-form">{{ __('cookies.save') }}</button>
    </div>
</section>
