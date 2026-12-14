<?php

namespace App\Modules\Content\Models;

use App\Modules\Content\Enums\ServicePagePublicationStatus;
use App\Modules\Content\Enums\ServiceRequestFlow;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\MorphMany;

#[Fillable(['slug', 'canonical_path', 'sort_order', 'publication_status', 'request_flow', 'title_nb', 'excerpt_nb', 'body_nb', 'seo_title_nb', 'seo_description_nb', 'title_ru', 'excerpt_ru', 'body_ru', 'seo_title_ru', 'seo_description_ru'])]
class ServicePage extends Model
{
    protected $attributes = [
        'request_flow' => ServiceRequestFlow::Generic->value,
    ];

    protected function casts(): array
    {
        return [
            'sort_order' => 'integer',
            'other_form' => 'array',
            'publication_status' => ServicePagePublicationStatus::class,
            'request_flow' => ServiceRequestFlow::class,
        ];
    }

    public function supportsOtherForm(): bool
    {
        return $this->request_flow === ServiceRequestFlow::Generic && ! in_array($this->slug, [
            'mobilt-dekkskift', 'dekkverksted', 'dekkskift', 'dekkskift-tromso', 'dekkskift-verksted',
            'hjulskift', 'sesongskift', 'tesla-og-elbil', 'bobil-og-varebil', 'dekkhotell',
            'dekk-felg-og-hjulpakker', 'omlegging-balansering', 'dekkreparasjon', 'tpms-sensor', 'easybps',
        ], true);
    }

    public function mediaAssignments(): MorphMany
    {
        return $this->morphMany(MediaAssignment::class, 'assignable');
    }

    public function hero(): ?MediaAsset
    {
        return $this->mediaAssignments()->where('role', 'hero')->with('asset')->first()?->asset;
    }
}
