<?php

namespace Database\Seeders;

use App\Models\Item;
use Illuminate\Database\Seeder;

class RemoveDefaultVipDiscountSeeder extends Seeder
{
    public function run(): void
    {
        $count = Item::withTrashed()
            ->where('vip_discount_percent', Item::DEFAULT_DISCOUNT)
            ->update(['vip_discount_percent' => null]);

        $this->command->info("Removed the default VIP discount from {$count} items.");
    }
}
