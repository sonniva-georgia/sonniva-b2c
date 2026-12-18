<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Item;
use App\Models\User;
use App\Services\BusinessCentralService;
use App\Services\ItemPricingService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;

class ScannerController extends Controller
{
    public function show(Request $request, BusinessCentralService $bcService): JsonResponse
    {
        $validated = $request->validate([
            'barcode' => ['required', 'string', 'max:100'],
        ]);

        $itemNo = data_get($bcService->getItemByBarcode($validated['barcode']), 'value.0.Item_No');

        if (! $itemNo) {
            return response()->json(['item' => null]);
        }

        $user = auth('sanctum')->user();
        $inventory = $user ? $bcService->calcInventory($itemNo) : null;
        $item = Item::where('no', $itemNo)->first();

        // Consultants see the Business Central price, not the increased one.
        if ($item && $user?->role === 'member') {
            $item->unit_price_override = null;
        }

        $details = $item ? [] : $bcService->getScannedItemDetails($itemNo);
        $prices = $item ? $this->shopPrices($item) : $this->bcPrices($details['itemUnitPrices'] ?? []);

        return response()->json([
            'item' => [
                'no' => $itemNo,
                'id' => $item?->id,
                'name' => $item?->name ?? ($details['description'] ?? ''),
                'image' => $item?->images[0] ?? null,
                'shop1Inventory' => $inventory['shop1Total'] ?? null,
                'shop2Inventory' => $inventory['shop2Total'] ?? null,
                'prices' => $this->visiblePrices($prices, $user),
            ],
        ]);
    }

    /**
     * The same prices the item page shows.
     *
     * @return Collection<int, array<string, mixed>>
     */
    private function shopPrices(Item $item): Collection
    {
        $onlineDiscountPercent = $item->online_only_discount && ItemPricingService::hasDiscount($item) ? (float) $item->discount : null;

        $prices = ItemPricingService::tiers($item)->map(fn (array $tier) => [
            'priceGroup' => $tier['priceGroup'],
            'minQuantity' => $tier['custMinQuantity'] ?? 0.0,
            'price' => $tier['price'],
            'originalPrice' => $tier['priceGroup'] === 'Retail' && $tier['price'] < $tier['rawPrice'] ? $tier['rawPrice'] : null,
            'onlineDiscountPercent' => $tier['priceGroup'] === 'Retail' ? $onlineDiscountPercent : null,
            'uom' => $tier['uom'],
        ]);

        if ((float) $item->unit_price > 0) {
            $prices->prepend([
                'priceGroup' => 'Retail',
                'minQuantity' => 0.0,
                'price' => (float) ($item->discounted_price ?? $item->unit_price),
                'originalPrice' => ItemPricingService::originalPrice($item),
                'onlineDiscountPercent' => $onlineDiscountPercent,
                'uom' => $item->base_uom_desc,
            ]);
        }

        return $prices;
    }

    /**
     * Prices of an item that isn't in the shop yet, straight from Business Central.
     *
     * @param  array<int, array<string, mixed>>  $prices
     * @return Collection<int, array<string, mixed>>
     */
    private function bcPrices(array $prices): Collection
    {
        return collect($prices)
            ->where('priceListCode', BusinessCentralService::PUBLIC_PRICE_LIST)
            ->map(fn (array $price) => [
                'priceGroup' => $price['priceGroup'] ?? 'Retail',
                'minQuantity' => (float) ($price['custMinQuantity'] ?? 0),
                'price' => (float) ($price['price'] ?? 0),
                'originalPrice' => null,
                'onlineDiscountPercent' => null,
                'uom' => null,
            ]);
    }

    /**
     * Retail is public; other price groups follow the same user flags as the item page.
     *
     * @param  Collection<int, array<string, mixed>>  $prices
     * @return array<int, array{priceGroup: string, minQuantity: float, price: float, originalPrice: ?float, onlineDiscountPercent: ?float, uom: ?string}>
     */
    private function visiblePrices(Collection $prices, ?User $user): array
    {
        return $prices
            ->filter(fn (array $price) => match ($price['priceGroup']) {
                'Retail' => true,
                'VIP' => (bool) $user?->can_view_vip,
                default => (bool) $user?->can_view_wholesales,
            })
            ->values()
            ->all();
    }
}
