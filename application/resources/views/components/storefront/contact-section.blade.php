<section class="et-v3-contact" id="{{ $sectionId }}" aria-labelledby="{{ $sectionId }}-title">
    <div class="et-container">
        <div class="et-v3-contact__grid">
            <div class="et-v3-contact__content">
                <p class="et-eyebrow et-eyebrow--light">{{ $localized('contact_kicker', __('pro.home.contact_kicker')) }}</p>
                <h2 class="et-h2" id="{{ $sectionId }}-title">{{ $localized('contact_title', __('pro.home.contact_title')) }}</h2>
                <p class="et-lead et-lead--light">{{ $localized('contact_text', __('pro.home.contact_text')) }}</p>
                <a class="et-v3-contact__line" href="tel:{{ $phoneHref }}"><x-icon name="phone" :size="22" /><span><small>{{ __('pro.content.phone') }}</small><strong>{{ $phoneDisplay }}</strong></span></a>
                <a class="et-v3-contact__line" href="mailto:{{ $email }}"><span class="et-v3-contact__at">@</span><span><small>{{ __('pro.content.email') }}</small><strong>{{ $email }}</strong></span></a>
                <a class="et-v3-contact__line" href="{{ $mapUrl }}" target="_blank" rel="noopener"><x-icon name="location" :size="22" /><span><small>{{ __('pro.content.address') }}</small><strong>{{ $businessAddress }}</strong><em>{{ $localized('contact_map_note', __('project.contact.map_pin_note', ['address' => $mapPinAddress])) }}</em></span></a>
                @if ($socialLinks->isNotEmpty())
                    <nav class="et-v3-socials" aria-label="{{ __('pro.home.social_label') }}" data-testid="homepage-social-links">
                        @foreach ($socialLinks as $social)
                            @if ($social['url'] !== null)
                                <a class="et-action-link" href="{{ $social['url'] }}" target="_blank" rel="noopener"><span class="et-action-link__label">{{ $social['label'] }}</span><x-icon name="arrow" :size="16" /></a>
                            @else
                                <span class="et-v3-socials__pending" data-testid="social-link-pending"><span>{{ $social['label'] }}</span><small>{{ __('pro.home.social_link_pending') }}</small></span>
                            @endif
                        @endforeach
                    </nav>
                @endif
            </div>
            <x-storefront.map-card :embed-url="$mapEmbedUrl" :map-url="$mapUrl" :pin-address="$mapPinAddress" heading="h3" />
        </div>

        <article class="et-v3-contact__business" data-testid="business-contact-card">
            <div class="et-v3-contact__business-copy">
                <p class="et-eyebrow et-eyebrow--light">{{ $localized('business_kicker', __('pro.home.business_kicker')) }}</p>
                <h3>{{ $localized('business_title', __('project.home.business_title')) }}</h3>
                <p>{{ $localized('business_text', __('project.home.business_text')) }}</p>
                <a class="et-btn et-btn--primary" href="{{ $contactUrl }}">{{ $localized('business_cta', __('project.home.business_link')) }} <x-icon name="arrow" :size="16" /></a>
            </div>
            @if ($partners->isNotEmpty())
                <div class="et-v3-partners et-v3-partners--contact" data-testid="homepage-business-partners">
                    <h4>{{ $localized('business_partners_heading', __('pro.home.partners_label')) }}</h4>
                    <div class="et-partner-logo-grid" data-testid="partner-logo-grid">
                        @foreach ($partners as $partner)
                            @php
                                $partnerAsset = $partner->mediaAsset;
                                $partnerUrl = $partner->publicWebsiteUrl();
                                $partnerLogoUrl = \Illuminate\Support\Facades\Storage::disk($partnerAsset->disk)->url($partnerAsset->path);
                                $partnerAlt = $partnerAsset->getAttribute('alt_'.$locale) ?: $partner->name;
                            @endphp
                            @if ($partnerUrl)
                                <a href="{{ $partnerUrl }}" target="_blank" rel="noopener" aria-label="{{ $partner->name }}"><img src="{{ $partnerLogoUrl }}" width="180" height="72" loading="lazy" alt="{{ $partnerAlt }}"></a>
                            @else
                                <span aria-label="{{ $partner->name }}"><img src="{{ $partnerLogoUrl }}" width="180" height="72" loading="lazy" alt="{{ $partnerAlt }}"></span>
                            @endif
                        @endforeach
                    </div>
                </div>
            @endif
        </article>
    </div>
</section>
