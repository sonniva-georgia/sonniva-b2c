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

it('shows a guest the retail price only, without the branch stock', function () {
    fakeScannedItem();

    $response = $this->getJson('/api/v1/scan?barcode=4860001')
        ->assertOk()
        ->assertJsonPath('item.no', 'SCAN001')
        ->assertJsonPath('item.name', 'BC Description')
        ->assertJsonPath('item.id', null)
        ->assertJsonPath('item.shop1Inventory', null)
        ->assertJsonPath('item.shop2Inventory', null);

    expect(scannedPriceGroups($response))->toBe(['Retail']);
});

it('shows a regular user the branch stock and the retail price only', function () {
    fakeScannedItem();
    Sanctum::actingAs(User::factory()->create());

    $response = $this->getJson('/api/v1/scan?barcode=4860001')
        ->assertJsonPath('item.shop1Inventory', 7)
        ->assertJsonPath('item.shop2Inventory', 3);

    expect(scannedPriceGroups($response))->toBe(['Retail']);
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

it('shows the same retail price as the item page', function (array $pricing, float $price, ?float $originalPrice, ?float $onlineDiscountPercent) {
    fakeScannedItem();
    Item::create([
        'no' => 'SCAN001',
        'name' => 'Shop Name',
        'slug' => 'shop-name',
        'inventory' => 10,
        'unit_price' => 100,
        'online_only_discount' => false,
        'prices' => [
            ['priceGroup' => 'Retail', 'price' => 100, 'custMinQuantity' => 0],
            ['priceGroup' => 'Wholesales', 'price' => 80, 'custMinQuantity' => 10],
        ],
        ...$pricing,
    ]);

    $prices = $this->getJson('/api/v1/scan?barcode=4860001')->assertOk()->json('item.prices');

    expect($prices)->toHaveCount(1)
        ->and($prices[0])->toEqual([
            'priceGroup' => 'Retail',
            'minQuantity' => 0,
            'price' => $price,
            'originalPrice' => $originalPrice,
            'onlineDiscountPercent' => $onlineDiscountPercent,
            'uom' => null,
        ]);
})->with([
    'plain' => [[], 100, null, null],
    'discount' => [['discount' => 10], 90, 100, null],
    'online only discount' => [['discount' => 10, 'online_only_discount' => true], 90, 100, 10],
    'increased price' => [['unit_price_override' => 150], 150, null, null],
    'increased price with discount' => [['unit_price_override' => 150, 'discount' => 10], 135, 150, null],
    'fake price' => [['fake_price' => 130], 100, 130, null],
    'fake price with discount' => [['fake_price' => 200, 'discount' => 40], 120, 200, null],
]);

it('discounts the wholesale and VIP prices of a shop item', function () {
    fakeScannedItem();
    Item::create([
        'no' => 'SCAN001',
        'name' => 'Shop Name',
        'slug' => 'shop-name',
        'inventory' => 10,
        'unit_price' => 100,
        'wholesale_discount_percent' => 10,
        'vip_discount_percent' => 20,
        'prices' => [
            ['priceGroup' => 'Retail', 'price' => 100, 'custMinQuantity' => 0],
            ['priceGroup' => 'Wholesales', 'price' => 80, 'custMinQuantity' => 10],
            ['priceGroup' => 'VIP', 'price' => 70, 'custMinQuantity' => 20],
        ],
    ]);
    Sanctum::actingAs(User::factory()->create(['can_view_wholesales' => true, 'can_view_vip' => true]));

    $prices = $this->getJson('/api/v1/scan?barcode=4860001')->json('item.prices');

    expect(array_column($prices, 'price', 'priceGroup'))->toEqual(['Retail' => 100, 'Wholesales' => 72, 'VIP' => 56]);
});

it('shows a guest every pack price of a package item', function () {
    fakeScannedItem();
    Item::create([
        'no' => 'SCAN001',
        'name' => 'Shop Name',
        'slug' => 'shop-name',
        'inventory' => 10,
        'unit_price' => 0,
        'discount' => 10,
        'prices' => [
            ['priceGroup' => 'Retail', 'price' => 10, 'custMinQuantity' => 0, 'UOM' => 'ც50'],
            ['priceGroup' => 'Retail', 'price' => 50, 'custMinQuantity' => 0, 'UOM' => 'ც500'],
            ['priceGroup' => 'Wholesales', 'price' => 8, 'custMinQuantity' => 10, 'UOM' => 'ც50'],
        ],
    ]);

    $prices = $this->getJson('/api/v1/scan?barcode=4860001')->json('item.prices');

    expect(array_column($prices, 'price', 'uom'))->toEqual(['ც50' => 9, 'ც500' => 45])
        ->and(array_column($prices, 'originalPrice'))->toEqual([10, 50]);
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
