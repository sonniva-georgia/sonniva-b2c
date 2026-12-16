<?php

use App\Models\Category;
use App\Models\Item;
use App\Services\BusinessCentralService;
use Illuminate\Support\Facades\Http;

beforeEach(function () {
    $this->mock(BusinessCentralService::class)
        ->shouldReceive('getAccessToken')->andReturn('fake-token');
});

function publicPriceListItem(float $unitPrice): Item
{
    return Item::create([
        'no' => 'PRICE001',
        'name' => 'Hinge',
        'slug' => 'hinge',
        'inventory' => 10,
        'unit_price' => $unitPrice,
        'prices' => [],
    ]);
}

function bcUnitPrices(): array
{
    return [
        ['priceListCode' => 'S00051', 'priceGroup' => 'Retail', 'price' => 0.77, 'custMinQuantity' => 0],
        ['priceListCode' => 'NEW PRICE LIST', 'priceGroup' => 'Retail', 'price' => 1.5, 'custMinQuantity' => 0],
        ['priceListCode' => 'NEW PRICE LIST', 'priceGroup' => 'Wholesales', 'price' => 0.95, 'custMinQuantity' => 100],
    ];
}

it('skips customer price lists when syncing item prices', function () {
    $item = publicPriceListItem(1.5);

    Http::fake([
        '*/items?*' => Http::response(['value' => [['no' => 'PRICE001', 'description' => 'Hinge', 'unitPrice' => 1.5]]]),
        '*itemsDetailed*' => Http::response(['value' => [['no' => 'PRICE001', 'itemUnitPrices' => bcUnitPrices()]]]),
    ]);

    $this->artisan('items:sync-data', ['no' => 'PRICE001'])->assertSuccessful();

    expect(array_column($item->refresh()->prices, 'price'))->toBe([1.5, 0.95]);
});

it('skips customer price lists for package items', function () {
    $item = publicPriceListItem(0);

    Http::fake([
        '*/items?*' => Http::response(['value' => [['no' => 'PRICE001', 'description' => 'Hinge', 'unitPrice' => 0]]]),
        '*itemsDetailed*' => Http::response(['value' => [['no' => 'PRICE001', 'itemUnitPrices' => []]]]),
        '*Price_List_Lines_Excel*' => Http::response(['value' => [
            ['Price_List_Code' => 'S00080', 'Asset_No' => 'PRICE001', 'Unit_Price' => 6.65, 'Cust_Min_Quantity' => 24, 'PTE_Price_Group' => 'Retail', 'Unit_of_Measure_Code' => 'ც1000'],
            ['Price_List_Code' => 'NEW PRICE LIST', 'Asset_No' => 'PRICE001', 'Unit_Price' => 8.4, 'Cust_Min_Quantity' => 0, 'PTE_Price_Group' => 'Retail', 'Unit_of_Measure_Code' => 'ც1000'],
        ]]),
    ]);

    $this->artisan('items:sync-data', ['no' => 'PRICE001'])->assertSuccessful();

    expect($item->refresh()->prices)->toHaveCount(1)
        ->and($item->prices[0])->toMatchArray(['price' => 8.4, 'UOM' => 'ც1000']);
});

it('skips customer price lists when importing an item', function () {
    Category::forceCreate([
        'code' => 'price-list',
        'name' => 'Hinges',
        'slug' => 'hinges',
        'parent_id' => null,
        'level' => 2,
        'sort_order' => 0,
    ]);

    Http::fake([
        '*/items?*' => Http::response(['value' => [[
            'no' => 'PRICE001',
            'itemCategoryCode' => 'price-list',
            'description' => 'Hinge',
            'inventory' => 1,
            'unitPrice' => 1.5,
            'itemAttributeValues' => [],
        ]]]),
        '*itemsDetailed*' => Http::response(['itemUnitPrices' => bcUnitPrices()]),
        '*Item_Ledger_Entries*' => Http::response(['value' => [['Item_No' => 'PRICE001']]]),
    ]);

    $this->artisan('items:sync', ['no' => 'PRICE001'])->assertSuccessful();

    expect(array_column(Item::where('no', 'PRICE001')->firstOrFail()->prices, 'price'))->toBe([1.5, 0.95]);

    Http::assertSent(fn ($request) => str_contains(urldecode($request->url()), 'priceGroup,priceListCode'));
});
