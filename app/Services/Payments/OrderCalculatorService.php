<?php

namespace App\Services\Payments;

use App\Models\Cart;
use App\Models\Item;
use App\Models\Service;
use App\Models\User;
use App\Services\BusinessCentralService;
use App\Services\ItemPricingService;
use Illuminate\Support\Collection;

class OrderCalculatorService
{
    const FREE_DELIVERY_THRESHOLD = 500;

    /** Tbilisi Zone I (40 ₾) and Zone II (50 ₾) get free delivery from a lower order total. */
    const NEAR_ZONE_FREE_DELIVERY_THRESHOLD = 300;

    const NEAR_ZONE_RATES = [40, 50];

    /**
     * Items that must always use the flat Tbilisi zone rate (40/50/60) for Tbilisi
     * delivery, never the weight-based tariff - regardless of cart weight. This is on
     * top of the length rule below (any item longer than 2 m gets the same treatment).
     * Regions delivery is unaffected in both cases.
     *
     * @var list<string>
     */
    const TBILISI_ZONE_ONLY_ITEM_NOS = ['ALU00865-010', 'ALU00865-011', 'ALU00865-012'];

    /** @var list<string> */
    const TBILISI_ZONE_ONLY_CATEGORY_CODES = ['1419'];

    const TBILISI_ZONE_ONLY_LENGTH_METERS = 2;

    /**
     * Long but flexible items (e.g. rope) that OnWay can still carry - the length rule skips them.
     *
     * @var list<string>
     */
    const LENGTH_RULE_EXEMPT_CATEGORY_CODES = ['1912-02'];

    const TBILISI_ZONE_RATES = [
        'გლდანი' => 40, 'გლდანულა' => 40, 'სოფელი გლდანი' => 40, 'ზაჰესი' => 40, 'ავჭალა' => 40,
        'თემქა' => 40, 'მუხიანი' => 40, 'დიღომი' => 40, 'დიღმის მასივი' => 40, 'დიდი დიღომი' => 40, 'სოფელი დიღომი' => 40,
        'დიდუბე' => 50, 'ჩუღურეთი' => 50, 'ნაძალადევი' => 50,
        'ვაკე' => 90, 'საბურთალო' => 90, 'ბაგები' => 90, 'ვაშლიჯვარი' => 90, 'ორთაჭალა' => 90, 'მთაწმინდა' => 90,
        'სოლოლაკი' => 90, 'ვერა' => 90, 'ისანი' => 90, 'სამგორი' => 90, 'ლილო' => 90, 'ორხევი' => 90,
        'აეროპორტის დასახლება' => 90, 'ქვემო ფონიჭალა' => 90, 'ზემო ფონიჭალა' => 90, 'ვარკეთილი' => 90,
        'ლისი' => 100, 'წყნეთი' => 100, 'კოჯორი' => 100, 'ტაბახმელა' => 100, 'წავკისი' => 100,
        'შინდისი' => 100, 'ოქროყანა' => 100, 'ნაფეტვრები' => 100,
    ];

    const DELIVERY_RATES = [
        ['maxKg' => 1,  'tbilisi' => 7,     'region' => 11.3,  'office' => 6,     'village' => 16.7],
        ['maxKg' => 5,  'tbilisi' => 8.1,   'region' => 13.5,  'office' => 6,     'village' => 18.9],
        ['maxKg' => 10, 'tbilisi' => 11.9,  'region' => 17.3,  'office' => 10,    'village' => 22.7],
        ['maxKg' => 15, 'tbilisi' => 17.3,  'region' => 22.7,  'office' => 15,    'village' => 28.1],
        ['maxKg' => 20, 'tbilisi' => 20.5,  'region' => 28.1,  'office' => 20,    'village' => 33.5],
        ['maxKg' => 30, 'tbilisi' => 32.4,  'region' => 38.9,  'office' => 30,    'village' => 48.6],
        ['maxKg' => 50, 'tbilisi' => 48.6,  'region' => 70.2,  'office' => 50,    'village' => 86.4],
        ['maxKg' => 100, 'tbilisi' => 70.2,  'region' => 113.4, 'office' => 80,    'village' => 129.6],
        ['maxKg' => 150, 'tbilisi' => 86.4,  'region' => 156.6, 'office' => 110,   'village' => 189],
        ['maxKg' => 200, 'tbilisi' => 108,   'region' => 199.8, 'office' => 140,   'village' => 232.2],
        ['maxKg' => 250, 'tbilisi' => 129.6, 'region' => 237.6, 'office' => 170,   'village' => 270],
        ['maxKg' => 300, 'tbilisi' => 151.2, 'region' => 280.8, 'office' => 200,   'village' => 313.2],
        ['maxKg' => 500, 'tbilisi' => 237.6, 'region' => 367.2, 'office' => 280,   'village' => 421.2],
        ['maxKg' => 750, 'tbilisi' => 324,   'region' => 486,   'office' => 370,   'village' => 540],
        ['maxKg' => 1000, 'tbilisi' => 410.4, 'region' => 756,   'office' => 510,   'village' => 810],
    ];

