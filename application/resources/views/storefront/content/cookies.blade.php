<x-layouts.storefront :title="__('cookies.title') . ' | EasyTire'" :description="__('cookies.summary')">
    <section class="et-page-hero et-page-hero--light et-page-hero--transactional">
        <div class="et-container et-page-hero__inner">
            <div class="et-page-hero__content">
                <p class="et-eyebrow">{{ __('pro.content.legal_kicker') }}</p>
                <h1 class="et-h1">{{ __('cookies.title') }}</h1>
                <p class="et-lead">{{ __('cookies.summary') }}</p>
            </div>
        </div>
    </section>
    <section class="et-section et-section--white">
        <div class="et-container et-container--reading et-richtext">
            <h2>{{ __('cookies.necessary_title') }}</h2>
            <ul>
                <li><code>{{ config('session.cookie') }}</code> — {{ __('cookies.session', ['minutes' => config('session.lifetime')]) }}</li>
                <li><code>XSRF-TOKEN</code> — {{ __('cookies.xsrf', ['minutes' => config('session.lifetime')]) }}</li>
                <li><code>easytire-cookie-preferences-v1</code> — {{ __('cookies.preference_storage') }}</li>
            </ul>
            <p><code>easytire-launch-dismissed-v1</code> — {{ __('cookies.launch_storage') }}</p>
            <h2>{{ __('cookies.optional_title') }}</h2>
            <p>{{ __('cookies.optional_details') }} <a href="https://policies.google.com/technologies/cookies?hl={{ app()->getLocale() === 'ru' ? 'ru' : 'no' }}" target="_blank" rel="noopener noreferrer">{{ __('cookies.google_policy') }}</a></p>
            <h2>{{ __('cookies.change_title') }}</h2>
            <p>{{ __('cookies.change_details') }}</p>
            <button type="button" class="et-btn et-btn--light" data-cookie-settings aria-controls="cookie-preferences" aria-expanded="false" hidden>{{ __('cookies.settings') }}</button>
        </div>
    </section>
</x-layouts.storefront>
