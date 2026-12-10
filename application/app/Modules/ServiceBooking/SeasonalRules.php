<?php

namespace App\Modules\ServiceBooking;

use App\Modules\Content\Models\HomepagePromotion;
use Illuminate\Support\Facades\DB;

final class SeasonalRules
{
    public const DEFAULTS = [
        'evening' => 20, 'pair' => 50, 'group' => 100,
        'early' => 50, 'early_hotel' => 100, 'early_workshop' => false,
    ];

    public static function campaign(): ?HomepagePromotion
    {
        return HomepagePromotion::where('content_key', 'issue-46-offer-early-booking')->first();
    }

    public static function current(bool $lock = false): array
    {
        $row = (array) DB::table('seasonal_rules')->where('id', 1)
            ->when($lock, fn ($query) => $query->sharedLock())->first();
        $rules = array_replace(self::DEFAULTS, array_intersect_key($row, self::DEFAULTS));
        $campaign = HomepagePromotion::visibleOnHomepage()->where('content_key', 'issue-46-offer-early-booking')
            ->when($lock, fn ($query) => $query->sharedLock())->first();
        $rules['active'] = filled($campaign?->ends_on);
        $rules['early_until'] = $campaign?->ends_on;

        return $rules;
    }
}