    public function __construct(private BusinessCentralService $bc) {}

    /**
     * $cartOwnerId owns the cart rows; $buyerId (defaults to the cart owner) is
     * who the order is priced for — they differ when an admin checks out on a
     * customer's behalf, using the admin's cart but the customer's price tier.
     *
     * @param  list<array{service: Service, quantity: int}>  $services  order-level services, e.g. cutting
     * @param  float|null  $deliveryCostOverride  an admin-entered delivery cost that replaces the calculated one
     * @param  bool  $liveStock  check stock live from BC instead of the synced items.inventory (order placement only)
     */
    public function calculate(array $cartIds, string $deliveryType, int|string $cartOwnerId, ?string $deliveryPriceType = null, ?string $city = null, int|string|null $buyerId = null, array $services = [], ?float $deliveryCostOverride = null, bool $liveStock = false): array
    {
        $buyer = User::find($buyerId ?? $cartOwnerId);
        $isVip = $buyer?->can_view_vip ?? false;
        $canViewWholesales = $buyer?->can_view_wholesales ?? false;

        // Fetch only cart rows that belong to the cart owner and match the requested cart UUIDs.
        // Using cart IDs (not item IDs) correctly handles the same item with different UOMs.
        $cartRows = Cart::with(['item', 'item.attributes:id,item_id,name,value'])
            ->where('user_id', $cartOwnerId)
            ->whereIn('id', $cartIds)
            ->get();

        // Reject if any requested cart row wasn't found in this user's cart
        if ($cartRows->count() !== count($cartIds)) {
            throw new \InvalidArgumentException(__('One or more items not found in your cart.'));
        }

        $inventory = $this->inventory($cartRows, $liveStock);

        $outOfStock = $cartRows->filter(fn ($row) => $inventory[$row->item->no] <= 0);
        if ($outOfStock->isNotEmpty()) {
            throw new \InvalidArgumentException(__('One or more items are out of stock.'));
        }

        $overStock = $cartRows->groupBy('item_id')
            ->filter(fn ($rows) => $rows->sum(fn ($row) => $row->quantity * $this->packSize($row)) > $inventory[$rows->first()->item->no]);
        if ($overStock->isNotEmpty()) {
            throw new \InvalidArgumentException(__('Not enough stock for: :items', [
                'items' => $overStock->map(fn ($rows) => $rows->first()->item->name)->implode(', '),
            ]));
        }

        $subtotal = 0;
        $wholesaleDiscount = 0;
        $totalWeightKg = 0.0;
        $itemsData = [];

        foreach ($cartRows as $cartRow) {
            $qty = $cartRow->quantity;
            [$basePrice, $appliedDiscountPercent, $bcDiscountPercent] = $this->chargedBase($cartRow->item, $qty, $cartRow->selected_uom, $isVip, $canViewWholesales);
            $unitPrice = ItemPricingService::discountedLineTotal($basePrice, 1, $appliedDiscountPercent);
            $lineTotal = ItemPricingService::discountedLineTotal($basePrice, $qty, $appliedDiscountPercent);
            $serviceUnitPrice = $cartRow->with_service ? Service::setupPrice() : 0.0;
            $rowTotal = $lineTotal + $serviceUnitPrice * $qty;
            $subtotal += $rowTotal;

            $retailLineTotal = $this->retailLineTotal($cartRow->item, $cartRow->selected_uom, $qty);
            $rowWholesaleDiscount = $retailLineTotal !== null ? $retailLineTotal - $lineTotal : 0;
            $wholesaleDiscount += $rowWholesaleDiscount;

            $unitWeightKg = $this->unitWeightKg($cartRow);
            $totalWeightKg += $unitWeightKg * $qty;

            $itemsData[] = [
                'item_id' => $cartRow->item_id,
                'quantity' => $qty,
                'unit_price' => $unitPrice,
                'subtotal' => $rowTotal,
                'unit_of_measure_code' => $cartRow->selected_uom,
                'unit_weight' => $unitWeightKg,
                'discount' => $appliedDiscountPercent,
                'bc_discount' => $bcDiscountPercent,
                'wholesale_discount' => $rowWholesaleDiscount,
                'fake_price' => $cartRow->item->fake_price,
                'with_service' => (bool) $cartRow->with_service,
                'service_price' => $serviceUnitPrice ?: null,
            ];
        }

        $servicesData = array_map(fn (array $line) => [
            'service_id' => $line['service']->id,
            'quantity' => $line['quantity'],
            'unit_price' => (float) $line['service']->unit_price,
            'subtotal' => (float) $line['service']->unit_price * $line['quantity'],
        ], $services);
        $servicesTotal = array_sum(array_column($servicesData, 'subtotal'));

        $forceTbilisiZoneRate = $cartRows->contains(fn ($row) => $this->usesTbilisiZoneRate($row->item));

        $deliveryCost = $deliveryCostOverride ?? ($buyer?->has_free_delivery
            ? 0.0
            : $this->deliveryCost($deliveryType, $subtotal + $servicesTotal, $deliveryPriceType, $totalWeightKg, $city, $forceTbilisiZoneRate));

        return [
            'subtotal' => $subtotal,
            'wholesale_discount' => $wholesaleDiscount,
            'delivery_cost' => $deliveryCost,
            'total' => $subtotal + $servicesTotal + $deliveryCost,
            'items' => $itemsData,
            'services' => $servicesData,
        ];
    }

