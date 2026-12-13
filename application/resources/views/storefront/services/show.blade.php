@php
    $prefix = app()->getLocale() === 'ru' ? 'storefront.preview.' : 'storefront.';
    $heroUrl = $serviceMedia['url'];
    $heroAlt = $serviceMedia['alt'];
    $contact = app(\App\Modules\Content\ReadModel\StorefrontSettingsReadService::class)->contact();
    $phoneHref = $contact['phone_href'];
    $phoneDisplay = $contact['phone_display'];
    $isPunctureRepair = $service->slug === 'dekkreparasjon';
    $hasSeasonalIntentChoice = $service->slug === 'mobilt-dekkskift';
    $requestRouteName = $prefix.'requests.create';
    $mobileRequestHref = route($requestRouteName, ['slug' => $service->slug, 'fulfilment' => 'mobile']);
    $workshopRequestHref = route($requestRouteName, ['slug' => $service->slug, 'fulfilment' => 'workshop']);
    $primaryCtaHref = route($requestRouteName, $service->slug);
    $isOilPilot = $service->slug === \App\Modules\Content\OilServiceDetails::SLUG;
    $hasPhotoSections = $service->seoDetails !== null;
    if ($hasPhotoSections && ! $heroUrl) {
        // An actual EasyTire location, not a stock photo of a specific repair.
        $heroUrl = asset('/brand/workshop.webp');
        $heroAlt = '';
        $serviceMedia = ['crop' => 'workshop-wide', 'kind' => 'repository', 'source' => 'customer-local-workshop-photo'];
    }
    $lightHero = config('storefront.design_profile') !== 'classic';
    $heroSecondaryButton = $lightHero ? 'et-btn--outline' : 'et-btn--ghost';
    $primaryCtaLabel = $isOilPilot ? __('pro.home.service_book_now') : __('services.request_cta');
    $bodySections = ! $hasPhotoSections && $service->body
        ? preg_split('/(?=^##\s+)/m', trim($service->body), -1, PREG_SPLIT_NO_EMPTY)
        : [];
    $introBody = array_shift($bodySections);
    $remainingBody = implode("\n\n", $bodySections);
    $serviceSchema = [
        '@context' => 'https://schema.org', '@type' => 'Service',
        'name' => $service->title, 'description' => $service->seoDescription ?: $service->excerpt,
        'url' => $canonicalUrl ?? url()->current(),
        'provider' => ['@id' => url('/').'#business'],
        'areaServed' => ['@type' => 'City', 'name' => 'Tromsø'],
    ];
@endphp

