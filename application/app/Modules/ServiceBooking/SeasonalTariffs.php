<?php

namespace App\Modules\ServiceBooking;

use Illuminate\Validation\ValidationException;

final readonly class SeasonalTariffs
{
    public function __construct(public array $prices, public array $rules) {}

    public function signature(): string
    {
        return hash_hmac('sha256', json_encode(
            ['seasonal-v1', $this->prices, $this->rules], JSON_THROW_ON_ERROR,
        ), app('encrypter')->getKey());
    }

    public function requireCurrent(?string $submitted): void
    {
        if (! hash_equals($this->signature(), $submitted ?? '')) {
            throw ValidationException::withMessages(['seasonal_version' => __('seasonal.changed')]);
        }
    }
}
