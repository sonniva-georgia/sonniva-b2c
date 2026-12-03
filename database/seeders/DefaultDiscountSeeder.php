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

        $wholesale = $this->fillEmpty('wholesale_discount_percent');
        $vip = $this->fillEmpty('vip_discount_percent');

        $this->command->info("Applied the default discount: retail {$retail}, online-only badge {$onlineOnly}, wholesale {$wholesale}, VIP {$vip} items.");
    }

    private function fillEmpty(string $column): int
    {
        return Item::withTrashed()
            ->where(fn ($query) => $query->whereNull($column)->orWhere($column, 0))
            ->update([$column => Item::DEFAULT_DISCOUNT]);
    }
}
