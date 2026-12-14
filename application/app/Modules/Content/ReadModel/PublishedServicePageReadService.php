<?php

namespace App\Modules\Content\ReadModel;

use App\Modules\Content\Enums\ServicePageLocale;
use App\Modules\Content\Enums\ServicePagePublicationStatus;
use App\Modules\Content\Models\ServicePage;
use App\Modules\Content\OilServiceDetails;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Storage;

final class PublishedServicePageReadService
{
    /** @return Collection<int, ServicePageReadItem> */
    public function list(ServicePageLocale $locale = ServicePageLocale::NorwegianBokmal): Collection
    {
        return ServicePage::query()
            ->where('publication_status', ServicePagePublicationStatus::Published->value)
            ->orderBy('sort_order')
            ->orderBy('id')
            ->with('mediaAssignments.asset')->get()
            ->map(fn (ServicePage $page) => $this->item($page, $locale));
    }

    public function findBySlug(string $slug, ServicePageLocale $locale = ServicePageLocale::NorwegianBokmal): ?ServicePageReadItem
    {
        $page = ServicePage::query()
            ->where('publication_status', ServicePagePublicationStatus::Published->value)
            ->where('slug', $slug)
            ->with('mediaAssignments.asset')->first();

        return $page === null ? null : $this->item($page, $locale, withDetails: true);
    }

    private function item(ServicePage $page, ServicePageLocale $locale, bool $withDetails = false): ServicePageReadItem
    {
        $suffix = $locale->value;

        return new ServicePageReadItem(
            slug: $page->slug,
            canonicalPath: $page->canonical_path,
            requestFlow: $page->request_flow,
            title: $page->getAttribute("title_{$suffix}"),
            excerpt: $page->getAttribute("excerpt_{$suffix}"),
            body: $page->getAttribute("body_{$suffix}"),
            seoTitle: $page->getAttribute("seo_title_{$suffix}"),
            seoDescription: $page->getAttribute("seo_description_{$suffix}"), hero: $this->hero($page, $suffix),
            seoDetails: $withDetails && OilServiceDetails::supports($page) ? $this->seoDetails($page, $suffix) : null,
        );
    }

    private function hero(ServicePage $page, string $suffix): ?array
    {
        if (OilServiceDetails::supports($page)) {
            $localized = $page->mediaAssignments->firstWhere('role', OilServiceDetails::heroRole($suffix))?->asset;
            if (OilServiceDetails::canDisplay($localized)) {
                return ['url' => Storage::disk($localized->disk)->url($localized->path), 'alt' => $localized->getAttribute("alt_{$suffix}") ?: ''];
            }
        }

        $asset = $page->mediaAssignments->firstWhere('role', 'hero')?->asset;

        if (OilServiceDetails::supports($page) && ! OilServiceDetails::canDisplay($asset)) {
            return null;
        }

        return $asset === null ? null : ['url' => Storage::disk($asset->disk)->url($asset->path), 'alt' => $asset->getAttribute("alt_{$suffix}") ?: $asset->alt_nb ?: ''];
    }

    private function seoDetails(ServicePage $page, string $locale): array
    {
        $details = OilServiceDetails::parse($page->getAttribute("body_{$locale}"));

        $position = 0;
        foreach ($details['blocks'] as $key => $block) {
            $asset = $page->mediaAssignments->firstWhere('role', OilServiceDetails::blockRole($locale, $key))?->asset;
            $details['blocks'][$key]['image'] = OilServiceDetails::canDisplay($asset)
                ? ['url' => Storage::disk($asset->disk)->url($asset->path), 'alt' => $asset->getAttribute("alt_{$locale}") ?: '']
                : ['url' => asset('/brand/'.OilServiceDetails::fallbackPhoto($block['question'], $page->slug, $position)), 'alt' => ''];
            $position++;
        }

        return $details;
    }
}
