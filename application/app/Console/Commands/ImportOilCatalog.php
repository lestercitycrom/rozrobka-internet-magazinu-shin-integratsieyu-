<?php

namespace App\Console\Commands;

use App\Modules\OilCatalog\OilCatalogImport;
use App\Modules\OilCatalog\OilSnapshot;
use Illuminate\Console\Command;
use RuntimeException;
use Throwable;

class ImportOilCatalog extends Command
{
    protected $signature = 'easytire:import-oil-catalog {archive : Local private review ZIP}
        {--dry-run : Validate and count without using the application database}
        {--max-mib=1024 : Maximum size of the ZIP and its SQLite member, in MiB (1–16384)}';

    protected $description = 'Import passenger cars with separate service fills and reference estimates.';

    public function handle(OilCatalogImport $import, OilSnapshot $snapshot): int
    {
        if (! extension_loaded('zip') || ! extension_loaded('pdo_sqlite')) {
            $this->error('The CLI needs zip and pdo_sqlite.');

            return self::FAILURE;
        }
        $limit = filter_var($this->option('max-mib'), FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => 16384]]);
        if ($limit === false) {
            $this->error('--max-mib must be between 1 and 16384.');

            return self::FAILURE;
        }
        try {
            $summary = $import->run($snapshot, $this->argument('archive'), (bool) $this->option('dry-run'), $limit);
        } catch (Throwable $e) {
            // Do not print source data, queries, paths or credentials on parse/driver failures.
            $reason = $e::class === RuntimeException::class ? $e->getMessage() : 'Invalid snapshot or unavailable database.';
            $this->error('Import failed. '.$reason.' No changes published.');

            return self::FAILURE;
        }
        $this->info(sprintf('%s: %d vehicles, %d known service fills, %d estimates, %d unknown; %d rows changed.',
            $this->option('dry-run') ? 'Validated' : 'Imported', $summary['vehicles'], $summary['known'],
            $summary['estimated'], $summary['vehicles'] - $summary['known'] - $summary['estimated'], $summary['changed']));

        return self::SUCCESS;
    }
}
