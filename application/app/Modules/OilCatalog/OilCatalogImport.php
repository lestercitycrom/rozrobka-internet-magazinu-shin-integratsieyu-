<?php

namespace App\Modules\OilCatalog;

use Illuminate\Support\Facades\DB;

final class OilCatalogImport
{
    private const CARD_FIELDS = ['engine_code', 'fuel', 'service_fill_ml', 'captured_at', 'source_response_id'];

    /** @return array{vehicles: int, known: int, changed: int} */
    public function run(OilSnapshot $snapshot, string $path, bool $dryRun, int $maxMib): array
    {
        $import = function () use ($snapshot, $path, $dryRun, $maxMib): array {
            $vehicles = $known = $changed = 0;
            $batch = [];
            foreach ($snapshot->rows($path, $maxMib) as $row) {
                $vehicles++;
                $known += (int) ($row['service_fill_ml'] !== null);
                if (! $dryRun) {
                    $batch[] = $row;
                    if (count($batch) === 50) {
                        $changed += $this->merge($batch);
                        $batch = [];
                    }
                }
            }

            return ['vehicles' => $vehicles, 'known' => $known, 'changed' => $changed + $this->merge($batch)];
        };

        return $dryRun ? $import() : DB::transaction($import, 3);
    }

    private function merge(array $batch): int
    {
        if ($batch === []) {
            return 0;
        }
        $table = DB::table('oil_catalog_vehicles');
        $existing = (clone $table)->whereIn('id', array_column($batch, 'id'))->lockForUpdate()->get()->keyBy('id');
        $changed = [];
        foreach ($batch as $row) {
            $current = $existing->get($row['id']);
            if ($current) {
                $selectorNew = $row['selector_updated_at'] > ($current->selector_updated_at ?? '');
                $cardNew = $row['captured_at'] !== null &&
                    [$row['captured_at'], $row['source_response_id']] > [$current->captured_at ?? '', (int) $current->source_response_id];
                if (! $selectorNew && ! $cardNew) {
                    continue;
                }
                foreach ($row as $field => $value) {
                    if (in_array($field, self::CARD_FIELDS, true) ? ! $cardNew : ! $selectorNew) {
                        $row[$field] = $current->$field;
                    }
                }
            }
            $changed[] = $row;
        }
        if ($changed !== []) {
            $table->upsert($changed, ['id']);
        }

        return count($changed);
    }
}
