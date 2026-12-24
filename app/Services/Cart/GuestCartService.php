<?php

namespace App\Services\Cart;

use App\Models\Item;
use App\Models\User;

class GuestCartService
{
    /**
     * @param  array<int, array{id: string, quantity: int, uom: ?string, with_service: bool}>  $guestItems
     */
    public function moveToAccount(User $user, array $guestItems): void
    {
        $items = Item::findMany(array_column($guestItems, 'id'))->keyBy('id');

        foreach ($guestItems as $guestItem) {
            $item = $items->get($guestItem['id']);

            if (! $item) {
                continue;
            }

            $user->carts()->firstOrCreate(
                ['item_id' => $item->id, 'selected_uom' => $guestItem['uom'] ?? null],
                [
                    'quantity' => max(1, (int) $guestItem['quantity']),
                    'with_service' => ! empty($guestItem['with_service']) && $item->hasSetupService(),
                ]
            );
        }
    }
}
