<?php

use App\Models\Item;
use App\Models\User;
use App\Services\BusinessCentralService;
use Laravel\Sanctum\Sanctum;

function increasedPriceItem(): Item
{
    return Item::create([
        'no' => 'INCREASED001',
        'name' => 'Lock',
        'slug' => 'lock',
        'inventory' => 10,
        'unit_price' => 390,
        'unit_price_override' => 450,
        'prices' => [['priceGroup' => 'Retail', 'price' => 390, 'custMinQuantity' => 0]],
    ]);
}

function mockScan(): void
{
    $mock = test()->mock(BusinessCentralService::class);
    $mock->shouldReceive('getItemByBarcode')->andReturn(['value' => [['Item_No' => 'INCREASED001']]]);
    $mock->shouldReceive('calcInventory')->andReturn(['shop1Total' => 1, 'shop2Total' => 1]);
}

it('scans the Business Central price for a member and the increased price for others', function (?string $role, float $price) {
    mockScan();
    increasedPriceItem();

    if ($role) {
        Sanctum::actingAs(User::factory()->create(['role' => $role]));
    }

    $this->getJson('/api/v1/scan?barcode=1')
        ->assertOk()
        ->assertJsonCount(1, 'item.prices')
        ->assertJsonPath('item.prices.0.price', fn ($value) => (float) $value === $price);
})->with([
    'member' => ['member', 390.0],
    'user' => ['user', 450.0],
    'admin' => ['admin', 450.0],
    'guest' => [null, 450.0],
]);

it('keeps the increased price on the item page for a member', function () {
    $item = increasedPriceItem();
    Sanctum::actingAs(User::factory()->create(['role' => 'member']));

    $this->getJson("/api/v1/item/{$item->id}")
        ->assertOk()
        ->assertJsonPath('item.unit_price', fn ($value) => (float) $value === 450.0);
});
