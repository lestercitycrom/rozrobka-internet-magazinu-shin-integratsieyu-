<?php

namespace App\Modules\Content\Models;

use App\Modules\Content\Enums\ContentPageStatus;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

#[Fillable([
    'content_key',
    'manifest_hash',
    'sort_order',
    'publication_status',
    'starts_on',
    'ends_on',
    'title_nb',
    'short_body_nb',
    'body_nb',
    'cta_label_nb',
    'title_ru',
    'short_body_ru',
    'body_ru',
    'cta_label_ru',
    'cta_url',
    'media_asset_id',
])]
final class HomepagePromotion extends Model
{
    use SoftDeletes;

    protected function casts(): array
    {
        return [
            'sort_order' => 'integer',
            'publication_status' => ContentPageStatus::class,
        ];
    }

    public function scopePublished(Builder $query): Builder
    {
        return $query->where('publication_status', ContentPageStatus::Published->value);
    }

    public function scopeVisibleOnHomepage(Builder $query): Builder
    {
        $today = now('Europe/Oslo')->toDateString();

        return $query->published()
            ->where(fn (Builder $dates): Builder => $dates->whereNull('starts_on')->orWhere('starts_on', '<=', $today))
            ->where(fn (Builder $dates): Builder => $dates->whereNull('ends_on')->orWhere('ends_on', '>=', $today));
    }

    /**
     * A deactivated asset must never remain publicly usable just because a
     * promotion still references it.
     */
    public function mediaAsset(): BelongsTo
    {
        return $this->belongsTo(MediaAsset::class)->where('is_active', true);
    }
}
