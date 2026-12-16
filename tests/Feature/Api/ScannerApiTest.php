<?php

use App\Models\Item;
use App\Models\User;
use App\Services\BusinessCentralService;
use Laravel\Sanctum\Sanctum;

function fakeScannedItem(?string $itemNo = 'SCAN001'): void
{
    test()->mock(BusinessCentralService::class, function ($mock) use ($itemNo) {
        $mock->shouldReceive('getItemByBarcode')->andReturn(['value' => $itemNo ? [['Item_No' => $itemNo]] : []]);
        $mock->shouldReceive('getScannedItemDetails')->andReturn([
            'description' => 'BC Description',
            'itemUnitPrices' => [
                ['priceListCode' => 'NEW PRICE LIST', 'priceGroup' => 'Retail', 'price' => 50, 'custMinQuantity' => 0],
                ['priceListCode' => 'NEW PRICE LIST', 'priceGroup' => 'Wholesales', 'price' => 40, 'custMinQuantity' => 10],
                ['priceListCode' => 'NEW PRICE LIST', 'priceGroup' => 'VIP', 'price' => 30, 'custMinQuantity' => 0],
                ['priceListCode' => 'S00051', 'priceGroup' => 'Retail', 'price' => 20, 'custMinQuantity' => 0],
            ],
        ]);
        $mock->shouldReceive('calcInventory')->andReturn(['shop1Total' => 7, 'shop2Total' => 3]);
    });
}

function scannedPriceGroups($response): array
{
    return collect($response->json('item.prices'))->pluck('priceGroup')->all();
}

it('shows a guest the inventory and retail price only', function () {
    fakeScannedItem();

    $response = $this->getJson('/api/v1/scan?barcode=4860001')
        ->assertOk()
        ->assertJsonPath('item.no', 'SCAN001')
        ->assertJsonPath('item.name', 'BC Description')
        ->assertJsonPath('item.id', null)
        ->assertJsonPath('item.shop1Inventory', 7)
        ->assertJsonPath('item.shop2Inventory', 3);

    expect(scannedPriceGroups($response))->toBe(['Retail']);
});

it('shows a regular user the retail price only', function () {
    fakeScannedItem();
    Sanctum::actingAs(User::factory()->create());

    expect(scannedPriceGroups($this->getJson('/api/v1/scan?barcode=4860001')))->toBe(['Retail']);
});

it('shows a wholesale user every price group except VIP', function () {
    fakeScannedItem();
    Sanctum::actingAs(User::factory()->create(['can_view_wholesales' => true]));

    expect(scannedPriceGroups($this->getJson('/api/v1/scan?barcode=4860001')))->toBe(['Retail', 'Wholesales']);
});

it('shows a VIP and wholesale user every price group', function () {
    fakeScannedItem();
    Sanctum::actingAs(User::factory()->create(['can_view_wholesales' => true, 'can_view_vip' => true]));

    expect(scannedPriceGroups($this->getJson('/api/v1/scan?barcode=4860001')))->toBe(['Retail', 'Wholesales', 'VIP']);
});

it('links the scanned item to the shop item when it exists', function () {
    fakeScannedItem();
    $item = Item::create([
        'no' => 'SCAN001',
        'name' => 'Shop Name',
        'slug' => 'shop-name',
        'inventory' => 10,
        'unit_price' => 50,
        'images' => ['first.jpg', 'second.jpg'],
    ]);

    $this->getJson('/api/v1/scan?barcode=4860001')
        ->assertOk()
        ->assertJsonPath('item.id', $item->id)
        ->assertJsonPath('item.name', 'Shop Name')
        ->assertJsonPath('item.image', 'first.jpg');
});

it('returns a null item for an unknown barcode', function () {
    fakeScannedItem(null);

    $this->getJson('/api/v1/scan?barcode=0000')
        ->assertOk()
        ->assertJsonPath('item', null);
});

it('requires a barcode', function () {
    $this->getJson('/api/v1/scan')->assertUnprocessable();
});
