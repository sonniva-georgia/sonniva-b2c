<?php

use App\Models\Cart;
use App\Models\Item;
use App\Models\User;
use App\Services\ItemPricingService;
use App\Services\Payments\OrderCalculatorService;
use Illuminate\Support\Str;

function wholesaleSavingsItem(array $overrides = []): Item
{
    return Item::create([
        'no' => Str::random(10),
        'category_code' => 'test-category',
        'name' => 'Test Item',
        'slug' => 'test-item-'.Str::random(8),
        'inventory' => 100,
        'unit_price' => 110,
        'discount' => 5,
        'prices' => [
            ['priceGroup' => 'Retail', 'UOM' => 'PCS', 'price' => 110, 'custMinQuantity' => 0],
            ['priceGroup' => 'Wholesales', 'UOM' => 'PCS', 'price' => 85, 'custMinQuantity' => 10],
        ],
        ...$overrides,
    ]);
}

function wholesaleSavingsCalculation(Item $item, int $quantity, ?string $uom = null): array
{
    $user = User::factory()->create();
    $cart = Cart::create(['user_id' => $user->id, 'item_id' => $item->id, 'quantity' => $quantity, 'selected_uom' => $uom]);

    return app(OrderCalculatorService::class)->calculate([$cart->id], 'office', $user->id);
}

it('measures the wholesale saving from the full retail price, not the online-discounted one', function () {
    $calc = wholesaleSavingsCalculation(wholesaleSavingsItem(), 25);

    expect((float) $calc['items'][0]['subtotal'])->toBe(2125.0)
        ->and((float) $calc['wholesale_discount'])->toBe(625.0);
});

it('measures the wholesale saving from the fake price when one is set', function () {
    $calc = wholesaleSavingsCalculation(wholesaleSavingsItem(['fake_price' => 120]), 25);

    expect((float) $calc['wholesale_discount'])->toBe(875.0);
});

it('measures a package item wholesale saving from the undiscounted retail tier', function () {
    $item = wholesaleSavingsItem(['unit_price' => 0, 'prices' => [
        ['priceGroup' => 'Retail', 'UOM' => 'BOX', 'price' => 110, 'custMinQuantity' => 0],
        ['priceGroup' => 'Wholesales', 'UOM' => 'BOX', 'price' => 85, 'custMinQuantity' => 10],
    ]]);

    $calc = wholesaleSavingsCalculation($item, 25, 'BOX');

    expect((float) $calc['wholesale_discount'])->toBe(625.0);
});

it('shows the full retail price as the reference price', function () {
    expect(ItemPricingService::retailPrice(wholesaleSavingsItem()))->toBe(110.0)
        ->and(ItemPricingService::retailPrice(wholesaleSavingsItem(['fake_price' => 120])))->toBe(120.0);
});
