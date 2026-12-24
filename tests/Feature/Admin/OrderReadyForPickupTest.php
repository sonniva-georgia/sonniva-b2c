<?php

use App\Mail\ReadyOrderEmail;
use App\Models\Order;
use App\Models\User;
use App\Services\SmsService;
use Illuminate\Support\Facades\Mail;

beforeEach(function () {
    $this->admin = User::factory()->create(['role' => 'admin']);
});

it('marks a pickup order as ready without changing its status or notifying the customer', function (string $status) {
    Mail::fake();
    $this->mock(SmsService::class)->shouldNotReceive('send');
    $order = Order::factory()->create(['status' => $status, 'delivery_type' => 'office']);

    $this->actingAs($this->admin)
        ->put(route('admin.orders.ready', $order), ['ready' => true])
        ->assertRedirect()
        ->assertSessionHasNoErrors();

    expect($order->refresh()->status)->toBe($status)
        ->and($order->ready_at)->not->toBeNull();
    Mail::assertNotQueued(ReadyOrderEmail::class);
})->with(['paid', 'limit']);

it('removes the ready mark', function () {
    $order = Order::factory()->paid()->create(['delivery_type' => 'office', 'ready_at' => now()]);

    $this->actingAs($this->admin)->put(route('admin.orders.ready', $order), ['ready' => false])->assertRedirect();

    expect($order->refresh()->ready_at)->toBeNull();
});

it('rejects orders that cannot be picked up', function (string $status, string $deliveryType) {
    $order = Order::factory()->create(['status' => $status, 'delivery_type' => $deliveryType]);

    $this->actingAs($this->admin)
        ->put(route('admin.orders.ready', $order), ['ready' => true])
        ->assertUnprocessable();

    expect($order->refresh()->ready_at)->toBeNull();
})->with([
    'delivery order' => ['paid', 'tbilisi'],
    'unpaid order' => ['pending', 'office'],
]);

it('forbids customers from marking orders as ready', function () {
    $order = Order::factory()->paid()->create(['delivery_type' => 'office']);

    $this->actingAs($order->user)
        ->put(route('admin.orders.ready', $order), ['ready' => true])
        ->assertForbidden();
});

it('tells the customer the order is ready until it is delivered', function () {
    $order = Order::factory()->paid()->create(['delivery_type' => 'office', 'ready_at' => now()]);

    $this->actingAs($order->user)->getJson(route('user-orders.index'))
        ->assertJsonPath('orders.data.0.ready_for_pickup', true);
    $this->getJson(route('user-orders.show', $order))
        ->assertJsonPath('order.ready_for_pickup', true);

    $order->update(['status' => 'delivered']);

    $this->getJson(route('user-orders.show', $order))
        ->assertJsonPath('order.ready_for_pickup', false);
});
