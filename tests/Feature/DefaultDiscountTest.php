<?php

use App\Models\Category;
use App\Models\Item;
use App\Models\User;
use Database\Seeders\DefaultDiscountSeeder;
use Database\Seeders\RemoveCategoryDefaultDiscountSeeder;
use Database\Seeders\RemoveDefaultVipDiscountSeeder;
use Illuminate\Support\Str;

function makeDiscountItem(array $attributes = []): Item
{
    return Item::create([
        'no' => 'SKU-'.Str::random(6),
        'name' => 'Item',
        'slug' => 'item-'.Str::random(8),
        'inventory' => 1,
        'unit_price' => 100,
        ...$attributes,
    ]);
}

it('applies the default discount only to items without a discount or fake price', function () {
    $plain = makeDiscountItem();
    $zero = makeDiscountItem(['discount' => 0]);
    $manual = makeDiscountItem(['discount' => 30]);
    $fakePrice = makeDiscountItem(['fake_price' => 150]);

    $this->seed(DefaultDiscountSeeder::class);

    expect((float) $plain->fresh()->discount)->toBe(5.0)
        ->and($plain->fresh()->online_only_discount)->toBeTrue()
        ->and((float) $zero->fresh()->discount)->toBe(5.0)
        ->and((float) $manual->fresh()->discount)->toBe(30.0)
        ->and($manual->fresh()->online_only_discount)->toBeFalse()
        ->and($fakePrice->fresh()->discount)->toBeNull()
        ->and($fakePrice->fresh()->online_only_discount)->toBeFalse()
        ->and($fakePrice->fresh()->discounted_price)->toBeNull();
});

it('adds the online-only badge to items that already got the default discount on an earlier run', function () {
    $seededEarlier = makeDiscountItem(['discount' => 5]);
    $manual = makeDiscountItem(['discount' => 20]);

    $this->seed(DefaultDiscountSeeder::class);

    expect($seededEarlier->fresh()->online_only_discount)->toBeTrue()
        ->and((float) $seededEarlier->fresh()->discount)->toBe(5.0)
        ->and($manual->fresh()->online_only_discount)->toBeFalse();
});

it('fills empty wholesale discounts with the default, but never VIP', function () {
    $plain = makeDiscountItem();
    $manualRetail = makeDiscountItem(['discount' => 30, 'fake_price' => 150]);
    $manualWholesale = makeDiscountItem(['wholesale_discount_percent' => 10]);

    $this->seed(DefaultDiscountSeeder::class);

    expect((float) $plain->fresh()->wholesale_discount_percent)->toBe(5.0)
        ->and($plain->fresh()->vip_discount_percent)->toBeNull()
        ->and((float) $manualRetail->fresh()->wholesale_discount_percent)->toBe(5.0)
        ->and((float) $manualWholesale->fresh()->wholesale_discount_percent)->toBe(10.0);
});

it('removes the default 5% VIP discount and keeps other VIP discounts', function () {
    $defaultVip = makeDiscountItem(['vip_discount_percent' => 5]);
    $manualVip = makeDiscountItem(['vip_discount_percent' => 12]);
    $trashedDefaultVip = makeDiscountItem(['vip_discount_percent' => 5]);
    $trashedDefaultVip->delete();

    $this->seed(RemoveDefaultVipDiscountSeeder::class);

    expect($defaultVip->fresh()->vip_discount_percent)->toBeNull()
        ->and((float) $manualVip->fresh()->vip_discount_percent)->toBe(12.0)
        ->and(Item::withTrashed()->find($trashedDefaultVip->id)->vip_discount_percent)->toBeNull();
});

it('never applies the default discount to excluded categories', function () {
    $excluded = makeDiscountItem(['category_code' => '1300-01']);

    $this->seed(DefaultDiscountSeeder::class);

    expect($excluded->fresh()->discount)->toBeNull()
        ->and($excluded->fresh()->online_only_discount)->toBeFalse()
        ->and($excluded->fresh()->wholesale_discount_percent)->toBeNull();
});

