<?php

use App\Models\Attribute;
use App\Models\Cart;
use App\Models\Item;
use App\Models\Order;
use App\Models\User;
use Illuminate\Support\Str;
use Laravel\Sanctum\Sanctum;

function checkoutPreviewTestItem(array $overrides = []): Item
{
    return Item::create(array_merge([
        'no' => Str::random(10),
        'category_code' => 'test-category',
        'name' => 'Test Item',
        'slug' => 'test-item-'.Str::random(8),
        'inventory' => 5,
        'unit_price' => 100,
        'discount' => 0,
        'fake_price' => null,
        'wholesale_discount_percent' => 0,
        'vip_discount_percent' => 0,
        'prices' => [],
    ], $overrides));
}

function previewTbilisiDeliveryCost(Item $item, string $city = 'ვაკე'): int|float
{
    $user = User::factory()->create();
    $cart = Cart::create(['user_id' => $user->id, 'item_id' => $item->id, 'quantity' => 1]);

    Sanctum::actingAs($user);

    return test()->postJson('/api/v1/checkout/preview', [
        'delivery_type' => 'tbilisi',
        'delivery_price_type' => 'tbilisi',
        'city' => $city,
        'cart_ids' => [$cart->id],
    ])->assertOk()->json('delivery_cost');
}

it('rejects an unauthenticated request', function () {
    $this->postJson('/api/v1/checkout/preview', [])->assertUnauthorized();
});

it('returns a pricing breakdown without creating an order or touching the cart', function () {
    $user = User::factory()->create();
    $item = checkoutPreviewTestItem();
    $cart = Cart::create(['user_id' => $user->id, 'item_id' => $item->id, 'quantity' => 2]);

    Sanctum::actingAs($user);

    $response = $this->postJson('/api/v1/checkout/preview', [
        'delivery_type' => 'office',
        'cart_ids' => [$cart->id],
    ]);

    $response->assertOk()->assertJsonStructure([
        'subtotal', 'wholesale_discount', 'delivery_cost', 'total', 'items',
    ])->assertJson(['subtotal' => 200, 'delivery_cost' => 0, 'total' => 200]);

    expect(Cart::find($cart->id))->not->toBeNull();
    expect(Order::count())->toBe(0);
});

it('gates the wholesale tier by "can view wholesales" for the gated category only', function () {
    $prices = [
        ['priceGroup' => 'Retail', 'price' => 280, 'custMinQuantity' => 0],
        ['priceGroup' => 'Wholesales', 'price' => 200, 'custMinQuantity' => 5],
    ];

    $gated = checkoutPreviewTestItem(['category_code' => Item::WHOLESALE_GATED_CATEGORY_CODES[0], 'unit_price' => 280, 'inventory' => 20, 'prices' => $prices]);
    $normal = checkoutPreviewTestItem(['category_code' => 'test-category', 'unit_price' => 280, 'inventory' => 20, 'prices' => $prices]);

    $preview = function (Item $item, bool $canViewWholesales) {
        $user = User::factory()->create(['can_view_wholesales' => $canViewWholesales]);
        $cart = Cart::create(['user_id' => $user->id, 'item_id' => $item->id, 'quantity' => 5]);
        Sanctum::actingAs($user);

        return test()->postJson('/api/v1/checkout/preview', [
            'delivery_type' => 'office',
            'cart_ids' => [$cart->id],
        ])->assertOk()->json('subtotal');
    };

    expect($preview($gated, false))->toBe(1400)   // 5 × 280 retail — wholesale ignored
        ->and($preview($gated, true))->toBe(1000)  // 5 × 200 wholesale
        ->and($preview($normal, false))->toBe(1000); // other category: wholesale still applies
});

it('charges a normal item the weight-based Tbilisi tariff under 50kg', function () {
    $item = checkoutPreviewTestItem(['weights' => [['uom' => 'PCS', 'weight' => 10]]]);

    expect(previewTbilisiDeliveryCost($item))->toBe(11.9);
});

it('charges a whitelisted item the flat Tbilisi zone rate even under 50kg', function () {
    $item = checkoutPreviewTestItem(['no' => 'ALU00865-011', 'weights' => [['uom' => 'PCS', 'weight' => 10]]]);

    expect(previewTbilisiDeliveryCost($item))->toBe(90);
});

it('charges an item in a whitelisted category the flat Tbilisi zone rate even under 50kg', function () {
    $item = checkoutPreviewTestItem(['category_code' => '1419', 'weights' => [['uom' => 'PCS', 'weight' => 10]]]);

    expect(previewTbilisiDeliveryCost($item))->toBe(90);
});