<x-layouts.storefront :title="$service->seoTitle ?? ('EasyTire | '.$service->title)" :description="$service->seoDescription" :canonical="$canonicalUrl ?? null" :image="$heroUrl ?: '/brand/easytire-logo.png'" :structured-data="[$serviceSchema]" active-section="services">
    <article class="et-service-page">
        <x-storefront.service-hero :title="$service->title" :kicker="__('pro.services.kicker')" :lead="$service->excerpt"
            :image-url="$heroUrl" :image-alt="$heroAlt" :crop="$serviceMedia['crop']" :media-kind="$serviceMedia['kind']"
            :media-source="$serviceMedia['source']" image-loading="eager" :light-panel="$lightHero"
            :class="$hasPhotoSections ? 'et-oil-hero et-seo-hero' : ''">
            <x-slot:breadcrumbs><span><a href="{{ route($prefix.'home') }}">{{ __('pro.content.back_home') }}</a></span><span><a href="{{ route($prefix.'services.index') }}">{{ __('pro.nav.services') }}</a></span><span>{{ $service->title }}</span></x-slot:breadcrumbs>
            <x-slot:actions>
                @if ($hasSeasonalIntentChoice)
                    <a class="et-btn et-btn--primary" href="{{ $mobileRequestHref }}" data-testid="service-hero-mobile">{{ __('services.mobile_intent_cta') }}</a>
                    <a class="et-btn {{ $heroSecondaryButton }}" href="{{ $workshopRequestHref }}" data-testid="service-hero-workshop">{{ __('services.workshop_intent_cta') }}</a>
                @else
                    <a class="et-btn et-btn--primary" href="{{ $primaryCtaHref }}" data-testid="service-hero-request">{{ $primaryCtaLabel }}</a>
                    <a class="et-btn {{ $heroSecondaryButton }}" href="tel:{{ $phoneHref }}" @if($isOilPilot) data-conversion="oil-call" @endif @if($isPunctureRepair || $isOilPilot) data-testid="service-hero-call" @endif>{{ $isOilPilot ? __('oil_service.call') : __('services.call_cta').' '.$phoneDisplay }}</a>
                @endif
            </x-slot:actions>
        </x-storefront.service-hero>

        @unless ($isOilPilot)
            <div class="et-service-anchor">
                <div class="et-container et-service-anchor__inner">
                    <nav aria-label="{{ $service->title }}">
                        <a href="#service-details">{{ __('pro.services.detail_heading') }}</a>
                        <a href="#service-request-final">{{ __('pro.services.request_kicker') }}</a>
                    </nav>
                </div>
            </div>
        @endunless

        <section class="et-section et-section--white et-service-detail" id="service-details">
            <div class="et-container">
                @if ($hasPhotoSections)
                    @include('storefront.services._seo-details', ['details' => $service->seoDetails])
                @else
                    <div class="et-service-detail__top">
                        <div class="et-service-detail__intro">
                            <h2 class="et-h2">{{ __('pro.services.detail_heading') }}</h2>
                            @if ($introBody)
                                <div class="et-richtext et-service-detail__copy">{!! \Illuminate\Support\Str::markdown($introBody, ['html_input' => 'strip', 'allow_unsafe_links' => false]) !!}</div>
                            @elseif ($service->excerpt)
                                <p class="et-lead">{{ $service->excerpt }}</p>
                            @endif
                        </div>
                    </div>
                @endif

                @if ($remainingBody || ($servicePrices ?? collect())->isNotEmpty())
                    <div class="et-service-detail__continuation">
                        @if ($remainingBody)
                            <div class="et-richtext et-service-detail__copy">{!! \Illuminate\Support\Str::markdown($remainingBody, ['html_input' => 'strip', 'allow_unsafe_links' => false]) !!}</div>
                        @endif
                        @if (($servicePrices ?? collect())->isNotEmpty())
                            <section class="et-price-panel" aria-labelledby="service-price-heading" data-testid="service-price-list">
                                <h2 class="et-h3" id="service-price-heading">{{ __('services.current_prices') }}</h2>
                                @foreach ($servicePrices as $categoryPrices)
                                    @php
                                        $category = $categoryPrices->first();
                                        $categoryAction = match ((string) $category->category_code) {
                                            'workshop' => [route($prefix.'requests.create', ['slug' => 'mobilt-dekkskift', 'fulfilment' => 'workshop']), __('services.workshop_intent_cta')],
                                            'mobile' => [route($prefix.'requests.create', ['slug' => 'mobilt-dekkskift', 'fulfilment' => 'mobile']), __('services.mobile_intent_cta')],
                                            'hotel' => [route($prefix.'requests.create', ['slug' => 'dekkhotell']), __('services.request_cta')],
                                            default => [route($prefix.'pricing.index'), __('services.all_prices')],
                                        };
                                    @endphp
                                    <h3>{{ $category->localized('category_title', app()->getLocale()) }}</h3>
                                    @if ($category->category_code === 'hotel')
                                        @include('storefront.pricing.hotel', ['rates' => $categoryPrices])
                                        @continue
                                    @endif
                                    @foreach ($categoryPrices as $price)
                                        <div class="et-public-price-row">
                                            <div><strong>{{ $price->localized('title', app()->getLocale()) }}</strong>@if($description = $price->localized('description', app()->getLocale()))<p>{{ $description }}</p>@endif<a class="et-action-link et-action-link--small" href="{{ $categoryAction[0] }}"><span class="et-action-link__label">{{ $categoryAction[1] }}</span><x-icon name="arrow" :size="16" /></a></div>
                                            <strong class="et-public-price-row__amount"><x-storefront-money :minor="$price->price_minor" :currency="$price->currency" :decimals="0" /></strong>
                                        </div>
                                    @endforeach
                                @endforeach
                                <a class="et-action-link" href="{{ route($prefix.'pricing.index') }}"><span class="et-action-link__label">{{ __('services.all_prices') }}</span><x-icon name="arrow" :size="16" /></a>
                            </section>
                        @endif
                    </div>
                @endif

                <section class="et-service-final-action" id="service-request-final" aria-labelledby="service-final-action-title">
                    <div>
                        <p class="et-eyebrow">{{ __('pro.services.request_kicker') }}</p>
                        <h2 class="et-h2" id="service-final-action-title">{{ $isOilPilot ? __('oil_service.final_heading') : __('pro.services.request_title') }}</h2>
                        <p class="et-lead">{{ $isOilPilot ? __('oil_service.final_price') : __('pro.services.request_text') }}</p>
                        @if ($isOilPilot)<p class="et-oil-fallback-note">{{ __('oil_service.final_fallback') }}</p>@endif
                    </div>
                    <div class="et-page-actions">
                        @if ($hasSeasonalIntentChoice)
                            <a class="et-btn et-btn--primary" href="{{ $mobileRequestHref }}" data-testid="service-final-mobile">{{ __('services.mobile_intent_cta') }}</a>
                            <a class="et-btn et-btn--outline" href="{{ $workshopRequestHref }}" data-testid="service-final-workshop">{{ __('services.workshop_intent_cta') }}</a>
                        @else
                            <a class="et-btn et-btn--primary" href="{{ $primaryCtaHref }}" data-testid="service-final-request">{{ $primaryCtaLabel }}</a>
                        @endif
                    </div>
                </section>
            </div>
        </section>
    </article>
</x-layouts.storefront>
