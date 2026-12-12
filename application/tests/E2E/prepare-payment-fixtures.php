<?php

declare(strict_types=1);

use App\Modules\Orders\Enums\NdiOrderStatus;
use App\Modules\Orders\Models\Order;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Str;

$database = realpath((string) getenv('DB_DATABASE'));
$testDirectory = realpath((string) getenv('PLAYWRIGHT_PHP_TEMP_DIR'));
if (PHP_SAPI !== 'cli' || getenv('E2E_FAKE_PAYMENTS') !== '1' || getenv('APP_ENV') !== 'testing'
    || getenv('DB_CONNECTION') !== 'sqlite' || !$database || !$testDirectory
    || dirname($database) !== $testDirectory || basename($database) !== 'qa.sqlite') {
    throw new RuntimeException('A private loopback test fixture is required.');
}
require dirname(__DIR__, 2).'/vendor/autoload.php';
$app = require dirname(__DIR__, 2).'/bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();
$source = Order::where('public_reference', 'ET-E2E-PAYMENT')->sole();
foreach (['ET-QA-CAPTURE', 'ET-QA-VOID'] as $ref) {
    $order = $source->replicate();
    $order->id = (string) Str::ulid();
    $order->public_reference = $ref;
    $order->idempotency_key = (string) Str::uuid();
    $order->ndi_status = $ref === 'ET-QA-CAPTURE' ? NdiOrderStatus::Accepted : NdiOrderStatus::NotSubmitted;
    $order->save();
    foreach ($source->items as $item) {
        $order->items()->save($item->replicate());
    }
    $copy = $source->paymentAttempt->replicate();
    $copy->provider = 'fake';
    $copy->idempotency_key = (string) Str::uuid();
    $copy->provider_reference = 'fixture-'.$ref;
    $copy->provider_session_reference = 'session-'.$ref;
    $order->paymentAttempt()->save($copy);
}