    /**
     * The same line priced at the Retail tier, discount included - used only to work out
     * wholesale/VIP savings. Null when there's no Retail price to compare against.
     */
    private function retailLineTotal(Item $item, ?string $uom, int $qty): ?float
    {
        if ($item->unit_price > 0) {
            [$price, $discountPercent] = $this->retailBase($item);

            return ItemPricingService::discountedLineTotal($price, $qty, $discountPercent);
        }

        if (! $uom || empty($item->prices)) {
            return null;
        }

        $retailTier = collect($item->prices)
            ->first(fn ($tier) => $tier['UOM'] === $uom && ($tier['priceGroup'] ?? 'Retail') === 'Retail');

        if (! $retailTier) {
            return null;
        }

        [$price, $discountPercent] = $this->tierBase($item, $retailTier);

        return ItemPricingService::discountedLineTotal($price, $qty, $discountPercent);
    }

    /**
     * Resolves the undiscounted price a quantity/UOM is charged at, the discount percent taken
     * off it, and the (possibly different) percent to report to Business Central for that line.
     * Package items (unit_price = 0) are always priced from their matched UOM tier; normal items
     * use their own unit_price/discount unless a Wholesale/VIP tier applies.
     *
     * @return array{0: float, 1: float, 2: float} undiscounted price, discount percent, and the Business Central discount percent
     */
    private function chargedBase(Item $item, int $qty, ?string $uom = null, bool $isVip = false, bool $canViewWholesales = true): array
    {
        if (empty($item->prices)) {
            return $this->retailBase($item);
        }

        $isPackageItem = $item->unit_price == 0 && $uom;

        $tiers = collect($item->prices)
            ->when(! $isVip, fn ($tiers) => $tiers->filter(fn ($tier) => ($tier['priceGroup'] ?? '') !== 'VIP'))
            ->when($item->wholesaleTierGated($canViewWholesales), fn ($tiers) => $tiers->filter(fn ($tier) => ($tier['priceGroup'] ?? '') !== 'Wholesales'));

        $matchedTier = $isPackageItem
            ? $tiers->filter(fn ($tier) => $tier['UOM'] === $uom)->sortByDesc('custMinQuantity')->first(fn ($tier) => $qty >= $tier['custMinQuantity'])
            : $tiers->sortByDesc('custMinQuantity')->first(fn ($tier) => $qty >= $tier['custMinQuantity']);

        // Normal items: a Retail tier (or no match) is a plain retail purchase - the item's own
        // unit_price/discount is authoritative, any Retail tier entry is not used as the price.
        if (! $isPackageItem && (! $matchedTier || ($matchedTier['priceGroup'] ?? null) === 'Retail')) {
            return $this->retailBase($item);
        }

        // Package items have no standalone price - nothing matched means nothing to sell at.
        if (! $matchedTier) {
            return [0.0, 0.0, 0.0];
        }

        return $this->tierBase($item, $matchedTier);
    }

