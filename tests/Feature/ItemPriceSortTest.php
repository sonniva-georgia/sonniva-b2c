<?php

use App\Models\Category;
use App\Models\Item;

beforeEach(function () {
    Category::forceCreate(['code' => 'PS00', 'name' => 'ტესტ', 'slug' => 'ps-test', 'parent_id' => null, 'level' => 1, 'sort_order' => 0]);

    $make = fn (string $no, array $attributes) => Item::create([
        'no' => $no,
        'category_code' => 'PS00',
        'name' => $no,
        'slug' => 'ps-'.$no,
        'inventory' => 1,
        ...$attributes,
    ]);

    $make('plain30', ['unit_price' => 30]);
    $make('discounted50to20', ['unit_price' => 50, 'discount' => 60]);
    $make('package10', ['unit_price' => 0, 'prices' => [['UOM' => 'ც50', 'price' => 10, 'priceGroup' => 'Retail', 'custMinQuantity' => 0]]]);
    $make('unpriced', ['unit_price' => 0]);
});

function sortedNos(string $sort): array
{
    return collect(test()->getJson('/ps-test?sort='.$sort)->assertOk()->json('items.data'))
        ->pluck('no')
        ->all();
}

it('sorts by the shown price from low to high with unpriced items last', function () {
    expect(sortedNos('price_asc'))->toBe(['package10', 'discounted50to20', 'plain30', 'unpriced']);
});

it('sorts by the shown price from high to low with unpriced items last', function () {
    expect(sortedNos('price_desc'))->toBe(['plain30', 'discounted50to20', 'package10', 'unpriced']);
});

it('ignores an unknown sort value', function () {
    expect(sortedNos('drop table'))->toHaveCount(4);
});
