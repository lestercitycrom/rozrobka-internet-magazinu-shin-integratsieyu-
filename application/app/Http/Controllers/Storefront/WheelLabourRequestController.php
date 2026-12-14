<?php

namespace App\Http\Controllers\Storefront;

use App\Modules\Content\Enums\ServicePagePublicationStatus;
use App\Modules\Content\Models\ServicePage;
use App\Modules\ServiceBooking\Enums\ServiceRequestSource;
use App\Modules\ServiceBooking\Models\ServiceRequest;
use App\Modules\ServiceBooking\ServiceRequestCreator;
use App\Modules\ServiceBooking\WheelLabourBooking;
use App\Modules\ServiceBooking\WheelLabourRates;
use App\Rules\CustomerPhone;
use App\Rules\OpenBookingDay;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Throwable;

final class WheelLabourRequestController
{
    private const SNAPSHOTS = 'wheel_labour_quote_snapshots';

    public function create(Request $request, string $slug, WheelLabourBooking $booking, WheelLabourRates $rates): View
    {
        $variants = $this->availableVariants($slug);
        $locale = app()->getLocale();
        $settings = $booking->settings();
        $snapshot = $this->snapshot($variants, $settings, $rates);
        $state = [];
        foreach ($variants as $key => $serviceSlug) {
            $state[$key] = [
                'title' => __("wheel_labour.variants.{$key}"),
                'url' => route($this->prefix().'wheel-requests.create', [
                    'wheelService' => $serviceSlug, ...($key === WheelLabourBooking::BALANCING ? ['variant' => $key] : []),
                ]),
                'post' => route($this->prefix().'wheel-requests.store', $serviceSlug),
                'diameters' => $settings[$key]['diameters'],
                ...$settings[$key][$locale],
            ];
        }

        $active = $request->old('service_variant', $request->query('variant'));
        if (! is_string($active) || ! isset($variants[$active])) {
            $active = array_search($slug, $variants, true);
        }
        $diameter = (int) $request->old('diameter');
        $hasDiameter = in_array($diameter, $state[$active]['diameters'], true);
        $count = $this->wheelCount($active, $request->old('wheel_count'));
        $amount = $snapshot['quotes'][$active][$diameter][$count ?? 0] ?? null;
        $snapshots = $request->session()->get(self::SNAPSHOTS, []);
        $token = $request->old('submission_token');
        $knownCurrent = is_string($token) && ($snapshots[$token] ?? null) === $snapshot['version'];
        $needsQuoteReview = Str::isUuid($token) && ! $knownCurrent;
        if (! $knownCurrent) {
            $token = (string) Str::uuid();
        }
        unset($snapshots[$token]);
        $snapshots[$token] = $snapshot['version'];
        $request->session()->put(self::SNAPSHOTS, array_slice($snapshots, -20, null, true));

        return view('storefront.requests.wheel-labour', [
            'active' => $active,
            'activeSettings' => $state[$active],
            'locale' => $locale,
            'prefix' => $this->prefix(),
            'today' => $this->today(),
            'amount' => $amount,
            'needsQuoteSelection' => $active !== WheelLabourBooking::REPAIR && (! $hasDiameter || ! $count),
            'needsQuoteReview' => $needsQuoteReview,
            'submissionToken' => $token,
            'formState' => [
                'variants' => $state,
                'quotes' => $snapshot['quotes'],
                'labels' => [
                    'chooseSize' => __('wheel_labour.choose_size'),
                    'fill' => __('wheel_labour.quote_fill'),
                    'manual' => __('wheel_labour.quote_manual'),
                    'total' => __('wheel_labour.quote_total'),
                ],
            ],
        ]);
    }