it('bills each Tbilisi district its zone rate', function (string $city, int $expected) {
    $item = checkoutPreviewTestItem(['no' => 'ALU00865-011', 'weights' => [['uom' => 'PCS', 'weight' => 10]]]);

    expect(previewTbilisiDeliveryCost($item, $city))->toBe($expected);
})->with([
    'zone I' => ['გლდანი', 40],
    'zone II' => ['დიდუბე', 50],
    'zone III city' => ['ვერა', 90],
    'zone III east' => ['ვარკეთილი', 90],
    'zone IV' => ['ლისი', 100],
    'zone IV suburb' => ['ნაფეტვრები', 100],
]);

it('bills Tbilisi delivery by zone rate when the length attribute exceeds 2 m', function (string $name, string $value, int|float $expected) {
    $item = checkoutPreviewTestItem(['weights' => [['uom' => 'PCS', 'weight' => 10]]]);
    Attribute::create(['item_id' => $item->id, 'bc_attribute_id' => 1, 'name' => $name, 'value' => $value]);

    expect(previewTbilisiDeliveryCost($item))->toBe($expected);
})->with([
    'plain 6 m' => ['სიგრძე', '6მ', 90],
    'colon suffix 6 m' => ['სიგრძე:', '6მ', 90],
    'spaced 290 cm' => ['სიგრძე:', '290 სმ', 90],
    'comma decimal 3.66' => ['სიგრძე:', '3,66 მ', 90],
    'prepended unit' => ['სიგრძე', 'მ 6', 90],
    'exactly 2 m' => ['სიგრძე', '2მ', 11.9],
    '1500 mm' => ['სიგრძე:', '1500 მმ', 11.9],
    '100mm no space' => ['სიგრძე:', '100mm', 11.9],
    'unrelated attr' => ['კაბელის სიგრძე', '10 მ', 11.9],
    'no unit' => ['სიგრძე', '6', 11.9],
    'inch + metric pair' => ['სიგრძე:', '6" / 160 მმ', 11.9],
    'cm then inch' => ['სიგრძე:', '40 სმ, 16"', 11.9],
]);

it('gives Zones I and II free Tbilisi delivery from 300 and other zones from 500', function (float $price, string $city, int|float $expected) {
    $item = checkoutPreviewTestItem(['unit_price' => $price, 'weights' => [['uom' => 'PCS', 'weight' => 10]]]);

    expect(previewTbilisiDeliveryCost($item, $city))->toBe($expected);
})->with([
    'zone I at 300' => [300, 'გლდანი', 0],
    'zone II at 300' => [300, 'დიდუბე', 0],
    'zone I just under 300' => [299.99, 'გლდანი', 11.9],
    'zone III at 300' => [300, 'ვაკე', 11.9],
    'zone IV at 499.99' => [499.99, 'ლისი', 11.9],
    'zone III at 500' => [500, 'ვაკე', 0],
]);

it('keeps long rope-like items on the weight-based Tbilisi tariff', function () {
    $item = checkoutPreviewTestItem(['category_code' => '1912-02', 'weights' => [['uom' => 'PCS', 'weight' => 10]]]);
    Attribute::create(['item_id' => $item->id, 'bc_attribute_id' => 1, 'name' => 'სიგრძე', 'value' => '50მ']);

    expect(previewTbilisiDeliveryCost($item))->toBe(11.9);
});

it('leaves regions delivery on the weight-based tariff for a zone-only item', function () {
    $user = User::factory()->create();
    $item = checkoutPreviewTestItem(['no' => 'ALU00865-011', 'weights' => [['uom' => 'PCS', 'weight' => 10]]]);
    $cart = Cart::create(['user_id' => $user->id, 'item_id' => $item->id, 'quantity' => 1]);

    Sanctum::actingAs($user);

    $this->postJson('/api/v1/checkout/preview', [
        'delivery_type' => 'regions',
        'delivery_price_type' => 'region',
        'cart_ids' => [$cart->id],
    ])->assertOk()->assertJson(['delivery_cost' => 17.3]);
});

it('waives delivery entirely for a user flagged has_free_delivery', function () {
    $user = User::factory()->create(['has_free_delivery' => true]);
    $item = checkoutPreviewTestItem(['weights' => [['uom' => 'PCS', 'weight' => 10]]]);
    $cart = Cart::create(['user_id' => $user->id, 'item_id' => $item->id, 'quantity' => 2]);

    Sanctum::actingAs($user);

    $this->postJson('/api/v1/checkout/preview', [
        'delivery_type' => 'regions',
        'delivery_price_type' => 'region',
        'cart_ids' => [$cart->id],
    ])->assertOk()->assertJson([
        'subtotal' => 200,
        'delivery_cost' => 0,
        'total' => 200,
    ]);
});

it('rejects unknown cart ids with a 422', function () {
    Sanctum::actingAs(User::factory()->create());

    $this->postJson('/api/v1/checkout/preview', [
        'delivery_type' => 'office',
        'cart_ids' => [(string) Str::uuid()],
    ])->assertStatus(422)->assertJsonStructure(['error']);
});
