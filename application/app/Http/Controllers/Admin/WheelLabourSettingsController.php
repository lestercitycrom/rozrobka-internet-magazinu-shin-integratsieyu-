<?php

namespace App\Http\Controllers\Admin;

use App\Modules\ServiceBooking\WheelLabourBooking;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

final class WheelLabourSettingsController
{
    public function edit(WheelLabourBooking $booking): View
    {
        return view('admin.public-service-prices.wheel-labour', [
            'settings' => $booking->settings(),
            'diameters' => range(14, 21),
            'locales' => WheelLabourBooking::LOCALES,
        ]);
    }

    public function update(Request $request): RedirectResponse
    {
        $variants = array_keys(WheelLabourBooking::VARIANTS);
        $rules = ['settings' => ['required', 'array:'.implode(',', $variants)]];
        foreach ($variants as $variant) {
            $rules["settings.{$variant}"] = ['required', 'array:diameters,nb,ru'];
            $rules["settings.{$variant}.diameters"] = ['required', 'array', 'list', 'min:1', 'max:8'];
            $rules["settings.{$variant}.diameters.*"] = ['required', 'integer', 'distinct', Rule::in(range(14, 21))];
            foreach (WheelLabourBooking::LOCALES as $locale) {
                $rules["settings.{$variant}.{$locale}"] = ['required', 'array:description,note'];
                $rules["settings.{$variant}.{$locale}.description"] = ['required', 'string', 'max:600'];
                $rules["settings.{$variant}.{$locale}.note"] = ['nullable', 'string', 'max:1000'];
            }
        }

        $values = $request->validate($rules)['settings'];
        foreach ($values as &$variant) {
            $variant['diameters'] = array_map('intval', $variant['diameters']);
            sort($variant['diameters']);
            foreach (WheelLabourBooking::LOCALES as $locale) {
                $variant[$locale]['note'] ??= '';
            }
        }
        DB::table('wheel_labour_settings')->updateOrInsert(['id' => 1], ['content' => json_encode($values, JSON_THROW_ON_ERROR)]);

        return back()->with('status', __('wheel_labour.settings_saved'));
    }
}
