<?php

declare(strict_types=1);

use App\Modules\Payments\Contracts\PaymentGateway;
use App\Modules\Payments\Data\PaymentTransactionResult;
use App\Modules\Payments\Enums\ProviderPaymentState;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;
use Tests\Support\FakePaymentGateway;

if (PHP_SAPI !== 'cli-server' || ($_SERVER['SERVER_NAME'] ?? '') !== '127.0.0.1'
    || getenv('E2E_FAKE_PAYMENTS') !== '1' || getenv('APP_ENV') !== 'testing'
    || getenv('DB_CONNECTION') !== 'sqlite' || basename((string) getenv('DB_DATABASE')) !== 'qa.sqlite') {
    http_response_code(403);
    exit;
}
require dirname(__DIR__, 2).'/vendor/autoload.php';
$app = require dirname(__DIR__, 2).'/bootstrap/app.php';
$app->booted(function () use ($app): void {
    Http::preventStrayRequests();
    config(['payments.enabled' => true, 'payments.provider' => 'fake']);
    $gateway = new FakePaymentGateway;
    // Reconciliation reads the explicit fixture, never a provider endpoint.
    foreach (['ET-QA-CAPTURE', 'ET-QA-VOID'] as $ref) {
        $id = 'fixture-'.$ref;
        $gateway->transactions[$id] = new PaymentTransactionResult($id, 'session-'.$ref, $ref,
            ProviderPaymentState::Authorized, 2000, 'NOK', 'AUTHORIZED');
    }
    $app->instance(PaymentGateway::class, $gateway);
});
$app->handleRequest(Request::capture());
