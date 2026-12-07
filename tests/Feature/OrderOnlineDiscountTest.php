<?php

use App\Models\Order;
use App\Models\OrderItem;

function orderWithItems(array $items): Order
{
    return (new Order)->setRelation('items', collect($items)->map(fn (array $attributes) => new OrderItem([
        'quantity' => 1,
        'wholesale_discount' => 0,
        'service_price' => null,
        ...$attributes,
    ])));
}

it('sums only the % discount savings', function () {
    $order = orderWithItems([
        ['quantity' => 2, 'subtotal' => 190, 'discount' => 5],
        ['quantity' => 1, 'subtotal' => 80, 'discount' => 20],
        ['quantity' => 1, 'subtotal' => 50, 'discount' => 0, 'fake_price' => 70],
        ['quantity' => 1, 'subtotal' => 40, 'discount' => null],
    ]);

    expect($order->onlineDiscountTotal())->toBe(30.0);
});

it('skips lines whose savings are already counted as wholesale', function () {
    $order = orderWithItems([
        ['subtotal' => 95, 'discount' => 5, 'wholesale_discount' => 12],
    ]);

    expect($order->onlineDiscountTotal())->toBe(0.0);
});

it('leaves the undiscounted setup service out of the saving', function () {
    $order = orderWithItems([
        ['quantity' => 2, 'subtotal' => 190 + 260, 'discount' => 5, 'with_service' => true, 'service_price' => 130],
    ]);

    expect($order->onlineDiscountTotal())->toBe(10.0);
});
