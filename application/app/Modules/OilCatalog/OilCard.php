<?php

namespace App\Modules\OilCatalog;

use RuntimeException;

final class OilCard
{
    public static function label(mixed $value): string
    {
        if (! is_string($value) || trim($value) === '' || mb_strlen($value) > 255
            || preg_match('~[[:cntrl:]]|<[/!a-z]|://|www\.~iu', $value)) {
            throw new RuntimeException('Invalid vehicle label.');
        }

        return trim($value);
    }

    public static function details(array $vehicle, array $response): array
    {
        $unknown = ['engine_code' => null, 'fuel' => null, 'service_fill_ml' => null, 'estimated_fill_ml' => null];
        if ($response['response_status'] !== 'ok') {
            return $unknown;
        }
        $type = json_decode($response['response_json'] ?? 'null', true, flags: JSON_THROW_ON_ERROR)['data']['type'] ?? [];
        $checks = json_decode($response['checks_json'], true, flags: JSON_THROW_ON_ERROR);
        if (($checks['ok'] ?? false) !== true || ($checks['issues'] ?? null) !== []
            || ($type['id'] ?? null) !== $vehicle['type_id']
            || ($type['model']['id'] ?? null) !== $vehicle['model_id']
            || ($type['model']['make']['id'] ?? null) !== $vehicle['make_id']) {
            return $unknown;
        }
        $details = $unknown;
        $details['fuel'] = empty($type['fuel']) ? null : self::label($type['fuel']);
        $components = $type['components'] ?? null;
        if (! is_array($components) || ! array_is_list($components) || count($components) !== $response['components_count']) {
            return $details;
        }
        $engines = array_values(array_filter($components, static fn ($c) => ($c['componentCategoryId'] ?? null) === 1));
        if (count($engines) !== 1 || self::token($engines[0]['componentName'] ?? null) !== 'engine') {
            return $details;
        }
        $engine = $engines[0];
        $details['engine_code'] = empty($engine['componentCode']) ? null : self::label($engine['componentCode']);
        $capacities = $engine['capacities'] ?? null;
        if (! is_array($capacities) || ! array_is_list($capacities)) {
            return $details;
        }
        $fill = null;
        foreach ($capacities as $capacity) {
            $item = self::token($capacity['item'] ?? null);
            if ($item === 'filter capacity') {
                continue;
            }
            if ($item !== 'capacity') {
                return $details;
            }
            // Only an explicitly blank qualifier is usable as a reference estimate.
            if (! is_string($capacity['condition'] ?? null)) {
                return $details;
            }
            $condition = self::token($capacity['condition']);
            if (in_array($condition, ['dry fill', 'initial fill', 'overhaul capacity'], true)) {
                continue;
            }
            $number = $capacity['value'] ?? null;
            if ($fill !== null || ! in_array($condition, ['service fill', ''], true)
                || ! in_array(self::token($capacity['text'] ?? null), ['liter', 'litre', 'l'], true)
                || ! is_string($number) || ! preg_match('/^(\d{1,2})(?:[,.](\d{1,3})0*)?$/D', trim($number), $parts)) {
                return $details;
            }
            $ml = (int) $parts[1] * 1000 + (int) str_pad($parts[2] ?? '', 3, '0');
            if ($ml <= 0) {
                return $details;
            }
            $fill = [$condition === '' ? 'estimated_fill_ml' : 'service_fill_ml' => $ml];
        }
        return array_replace($details, $fill ?? []);
    }

    private static function token(mixed $value): string
    {
        return is_string($value) ? strtolower(trim($value)) : '';
    }
}
