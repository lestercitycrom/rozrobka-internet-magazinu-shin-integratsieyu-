<?php

namespace App\Http\Controllers\Admin;

use App\Modules\Content\Enums\ServicePagePublicationStatus;
use App\Modules\Content\Enums\ServiceRequestFlow;
use App\Modules\Content\Models\MediaAsset;
use App\Modules\Content\Models\ServicePage;
use App\Modules\Content\OilServiceDetails;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

final class ServicePageController
{
    /** Public paths and route namespaces that a CMS landing page must not shadow. */
    private const RESERVED_CANONICAL_PATHS = [
        'admin', 'bestilling', 'biloppslag', 'dekk', 'dekk-og-felger', 'felger',
        'foresporsel', 'handlekurv', 'kasse', 'kjopsvilkar', 'kontakt', 'om-oss',
        'personvern', 'priser', 'produkter', 'robots', 'ru', 'shop', 'sitemap',
        'tjenester', 'easybps', 'andre-tjenester',
    ];

    public function index()
    {
        $pages = ServicePage::query()->orderBy('sort_order')->orderBy('id')->paginate(20);

        return view('admin.services.index', compact('pages'));
    }

    public function create()
    {
        return view('admin.services.form', [
            'page' => new ServicePage,
            'statuses' => ServicePagePublicationStatus::cases(),
            'requestFlows' => ServiceRequestFlow::cases(),
        ]);
    }

    public function store(Request $request)
    {
        $page = ServicePage::create($this->validated($request));

        return redirect()->route('admin.services.edit', $page)->with('status', __('admin.services.saved'));
    }

    public function edit(ServicePage $service)
    {
        return view('admin.services.form', [
            'page' => $service,
            'statuses' => ServicePagePublicationStatus::cases(),
            'requestFlows' => ServiceRequestFlow::cases(),
            'oilDetails' => $this->oilDetails($service),
            'oilImages' => $service->slug === OilServiceDetails::SLUG
                ? OilServiceDetails::scopeImages(MediaAsset::query())->latest()->get()
                : collect(),
            'oilAssignments' => $service->slug === OilServiceDetails::SLUG
                ? $service->mediaAssignments()->where('role', 'like', 'oil-%')->pluck('media_asset_id', 'role')
                : collect(),
        ]);
    }

    public function update(Request $request, ServicePage $service)
    {
        $original = $this->oilDetails($service);
        if ($request->input('slug') !== OilServiceDetails::SLUG) {
            $original = [];
        }
        $values = $this->validated($request, $service, $original);

        DB::transaction(function () use ($service, $original, $values): void {
            $pageFields = Arr::except($values, ['oil_intro', 'oil_blocks', 'oil_images']);

            foreach ($original as $locale => $details) {
                $intro = array_key_exists($locale, $values['oil_intro'] ?? [])
                    ? ($values['oil_intro'][$locale] ?? '')
                    : $details['intro'];
                $blocks = $details['blocks'];
                foreach ($values['oil_blocks'][$locale] ?? [] as $key => $block) {
                    $blocks[$key] = array_replace($blocks[$key], $block);
                    $blocks[$key]['answer'] ??= '';
                }
                if ($intro !== $details['intro'] || $blocks !== $details['blocks']) {
                    $pageFields["body_{$locale}"] = OilServiceDetails::compose($intro, $blocks);
                }
            }

            $service->update($pageFields);
            foreach ($values['oil_images'] ?? [] as $role => $image) {
                if ($image === null) {
                    $service->mediaAssignments()->where('role', $role)->delete();
                } else {
                    $service->mediaAssignments()->updateOrCreate(['role' => $role], ['media_asset_id' => $image]);
                }
            }
        });

        return redirect()->route('admin.services.edit', $service)->with('status', __('admin.services.saved'));
    }

    /** @return array<string, mixed> */
    private function validated(Request $request, ?ServicePage $page = null, array $oilDetails = []): array
    {
        return $request->validate([
            'slug' => ['required', 'string', 'max:120', 'regex:/^[a-z0-9]+(?:-[a-z0-9]+)*$/', Rule::unique('service_pages', 'slug')->ignore($page)],
            'canonical_path' => [
                'nullable',
                'string',
                'max:160',
                'regex:/^[a-z0-9]+(?:-[a-z0-9]+)*$/',
                Rule::notIn(self::RESERVED_CANONICAL_PATHS),
                Rule::unique('service_pages', 'canonical_path')->ignore($page),
            ],
            'sort_order' => ['required', 'integer', 'min:0', 'max:65535'],
            'publication_status' => ['required', Rule::enum(ServicePagePublicationStatus::class)],
            'request_flow' => ['required', Rule::enum(ServiceRequestFlow::class), ...($page?->other_form !== null ? [Rule::in(['generic'])] : [])],
            'title_nb' => ['required', 'string', 'max:255'], 'excerpt_nb' => ['nullable', 'string'], 'body_nb' => ['nullable', 'string'], 'seo_title_nb' => ['nullable', 'string', 'max:255'], 'seo_description_nb' => ['nullable', 'string'],
            'title_ru' => ['required', 'string', 'max:255'], 'excerpt_ru' => ['nullable', 'string'], 'body_ru' => ['nullable', 'string'], 'seo_title_ru' => ['nullable', 'string', 'max:255'], 'seo_description_ru' => ['nullable', 'string'],
            ...$this->oilRules($oilDetails),
        ]);
    }

    private function oilDetails(ServicePage $page): array
    {
        if ($page->slug !== OilServiceDetails::SLUG) {
            return [];
        }

        $details = [];
        foreach (OilServiceDetails::LOCALES as $locale) {
            $details[$locale] = OilServiceDetails::parse($page->getAttribute("body_{$locale}"));
        }

        return $details;
    }

    private function oilRules(array $details): array
    {
        if ($details === []) {
            return [];
        }

        $rules = [
            'oil_intro' => ['sometimes', 'array:'.implode(',', array_keys($details))],
            'oil_blocks' => ['sometimes', 'array:'.implode(',', array_keys($details))],
        ];
        $image = ['nullable', 'string', Rule::exists('media_assets', 'id')->where(
            fn ($query) => $query->whereIn('id', OilServiceDetails::scopeImages(MediaAsset::query())->select('id')->toBase()),
        )];
        $roles = [];
        $body = ['nullable', 'string', function (string $field, mixed $value, \Closure $fail): void {
            if (is_string($value) && (str_contains($value, '<!-- oil-block:') || OilServiceDetails::parse($value)['blocks'] !== [])) {
                $fail(__('oil_service.markdown_validation'));
            }
        }];

        foreach ($details as $locale => $content) {
            $keys = array_keys($content['blocks']);
            $rules["oil_intro.{$locale}"] = $body;
            $roles[] = OilServiceDetails::heroRole($locale);
            $rules["oil_blocks.{$locale}"] = $keys === [] ? ['prohibited'] : ['array:'.implode(',', $keys)];
            foreach ($keys as $key) {
                $rules["oil_blocks.{$locale}.{$key}"] = ['array:question,answer'];
                $rules["oil_blocks.{$locale}.{$key}.question"] = ['sometimes', 'required', 'string', 'max:255', 'not_regex:/[\r\n]/'];
                $rules["oil_blocks.{$locale}.{$key}.answer"] = $body;
                $roles[] = OilServiceDetails::blockRole($locale, $key);
            }
        }
        $rules['oil_images'] = ['sometimes', 'array:'.implode(',', $roles)];
        foreach ($roles as $role) {
            $rules["oil_images.{$role}"] = $image;
        }

        return $rules;
    }
}
