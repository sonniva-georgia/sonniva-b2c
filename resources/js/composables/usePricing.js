import { computed, toValue } from 'vue'

// Categories where the Wholesale tier is opt-in: it only applies to buyers an admin has
// granted "Can view wholesales". Every other category applies wholesale to all buyers.
// Keep in sync with Item::WHOLESALE_GATED_CATEGORY_CODES (PHP).
const WHOLESALE_GATED_CATEGORY_CODES = ['1201-08']

function wholesaleTierGated(item, canViewWholesales) {
    return !canViewWholesales && WHOLESALE_GATED_CATEGORY_CODES.includes(item?.category_code)
}

// Tiers the buyer is actually priced against: VIP tiers only for a VIP buyer, Wholesale
// tiers dropped for the gated categories when the buyer can't view wholesales.
function allowedTiers(item, isVip, canViewWholesales) {
    return (item?.prices ?? [])
        .filter(p => isVip || p.priceGroup !== 'VIP')
        .filter(p => !wholesaleTierGated(item, canViewWholesales) || p.priceGroup !== 'Wholesales')
}

// Plain helper for use inside v-for loops (SearchBar, etc.) - only the Retail tier is ever
// shown to anonymous/regular browsers, Wholesale and VIP prices are never public.
function visiblePrices(item) {
    return (item?.prices ?? []).filter(p => p.priceGroup !== 'Wholesales' && p.priceGroup !== 'VIP')
}

function isPackageItem(item) {
    return item?.unit_price == 0 && item?.prices?.length > 0
}

// `discounted_price` is computed on the backend (Item::getDiscountedPriceAttribute) from
// unit_price + discount%. Discount only ever applies to unit_price, never to package/tiered prices.
function effectiveUnitPrice(item) {
    return item?.discounted_price ?? item?.unit_price ?? 0
}

// Package items have no `discounted_price` accessor (that's a normal-item/unit_price concept),
// but the same `discount` field still applies to their Retail tier price (see discountedTierPrice).
export function hasDiscount(item) {
    if (isPackageItem(item)) return Number(item?.discount) > 0
    return item?.discounted_price != null
}

// fake_price is an admin-set display price, always higher than unit_price. When a real
// discount also exists, the backend already computes discounted_price off fake_price instead
// of unit_price (see Item::getDiscountedPriceAttribute), so effectiveUnitPrice/calculateTierPrice
// pick that up automatically with no change here - that combined case is genuinely chargeable,
// not fake. The fake-price-with-no-discount case is a discount illusion: fake_price is struck
// through as the inflated "was" price, unit_price is bold as the real charge.
export function hasFakePrice(item) {
    return item?.fake_price != null && Number(item.fake_price) > 0
}

// Struck-through reference price: the raw (undiscounted) price of the cheapest visible tier for
// package items; for normal items, fake_price when there's no real discount to override it, else
// unit_price for a plain discount, else the fake_price the discount was computed from.
export function getOriginalPrice(item) {
    if (isPackageItem(item)) {
        return hasDiscount(item) ? visiblePrices(item)[0]?.price ?? null : null
    }
    if (hasDiscount(item)) return hasFakePrice(item) ? item.fake_price : item.unit_price
    if (hasFakePrice(item)) return item.fake_price
    return null
}

// Business Central's line math: the discount is rounded once for the whole line, then
// subtracted (9.30 at 5% → 9.30 − 0.47 = 8.83). Worked in tetri so a half always rounds up.
// Mirrors ItemPricingService::discountedLineTotal (PHP).
export function discountedLineTotal(price, qty, percent) {
    const lineTetri = Math.round(Number(price) * qty * 100)
    const discountTetri = Math.round(lineTetri * Math.round((Number(percent) || 0) * 10000) / 1000000)
    return (lineTetri - discountTetri) / 100
}

