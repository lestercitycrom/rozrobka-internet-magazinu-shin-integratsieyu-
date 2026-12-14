<?php

use App\Models\User;
use App\Modules\Catalog\Models\SupplierSku;
use App\Modules\Identity\Enums\UserRole;
use App\Modules\NdiImport\NdiBundleImporter;
use App\Modules\Pricing\Models\PricingRule;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;

$root = dirname(__DIR__, 2);
$db = realpath((string) getenv('DB_DATABASE'));
if (PHP_SAPI !== 'cli' || getenv('APP_ENV') !== 'testing' || getenv('DB_CONNECTION') !== 'sqlite'
    || ! $db || basename($db) !== 'audit.sqlite' || filesize($db) !== 0
    || ! str_starts_with(basename(dirname($db)), 'admin-catalog-') || ! getenv('E2E_CATALOG_PASSWORD')) {
    throw new LogicException('A new, empty, disposable admin-catalog SQLite file is required.');
}
require $root.'/vendor/autoload.php';
$app = require $root.'/bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();
set_exception_handler(static function (Throwable $exception): never {
    fwrite(STDERR, get_class($exception).': '.$exception->getMessage().PHP_EOL);
    exit(1);
});
if ($app->configurationIsCached() || ! $app->environment('testing') || config('database.default') !== 'sqlite'
    || realpath(config('database.connections.sqlite.database')) !== $db || config('database.connections.sqlite.url')) {
    throw new LogicException('Unexpected test database configuration.');
}
Http::preventStrayRequests();
config()->set([
    'ndi.raw_disk' => 'admin-audit',
    'filesystems.disks.admin-audit' => ['driver' => 'local', 'root' => dirname($db).'/imports'],
    'ndi.catalog_currency' => 'NOK', 'ndi.media_sync_enabled' => false, 'ndi.media_hosts' => ['example.invalid'],
    'ndi.parser_version' => 'e2e-admin-catalog',
]);
if (Artisan::call('migrate', ['--force' => true]) !== 0) {
    throw new RuntimeException('Disposable admin catalog database migration failed.');
}
User::query()->make()->forceFill(['email' => 'catalog-owner@example.test', 'name' => 'E2E catalog owner',
    'role' => UserRole::Owner, 'locale' => 'nb', 'is_active' => true, 'password' => Hash::make(getenv('E2E_CATALOG_PASSWORD')),
])->save();
$bundle = array_map(fn ($name) => $root.'/tests/Fixtures/Ndi/'.$name, ['tires_valid.xlsx', 'wheels_valid.xlsx', 'stock_all_warehouses.xlsx']);
$outcome = app(NdiBundleImporter::class)->import($bundle, 'test', isRedacted: true, observedAt: CarbonImmutable::now());
if (! $outcome->published() || $outcome->rejectedCount !== 0) {
    throw new RuntimeException('Synthetic workbook import did not succeed.');
}
$fixtures = [];
foreach (['0001234567890', 'TEST-WHEEL-001', 'TEST-WHEEL-003'] as $sku) {
    $product = SupplierSku::query()->where('external_sku', $sku)->firstOrFail()->product;
    $fixtures[] = ['sku' => $sku, 'id' => $product->id, 'title' => $product->title];
    // Deliberately limit computable prices to these SKUs. The third has a zero source price.
    PricingRule::create(['name' => 'Audit '.$sku, 'scope' => 'sku', 'scope_key' => $sku,
        'source_price_list_code' => 'ndi-file-current', 'source_tax_mode' => 'gross', 'currency' => 'NOK',
        'markup_basis_points' => 0, 'fixed_markup_minor' => 0, 'rounding_increment_minor' => 100,
        'priority' => 1, 'is_active' => true]);
}
echo json_encode(['products' => $fixtures, 'run' => $outcome->runId, 'created' => $outcome->createdCount], JSON_THROW_ON_ERROR);