    public function store(Request $request, string $slug, WheelLabourBooking $booking, ServiceRequestCreator $creator, WheelLabourRates $rates): RedirectResponse
    {
        $token = $request->validate(['submission_token' => ['required', 'uuid']])['submission_token'];
        $fingerprint = $this->sessionFingerprint($request);
        // A successfully recorded request always keeps its original quote, even if prices change before a retry.
        $completedId = DB::table('service_request_submissions')->where('token', $token)
            ->where('source', ServiceRequestSource::Public->value)->where('session_fingerprint', $fingerprint)
            ->value('service_request_id');
        if ($completedId !== null) {
            $completed = ServiceRequest::query()->whereNotNull('wheel_labour_details')->find($completedId);
            if ($completed !== null) {
                return redirect()->route($this->prefix().'wheel-requests.thanks', $completed->reference);
            }
        }

        $variants = $this->availableVariants($slug);
        $variant = $request->input('service_variant');
        $settings = $booking->settings();
        $snapshot = $this->snapshot($variants, $settings, $rates);
        if ($request->session()->get(self::SNAPSHOTS.'.'.$token) !== $snapshot['version']) {
            throw ValidationException::withMessages(['quote_version' => __('wheel_labour.quote_changed')])
                ->redirectTo(route($this->prefix().'wheel-requests.create', $slug));
        }

        $sizeOptions = is_string($variant) ? ($settings[$variant]['diameters'] ?? []) : [];
        $data = $request->validate([
            'service_variant' => ['required', 'string', Rule::in(array_keys($variants))],
            'diameter' => ['required', 'integer', Rule::in($sizeOptions)],
            'wheel_count' => ['exclude_if:service_variant,'.WheelLabourBooking::REPAIR, 'required', 'integer', 'between:1,4'],
            'wheel_position' => ['required', 'string', Rule::in(WheelLabourBooking::POSITIONS)],
            'name' => ['required', 'string', 'max:120'],
            'phone' => ['required', 'string', 'max:24', new CustomerPhone],
            'registration_number' => ['required', 'string', 'max:32'],
            'email' => ['nullable', 'email', 'max:255'],
            'preferred_date' => ['bail', 'required', 'date_format:Y-m-d', 'after_or_equal:'.$this->today(), new OpenBookingDay],
            'note' => ['nullable', 'string', 'max:2000'],
            'damage_photo' => [
                Rule::prohibitedIf($variant !== WheelLabourBooking::REPAIR), 'nullable', 'image', 'mimes:jpg,jpeg,png,webp',
                'max:5120', 'dimensions:max_width=10000,max_height=10000',
            ],
            'consent' => ['accepted'],
            'website' => ['prohibited'],
        ], attributes: [
            'diameter' => __('wheel_labour.diameter'),
            'wheel_count' => __('wheel_labour.quantity'),
            'wheel_position' => __('wheel_labour.position'),
            'damage_photo' => __('wheel_labour.photo'),
            'registration_number' => __('service_requests.registration_number'),
            'preferred_date' => __('booking.date'),
        ]);

        $variant = $data['service_variant'];
        $disk = Storage::disk('local');
        $path = null;
        try {
            if ($request->hasFile('damage_photo')) {
                $path = $request->file('damage_photo')->store(WheelLabourBooking::PHOTO_DIRECTORY, 'local');
                if (! is_string($path)) {
                    throw ValidationException::withMessages(['damage_photo' => __('wheel_labour.photo_error')]);
                }
            }
            $item = $creator->createPublic([
                ...$data,
                'submission_token' => $token,
                'fulfilment' => 'workshop',
                'booking_mode' => 'manual',
                'tire_size' => 'R'.$data['diameter'],
                'wheel_count' => $this->wheelCount($variant, $data['wheel_count'] ?? null),
                'registration_number' => Str::upper($data['registration_number']),
            ], $variants[$variant], $fingerprint, app()->getLocale(), [
                'position' => $data['wheel_position'],
                'photo' => $path,
            ], wheelRateMatrix: $snapshot['matrix']);
        } catch (Throwable $exception) {
            if (is_string($path)) {
                $disk->delete($path);
            }
            throw $exception;
        }

        if (is_string($path) && ($item->wheel_labour_details['photo'] ?? null) !== $path) {
            $disk->delete($path); // A duplicate submission must never replace the original attachment.
        }
        if ($item->wheel_labour_details === null) {
            throw ValidationException::withMessages(['submission_token' => __('service_requests.validation.submission_conflict')]);
        }

        return redirect()->route($this->prefix().'wheel-requests.thanks', $item->reference);
    }

    public function thanks(Request $request, string $reference): View
    {
        $scope = $request->session()->get('service_request_scope');
        abort_unless(is_string($scope), 404);
        $item = ServiceRequest::query()->where('reference', $reference)->whereNotNull('wheel_labour_details')->firstOrFail();
        abort_unless(DB::table('service_request_submissions')->where('service_request_id', $item->id)
            ->where('session_fingerprint', hash('sha256', $scope))->exists(), 404);

        return view('storefront.requests.wheel-labour-thanks', [
            'reference' => $item->reference,
            'position' => $item->wheel_labour_details['position'],
        ]);
    }

    private function availableVariants(string $slug): array
    {
        $published = ServicePage::query()->whereIn('slug', WheelLabourBooking::SLUGS)
            ->where('publication_status', ServicePagePublicationStatus::Published->value)->pluck('slug')->all();
        abort_unless(in_array($slug, $published, true), 404);

        return array_filter(WheelLabourBooking::VARIANTS, fn (string $candidate): bool => in_array($candidate, $published, true));
    }

    private function snapshot(array $variants, array $settings, WheelLabourRates $rates): array
    {
        $locale = app()->getLocale();
        $matrix = $rates->matrix();
        $quotes = [];
        $editorial = [];
        foreach ($variants as $key => $slug) {
            $editorial[$key] = [$slug, $settings[$key][$locale], $settings[$key]['diameters']];
            foreach ($settings[$key]['diameters'] as $size) {
                foreach (range(1, 4) as $quantity) {
                    $quotes[$key][$size][$quantity] = $rates->amount($matrix, $key, $size, $quantity);
                }
            }
        }
        $version = hash('sha256', json_encode([$locale, $editorial, $quotes], JSON_THROW_ON_ERROR));

        return compact('matrix', 'quotes', 'version');
    }

    private function sessionFingerprint(Request $request): string
    {
        $scope = $request->session()->get('service_request_scope');
        if (! is_string($scope) || $scope === '') {
            $scope = (string) Str::uuid();
            $request->session()->put('service_request_scope', $scope);
        }

        return hash('sha256', $scope);
    }

    private function wheelCount(string $variant, mixed $count): ?int
    {
        return $variant !== WheelLabourBooking::REPAIR && is_scalar($count) && in_array((int) $count, range(1, 4), true)
            ? (int) $count
            : null;
    }

    private function prefix(): string
    {
        return app()->getLocale() === 'ru' ? 'storefront.preview.' : 'storefront.';
    }

    private function today(): string
    {
        return now((string) config('service_booking.timezone', 'Europe/Oslo'))->format('Y-m-d');
    }
}
