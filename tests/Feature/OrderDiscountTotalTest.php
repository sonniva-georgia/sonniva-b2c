<?php

use App\Models\Order;
use App\Models\OrderItem;

function orderWithItems(array $items, float $wholesaleDiscount = 0): Order
{
    return (new Order(['wholesale_discount' => $wholesaleDiscount]))
        ->setRelation('items', collect($items)->map(fn (array $attributes) => new OrderItem([
            'quantity' => 1,
            'wholesale_discount' => 0,
            'service_price' => null,
            ...$attributes,
        ])));
}

it('sums % discount, fake price and wholesale savings', function () {
    $order = orderWithItems([
        ['quantity' => 2, 'subtotal' => 190, 'discount' => 5],
        ['quantity' => 1, 'subtotal' => 50, 'fake_price' => 70],
        ['quantity' => 1, 'subtotal' => 40],
        ['quantity' => 1, 'subtotal' => 88, 'wholesale_discount' => 12],
    ], wholesaleDiscount: 12);

    expect($order->discountTotal())->toBe(42.0);
});

it('counts a fake price with a % discount from the fake price', function () {
    $order = orderWithItems([
        ['quantity' => 1, 'subtotal' => 100, 'discount' => 16.6667, 'fake_price' => 120],
    ]);

    expect($order->discountTotal())->toBe(20.0);
});

it('leaves the undiscounted setup service out of the saving', function () {
    $order = orderWithItems([
        ['quantity' => 2, 'subtotal' => 190 + 260, 'discount' => 5, 'service_price' => 130],
        ['quantity' => 1, 'subtotal' => 100 + 130, 'fake_price' => 120, 'service_price' => 130],
    ]);

    expect($order->discountTotal())->toBe(30.0);
});
