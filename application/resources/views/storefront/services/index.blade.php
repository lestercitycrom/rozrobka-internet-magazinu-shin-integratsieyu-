@php
    $prefix = app()->getLocale() === 'ru' ? 'storefront.preview.' : 'storefront.';
    $contact = app(\App\Modules\Content\ReadModel\StorefrontSettingsReadService::class)->contact();
    $items = $services->keyBy('slug');
    $groups = [
        'wheels' => ['mobilt-dekkskift','dekkverksted','dekkhotell','dekk-felg-og-hjulpakker','omlegging-balansering','dekkreparasjon','tpms-sensor'],
        'other' => ['oljeskift','bilbatteri','bildiagnose','utelasing-bil','lyspaerer-viskerblad'],
    ];
    $extra = $items->except([...$groups['wheels'], ...$groups['other'], 'interiorrens', 'polering-lakkorrigering']);
    $bps = route($prefix.'easybps');
@endphp
<x-layouts.storefront :title="__('directory.title')" active-section="services">
    <section class="et-container et-directory" data-directory>
        <div class="et-breadcrumbs"><a href="{{ route($prefix.'home') }}">{{ __('pro.content.back_home') }}</a> / {{ __('pro.nav.services') }}</div>
        <h1 class="et-h1">{{ __('directory.title') }}</h1>
        <div class="et-directory-choices">
            @foreach ($groups as $key => $slugs)
                @php
                    $images = collect($slugs)->map(fn ($slug) => data_get($serviceMedia, $slug.'.url'))->filter()->unique()->take(3)->values();
                @endphp
                <a class="et-directory-choice" href="#group-{{ $key }}" aria-controls="group-{{ $key }}">
                    @foreach ($images as $url)
                        <img src="{{ $url }}" alt="" width="1000" height="700" @unless($loop->first) loading="lazy" @endunless>
                    @endforeach
                    <strong>{{ __('directory.'.$key) }}</strong>
                    <span>{{ __('directory.'.$key.'_link') }} <x-icon name="arrow" :size="20" /></span>
                </a>
            @endforeach
        </div>
        <button type="button" class="et-directory-motion" hidden data-pause="{{ __('directory.pause') }}" data-play="{{ __('directory.play') }}">{{ __('directory.pause') }}</button>
        <div data-testid="services-catalog">
            @foreach ($groups as $key => $slugs)
                <section id="group-{{ $key }}" class="et-directory-panel" tabindex="-1">
                    <h2 class="et-h2">{{ __('directory.'.$key) }}</h2>
                    <div class="et-services-catalog" @if($key === 'other') id="additional-services" @endif>
                        @foreach ($slugs as $slug)
                            @php
                                $item = $items->get($slug);
                                $lockout = $slug === 'utelasing-bil';
                            @endphp
                            @continue(! $item && ! $lockout)
                            @php
                                $destination = $item ? route($prefix.($item->canonicalPath ? 'seo-services.show' : 'services.show'), $item->canonicalPath ?: $slug) : 'tel:'.$contact['phone_href'];
                                $media = $serviceMedia[$slug] ?? ['kind'=>'fallback','source'=>'contact','crop'=>'default','url'=>null];
                            @endphp
                            <article class="et-service-offer" data-testid="service-card" data-service-slug="{{ $slug }}" data-media-kind="{{ $media['kind'] }}" data-media-source="{{ $media['source'] }}" @if($lockout) id="service-lockout" @endif>
                                <a class="et-service-card__media et-service-card__media--{{ $media['crop'] }}" href="{{ $destination }}" tabindex="-1" aria-hidden="true">
                                    @if ($media['url'])
                                        <img src="{{ $media['url'] }}" width="1000" height="720" loading="lazy" alt="">
                                    @elseif (in_array($slug, ['dekk-felg-og-hjulpakker', 'tpms-sensor', 'utelasing-bil', 'lyspaerer-viskerblad'], true))
                                        <x-storefront.directory-service-art :service="$slug" />
                                    @else
                                        <span class="et-service-card__fallback"><x-icon :name="$key === 'wheels' ? 'tire' : 'workshop'" :size="72" /></span>
                                    @endif
                                </a>
                                <div class="et-service-card__content">
                                    <h3><a href="{{ $destination }}">{{ __('directory.names.'.$slug) }}</a></h3>
                                    <p>{{ $item?->excerpt ?? ($lockout ? __('pro.services.lockout_text') : '') }}</p>
                                    <a class="et-action-link" href="{{ $destination }}">{{ $item ? __('pro.home.service_link') : __('services.call_cta') }} <x-icon name="arrow" :size="16" /></a>
                                    @if ($slug === 'dekkreparasjon')
                                        <a class="et-action-link" href="{{ route($prefix.'wheel-requests.create', $slug) }}">{{ __('pro.home.service_book_now') }} <x-icon name="arrow" :size="16" /></a>
                                    @endif
                                </div>
                            </article>
                        @endforeach
                    </div>
                </section>
            @endforeach
        </div>
        @if ($extra->isNotEmpty())
            <nav class="et-directory-extra" aria-label="{{ __('directory.related') }}">
                @foreach ($extra as $item)
                    <a class="et-action-link" data-service-slug="{{ $item->slug }}" href="{{ route($prefix.($item->canonicalPath ? 'seo-services.show' : 'services.show'), $item->canonicalPath ?: $item->slug) }}">{{ $item->title }}</a>
                @endforeach
            </nav>
        @endif
        <section class="et-directory-bps" id="bilpleie">
            <img src="/brand/easybps-banner.png" alt="EasyBPS" loading="lazy">
            <div>
                <a class="et-btn" href="{{ $bps }}">{{ __('directory.bps') }} <x-icon name="arrow" :size="18" /></a>
                <a id="service-interior-cleaning" href="{{ $bps }}#interior">{{ __('pro.nav.interior_cleaning') }}</a>
                <a id="service-polishing-paint" href="{{ $bps }}#polishing">{{ __('pro.nav.polishing_paint') }}</a>
            </div>
        </section>
    </section>
</x-layouts.storefront>
