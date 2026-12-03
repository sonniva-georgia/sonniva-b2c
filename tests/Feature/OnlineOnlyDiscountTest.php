<?php

use App\Models\Item;
use App\Models\User;
use Illuminate\Support\Str;

function discountedItem(float $discount, bool $onlineOnly = false): Item
{
    return Item::create([
        'no' => Str::random(10),
        'name' => 'Test Item',
        'slug' => 'item-'.Str::random(8),
        'inventory' => 5,
        'unit_price' => 100,
        'discount' => $discount,
        'online_only_discount' => $onlineOnly,
    ]);
}

function admin(): User
{
    return User::factory()->create(['role' => 'admin']);
}

it('saves the online only flag with a discount', function () {
    $item = discountedItem(0);

    $this->actingAs(admin())
        ->put(route('admin.items.update', $item), ['discount' => 10, 'online_only_discount' => true])
        ->assertSessionHasNoErrors();

    expect($item->fresh()->online_only_discount)->toBeTrue();
});

it('clears the online only flag when the discount is removed', function () {
    $item = discountedItem(10, onlineOnly: true);

    $this->actingAs(admin())
        ->put(route('admin.items.update', $item), ['discount' => null, 'online_only_discount' => true])
        ->assertSessionHasNoErrors();

    expect($item->fresh()->online_only_discount)->toBeFalse();
});

it('lists every discounted item by default', function () {
    discountedItem(10);
    discountedItem(20, onlineOnly: true);
    discountedItem(0);

    $this->getJson(route('api.sales.index'))
        ->assertOk()
        ->assertJsonCount(2, 'items.data');
});

it('excludes out of stock items', function () {
    discountedItem(10);
    discountedItem(20)->update(['inventory' => 0]);

    $this->getJson(route('api.sales.index'))
        ->assertOk()
        ->assertJsonCount(1, 'items.data');
});

it('lists online only discounts first', function () {
    discountedItem(50);
    $online = discountedItem(10, onlineOnly: true);

    $this->getJson(route('api.sales.index'))
        ->assertOk()
        ->assertJsonPath('items.data.0.id', $online->id);
});

it('lists only online only discounts when filtered', function () {
    discountedItem(10);
    $online = discountedItem(20, onlineOnly: true);

    $this->getJson(route('api.sales.index', ['online' => 1]))
        ->assertOk()
        ->assertJsonCount(1, 'items.data')
        ->assertJsonPath('items.data.0.id', $online->id)
        ->assertJsonPath('items.data.0.online_only_discount', true);
});
