<?php

namespace App\Modules\Content\Models;

use App\Modules\Content\Enums\ContentPageStatus;
use Carbon\CarbonImmutable;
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

    public function publicExcerpt(string $locale): ?string
    {
        $copy = $this->getAttribute('short_body_'.$locale);
        if ($this->content_key !== 'issue-46-offer-early-booking' || ! filled($this->ends_on)) {
            return $copy;
        }
        $seed = $locale === 'ru' ? 'Закажите замену колёс на дому до 25 сентября.' : 'Bestill dekkskift hjemme før 25. september.';
        if ($copy !== $seed) {
            return $copy;
        }
        $date = CarbonImmutable::parse($this->ends_on)->format('d.m.Y');

        return $locale === 'ru' ? "Закажите выездную замену колёс по {$date} включительно." : "Bestill dekkskift hjemme senest {$date}.";
    }

    public function scopePublished(Builder $query): Builder
    {
        return $query->where('publication_status', ContentPageStatus::Published->value);
    }

    public function scopeVisibleOnHomepage(Builder $query): Builder
    {
        $today = now('Europe/Oslo')->toDateString();

        return $query->published()
            ->where(fn (Builder $q) => $q->whereNull('content_key')->orWhere('content_key', '!=', 'issue-46-offer-early-booking')->orWhereNotNull('ends_on'))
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
