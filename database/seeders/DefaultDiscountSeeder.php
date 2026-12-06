<?php

namespace Database\Seeders;

use App\Models\Item;
use Illuminate\Database\Seeder;

class DefaultDiscountSeeder extends Seeder
{
    public function run(): void
    {
        $retail = Item::withTrashed()
            ->where(fn ($query) => $query->whereNull('discount')->orWhere('discount', 0))
            ->where(fn ($query) => $query->whereNull('fake_price')->orWhere('fake_price', 0))
            ->update(['discount' => Item::DEFAULT_DISCOUNT]);

        $onlineOnly = Item::withTrashed()
            ->where('discount', Item::DEFAULT_DISCOUNT)
            ->where('online_only_discount', false)
            ->update(['online_only_discount' => true]);

        $wholesale = Item::withTrashed()
            ->where(fn ($query) => $query->whereNull('wholesale_discount_percent')->orWhere('wholesale_discount_percent', 0))
            ->update(['wholesale_discount_percent' => Item::DEFAULT_DISCOUNT]);

        $this->command->info("Applied the default discount: retail {$retail}, online-only badge {$onlineOnly}, wholesale {$wholesale} items.");
    }
}
