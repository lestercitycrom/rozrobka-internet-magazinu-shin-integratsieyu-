<?php

namespace App\Rules;

use Closure;
use DateTimeImmutable;
use Illuminate\Contracts\Validation\ValidationRule;

/** Customer requests are calendar days in Oslo, not converted timestamps. */
final class OpenBookingDay implements ValidationRule
{
    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        // bail + date_format:Y-m-d handle missing or malformed values first.
        $day = DateTimeImmutable::createFromFormat('!Y-m-d', $value);
        if ($day && $day->format('N') === '7') {
            $fail(__('booking_calendar.public.closed_sunday'));
        }
    }
}