// A tier's price and the discount of its price group: Retail uses the item's own `discount`,
// Wholesale and VIP each use their own dedicated discount field instead.
function tierBase(item, tier) {
    const priceGroup = tier.priceGroup ?? 'Retail'
    const percent = Number(
        priceGroup === 'Retail' ? item?.discount
            : priceGroup === 'VIP' ? item?.vip_discount_percent
                : item?.wholesale_discount_percent
    ) || 0

    return { price: Number(tier.price), percent }
}

// The price the retail discount is taken off (fake_price when both are set) and that percent.
function retailBase(item) {
    const percent = Number(item?.discount) || 0
    const price = percent > 0 && hasFakePrice(item) ? Number(item.fake_price) : Number(item?.unit_price ?? 0)
    return { price, percent }
}

// Per-piece price of a tier with its group's discount applied. Package items are always priced
// this way (they have no standalone unit_price); normal items only reach here once a genuine
// Wholesale/VIP tier is matched.
export function discountedTierPrice(item, tier) {
    const { price, percent } = tierBase(item, tier)
    return percent > 0 ? discountedLineTotal(price, 1, percent) : price
}

// Highest-custMinQuantity tier the given qty still qualifies for, optionally scoped to a UOM.
function matchTier(prices, qty, uom = null) {
    return [...prices]
        .filter(p => !uom || p.UOM === uom)
        .sort((a, b) => b.custMinQuantity - a.custMinQuantity)
        .find(p => qty >= p.custMinQuantity)
}

// The undiscounted price and discount percent a quantity/UOM is charged at. Package items
// (unit_price = 0) are always priced from their matched UOM tier; normal items use their own
// unit_price/discount unless a Wholesale/VIP tier is matched.
function chargedBase(item, qty, selectedUOM, isVip, canViewWholesales) {
    if (!item.prices?.length) return retailBase(item)

    const isPackageItem = item.unit_price == 0 && selectedUOM

    const prices = allowedTiers(item, isVip, canViewWholesales)

    const tier = matchTier(prices, qty, isPackageItem ? selectedUOM : null)

    // Normal items: a Retail tier (or no match) is a plain retail purchase - the item's own
    // unit_price/discount is authoritative, any Retail tier entry is not used as the price.
    if (!isPackageItem && (!tier || tier.priceGroup === 'Retail')) return retailBase(item)

    // Package items have no standalone price - nothing matched means nothing to sell at.
    return tier ? tierBase(item, tier) : null
}

// Per-piece price actually charged for a quantity/UOM.
export function calculateTierPrice(item, qty, selectedUOM = null, isVip = false, canViewWholesales = true) {
    if (!item) return 0
    const base = chargedBase(item, qty, selectedUOM, isVip, canViewWholesales)
    if (!base) return 0
    return base.percent > 0 ? discountedLineTotal(base.price, 1, base.percent) : base.price
}

// The whole line's charge - not calculateTierPrice × qty, since the discount is rounded per line.
export function calculateLineTotal(item, qty, selectedUOM = null, isVip = false, canViewWholesales = true) {
    if (!item) return 0
    const base = chargedBase(item, qty, selectedUOM, isVip, canViewWholesales)
    return base ? discountedLineTotal(base.price, qty, base.percent) : 0
}

// Which discount is actually active for a quantity/UOM right now: 'retail', 'wholesale', 'vip',
// or null if none applies. Mirrors calculateTierPrice's own tier-matching branch for branch, so
// the badge shown always agrees with the price actually charged.
export function activeDiscountType(item, qty, selectedUOM = null, isVip = false, canViewWholesales = true) {
    if (!item) return null
    if (!item.prices?.length) return Number(item.discount) > 0 ? 'retail' : null

    const isPackageItem = item.unit_price == 0 && selectedUOM

    const prices = allowedTiers(item, isVip, canViewWholesales)

    const tier = matchTier(prices, qty, isPackageItem ? selectedUOM : null)

    if (!isPackageItem && (!tier || tier.priceGroup === 'Retail')) {
        return Number(item.discount) > 0 ? 'retail' : null
    }

    if (!tier) return null

    const priceGroup = tier.priceGroup ?? 'Retail'
    if (priceGroup === 'Retail') return Number(item.discount) > 0 ? 'retail' : null
    if (priceGroup === 'VIP') return Number(item.vip_discount_percent) > 0 ? 'vip' : null
    return Number(item.wholesale_discount_percent) > 0 ? 'wholesale' : null
}

