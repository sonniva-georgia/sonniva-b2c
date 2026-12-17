<?php

namespace App\Services;

use App\Models\Item;
use Illuminate\Support\Collection;

/**
 * Server-side port of resources/js/composables/usePricing.js — the tiered
 * (Retail/Wholesale/VIP) and package-UOM pricing math the web cart/checkout
 * pages compute client-side. Mobile has no client-side JS to run this in, so
 * this exists to compute the same numbers once, here, for any endpoint that
 * needs a final chargeable price (currently CartController::index()).
 *
 * Keep this in lockstep with usePricing.js by hand — there is no shared
 * source between the two runtimes. Each method's docblock names its JS
 * counterpart.
 */
class ItemPricingService
{
    /**
     * Business Central's line math: the discount is rounded once for the whole line, then
     * subtracted (9.30 at 5% → 9.30 − 0.47 = 8.83). Worked in tetri so a half always rounds up.
     * Mirrors `discountedLineTotal()`.
     */
    public static function discountedLineTotal(float $price, int $quantity, float $percent): float
    {
        $lineTetri = (int) round($price * $quantity * 100);
        $discountTetri = (int) round($lineTetri * (int) round($percent * 10000) / 1_000_000);

        return ($lineTetri - $discountTetri) / 100;
    }

    /**
     * Visible price tiers — Wholesale/VIP are never shown to a non-VIP
     * viewer. Mirrors `visiblePrices()`.
     *
     * @return array<int, array<string, mixed>>
     */
    private static function visiblePrices(Item $item): array
    {
        return collect($item->prices ?? [])
            ->reject(fn (array $p) => in_array($p['priceGroup'] ?? null, ['Wholesales', 'VIP']))
            ->values()
            ->all();
    }

    /**
     * Tiers a given buyer is actually priced against: VIP tiers only for a VIP buyer,
     * and Wholesale tiers dropped for the gated categories when the buyer lacks the
     * "Can view wholesales" grant. Mirrors the VIP/wholesale filters in usePricing.js.
     *
     * @return array<int, array<string, mixed>>
     */
    private static function allowedTiers(Item $item, bool $isVip, bool $canViewWholesales): array
    {
        return collect($item->prices ?? [])
            ->when(! $isVip, fn ($tiers) => $tiers->reject(fn (array $p) => ($p['priceGroup'] ?? null) === 'VIP'))
            ->when($item->wholesaleTierGated($canViewWholesales), fn ($tiers) => $tiers->reject(fn (array $p) => ($p['priceGroup'] ?? null) === 'Wholesales'))
            ->values()
            ->all();
    }

    /**
     * General "is this a package/tiered item" check — no standalone
     * unit_price, priced entirely from its `prices` tiers. Mirrors the
     * module-scope `isPackageItem()`. Note `calculateTierPrice()` /
     * `activeDiscountType()` in JS shadow this with a *different*,
     * UOM-selection-based local of the same name — see
     * `isUomSelectedPackage()` below for that one.
     */
    private static function isPackageItem(Item $item): bool
    {
        return (float) $item->unit_price === 0.0 && ! empty($item->prices);
    }

    /**
     * The JS local (re)definition of "isPackageItem" inside
     * `calculateTierPrice()` / `activeDiscountType()`: no unit_price AND the
     * caller explicitly selected a UOM — used there to decide whether tier
     * matching should scope to that UOM. Deliberately not the same
     * condition as `isPackageItem()` above.
     */
    private static function isUomSelectedPackage(Item $item, ?string $selectedUom): bool
    {
        return (float) $item->unit_price === 0.0 && $selectedUom !== null;
    }

    /** Mirrors `hasDiscount()`. */
    public static function hasDiscount(Item $item): bool
    {
        if (self::isPackageItem($item)) {
            return (float) $item->discount > 0;
        }

        return $item->discounted_price !== null;
    }

    /** Mirrors `hasFakePrice()`. */
    public static function hasFakePrice(Item $item): bool
    {
        return $item->fake_price !== null && (float) $item->fake_price > 0;
    }

    /**
     * Struck-through reference price. Mirrors `getOriginalPrice()`.
     */
    public static function originalPrice(Item $item): ?float
    {
        if (self::isPackageItem($item)) {
            if (! self::hasDiscount($item)) {
                return null;
            }

            $cheapest = self::visiblePrices($item)[0] ?? null;

            return $cheapest !== null ? (float) $cheapest['price'] : null;
        }

        if (self::hasDiscount($item)) {
            return self::hasFakePrice($item) ? (float) $item->fake_price : (float) $item->unit_price;
        }

        if (self::hasFakePrice($item)) {
            return (float) $item->fake_price;
        }

        return null;
    }

    /**
     * A tier's price and the discount percent of its price group. Mirrors `tierBase()`.
     *
     * @param  array<string, mixed>  $tier
     * @return array{0: float, 1: float}
     */
    private static function tierBase(Item $item, array $tier): array
    {
        $percent = (float) match ($tier['priceGroup'] ?? 'Retail') {
            'Retail' => $item->discount,
            'VIP' => $item->vip_discount_percent,
            default => $item->wholesale_discount_percent,
        };

        return [(float) $tier['price'], $percent];
    }

