<?php

namespace App\Http\Controllers;

use App\Modules\Content\EasyBps;
use App\Modules\ServiceBooking\CustomerPhoneNormalizer;
use App\Modules\ServiceBooking\Models\ServiceRequest;
use App\Rules\CustomerPhone;
use App\Rules\OpenBookingDay;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Ramsey\Uuid\Uuid;

final class EasyBpsController extends Controller
{
    public function show()
    {
        $catalog = EasyBps::catalog();

        return view('easybps.show', [
            'catalog' => $catalog, 't' => $catalog[app()->getLocale()], 'images' => EasyBps::images($catalog),
            'groups' => EasyBps::GROUPS, 'cars' => EasyBps::CARS, 'coatings' => EasyBps::COATINGS,
            'version' => EasyBps::version($catalog), 'today' => now('Europe/Oslo')->toDateString(),
        ]);
    }

    public function edit()
    {
        $catalog = EasyBps::catalog();

        return view('easybps.edit', ['catalog' => $catalog, 'version' => EasyBps::version($catalog), 'assets' => EasyBps::media()->latest()->get()]);
    }

    public function update(Request $request)
    {
        $assets = EasyBps::media()->pluck('id')->all();
        DB::transaction(function () use ($request, $assets) {
            $catalog = EasyBps::catalog(true);
            $rules = ['version' => ['required', Rule::in([EasyBps::version($catalog)])]];
            foreach (Arr::dot($catalog) as $field => $value) {
                $rules[$field] = match (explode('.', $field)[0]) {
                    'prices' => ['present', 'nullable', 'integer', 'min:1', 'max:999999'],
                    'pickup' => ['required', 'boolean'],
                    'images' => ['present', 'nullable', 'string', Rule::in($assets)],
                    default => ['required', 'string', 'max:2000'],
                };
            }
            $data = $request->validate($rules, ['version.in' => __('easybps.changed')]);
            foreach (Arr::dot($catalog) as $field => $old) {
                $value = data_get($data, $field);
                data_set($catalog, $field, match (explode('.', $field)[0]) {
                    'prices' => $value === null ? null : (int) $value,
                    'pickup' => (bool) $value,
                    default => $value,
                });
            }
            DB::table('easybps_settings')->where('id', 1)->update(['content' => json_encode($catalog, JSON_THROW_ON_ERROR)]);
        });

        return back()->with('status', __('easybps.saved'));
    }

    public function store(Request $request, CustomerPhoneNormalizer $phones)
    {
        $selection = $request->validate([
            'service' => ['required', 'string', Rule::in(array_keys(EasyBps::GROUPS))],
            'token' => ['required', 'uuid'], 'version' => ['required', 'string'],
        ]);
        $service = $selection['service'];
        $data = $request->validate([
            'package' => ['required', 'string', Rule::in(EasyBps::GROUPS[$service])],
            'category' => $service === 'repair' ? ['missing'] : ['required', 'string', Rule::in(EasyBps::CARS)],
            'coating' => $service === 'polishing' ? ['nullable', 'string', Rule::in(EasyBps::COATINGS)] : ['missing'],
            'photos' => $service === 'repair' ? ['sometimes', 'array', 'max:4'] : ['missing'],
            'photos.*' => ['required', 'image', 'mimes:jpeg,jpg,png,webp', 'max:5120', 'dimensions:max_width=10000,max_height=10000'],
            'name' => ['required', 'string', 'max:120'],
            'phone' => ['required', 'string', 'max:32', new CustomerPhone],
            'email' => ['nullable', 'email', 'max:255'],
            'registration' => ['required', 'string', 'max:32', 'regex:/^[\pL\d][\pL\d -]*$/u'],
            'date' => ['bail', 'required', 'date_format:Y-m-d', 'after_or_equal:'.now('Europe/Oslo')->toDateString(), new OpenBookingDay],
            'note' => ['nullable', 'string', 'max:2000'], 'consent' => ['accepted'],
        ]);
        $token = Uuid::uuid5(Uuid::NAMESPACE_URL, $request->session()->getId().':easybps:'.$selection['token'])->toString();
        $files = [];
        try {
            $reference = DB::transaction(function () use ($request, $phones, $selection, $service, $data, $token, &$files) {
                $catalog = EasyBps::catalog(true);
                $existing = ServiceRequest::where('submission_token', $token)->first();
                if ($existing) {
                    return $existing->reference;
                }
                if (! hash_equals(EasyBps::version($catalog), $selection['version'])) {
                    throw ValidationException::withMessages(['version' => __('easybps.changed')]);
                }
                $quote = EasyBps::quote($catalog, $service, $data['package'], $data['category'] ?? null, $data['coating'] ?? null);
                $address = $request->validate(['address' => $quote['pickup'] ? ['required', 'string', 'max:255'] : ['missing']]);
                foreach ($data['photos'] ?? [] as $file) {
                    $path = $file->store('easybps-damage', 'local');
                    if (! $path) {
                        throw ValidationException::withMessages(['photos' => __('easybps.failure')]);
                    }
                    $files[] = $path;
                }
                $minor = $quote['total'] === null ? null : $quote['total'] * 100;
                $item = new ServiceRequest([
                    'reference' => 'BPS-'.Str::upper(Str::random(12)), 'submission_token' => $token,
                    'locale' => app()->getLocale(), 'source' => 'public', 'status' => 'new', 'service_slug' => 'easybps',
                    'service_variant' => $data['package'], 'fulfilment' => 'workshop', 'preferred_date' => $data['date'],
                    'name' => $data['name'], 'phone' => $data['phone'], 'phone_normalized' => $phones->normalize($data['phone']),
                    'registration_number' => Str::upper($data['registration']), 'address' => $address['address'] ?? null,
                    'email' => $data['email'] ?? null, 'note' => $data['note'] ?? null, 'consent_at' => now(),
                    'quote_min_minor' => $minor, 'quote_max_minor' => $quote['from'] ? null : $minor, 'quote_currency' => 'NOK',
                ]);
                $item->easybps_details = json_encode([...$quote, 'photos' => $files], JSON_THROW_ON_ERROR);
                $item->save();

                return $item->reference;
            });
        } catch (\Throwable $error) {
            Storage::disk('local')->delete($files);
            throw $error;
        }

        return response()->json(['reference' => $reference]);
    }

    public function photo(ServiceRequest $request, int $index)
    {
        $details = json_decode($request->easybps_details ?? '{}', true);
        $path = $details['photos'][$index] ?? null;
        abort_unless(is_string($path) && preg_match('~^easybps-damage/[a-zA-Z0-9]+\.(jpg|jpeg|png|webp)$~', $path), 404);
        abort_unless(Storage::disk('local')->exists($path), 404);

        return Storage::disk('local')->download($path, 'EasyBPS-'.($index + 1).'.'.pathinfo($path,PATHINFO_EXTENSION), [
            'Cache-Control' => 'private, no-store', 'X-Content-Type-Options' => 'nosniff',
        ]);
    }
}