it('removes the default discount from excluded categories and keeps manual ones', function () {
    $default = makeDiscountItem(['category_code' => '1300-01', 'discount' => 5, 'online_only_discount' => true, 'wholesale_discount_percent' => 5]);
    $manual = makeDiscountItem(['category_code' => '1300-01', 'discount' => 20, 'wholesale_discount_percent' => 10]);
    $trashed = makeDiscountItem(['category_code' => '1300-01', 'discount' => 5, 'online_only_discount' => true, 'wholesale_discount_percent' => 5]);
    $trashed->delete();
    $otherCategory = makeDiscountItem(['category_code' => '1300-02', 'discount' => 5, 'online_only_discount' => true, 'wholesale_discount_percent' => 5]);

    $this->seed(RemoveCategoryDefaultDiscountSeeder::class);

    expect($default->fresh()->discount)->toBeNull()
        ->and($default->fresh()->online_only_discount)->toBeFalse()
        ->and($default->fresh()->wholesale_discount_percent)->toBeNull()
        ->and((float) $manual->fresh()->discount)->toBe(20.0)
        ->and((float) $manual->fresh()->wholesale_discount_percent)->toBe(10.0)
        ->and(Item::withTrashed()->find($trashed->id)->discount)->toBeNull()
        ->and((float) $otherCategory->fresh()->discount)->toBe(5.0)
        ->and($otherCategory->fresh()->online_only_discount)->toBeTrue();
});

it('removes the default discount from every subcategory of an excluded main category', function () {
    foreach ([['1500', null, 1], ['1501', '1500', 2], ['1501-01', '1501', 3], ['1100', null, 1]] as [$code, $parent, $level]) {
        Category::forceCreate(['code' => $code, 'name' => $code, 'slug' => 'category-'.$code, 'parent_id' => $parent, 'level' => $level]);
    }

    $nested = makeDiscountItem(['category_code' => '1501-01', 'discount' => 5, 'online_only_discount' => true, 'wholesale_discount_percent' => 5]);
    $otherCategory = makeDiscountItem(['category_code' => '1100', 'discount' => 5, 'online_only_discount' => true, 'wholesale_discount_percent' => 5]);

    $this->seed(RemoveCategoryDefaultDiscountSeeder::class);

    expect($nested->fresh()->discount)->toBeNull()
        ->and($nested->fresh()->online_only_discount)->toBeFalse()
        ->and($nested->fresh()->wholesale_discount_percent)->toBeNull()
        ->and((float) $otherCategory->fresh()->discount)->toBe(5.0)
        ->and((float) $otherCategory->fresh()->wholesale_discount_percent)->toBe(5.0);
});

it('keeps default discount items off the sales and managed discounts pages', function () {
    $default = makeDiscountItem(['discount' => 5]);
    $manual = makeDiscountItem(['discount' => 20]);

    $salesIds = collect($this->getJson(route('sales.index'))->assertOk()->json('items.data'))->pluck('id');

    expect($salesIds->all())->toBe([$manual->id]);

    $this->actingAs(User::factory()->create(['role' => 'admin']))
        ->get(route('admin.items.managed'))
        ->assertInertia(fn ($page) => $page
            ->has('items', 1)
            ->where('items.0.id', $manual->id));

    expect($default->fresh()->discounted_price)->toBe('95.00');
});

it('lets an admin replace the default discount instead of adding to it', function () {
    $item = makeDiscountItem(['discount' => 5]);

    $this->actingAs(User::factory()->create(['role' => 'admin']))
        ->put(route('admin.items.update', $item), ['discount' => 20])
        ->assertSessionHasNoErrors();

    expect((float) $item->fresh()->discount)->toBe(20.0)
        ->and($item->fresh()->discounted_price)->toBe('80.00');
});