    /**
     * Every tier listed on the item page, with its group's discount applied. A normal item's
     * retail price is its own unit_price, so Retail tiers are listed for package items only.
     *
     * @return Collection<int, array{priceGroup: string, custMinQuantity: ?float, uom: ?string, price: float, rawPrice: float}>
     */
    public static function tiers(Item $item): Collection
    {
        return collect($item->prices ?? [])
            ->filter(fn (array $tier) => self::isPackageItem($item) || ($tier['priceGroup'] ?? 'Retail') !== 'Retail')
            ->map(function (array $tier) use ($item) {
                [$price, $percent] = self::tierBase($item, $tier);

                return [
                    'priceGroup' => $tier['priceGroup'] ?? 'Retail',
                    'custMinQuantity' => isset($tier['custMinQuantity']) ? (float) $tier['custMinQuantity'] : null,
                    'uom' => $tier['UOM'] ?? null,
                    'price' => $percent > 0 ? self::discountedLineTotal($price, 1, $percent) : $price,
                    'rawPrice' => $price,
                ];
            })
            ->values();
    }

    /**
     * The price the retail discount is taken off (fake_price when both are set) and that
     * discount percent. Mirrors `retailBase()`.
     *
     * @return array{0: float, 1: float}
     */
    private static function retailBase(Item $item): array
    {
        $percent = (float) $item->discount;
        $price = $percent > 0 && self::hasFakePrice($item) ? (float) $item->fake_price : (float) $item->unit_price;

        return [$price, $percent];
    }

    /**
     * Highest-custMinQuantity tier the given qty still qualifies for,
     * optionally scoped to a UOM. Mirrors `matchTier()`.
     *
     * @param  array<int, array<string, mixed>>  $prices
     * @return array<string, mixed>|null
     */
    private static function matchTier(array $prices, int $qty, ?string $uom = null): ?array
    {
        return collect($prices)
            ->filter(fn (array $p) => $uom === null || ($p['UOM'] ?? null) === $uom)
            ->sortByDesc(fn (array $p) => (float) ($p['custMinQuantity'] ?? 0))
            ->first(fn (array $p) => $qty >= (float) ($p['custMinQuantity'] ?? 0));
    }

    /**
     * The price actually charged per piece for a quantity/UOM. Mirrors
     * `calculateTierPrice()`.
     */
    public static function tierPrice(Item $item, int $qty, ?string $selectedUom = null, bool $isVip = false, bool $canViewWholesales = true): float
    {
        $base = self::chargedBase($item, $qty, $selectedUom, $isVip, $canViewWholesales);

        if ($base === null) {
            return 0.0;
        }

        [$price, $percent] = $base;

        return $percent > 0 ? self::discountedLineTotal($price, 1, $percent) : $price;
    }

    /**
     * The whole line's charge, rounded the way Business Central rounds it.
     * Mirrors `calculateLineTotal()`.
     */
    public static function lineTotal(Item $item, int $qty, ?string $selectedUom = null, bool $isVip = false, bool $canViewWholesales = true): float
    {
        $base = self::chargedBase($item, $qty, $selectedUom, $isVip, $canViewWholesales);

        return $base === null ? 0.0 : self::discountedLineTotal($base[0], $qty, $base[1]);
    }

    /**
     * The undiscounted price and discount percent a quantity/UOM is charged at,
     * or null when a package item has no matching tier. Mirrors `chargedBase()`.
     *
     * @return array{0: float, 1: float}|null
     */
    private static function chargedBase(Item $item, int $qty, ?string $selectedUom, bool $isVip, bool $canViewWholesales): ?array
    {
        if (empty($item->prices)) {
            return self::retailBase($item);
        }

        $isPackage = self::isUomSelectedPackage($item, $selectedUom);

        $prices = self::allowedTiers($item, $isVip, $canViewWholesales);

        $tier = self::matchTier($prices, $qty, $isPackage ? $selectedUom : null);

        if (! $isPackage && ($tier === null || ($tier['priceGroup'] ?? 'Retail') === 'Retail')) {
            return self::retailBase($item);
        }

        return $tier === null ? null : self::tierBase($item, $tier);
    }

    /**
     * Which discount is actually active for a quantity/UOM right now.
     * Mirrors `activeDiscountType()`.
     */
    public static function activeDiscountType(Item $item, int $qty, ?string $selectedUom = null, bool $isVip = false, bool $canViewWholesales = true): ?string
    {
        if (empty($item->prices)) {
            return (float) $item->discount > 0 ? 'retail' : null;
        }

        $isPackage = self::isUomSelectedPackage($item, $selectedUom);

        $prices = self::allowedTiers($item, $isVip, $canViewWholesales);

        $tier = self::matchTier($prices, $qty, $isPackage ? $selectedUom : null);

        if (! $isPackage && ($tier === null || ($tier['priceGroup'] ?? 'Retail') === 'Retail')) {
            return (float) $item->discount > 0 ? 'retail' : null;
        }

        if ($tier === null) {
            return null;
        }

        $priceGroup = $tier['priceGroup'] ?? 'Retail';

        if ($priceGroup === 'Retail') {
            return (float) $item->discount > 0 ? 'retail' : null;
        }

        if ($priceGroup === 'VIP') {
            return (float) $item->vip_discount_percent > 0 ? 'vip' : null;
        }

        return (float) $item->wholesale_discount_percent > 0 ? 'wholesale' : null;
    }

    /**
     * Full retail price before any discount (fake_price if set), used to display savings.
     * Mirrors `getRetailPrice()`.
     */
    public static function retailPrice(Item $item, ?string $selectedUom = null): ?float
    {
        if ((float) $item->unit_price > 0) {
            return self::hasFakePrice($item) ? (float) $item->fake_price : (float) $item->unit_price;
        }

        if ($selectedUom === null || empty($item->prices)) {
            return null;
        }

        $retailTier = collect($item->prices)
            ->first(fn (array $p) => ($p['UOM'] ?? null) === $selectedUom && ($p['priceGroup'] ?? 'Retail') === 'Retail');

        return $retailTier !== null ? (float) $retailTier['price'] : null;
    }
}
