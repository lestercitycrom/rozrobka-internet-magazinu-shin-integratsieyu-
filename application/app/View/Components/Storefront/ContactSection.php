<?php

namespace App\View\Components\Storefront;

use App\Modules\Content\Models\HomepageBusinessPartner;
use App\Modules\Content\Models\StorefrontSettings;
use App\Modules\Content\ReadModel\PublishedContentPageReadService;
use App\Modules\Content\ReadModel\StorefrontSettingsReadService;
use App\Support\GoogleMapsEmbedUrl;
use Illuminate\Support\Facades\Schema;
use Illuminate\View\Component;
use Illuminate\View\View;

final class ContactSection extends Component
{
    public function __construct(
        private readonly StorefrontSettingsReadService $settingsReader,
        private readonly PublishedContentPageReadService $pages,
        public readonly string $sectionId,
        private readonly ?StorefrontSettings $settings = null,
    ) {}

    public function render(): View
    {
        $locale = app()->getLocale() === 'ru' ? 'ru' : 'nb';
        $prefix = $locale === 'ru' ? 'storefront.preview.' : 'storefront.';
        $settings = $this->settings ?? $this->settingsReader->current();
        $value = static fn (string $field, string $fallback): string => filled($settings?->{$field}) ? (string) $settings->{$field} : $fallback;
        $configValue = static fn (string $field): string => $value($field, (string) config('storefront.'.$field));
        $social = $this->settingsReader->socialLinks($settings);
        $email = $configValue('email');
        $partners = Schema::hasTable('homepage_business_partners')
            ? HomepageBusinessPartner::query()->published()
                ->whereHas('mediaAsset', fn ($query) => $query->where('is_active', true))
                ->with('mediaAsset')->orderBy('sort_order')->orderBy('id')->get()
            : collect();

        return view('components.storefront.contact-section', [
            'locale' => $locale,
            'localized' => static fn (string $field, string $fallback): string => $value($field.'_'.$locale, $fallback),
            'phoneDisplay' => $configValue('phone_display'),
            'phoneHref' => $configValue('phone_href'),
            'email' => $email,
            'businessAddress' => $configValue('business_address'),
            'mapPinAddress' => $configValue('map_pin_address'),
            'mapUrl' => $configValue('map_url'),
            'mapEmbedUrl' => GoogleMapsEmbedUrl::sanitize($configValue('map_embed_url')),
            'contactUrl' => isset($this->pages->publishedSlugs(['kontakt'])['kontakt'])
                ? route($prefix.'content.show', 'kontakt')
                : 'mailto:'.$email,
            'socialLinks' => collect([
                ['label' => __('pro.home.social_facebook'), 'url' => $social['facebook_url']],
                ['label' => __('pro.home.social_instagram'), 'url' => $social['instagram_url']],
                ['label' => __('pro.home.social_snapchat'), 'url' => $social['snapchat_url'], 'show_pending' => true],
            ])->filter(fn (array $item): bool => $item['url'] !== null || ($item['show_pending'] ?? false)),
            'partners' => $partners,
        ]);
    }
}
