<?php

namespace App\Http\Controllers\Admin;

use App\Modules\Content\Enums\ContentPageStatus;
use App\Modules\Content\Models\ContentPage;
use App\Modules\Content\Models\MediaAsset;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

final class ContentPageController
{
    public function index()
    {
        $pages = ContentPage::query()->orderBy('sort_order')->orderBy('id')->paginate(20);

        return view('admin.content-pages.index', compact('pages'));
    }

    public function create()
    {
        return view('admin.content-pages.form', ['page' => new ContentPage, 'statuses' => ContentPageStatus::cases()]);
    }

    public function store(Request $request): RedirectResponse
    {
        $values = $this->validated($request);
        $page = DB::transaction(function () use ($values): ContentPage {
            $page = ContentPage::create(Arr::except($values, array_keys(ContentPage::ABOUT_MEDIA_FIELDS)));
            $this->saveAboutMedia($page, $values);

            return $page;
        });

        return redirect()->route('admin.content-pages.edit', $page)->with('status', __('admin.content.saved'));
    }

    public function edit(ContentPage $contentPage)
    {
        return view('admin.content-pages.form', [
            'page' => $contentPage,
            'statuses' => ContentPageStatus::cases(),
            'aboutImages' => $contentPage->slug === 'om-oss'
                ? MediaAsset::query()->where('is_active', true)->where('mime', 'like', 'image/%')->latest()->get()
                : collect(),
            'aboutAssignments' => $contentPage->slug === 'om-oss'
                ? $contentPage->mediaAssignments()->whereIn('role', ContentPage::ABOUT_MEDIA_FIELDS)->pluck('media_asset_id', 'role')
                : collect(),
        ]);
    }

    public function update(Request $request, ContentPage $contentPage): RedirectResponse
    {
        $values = $this->validated($request, $contentPage);
        DB::transaction(function () use ($contentPage, $values): void {
            $contentPage->update(Arr::except($values, array_keys(ContentPage::ABOUT_MEDIA_FIELDS)));
            $this->saveAboutMedia($contentPage, $values);
        });

        return redirect()->route('admin.content-pages.edit', $contentPage)->with('status', __('admin.content.saved'));
    }

    public function destroy(ContentPage $contentPage): RedirectResponse
    {
        $contentPage->delete();

        return redirect()->route('admin.content-pages.index')->with('status', __('admin.content.deleted'));
    }

    /** @return array<string, mixed> */
    private function validated(Request $request, ?ContentPage $page = null): array
    {
        $mediaRules = [];
        if ($request->input('slug') === 'om-oss') {
            $assigned = $page?->mediaAssignments()->whereIn('role', ContentPage::ABOUT_MEDIA_FIELDS)->pluck('media_asset_id', 'role');
            foreach (ContentPage::ABOUT_MEDIA_FIELDS as $field => $role) {
                $previous = $assigned?->get($role);
                $mediaRules[$field] = ['nullable', 'string', Rule::exists('media_assets', 'id')->where(function ($query) use ($previous): void {
                    $query->where(function ($candidates) use ($previous): void {
                        $candidates->where(fn ($image) => $image->where('is_active', true)->where('mime', 'like', 'image/%'));
                        if ($previous !== null) {
                            $candidates->orWhere('id', $previous);
                        }
                    });
                })];
            }
        }

        return $request->validate([
            'slug' => ['required', 'string', 'max:120', Rule::in(ContentPage::ROUTABLE_SLUGS), Rule::unique('content_pages', 'slug')->ignore($page)],
            'sort_order' => ['required', 'integer', 'min:0', 'max:65535'], 'publication_status' => ['required', Rule::enum(ContentPageStatus::class)],
            'title_nb' => ['required', 'string', 'max:255'], 'excerpt_nb' => ['nullable', 'string'], 'body_nb' => ['nullable', 'string'], 'meta_title_nb' => ['nullable', 'string', 'max:255'], 'meta_description_nb' => ['nullable', 'string'],
            'title_ru' => ['required', 'string', 'max:255'], 'excerpt_ru' => ['nullable', 'string'], 'body_ru' => ['nullable', 'string'], 'meta_title_ru' => ['nullable', 'string', 'max:255'], 'meta_description_ru' => ['nullable', 'string'],
            ...$mediaRules,
        ]);
    }

    private function saveAboutMedia(ContentPage $page, array $values): void
    {
        foreach (ContentPage::ABOUT_MEDIA_FIELDS as $field => $role) {
            if (! array_key_exists($field, $values)) {
                continue;
            }

            if ($values[$field] === null) {
                $page->mediaAssignments()->where('role', $role)->delete();
            } else {
                $page->mediaAssignments()->updateOrCreate(['role' => $role], ['media_asset_id' => $values[$field]]);
            }
        }
    }
}