    /**
     * Prices a normal item off its own unit_price/fake_price/discount. This is the only pricing
     * path where the Business Central discount can differ from the web-facing one: `fake_price`
     * is a purely local, admin-set display price with no Business Central equivalent, so a
     * discount computed against it doesn't line up with the plain unit_price Business Central
     * prices from - hence the separate `bc_discount_percent` override. When there's no
     * `fake_price`, `discount` is applied directly against `unit_price` - the same basis
     * Business Central prices from - so it's safe to report as-is if no override was set.
     *
     * @return array{0: float, 1: float, 2: float} the price the discount is taken off, the discount percent, and the Business Central discount percent
     */
    private function retailBase(Item $item): array
    {
        $discountPercent = (float) ($item->discount ?? 0);
        $hasFakePrice = (float) ($item->fake_price ?? 0) > 0;
        $price = $discountPercent > 0 && $hasFakePrice ? (float) $item->fake_price : (float) $item->unit_price;

        $bcDiscountPercent = (float) ($item->bc_discount_percent ?? 0);
        if ($bcDiscountPercent <= 0 && ! $hasFakePrice) {
            $bcDiscountPercent = $discountPercent;
        }

        return [$price, $discountPercent, $bcDiscountPercent];
    }

    /**
     * A price tier's price and the discount of its group: Retail uses the item's own discount,
     * Wholesale and VIP each use their own dedicated discount field instead. Every tier price
     * here (Retail-per-package, Wholesale, VIP) is sourced from Business Central to begin with,
     * so the same percent charged locally is also safe to report to Business Central as-is.
     *
     * @param  array{price: float|string, priceGroup?: string}  $tier
     * @return array{0: float, 1: float, 2: float} the tier price, the discount percent, and the Business Central discount percent
     */
    private function tierBase(Item $item, array $tier): array
    {
        $discountPercent = match ($tier['priceGroup'] ?? 'Retail') {
            'Retail' => (float) ($item->discount ?? 0),
            'VIP' => (float) ($item->vip_discount_percent ?? 0),
            default => (float) ($item->wholesale_discount_percent ?? 0),
        };

        return [(float) $tier['price'], $discountPercent, $discountPercent];
    }

    /**
     * A whitelisted item or category, or an item whose "სიგრძე" (length) attribute
     * exceeds 2 m, always bills Tbilisi delivery at the flat zone rate instead of
     * the weight-based tariff (OnWay overcharges for oversized items).
     */
    private function usesTbilisiZoneRate(Item $item): bool
    {
        if (in_array($item->no, self::TBILISI_ZONE_ONLY_ITEM_NOS, true)
            || in_array($item->category_code, self::TBILISI_ZONE_ONLY_CATEGORY_CODES, true)) {
            return true;
        }

        if (in_array($item->category_code, self::LENGTH_RULE_EXEMPT_CATEGORY_CODES, true)) {
            return false;
        }

        $lengthMeters = $this->lengthAttributeMeters($item);

        return $lengthMeters !== null && $lengthMeters > self::TBILISI_ZONE_ONLY_LENGTH_METERS;
    }

