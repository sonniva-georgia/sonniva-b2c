<?php

namespace Database\Seeders;

use App\Models\Item;
use Illuminate\Database\Seeder;

class RemoveCategoryDefaultDiscountSeeder extends Seeder
{
    public function run(): void
    {
        $items = fn () => Item::withTrashed()->whereIn('category_code', Item::noDefaultDiscountCategoryCodes());

        $retail = $items()
            ->where('discount', Item::DEFAULT_DISCOUNT)
            ->update(['discount' => null, 'online_only_discount' => false]);

        $wholesale = $items()
            ->where('wholesale_discount_percent', Item::DEFAULT_DISCOUNT)
            ->update(['wholesale_discount_percent' => null]);

        $this->command->info("Removed the default discount: retail {$retail}, wholesale {$wholesale} items.");
    }
}
