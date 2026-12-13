<?php

namespace App\Modules\Content;

use App\Modules\Catalog\Models\Product;
use App\Modules\Catalog\Models\ProductMediaSource;
use App\Modules\Content\Models\MediaAsset;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

final class EasyBps
{
    public const GROUPS = ['interior' => ['basic', 'premium', 'plus'], 'polishing' => ['one', 'two', 'three'], 'repair' => ['scratch', 'dent', 'spot']];

    public const CARS = ['car', 'suv', 'xl'];

    public const COATINGS = ['wax', 'ceramic'];

    public const FROM = ['three', 'scratch', 'dent', 'spot'];

    public static function catalog(bool $lock = false): array
    {
        $prices = [];
        foreach ([
            'basic' => [1190, 1390, 1890],
            'premium' => [3490, 3990, 5290],
            'plus' => [4490, 5190, 6690],
            'one' => [3500, 4000, 5200],
            'two' => [5500, 6000, 7900],
            'three' => [7900, 9200, null],
        ] as $key => $rates) {
            $prices[$key] = array_combine(self::CARS, $rates);
        }
        foreach (['scratch' => 990, 'dent' => 1990, 'spot' => 3590] as $key => $price) {
            $prices[$key] = ['any' => $price];
        }
        $prices['wax'] = array_combine(self::CARS, [1500, 2000, 3000]);
        $prices['ceramic'] = array_combine(self::CARS, [4000, 5500, 7000]);
        $defaults = [
            'nb' => trans('easybps_content', [], 'nb'), 'ru' => trans('easybps_content', [], 'ru'),
            'prices' => $prices,
            'pickup' => array_fill_keys(array_merge(...array_values(self::GROUPS)), false),
            'images' => array_fill_keys(['hero', 'logo', 'footer', ...array_keys(self::GROUPS), ...array_merge(...array_values(self::GROUPS))], null),
        ];
        foreach (['premium', 'plus', 'one', 'two', 'three'] as $key) {
            $defaults['pickup'][$key] = true;
        }
        $query = DB::table('easybps_settings')->where('id', 1);
        $json = ($lock ? $query->lockForUpdate() : $query)->value('content');

        return array_replace_recursive($defaults, json_decode($json, true, 512, JSON_THROW_ON_ERROR));
    }

    public static function version(array $catalog): string
    {
        return hash('sha256', json_encode($catalog, JSON_THROW_ON_ERROR));
    }

    public static function media()
    {
        return MediaAsset::query()->where('is_active', true)->where('disk', 'public')
            ->whereIn('mime', ['image/jpeg', 'image/png', 'image/webp'])
            ->whereNotIn('id', ProductMediaSource::query()->select('media_asset_id')->whereNotNull('media_asset_id'))
            ->whereDoesntHave('assignments', fn ($q) => $q->where('assignable_type', Product::class));
    }

    public static function images(array $catalog): array
    {
        $assets = self::media()->whereIn('id', array_filter($catalog['images']))->pluck('path', 'id');

        return array_map(fn ($id) => isset($assets[$id]) ? Storage::disk('public')->url($assets[$id]) : null, $catalog['images']);
    }

    public static function quote(array $catalog, string $service, string $package, ?string $category, ?string $coating): array
    {
        $base = $catalog['prices'][$package][$category ?? 'any'];
        $extra = $coating ? $catalog['prices'][$coating][$category] : 0;
        $total = $base === null || $extra === null ? null : $base + $extra;
        $text = $catalog[app()->getLocale()];

        return [
            'service' => $text[$service], 'package' => $text[$package], 'category' => $category ? $text[$category] : null,
            'pickup' => $catalog['pickup'][$package], 'base' => $base,
            'coating' => $coating ? $text[$coating] : null, 'warranty' => $coating ? $text[$coating.'_warranty'] : null,
            'extra' => $extra, 'total' => $total, 'from' => in_array($package,self::FROM,true),
        ];
    }
}
