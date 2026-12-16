<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Item;
use App\Models\User;
use App\Services\BusinessCentralService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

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

        $details = $bcService->getScannedItemDetails($itemNo);
        $inventory = $bcService->calcInventory($itemNo);
        $item = Item::where('no', $itemNo)->first(['id', 'name', ...Item::LOCALE_NAME_COLUMNS, 'images']);

        return response()->json([
            'item' => [
                'no' => $itemNo,
                'id' => $item?->id,
                'name' => $item?->name ?? ($details['description'] ?? ''),
                'image' => $item?->images[0] ?? null,
                'shop1Inventory' => $inventory['shop1Total'],
                'shop2Inventory' => $inventory['shop2Total'],
                'prices' => $this->visiblePrices($details['itemUnitPrices'] ?? [], auth('sanctum')->user()),
            ],
        ]);
    }

    /**
     * Retail is public; other price groups follow the same user flags as the item page.
     *
     * @param  array<int, array<string, mixed>>  $prices
     * @return array<int, array{priceGroup: string, minQuantity: float, price: float}>
     */
    private function visiblePrices(array $prices, ?User $user): array
    {
        return collect($prices)
            ->where('priceListCode', BusinessCentralService::PUBLIC_PRICE_LIST)
            ->filter(fn (array $price) => match ($price['priceGroup'] ?? 'Retail') {
                'Retail' => true,
                'VIP' => (bool) $user?->can_view_vip,
                default => (bool) $user?->can_view_wholesales,
            })
            ->map(fn (array $price) => [
                'priceGroup' => $price['priceGroup'] ?? 'Retail',
                'minQuantity' => (float) ($price['custMinQuantity'] ?? 0),
                'price' => (float) ($price['price'] ?? 0),
            ])
            ->values()
            ->all();
    }
}
