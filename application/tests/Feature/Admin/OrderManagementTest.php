<?php

use App\Models\User;
use App\Modules\Orders\Enums\FulfilmentMethod;
use App\Modules\Orders\Enums\NdiOrderStatus;
use App\Modules\Orders\Enums\OrderStatus;
use App\Modules\Orders\Enums\PaymentStatus;
use App\Modules\Orders\Exceptions\InvalidOrderTransition;
use App\Modules\Orders\Models\Order;
use App\Modules\Orders\TransitionOrder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;

uses(RefreshDatabase::class);

test('guests and customers cannot access order administration', function (): void {
    $this->get('/admin/orders')->assertRedirect(route('admin.login'));
    $this->actingAs(User::factory()->customer()->create())->get('/admin/orders')->assertForbidden();
});

test('admin filters orders, sees detail snapshots, and dashboard exposes no customer pii', function (): void {
    $admin = User::factory()->owner()->create();
    $order = adminOrder(['public_reference' => 'ET-FILTER', 'customer_email' => 'person@example.test', 'subtotal_minor' => 300, 'total_minor' => 300]);
    $order->items()->create(['external_sku' => '001', 'product_title' => 'Tyre', 'quantity' => 1, 'unit_price_minor' => 100, 'line_total_minor' => 100, 'currency' => 'NOK', 'product_snapshot' => ['brand' => 'B'], 'pricing_snapshot' => ['rule_name' => 'Rule']]);
    $order->serviceItems()->create(['service_code' => 'mounting', 'title_nb' => 'Montering', 'title_ru' => 'Монтаж', 'applicability' => 'tire', 'billing_mode' => 'per_item', 'quantity' => 1, 'unit_price_minor' => 200, 'line_total_minor' => 200, 'currency' => 'NOK', 'service_snapshot' => ['code' => 'mounting']]);
    $this->actingAs($admin)->get('/admin/orders?q=ET-FILTER&status=pending_review')->assertOk()->assertSee('ET-FILTER')->assertSee('Til gjennomgang')->assertSee('Ikke startet')->assertSee('Ikke sendt')->assertSee('1,00 NOK')->assertSee('2,00 NOK');
    $this->actingAs($admin)->get('/admin/orders/'.$order->id)->assertOk()->assertSee(__('order_ui.immutable_snapshot'))->assertSee('Montering')->assertSee('Tjenestesum')->assertSee('2,00 NOK')->assertSee(__('order_ui.order_workflow_warning'))->assertSee('action="'.route('admin.orders.transition', $order).'"', false)->assertSee('name="note" required', false)->assertDontSee('Mark paid')->assertDontSee('Submit NDI')->assertDontSee('product_snapshot')->assertDontSee('<pre>', false);
    $this->actingAs($admin)->get('/admin')->assertOk()->assertDontSee('person@example.test')->assertDontSee('ET-FILTER');
});

test('invalid order filters are rejected safely', function (): void {
    $this->actingAs(User::factory()->owner()->create())->get('/admin/orders?status=invalid')->assertStatus(422);
});

test('valid enum order filter is applied', function (): void {
    $admin = User::factory()->owner()->create();
    adminOrder(['public_reference' => 'ET-VALID']);
    $this->actingAs($admin)->get('/admin/orders?status=pending_review')->assertOk()->assertSee('ET-VALID')->assertSee('Til gjennomgang');
});

test('admin order detail localizes ordered service snapshots to Russian', function (): void {
    $admin = User::factory()->owner()->create(['locale' => 'ru']);
    $order = adminOrder();
    $order->serviceItems()->create(['service_code' => 'mounting', 'title_nb' => 'Montering', 'title_ru' => 'Монтаж', 'applicability' => 'tire', 'billing_mode' => 'per_item', 'quantity' => 2, 'unit_price_minor' => 5000, 'line_total_minor' => 10000, 'currency' => 'NOK', 'service_snapshot' => ['code' => 'mounting']]);

    $this->actingAs($admin)->get('/admin/orders/'.$order->id)->assertOk()->assertSee('Монтаж')->assertSee('Дополнительные услуги');
});

