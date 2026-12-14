<?php

namespace App\Http\Controllers\Admin;

use App\Modules\ServiceBooking\Models\ServiceRequest;
use App\Modules\ServiceBooking\WheelLabourBooking;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

final class WheelDamagePhotoController
{
    public function __invoke(ServiceRequest $serviceRequest): StreamedResponse
    {
        $path = $serviceRequest->wheel_labour_details['photo'] ?? null;
        abort_unless(is_string($path) && preg_match('~^'.WheelLabourBooking::PHOTO_DIRECTORY.'/[A-Za-z0-9]{40}\.(?:jpg|jpeg|png|webp)$~D', $path), 404);
        $disk = Storage::disk('local');
        abort_unless($disk->exists($path), 404);

        return $disk->download($path, 'wheel-damage-'.strtolower($serviceRequest->reference).'.'.pathinfo($path, PATHINFO_EXTENSION), [
            'Cache-Control' => 'private, no-store',
            'Content-Type' => 'application/octet-stream',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }
}
