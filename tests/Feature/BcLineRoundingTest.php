<?php

use App\Models\Cart;
use App\Models\Item;
use App\Models\User;
use App\Services\ItemPricingService;
use Illuminate\Support\Str;
use Laravel\Sanctum\Sanctum;

function bcRoundingItem(array $overrides = []): Item
{
    return Item::create([
        'no' => Str::random(10),
        'category_code' => 'test-category',
        'name' => 'Test Item',
        'slug' => 'test-item-'.Str::random(8),
        'inventory' => 50,
        'unit_price' => 100,
        'prices' => [],
        ...$overrides,
    ]);
}

function bcRoundingPreview(Item $item, int $quantity): array
{
    $user = User::factory()->create();
    $cart = Cart::create(['user_id' => $user->id, 'item_id' => $item->id, 'quantity' => $quantity]);
    Sanctum::actingAs($user);

    return test()->postJson('/api/v1/checkout/preview', [
        'delivery_type' => 'office',
        'cart_ids' => [$cart->id],
    ])->assertOk()->json();
}

it('rounds the discount once per line like Business Central', function (float $price, int $quantity, float $percent, float $expected) {
    expect(ItemPricingService::discountedLineTotal($price, $quantity, $percent))->toBe($expected);
})->with([
    '9.30 × 1 at 5% (discount 0.465 → 0.47)' => [9.30, 1, 5, 8.83],
    '4.90 × 2 at 5% (discount 0.49)' => [4.90, 2, 5, 9.31],
    '4.90 × 1 at 5% (discount 0.245 → 0.25)' => [4.90, 1, 5, 4.65],
    'no discount' => [9.30, 3, 0, 27.9],
    'four-decimal percent' => [150, 1, 33.3333, 100.0],
]);

it('shows the per-piece discounted price with the Business Central rounding', function () {
    expect(bcRoundingItem(['unit_price' => 9.30, 'discount' => 5])->discounted_price)->toBe('8.83');
});

it('charges a retail line the Business Central amount, not the per-piece price × quantity', function () {
    $preview = bcRoundingPreview(bcRoundingItem(['unit_price' => 4.90, 'discount' => 5]), 2);

    expect((float) $preview['subtotal'])->toBe(9.31)
        ->and((float) $preview['items'][0]['unit_price'])->toBe(4.65)
        ->and((float) $preview['items'][0]['subtotal'])->toBe(9.31);
});

it('charges a wholesale tier line the Business Central amount', function () {
    $item = bcRoundingItem([
        'unit_price' => 6,
        'wholesale_discount_percent' => 5,
        'prices' => [
            ['priceGroup' => 'Retail', 'price' => 6, 'custMinQuantity' => 0],
            ['priceGroup' => 'Wholesales', 'price' => 4.90, 'custMinQuantity' => 2],
        ],
    ]);

    $preview = bcRoundingPreview($item, 2);

    expect((float) $preview['subtotal'])->toBe(9.31)
        ->and(ItemPricingService::lineTotal($item, 2))->toBe(9.31)
        ->and(ItemPricingService::tierPrice($item, 2))->toBe(4.65);
});