test('admin can execute an allowed transition and history is retained', function (): void {
    $admin = User::factory()->owner()->create();
    $order = adminOrder();
    $this->actingAs($admin)->post('/admin/orders/'.$order->id.'/transition', ['status' => 'awaiting_payment', 'note' => 'Reviewed'])->assertRedirect();
    expect($order->fresh()->status)->toBe(OrderStatus::AwaitingPayment)->and($order->statusHistory()->count())->toBe(1);
});

test('cancelled and failed transitions require notes and invalid transitions are rejected', function (): void {
    $admin = User::factory()->owner()->create();
    $order = adminOrder();
    $this->actingAs($admin)->post('/admin/orders/'.$order->id.'/transition', ['status' => 'cancelled'])->assertSessionHasErrors('note');
    expect(fn () => app(TransitionOrder::class)->execute($order, OrderStatus::Fulfilled, $admin, 'no'))
        ->toThrow(InvalidOrderTransition::class);
});

test('a local status edit cannot claim a provider refund; fully refunded and legacy manual orders remain supported', function (): void {
    $owner = User::factory()->owner()->create();
    $order = adminOrder(['status' => OrderStatus::Paid, 'payment_status' => PaymentStatus::Paid]);
    $attempt = $order->paymentAttempt()->create([
        'provider' => 'dintero', 'idempotency_key' => (string) Str::uuid(), 'status' => PaymentStatus::Paid,
        'amount_minor' => $order->total_minor, 'currency' => 'NOK', 'started_at' => now(),
    ]);
    foreach ([PaymentStatus::Paid, PaymentStatus::PartiallyRefunded] as $status) {
        $order->update(['payment_status' => $status]);
        $attempt->update(['status' => $status]);
        $this->actingAs($owner)->get(route('admin.orders.show', $order))
            ->assertOk()->assertDontSee('<option value="refunded"', false);
        $this->post(route('admin.orders.transition', $order), ['status' => 'refunded', 'note' => 'A note is not a refund'])
            ->assertSessionHasErrors(['status' => __('order_ui.refund_via_payment')]);
        expect($order->refresh()->status)->toBe(OrderStatus::Paid)->and($order->statusHistory()->count())->toBe(0);
    }

    $attempt->update(['status' => PaymentStatus::Refunded]);
    $order->update(['payment_status' => PaymentStatus::Refunded]);
    $this->post(route('admin.orders.transition', $order), ['status' => 'refunded', 'note' => 'Provider already confirmed']);
    expect($order->refresh()->status)->toBe(OrderStatus::Refunded)->and($order->statusHistory()->count())->toBe(1);

    $manual = adminOrder(['status' => OrderStatus::Paid, 'payment_status' => PaymentStatus::Paid]);
    $this->post(route('admin.orders.transition', $manual), ['status' => 'refunded', 'note' => 'Legacy offline refund recorded']);
    expect($manual->refresh()->status)->toBe(OrderStatus::Refunded)
        ->and($manual->paymentAttempt)->toBeNull()->and($manual->statusHistory()->count())->toBe(1);
});

function adminOrder(array $overrides = []): Order
{
    return Order::create([...['id' => (string) Str::ulid(), 'public_reference' => 'ET-'.Str::upper(Str::random(8)), 'idempotency_key' => (string) Str::uuid(), 'locale' => 'nb', 'status' => OrderStatus::PendingReview, 'payment_status' => PaymentStatus::NotStarted, 'ndi_status' => NdiOrderStatus::NotSubmitted, 'currency' => 'NOK', 'subtotal_minor' => 100, 'total_minor' => 100, 'fulfilment_method' => FulfilmentMethod::Pickup, 'customer_name' => 'Customer', 'customer_email' => 'customer@example.test', 'customer_phone' => '123', 'terms_accepted_at' => now(), 'privacy_accepted_at' => now(), 'pricing_snapshot_at' => now(), 'submitted_at' => now()], ...$overrides]);
}