// Reference "retail" price used only to display wholesale/VIP savings - the price the customer
// would pay for the same item at the Retail tier, discount included.
export function getRetailPrice(item, selectedUOM = null) {
    if (item.unit_price > 0) return effectiveUnitPrice(item)
    if (!selectedUOM || !item.prices?.length) return null
    const retailTier = item.prices.find(p => p.UOM === selectedUOM && (p.priceGroup ?? 'Retail') === 'Retail')
    return retailTier ? discountedTierPrice(item, retailTier) : null
}

// The same line priced at the Retail tier, discount included - for wholesale/VIP savings.
export function getRetailLineTotal(item, qty, selectedUOM = null) {
    if (item.unit_price > 0) {
        const { price, percent } = retailBase(item)
        return discountedLineTotal(price, qty, percent)
    }
    if (!selectedUOM || !item.prices?.length) return null
    const retailTier = item.prices.find(p => p.UOM === selectedUOM && (p.priceGroup ?? 'Retail') === 'Retail')
    if (!retailTier) return null
    const { price, percent } = tierBase(item, retailTier)
    return discountedLineTotal(price, qty, percent)
}

export function getDisplayPrice(item) {
    if (item?.unit_price != 0) {
        return effectiveUnitPrice(item)
    }
    const cheapest = visiblePrices(item)[0]
    return cheapest ? discountedTierPrice(item, cheapest) : null
}

export function getDisplayUOM(item) {
    if (item?.unit_price != 0) return null
    return visiblePrices(item)[0]?.UOM ?? null
}

// Inventory is counted in pieces; a package row's quantity is a number of packages.
export function packSize(item, selectedUOM = null) {
    if (item?.unit_price != 0 || !selectedUOM) return 1
    return (item.weights ?? []).find(w => w.uom === selectedUOM)?.quantity ?? 1
}

export function unitWeight(item, selectedUOM = null) {
    const weights = item?.weights ?? []
    if (item?.unit_price == 0 && selectedUOM) {
        return weights.find(w => w.uom === selectedUOM)?.weight ?? 0
    }
    return weights[0]?.weight ?? 0
}

export function maxQuantity(item, selectedUOM = null) {
    return Math.floor((item?.inventory ?? 0) / packSize(item, selectedUOM))
}

// Pass item as a getter: usePricing(() => props.item)
// Prices are sorted by price ASC from the seeder, so prices[0] is always cheapest.
export function usePricing(item) {
    const get = () => toValue(item)

    const isPackageItem = computed(() => {
        const i = get()
        return i?.unit_price == 0 && i?.prices?.length > 0
    })

    const prices = computed(() => visiblePrices(get()))

    // Bold/current price is always the real chargeable amount: unit_price (or discounted_price
    // when a real discount exists - discounted_price itself is fake-price-aware on the backend).
    // fake_price only ever appears struck-through via originalPrice below, never here.
    const displayPrice = computed(() => {
        if (isPackageItem.value) {
            const cheapest = prices.value[0]
            return cheapest ? discountedTierPrice(get(), cheapest) : null
        }
        return effectiveUnitPrice(get())
    })

    const displayUOM = computed(() =>
        isPackageItem.value ? prices.value[0]?.UOM ?? null : null
    )

    const itemHasDiscount = computed(() => hasDiscount(get()))

    // Struck-through reference price - covers real discounts (normal or package items) and the
    // fake-price-only case (normal items only).
    const originalPrice = computed(() => getOriginalPrice(get()))

    return { isPackageItem, prices, displayPrice, displayUOM, hasDiscount: itemHasDiscount, originalPrice }
}