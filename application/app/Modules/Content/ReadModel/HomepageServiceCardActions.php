<?php

namespace App\Modules\Content\ReadModel;

use App\Modules\Content\Models\HomepageServiceCard;
use App\Modules\Content\Models\ServicePage;
use App\Support\PublicEditorialUrl;
use Illuminate\Support\Collection;

final readonly class HomepageServiceCardActions
{
    /** @param Collection<int, ServicePageReadItem> $services */
    public function __construct(
        private Collection $services,
        private string $locale,
        private string $routePrefix,
        private string $phoneHref,
    ) {}

    /** @return array{information: array{href: string, label: string}, booking: ?array{href: string, label: string}} */
    public function forCard(HomepageServiceCard $card): array
    {
        $service = $card->servicePage;
        $attachedSlug = $service?->slug;
        $information = PublicEditorialUrl::localized($card->cta_url, $this->locale);
        $informationLabel = $card->getAttribute('cta_label_'.$this->locale);
        $fulfilment = null;

        if ($attachedSlug === 'mobilt-dekkskift') {
            $fulfilment = $card->content_key === 'issue-46-wheels-workshop-change' ? 'workshop' : 'mobile';
        }

        if ($fulfilment === 'workshop' && ($information === null || $card->cta_url === '/tjenester/mobilt-dekkskift/foresporsel?fulfilment=workshop')) {
            // Interpret the original manifest link without rewriting an operator-edited CMS URL.
            $workshop = $this->services->firstWhere('slug', 'dekkverksted');
            $information = $workshop === null ? null : $this->description($workshop);
        }

        $directorySlug = match ($card->content_key) {
            'issue-46-additional-interior-cleaning' => 'interiorrens',
            'issue-46-additional-polishing-paint' => 'polering-lakkorrigering',
            'issue-46-additional-lockout' => 'utelasing-bil',
            default => null,
        };

        // These original directory cards have a contact path, but not a dedicated form.
        // Adopt a published service page if an operator adds one for the same service.
        if ($directorySlug !== null && $attachedSlug === null) {
            $service = $this->services->firstWhere('slug', $directorySlug);
            $legacyDirectoryHref = match ($directorySlug) {
                'interiorrens' => '/tjenester#service-interior-cleaning',
                'polering-lakkorrigering' => '/tjenester#service-polishing-paint',
                'utelasing-bil' => '/kontakt',
            };

            if ($card->cta_url === $legacyDirectoryHref) {
                if ($service === null && $directorySlug !== 'utelasing-bil') {
                    $anchor = $directorySlug === 'interiorrens' ? 'interior' : 'polishing';
                    $href = route($this->routePrefix.'easybps').'#'.$anchor;

                    return [
                        'information' => ['href' => $href, 'label' => __('pro.home.service_link')],
                        'booking' => ['href' => route($this->routePrefix.'easybps').'?book='.$anchor, 'label' => __('pro.home.service_book_now')],
                    ];
                }
                $information = $service !== null
                    ? $this->description($service)
                    : ($directorySlug === 'utelasing-bil'
                        ? route($this->routePrefix.'services.index').'#service-lockout'
                        : $information);
                $legacyLockoutLabel = $this->locale === 'ru' ? 'Заказать помощь' : 'Bestill hjelp';
                if ($directorySlug === 'utelasing-bil' && $informationLabel === $legacyLockoutLabel) {
                    $informationLabel = __('pro.home.service_link');
                }
            }
        }

        $booking = $service !== null
            ? $this->booking($service->slug, $fulfilment)
            : ($directorySlug === null ? null : $this->call());

        return [
            'information' => ['href' => $information ?? $this->description($service), 'label' => $informationLabel],
            'booking' => $booking,
        ];
    }

    /** @return array{href: string, label: string} */
    public function booking(string $slug, ?string $fulfilment = null): array
    {
        if ($slug === 'utelasing-bil' && !ServicePage::where('slug',$slug)->whereNotNull('other_form')->exists()) {
            return $this->call();
        }

        $fulfilment ??= match ($slug) {
            'mobilt-dekkskift' => 'mobile',
            'dekkverksted' => 'workshop',
            default => null,
        };

        return [
            'href' => route($this->routePrefix.'requests.create', ['slug' => $slug] + ($fulfilment === null ? [] : ['fulfilment' => $fulfilment])),
            'label' => __('pro.home.service_book_now'),
        ];
    }

    private function description(ServicePageReadItem|ServicePage $service): string
    {
        $canonicalPath = $service instanceof ServicePageReadItem ? $service->canonicalPath : $service->canonical_path;

        return route(
            $this->routePrefix.($canonicalPath ? 'seo-services.show' : 'services.show'),
            $canonicalPath ?: $service->slug,
        );
    }

    /** @return array{href: string, label: string} */
    private function call(): array
    {
        return ['href' => 'tel:'.$this->phoneHref, 'label' => __('services.call_cta')];
    }
}