    private function lengthAttributeMeters(Item $item): ?float
    {
        $attribute = $item->attributes->first(
            fn ($attr) => mb_strtolower(trim((string) $attr->name, " \t:")) === 'სიგრძე'
        );

        return $attribute ? $this->parseLengthToMeters((string) $attribute->value) : null;
    }

    /**
     * Pulls a length in meters out of free-form BC attribute values such as
     * "6მ", "1500 მმ", "290 სმ", "3,66 მ", "მ 6", "100mm". Returns null when
     * no number or no recognizable unit is present.
     */
    private function parseLengthToMeters(string $raw): ?float
    {
        $value = str_replace(',', '.', trim($raw));

        if (! preg_match('/\d+(?:\.\d+)?/', $value, $number)) {
            return null;
        }

        if (! preg_match('/მმ|სმ|მ|mm|cm|m/u', $value, $unit)) {
            return null;
        }

        return match ($unit[0]) {
            'მ', 'm' => (float) $number[0],
            'სმ', 'cm' => (float) $number[0] / 100,
            'მმ', 'mm' => (float) $number[0] / 1000,
            default => null,
        };
    }

    private function deliveryCost(string $deliveryType, float $subtotal, ?string $priceType, float $weightKg, ?string $city = null, bool $forceTbilisiZoneRate = false): float
    {
        if ($deliveryType === 'office') {
            return 0;
        }

        if ($priceType === 'tbilisi' && $subtotal >= $this->freeDeliveryThreshold($city)) {
            return 0;
        }

        if (! $priceType) {
            return 0;
        }

        if ($priceType === 'tbilisi') {
            if ($weightKg >= 50 || $forceTbilisiZoneRate) {
                return (float) (self::TBILISI_ZONE_RATES[$city] ?? 0);
            }

            return $this->weightBasedRate($weightKg, 'tbilisi');
        }

        return $this->weightBasedRate($weightKg, $priceType);
    }

    private function freeDeliveryThreshold(?string $city): int
    {
        $zoneRate = self::TBILISI_ZONE_RATES[$city] ?? null;

        return in_array($zoneRate, self::NEAR_ZONE_RATES, true)
            ? self::NEAR_ZONE_FREE_DELIVERY_THRESHOLD
            : self::FREE_DELIVERY_THRESHOLD;
    }

    private function weightBasedRate(float $weightKg, string $priceType): float
    {
        $rate = collect(self::DELIVERY_RATES)->first(fn ($r) => $weightKg <= $r['maxKg'])
            ?? collect(self::DELIVERY_RATES)->last();

        return (float) ($rate[$priceType] ?? 0);
    }

    /**
     * Stock in pieces per item no. Falls back to the synced value when BC is unreachable,
     * so a BC outage doesn't block every order.
     *
     * @param  Collection<int, Cart>  $cartRows
     * @return array<string, int>
     */
    private function inventory(Collection $cartRows, bool $live): array
    {
        $synced = $cartRows->mapWithKeys(fn (Cart $row) => [$row->item->no => (int) $row->item->inventory])->all();

        if (! $live) {
            return $synced;
        }

        try {
            return $this->bc->getItemsInventory(array_keys($synced));
        } catch (\Throwable $e) {
            report($e);

            return $synced;
        }
    }

    private function packSize(Cart $cartRow): int
    {
        if ($cartRow->item->unit_price != 0 || ! $cartRow->selected_uom) {
            return 1;
        }

        $entry = collect($cartRow->item->weights ?? [])->first(fn ($w) => $w['uom'] === $cartRow->selected_uom);

        return (int) ($entry['quantity'] ?? 1);
    }

    private function unitWeightKg(Cart $cartRow): float
    {
        $weights = $cartRow->item->weights ?? [];

        if ($cartRow->item->unit_price == 0 && $cartRow->selected_uom) {
            $entry = collect($weights)->first(fn ($w) => $w['uom'] === $cartRow->selected_uom);

            return $entry ? (float) $entry['weight'] : 0.0;
        }

        return (float) ($weights[0]['weight'] ?? 0);
    }
}
