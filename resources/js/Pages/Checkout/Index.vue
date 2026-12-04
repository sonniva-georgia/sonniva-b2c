<script setup>
import { ref, computed, reactive, watch, nextTick } from 'vue'
import { Link, router, usePage } from '@inertiajs/vue3'
import { useToast } from 'primevue/usetoast'
import { useI18n } from 'vue-i18n'
import { useCart } from '@/composables/useCart'
import { calculateTierPrice, calculateLineTotal, getOriginalPrice, packSize } from '@/composables/usePricing.js'
import PlacesAutocomplete from '@/Shared/components/PlacesAutocomplete.vue'
import PrimeInputText from '@/Pages/PrimevueComponents/PrimeInputText.vue'
import CustomerPicker from '@/Shared/components/CustomerPicker.vue'
import AutoComplete from 'primevue/autocomplete'
import InputNumber from 'primevue/inputnumber'

const props = defineProps({
    cartItems: { type: Array, required: true },
    cuttingService: { type: Object, default: null },
})

const { t } = useI18n()
const page = usePage()
const toast = useToast()
const { getQuantity, hasService } = useCart()

// Staff can place the order on a customer's behalf; pricing, delivery and the
// invoice then follow that customer, not the staff member.
const canPlaceForCustomers = computed(() => page.props.can?.includes('orders.place-for-customers') ?? false)
const selectedCustomer = ref(null)
const orderingUser = computed(() => (canPlaceForCustomers.value ? selectedCustomer.value : null) ?? page.props.user)

const isVip = computed(() => orderingUser.value?.can_view_vip ?? false)
const canViewWholesales = computed(() => orderingUser.value?.can_view_wholesales ?? false)
const hasFreeDelivery = computed(() => orderingUser.value?.has_free_delivery ?? false)

// ─── Cart items with reactive quantities ──────────────────────────────────

const removedCartIds = ref([])

function removeFromCheckout(cartId) {
    removedCartIds.value = [...removedCartIds.value, cartId]
}

const items = computed(() =>
    props.cartItems
        .filter(c => !removedCartIds.value.includes(c.id))
        .map(c => {
            const qty = getQuantity(c.item_id, c.selected_uom) || c.quantity
            const unitPrice = calculateTierPrice(c.item, qty, c.selected_uom, isVip.value, canViewWholesales.value)
            const withService = hasService(c.item_id, c.selected_uom)
            const serviceTotal = withService ? c.item.setup_service_price * qty : 0

            return {
                ...c,
                qty,
                unitPrice,
                withService,
                rowTotal: calculateLineTotal(c.item, qty, c.selected_uom, isVip.value, canViewWholesales.value) + serviceTotal,
            }
        })
)

watch(() => items.value.length, (len) => {
    if (len === 0) {
        toast.add({ severity: 'info', summary: t('cart.emptyHeading'), detail: t('checkout.cartEmptyDetail'), life: 4000 })
        router.visit(route('cart.index'))
    }
})

const subtotal = computed(() =>
    items.value.reduce((sum, c) => sum + c.rowTotal, 0)
)

const cuttingQuantity = ref(null)
const cuttingTotal = computed(() =>
    props.cuttingService ? (cuttingQuantity.value ?? 0) * Number(props.cuttingService.unit_price) : 0
)

const totalSavings = computed(() =>
    items.value.reduce((sum, c) => {
        const originalTotal = c.item.unit_price * c.qty
        return sum + Math.max(0, originalTotal - c.rowTotal)
    }, 0)
)

// cartItem.unitPrice is the real chargeable amount (never changes) - always shown bold.
function checkoutDisplayPrice(cartItem) {
    return cartItem.unitPrice
}

// Struck-through reference price: fake_price when the item has one, otherwise unit_price
// when a real discount applies. Non-package items only.
function checkoutStrikePrice(cartItem) {
    const item = cartItem.item
    if (item.unit_price <= 0) return null
    return getOriginalPrice(item)
}

// ─── Delivery ─────────────────────────────────────────────────────────────

const DELIVERY_RATES = [
    { maxKg: 1,   tbilisi: 7,      region: 11.3,   office: 6,      village: 16.7 },
    { maxKg: 5,   tbilisi: 8.1,    region: 13.5,   office: 6,      village: 18.9 },
    { maxKg: 10,  tbilisi: 11.9,   region: 17.3,   office: 10,     village: 22.7 },
    { maxKg: 15,  tbilisi: 17.3,   region: 22.7,   office: 15,     village: 28.1 },
    { maxKg: 20,  tbilisi: 20.5,   region: 28.1,   office: 20,     village: 33.5 },
    { maxKg: 30,  tbilisi: 32.4,   region: 38.9,   office: 30,     village: 48.6 },
    { maxKg: 50,  tbilisi: 48.6,   region: 70.2,   office: 50,     village: 86.4 },
    { maxKg: 100, tbilisi: 70.2,   region: 113.4,  office: 80,     village: 129.6 },
    { maxKg: 150, tbilisi: 86.4,   region: 156.6,  office: 110,    village: 189 },
    { maxKg: 200, tbilisi: 108,    region: 199.8,  office: 140,    village: 232.2 },
    { maxKg: 250, tbilisi: 129.6,  region: 237.6,  office: 170,    village: 270 },
    { maxKg: 300, tbilisi: 151.2,  region: 280.8,  office: 200,    village: 313.2 },
    { maxKg: 500, tbilisi: 237.6,  region: 367.2,  office: 280,    village: 421.2 },
    { maxKg: 750, tbilisi: 324,    region: 486,    office: 370,    village: 540 },
    { maxKg: 1000, tbilisi: 410.4,  region: 756,    office: 510,    village: 810 },
]

function calcDeliveryPrice(weightKg, type) {
    const rate = DELIVERY_RATES.find(r => weightKg <= r.maxKg)
    return (rate ?? DELIVERY_RATES[DELIVERY_RATES.length - 1])[type]
}

// Items that must always use the flat Tbilisi zone rate (40/50/60) for Tbilisi delivery,
// never the weight-based tariff - regardless of cart weight. Same treatment for whitelisted
// categories and any item whose "სიგრძე" (length) attribute exceeds 2 m. Regions delivery is unaffected.
// Mirror of OrderCalculatorService::usesTbilisiZoneRate().
const TBILISI_ZONE_ONLY_ITEM_NOS = ['ALU00865-010', 'ALU00865-011', 'ALU00865-012']
const TBILISI_ZONE_ONLY_CATEGORY_CODES = ['1419']
const TBILISI_ZONE_ONLY_LENGTH_M = 2
// Long but flexible items (e.g. rope) that OnWay can still carry - the length rule skips them.
const LENGTH_RULE_EXEMPT_CATEGORY_CODES = ['1912-02']

// Pulls a length in meters out of free-form BC attribute values such as
// "6მ", "1500 მმ", "290 სმ", "3,66 მ", "მ 6", "100mm". Returns null when
// no number or no recognizable unit is present.
function parseLengthToMeters(raw) {
    const value = String(raw).replace(',', '.')
    const number = value.match(/\d+(?:\.\d+)?/)
    const unit = value.match(/მმ|სმ|მ|mm|cm|m/)
    if (!number || !unit) return null

    const n = parseFloat(number[0])
    switch (unit[0]) {
        case 'მ': case 'm': return n
        case 'სმ': case 'cm': return n / 100
        case 'მმ': case 'mm': return n / 1000
        default: return null
    }
}

function lengthAttributeMeters(item) {
    const attr = (item.attributes ?? []).find(
        a => (a.name ?? '').trim().replace(/^:+|:+$/g, '').trim().toLowerCase() === 'სიგრძე'
    )
    return attr?.value != null ? parseLengthToMeters(attr.value) : null
}

function usesTbilisiZoneRate(item) {
    if (TBILISI_ZONE_ONLY_ITEM_NOS.includes(item.no)) return true
    if (TBILISI_ZONE_ONLY_CATEGORY_CODES.includes(item.category_code)) return true
    if (LENGTH_RULE_EXEMPT_CATEGORY_CODES.includes(item.category_code)) return false
    const meters = lengthAttributeMeters(item)
    return meters != null && meters > TBILISI_ZONE_ONLY_LENGTH_M
}

const deliveryTypes = computed(() => [
    { key: 'office',   label: t('checkout.deliveryOffice'),  note: t('pol.delivery.hours') },
    { key: 'tbilisi',  label: t('checkout.deliveryTbilisi'), note: t('pol.delivery.methodTbilisiSubtitle2') },
    { key: 'regions',  label: t('checkout.deliveryRegions'), note: t('pol.delivery.methodRegionsSubtitle2') },
])

const regionOptions = computed(() => [
    { key: 'onway_office', label: t('checkout.regionOnwayOffice'), icon: 'fa-solid fa-warehouse' },
    { key: 'address',      label: t('checkout.regionAddress'),     icon: 'fa-solid fa-truck-fast' },
])

const onwayBranches = [
    'რუსთავი', 'ბათუმი', 'ზუგდიდი', 'ქუთაისი',
    'ფოთი', 'ზესტაფონი', 'ხაშური', 'ახალციხე', 'თელავი', 'სამტრედია',
]


const selectedDelivery = ref(null)
const selectedRegionOption = ref(null)
const selectedOnwayBranch = ref(null)
const selectedZone = ref(null)
const selectedTbilisiZone = ref(null)
const selectedOfficeBranch = ref(null)
const zones = ref([])
const zoneSuggestions = ref([])
const zonesLoading = ref(false)

const officeBranches = computed(() => [
    {
        key: 'avchala',
        label: t('item.branchAvchala'),
        address: t('checkout.avchalaAddress'),
        mapUrl: 'https://maps.app.goo.gl/3YwH55CnhUUfJoYQ9',
    },
    {
        key: 'didube',
        label: t('item.branchDidube'),
        address: t('checkout.didubeAddress'),
        mapUrl: 'https://maps.app.goo.gl/mUedJ9Jf9j1tR9nt6',
    },
])

const officeInventoryChecking = ref(false)
const officeInventoryShortages = ref([])
const showOfficeInventoryDialog = ref(false)

const hasOfficeInventoryIssue = computed(() =>
    selectedDelivery.value?.key === 'office' && officeInventoryShortages.value.length > 0
)

async function checkOfficeInventory() {
    if (selectedDelivery.value?.key !== 'office' || !selectedOfficeBranch.value || !items.value.length) {
        officeInventoryShortages.value = []
        return
    }

    officeInventoryChecking.value = true
    try {
        const res = await axios.post(route('checkout.office-inventory'), {
            office: selectedOfficeBranch.value,
            items: items.value.map(c => ({ no: c.item.no, name: c.item.name, qty: c.qty * packSize(c.item, c.selected_uom) })),
        })
        officeInventoryShortages.value = res.data.shortages ?? []
        if (officeInventoryShortages.value.length) {
            showOfficeInventoryDialog.value = true
        }
    } catch {
        toast.add({ severity: 'error', summary: t('orders.errorSummary'), detail: t('checkout.inventoryCheckFailed'), life: 4000 })
    } finally {
        officeInventoryChecking.value = false
    }
}

watch(
    [selectedOfficeBranch, () => items.value.map(c => `${c.item_id}:${c.qty}`).join('|')],
    checkOfficeInventory
)

const TBILISI_FREE_THRESHOLD = 500
// Zone I (40 ₾) and Zone II (50 ₾) get free delivery from a lower order total.
// Mirror of OrderCalculatorService::freeDeliveryThreshold().
const NEAR_ZONE_FREE_THRESHOLD = 300
const NEAR_ZONE_RATES = [40, 50]

function freeDeliveryThreshold(zonePrice) {
    return NEAR_ZONE_RATES.includes(zonePrice) ? NEAR_ZONE_FREE_THRESHOLD : TBILISI_FREE_THRESHOLD
}

const tbilisiZoneOptions = computed(() => [
    {
        label: t('checkout.zone1Label'),
        price: 40,
        items: [
            'გლდანი', 'გლდანულა', 'სოფელი გლდანი', 'ზაჰესი', 'ავჭალა',
            'თემქა', 'მუხიანი', 'დიღომი', 'დიღმის მასივი', 'დიდი დიღომი', 'სოფელი დიღომი',
        ].map(name => ({ name, price: 40 })),
    },
    {
        label: t('checkout.zone2Label'),
        price: 50,
        items: ['დიდუბე', 'ჩუღურეთი', 'ნაძალადევი'].map(name => ({ name, price: 50 })),
    },
    {
        label: t('checkout.zone3Label'),
        price: 90,
        items: [
            'ვაკე', 'საბურთალო', 'ბაგები', 'ვაშლიჯვარი', 'ორთაჭალა', 'მთაწმინდა', 'სოლოლაკი', 'ვერა',
            'ისანი', 'სამგორი', 'ლილო', 'ორხევი', 'აეროპორტის დასახლება',
            'ქვემო ფონიჭალა', 'ზემო ფონიჭალა', 'ვარკეთილი',
        ].map(name => ({ name, price: 90 })),
    },
    {
        label: t('checkout.zone4Label'),
        price: 100,
        items: [
            'ლისი', 'წყნეთი', 'კოჯორი', 'ტაბახმელა', 'წავკისი', 'შინდისი', 'ოქროყანა', 'ნაფეტვრები',
        ].map(name => ({ name, price: 100 })),
    },
])

const GEO_TO_LATIN = {
    'ა':'a','ბ':'b','გ':'g','დ':'d','ე':'e','ვ':'v','ზ':'z','თ':'t',
    'ი':'i','კ':'k','ლ':'l','მ':'m','ნ':'n','ო':'o','პ':'p','ჟ':'zh',
    'რ':'r','ს':'s','ტ':'t','უ':'u','ფ':'f','ქ':'k','ღ':'gh','ყ':'q',
    'შ':'sh','ჩ':'ch','ც':'ts','ძ':'dz','წ':'ts','ჭ':'ch','ხ':'kh',
    'ჯ':'j','ჰ':'h',
}

function geoToLatin(text) {
    return text.split('').map(c => GEO_TO_LATIN[c] ?? c).join('').toLowerCase()
}

function filterZones(event) {
    const query = event.query.toLowerCase()
    zoneSuggestions.value = query
        ? zones.value.filter(z =>
            z.name.toLowerCase().includes(query) ||
            geoToLatin(z.name).includes(query)
          )
        : zones.value
}

function selectDelivery(type) {
    selectedDelivery.value = type
    selectedRegionOption.value = null
    selectedOnwayBranch.value = null
    selectedZone.value = null
    selectedTbilisiZone.value = null
    selectedOfficeBranch.value = null
    officeInventoryShortages.value = []
}

async function fetchZones() {
    if (zones.value.length) return
    zonesLoading.value = true
    try {
        const res = await axios.get(route('checkout.onway-regions'))
        zones.value = res.data.zones ?? []
    } catch {
        toast.add({ severity: 'error', summary: t('orders.errorSummary'), detail: t('checkout.zonesLoadFailed'), life: 4000 })
    } finally {
        zonesLoading.value = false
    }
}

watch(selectedRegionOption, (val) => {
    if (val === 'address') fetchZones()
    selectedZone.value = null
})

const totalWeightKg = computed(() =>
    items.value.reduce((sum, cartItem) => {
        const item = cartItem.item
        const qty = cartItem.qty

        if (item.unit_price == 0 && cartItem.selected_uom) {
            const entry = (item.weights ?? []).find(w => w.uom === cartItem.selected_uom)
            return sum + (entry ? entry.weight * qty : 0)
        }

        return sum + ((item.weights?.[0]?.weight ?? 0) * qty)
    }, 0)
)

const formattedWeight = computed(() =>
    Number(totalWeightKg.value.toFixed(2)).toString()
)

const deliveryPriceType = computed(() => {
    const key = selectedDelivery.value?.key
    if (!key || key === 'office') return null
    if (key === 'tbilisi') return 'tbilisi'
    if (key === 'regions') {
        if (selectedRegionOption.value === 'onway_office') return 'office'
        if (selectedRegionOption.value === 'address' && selectedZone.value?.name) {
            return selectedZone.value.name.includes('>') ? 'village' : 'region'
        }
    }
    return null
})

const hasTbilisiZoneOnlyItem = computed(() =>
    items.value.some(c => usesTbilisiZoneRate(c.item))
)

function isFreeInZone(zonePrice) {
    return subtotal.value + cuttingTotal.value >= freeDeliveryThreshold(zonePrice)
}

const qualifiesForFreeDelivery = computed(() =>
    !!selectedTbilisiZone.value && isFreeInZone(selectedTbilisiZone.value.price)
)

const calculatedDeliveryCost = computed(() => {
    const key = selectedDelivery.value?.key
    if (!key) return null
    if (hasFreeDelivery.value) return 0
    if (key === 'office') return 0
    if (key === 'tbilisi') {
        if (!selectedTbilisiZone.value) return null
        if (qualifiesForFreeDelivery.value) return 0
        return totalWeightKg.value >= 50 || hasTbilisiZoneOnlyItem.value
            ? selectedTbilisiZone.value.price
            : calcDeliveryPrice(totalWeightKg.value, 'tbilisi')
    }
    const type = deliveryPriceType.value
    if (!type) return null
    return calcDeliveryPrice(totalWeightKg.value, type)
})

const deliveryCostOverride = ref(null)
const editingDeliveryCost = ref(false)
const deliveryCostInput = ref(null)

const deliveryCost = computed(() =>
    calculatedDeliveryCost.value === null ? null : (deliveryCostOverride.value ?? calculatedDeliveryCost.value)
)

async function editDeliveryCost() {
    editingDeliveryCost.value = true
    await nextTick()
    deliveryCostInput.value?.$el.querySelector('input')?.focus()
}

function resetDeliveryCost() {
    deliveryCostOverride.value = null
    editingDeliveryCost.value = false
}

watch([selectedDelivery, selectedRegionOption], resetDeliveryCost)

const total = computed(() => subtotal.value + cuttingTotal.value + (deliveryCost.value ?? 0))

const showAddressField = computed(() =>
    selectedDelivery.value?.key === 'tbilisi' ||
    (selectedDelivery.value?.key === 'regions' && selectedRegionOption.value === 'address')
)

// ─── Payment providers ────────────────────────────────────────────────────

const canPayCash = computed(() => page.props.user?.allow_cash_payment ?? false)

const providers = computed(() => [
    { name: t('checkout.providerPcb'),     icon: '/payments/pcb.jpeg',         code: 'pcb' },
    { name: t('checkout.providerBog'),     icon: '/payments/bog.png',           code: 'bog' },
    { name: t('checkout.providerTbc'),     icon: '/payments/tbc.png',           code: 'tbc' },
    { name: t('checkout.providerInvoice'), icon: '/payments/invoice-icon.png',  code: 'invoice' },
    { name: t('checkout.providerLimit'),   icon: '',  code: 'limit' },
    ...(canPayCash.value ? [{ name: t('checkout.providerCash'), icon: '', code: 'cash' }] : []),
])

const selectedProvider = ref(null)

// ─── Credit limit ─────────────────────────────────────────────────────────

const creditInfo = ref(null)
const creditLoading = ref(false)

async function fetchCreditInfo() {
    if (creditInfo.value !== null) return
    creditLoading.value = true
    try {
        const res = await axios.get(route('checkout.credit-info'), {
            params: canPlaceForCustomers.value && selectedCustomer.value ? { customer_id: selectedCustomer.value.id } : {},
        })
        creditInfo.value = res.data
    } catch {
        creditInfo.value = { has_credit: false, available: 0, limit: 0, used: 0 }
    } finally {
        creditLoading.value = false
    }
}

watch(selectedProvider, (val) => {
    if (val?.code === 'limit') fetchCreditInfo()
})

// The limit belongs to the buyer, so re-check it when the admin swaps customer.
watch(selectedCustomer, () => {
    creditInfo.value = null
    if (selectedProvider.value?.code === 'limit') fetchCreditInfo()
})

const canPayWithLimit = computed(() => {
    if (!creditInfo.value) return false
    return creditInfo.value.has_credit && creditInfo.value.available >= total.value
})

const payButtonDisabled = computed(() =>
    loading.value ||
    (canPlaceForCustomers.value && !selectedCustomer.value) ||
    (selectedProvider.value?.code === 'limit' && !canPayWithLimit.value) ||
    hasOfficeInventoryIssue.value
)

// ─── Form ─────────────────────────────────────────────────────────────────

const form = reactive({
    address: null,
    apartment_number: null,
    comment: null,
    agreement: false,
})

const loading = ref(false)

const formatted = (val) => Number(val).toFixed(2)

const errors = reactive({
    customer: null,
    deliveryType: null,
    tbilisiZone: null,
    regionOption: null,
    onwayBranch: null,
    regionZone: null,
    officeBranch: null,
    address: null,
    provider: null,
    agreement: null,
})

function clearErrors() {
    Object.keys(errors).forEach(k => errors[k] = null)
}

watch(selectedCustomer, () => { errors.customer = null })
watch(selectedDelivery, () => { errors.deliveryType = null })
watch(selectedTbilisiZone, () => { errors.tbilisiZone = null })
watch(selectedRegionOption, () => { errors.regionOption = null })
watch(selectedOnwayBranch, () => { errors.onwayBranch = null })
watch(selectedZone, () => { errors.regionZone = null })
watch(selectedOfficeBranch, () => { errors.officeBranch = null })
watch(() => form.address, () => { errors.address = null })
watch(selectedProvider, () => { errors.provider = null })
watch(() => form.agreement, () => { errors.agreement = null })

// ─── Validation & submit ──────────────────────────────────────────────────

function validate() {
    clearErrors()
    let valid = true

    if (canPlaceForCustomers.value && !selectedCustomer.value) {
        errors.customer = t('customerPicker.selectCustomerFirst')
        valid = false
    }
    if (!selectedDelivery.value) {
        errors.deliveryType = t('checkout.errDeliveryType')
        valid = false
    }
    if (selectedDelivery.value?.key === 'tbilisi' && !selectedTbilisiZone.value) {
        errors.tbilisiZone = t('checkout.errTbilisiZone')
        valid = false
    }
    if (selectedDelivery.value?.key === 'regions' && !selectedRegionOption.value) {
        errors.regionOption = t('checkout.errRegionOption')
        valid = false
    }
    if (selectedRegionOption.value === 'onway_office' && !selectedOnwayBranch.value) {
        errors.onwayBranch = t('checkout.errOnwayBranch')
        valid = false
    }
    if (selectedRegionOption.value === 'address' && !selectedZone.value) {
        errors.regionZone = t('checkout.errRegionZone')
        valid = false
    }
    if (selectedDelivery.value?.key === 'office' && !selectedOfficeBranch.value) {
        errors.officeBranch = t('checkout.errOfficeBranch')
        valid = false
    }
    if (showAddressField.value && !form.address) {
        errors.address = t('checkout.errAddress')
        valid = false
    }
    if (!selectedProvider.value) {
        errors.provider = t('checkout.errProvider')
        valid = false
    }
    if (!form.agreement) {
        errors.agreement = t('checkout.errAgreement')
        valid = false
    }

    return valid
}

function initiatePayment() {
    if (!validate()) {
        const firstError = Object.values(errors).find(Boolean)
        toast.add({
            severity: 'error',
            summary: t('orders.errorSummary'),
            detail: firstError ?? t('checkout.fixMarkedFields'),
            life: 5000,
        })
        return
    }

    loading.value = true

    const city = selectedTbilisiZone.value?.name ?? selectedOnwayBranch.value ?? selectedZone.value?.name ?? null

    const deliveryKey = selectedDelivery.value.key
    const branch = deliveryKey === 'office'
        ? selectedOfficeBranch.value
        : (deliveryKey === 'regions' && selectedRegionOption.value === 'onway_office' ? 'onway' : null)

    const data = {
        delivery_type:       selectedDelivery.value.key,
        delivery_price_type: deliveryPriceType.value,
        city:             city,
        branch:           branch,
        address:          form.address,
        apartment_number: form.apartment_number,
        comment:          form.comment,
        provider:         selectedProvider.value.code,
        cart_ids: items.value.map(c => c.id),
        customer_id: canPlaceForCustomers.value ? selectedCustomer.value?.id ?? null : null,
        cutting_quantity: cuttingQuantity.value,
        delivery_cost_override: deliveryCostOverride.value,
    }

    if (selectedProvider.value.code === 'invoice') {
        router.post(route('initiate.payment.invoice'), data, {
            onSuccess: () => { loading.value = false },
            onError: (err) => {
                toast.add({ severity: 'error', summary: t('orders.errorSummary'), detail: err?.message || t('checkout.genericError'), life: 5000 })
                loading.value = false
            },
        })
    } else if (selectedProvider.value.code === 'limit') {
        router.post(route('initiate.payment.limit'), data, {
            onSuccess: () => { loading.value = false },
            onError: (err) => {
                toast.add({ severity: 'error', summary: t('orders.errorSummary'), detail: err?.message || t('checkout.genericError'), life: 5000 })
                loading.value = false
            },
        })
    } else if (selectedProvider.value.code === 'cash') {
        router.post(route('initiate.payment.cash'), data, {
            onSuccess: () => { loading.value = false },
            onError: (err) => {
                toast.add({ severity: 'error', summary: t('orders.errorSummary'), detail: err?.message || t('checkout.genericError'), life: 5000 })
                loading.value = false
            },
        })
    } else {
        axios.post(route('payment.initiate'), data)
            .then(res => {
                if (res.data.redirect_url) {
                    window.location.href = res.data.redirect_url
                } else {
                    toast.add({ severity: 'error', summary: t('orders.errorSummary'), detail: t('checkout.noBankResponse'), life: 5000 })
                    loading.value = false
                }
            })
            .catch(err => {
                toast.add({ severity: 'error', summary: t('orders.errorSummary'), detail: err.response?.data?.error || t('checkout.genericError'), life: 5000 })
                loading.value = false
            })
    }
}
</script>

<template>
    <div class="min-h-screen bg-gray-50">
        <div class="px-4 sm:px-6 lg:px-8 py-8 sm:py-12">

            <!-- Header -->
            <div class="mb-8">
                <Link
                    :href="route('cart.index')"
                    class="inline-flex items-center gap-1.5 text-sm text-gray-400 hover:text-gray-700 transition-colors mb-4 cursor-pointer"
                >
                    <i class="pi pi-arrow-left text-xs"></i>
                    {{ $t('checkout.backToCart') }}
                </Link>
                <h1 class="text-2xl font-bold text-gray-900">{{ $t('checkout.title') }}</h1>
                <p class="text-gray-500 text-sm mt-1">{{ $t('cart.productCount', { count: items.length }) }}</p>
            </div>

            <div class="grid grid-cols-1 lg:grid-cols-3 gap-6">

                <!-- ── Left: Form ── -->
                <div class="lg:col-span-2 space-y-4">

                    <!-- Admin: place the order on a customer's behalf -->
                    <div v-if="canPlaceForCustomers" class="bg-white rounded-2xl border shadow-sm p-6" :class="errors.customer ? 'border-red-300' : 'border-gray-100'">
                        <h2 class="text-base font-bold text-gray-900 mb-4 flex items-center gap-2">
                            <i class="pi pi-user text-brand-500"></i>
                            {{ $t('customerPicker.selectCustomer') }}
                            <i class="pi pi-exclamation-circle text-sm text-red-500" v-tooltip.top="$t('checkout.requiredField')"></i>
                        </h2>
                        <CustomerPicker v-model="selectedCustomer" />
                        <p v-if="errors.customer" class="mt-2 text-xs text-red-500">{{ errors.customer }}</p>
                        <p v-else-if="selectedCustomer" class="mt-2 text-xs text-emerald-600">
                            {{ $t('customerPicker.orderingFor', { name: `${selectedCustomer.name} ${selectedCustomer.lastname ?? ''}`.trim() }) }}
                        </p>
                    </div>

                    <div v-if="cuttingService" class="bg-white rounded-2xl border border-gray-100 shadow-sm p-6">
                        <h2 class="text-base font-bold text-gray-900 mb-4 flex items-center gap-2">
                            <i class="pi pi-wrench text-brand-500"></i>
                            {{ $t('services.NONINV261') }}
                        </h2>
                        <label for="cutting-quantity" class="text-sm font-semibold text-gray-500 mb-1 block">{{ $t('checkout.cuttingQuantity') }}</label>
                        <InputNumber
                            v-model="cuttingQuantity"
                            input-id="cutting-quantity"
                            :min="0"
                            :max="10000"
                            :use-grouping="false"
                            placeholder="0"
                            showClear
                            fluid
                        />
                        <p class="mt-2 text-xs text-gray-400">
                            {{ $t('checkout.cuttingPricePerUnit', { price: formatted(cuttingService.unit_price) }) }}
                            <span v-if="cuttingTotal > 0" class="font-semibold text-gray-700"> · {{ formatted(cuttingTotal) }} ₾</span>
                        </p>
                    </div>

                    <!-- Delivery type -->
                    <div class="bg-white rounded-2xl border shadow-sm p-6" :class="errors.deliveryType ? 'border-red-300' : 'border-gray-100'">
                        <h2 class="text-base font-bold text-gray-900 mb-4 flex items-center gap-2">
                            <i class="pi pi-truck text-brand-500"></i>
                            {{ $t('checkout.deliveryTypeHeading') }}
                            <i class="pi pi-exclamation-circle text-sm text-red-500" v-tooltip.top="$t('checkout.requiredField')"></i>
                        </h2>

                        <div class="grid grid-cols-1 sm:grid-cols-3 gap-3">
                            <button
                                v-for="type in deliveryTypes"
                                :key="type.key"
                                @click="selectDelivery(type)"
                                class="relative flex flex-col items-start gap-1 p-4 rounded-2xl border-2 cursor-pointer transition-all duration-150 text-left"
                                :class="selectedDelivery?.key === type.key
                                    ? 'border-brand-500 bg-brand-50/50'
                                    : 'border-gray-100 hover:border-gray-200 bg-white'"
                            >
                                <div class="flex items-center justify-between w-full">
                                    <div class="block space-x-2">
                                        <span class="text-sm font-semibold text-gray-800">{{ type.label }}</span>
                                        <span v-if="type.key === 'office'" class="text-sm font-semibold text-green-600">{{ $t('checkout.freeParen') }}</span>
                                    </div>
                                    <div
                                        class="w-4 h-4 rounded-full border-2 flex items-center justify-center shrink-0"
                                        :class="selectedDelivery?.key === type.key
                                            ? 'border-brand-500'
                                            : 'border-gray-300'"
                                    >
                                        <div v-if="selectedDelivery?.key === type.key" class="w-2 h-2 rounded-full bg-brand-500"></div>
                                    </div>
                                </div>
                                <span v-if="type.note" class="text-xs text-gray-500 font-medium">{{ type.note }}</span>
                            </button>
                        </div>
                        <p v-if="errors.deliveryType" class="mt-3 text-sm text-red-500 flex items-center gap-1.5">
                            <i class="pi pi-exclamation-circle shrink-0"></i>
                            {{ errors.deliveryType }}
                        </p>
                    </div>

                    <!-- Address -->
                    <div v-if="selectedDelivery && selectedDelivery?.key !== 'office'" class="bg-white rounded-2xl border shadow-sm p-6" :class="errors.tbilisiZone || errors.regionOption || errors.onwayBranch || errors.regionZone || errors.address ? 'border-red-300' : 'border-gray-100'">
                        <h2 class="text-base font-bold text-gray-900 mb-4 flex items-center gap-2">
                            <i class="pi pi-map-marker text-brand-500"></i>
                            {{ $t('checkout.deliveryAddressHeading') }}
                            <i class="pi pi-exclamation-circle text-sm text-red-500" v-tooltip.top="$t('checkout.requiredField')"></i>
                        </h2>

                        <!-- Region sub-options -->
                        <div v-if="selectedDelivery?.key === 'regions'" class="my-6 space-y-3">
                            <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                                <button
                                    v-for="option in regionOptions"
                                    :key="option.key"
                                    @click="selectedRegionOption = option.key; selectedOnwayBranch = null"
                                    class="flex items-center justify-between p-4 rounded-2xl border-2 cursor-pointer transition-all duration-150 text-left"
                                    :class="selectedRegionOption === option.key
                                        ? 'border-brand-500 bg-brand-50/50'
                                        : 'border-gray-100 hover:border-gray-200 bg-white'"
                                >
                                    <span class="flex items-center gap-2 text-sm font-semibold text-gray-800">
                                        <i :class="[option.icon, 'text-brand-500']"></i>
                                        {{ option.label }}
                                    </span>
                                    <div
                                        class="w-4 h-4 rounded-full border-2 flex items-center justify-center shrink-0"
                                        :class="selectedRegionOption === option.key ? 'border-brand-500' : 'border-gray-300'"
                                    >
                                        <div v-if="selectedRegionOption === option.key" class="w-2 h-2 rounded-full bg-brand-500"></div>
                                    </div>
                                </button>
                            </div>

                            <p v-if="errors.regionOption" class="mt-1 text-sm text-red-500 flex items-center gap-1.5">
                                <i class="pi pi-exclamation-circle shrink-0"></i>
                                {{ errors.regionOption }}
                            </p>

                            <!-- OnWay branch picker -->
                            <div v-if="selectedRegionOption === 'onway_office'">
                                <label for="select-branch" class="flex items-center-safe font-bold text-gray-700  text-sm mb-2 mt-5">
                                    {{ $t('checkout.chooseOnwayBranch') }}
                                    <i class="pi pi-exclamation-circle text-sm ml-1 text-red-500" v-tooltip.top="$t('checkout.requiredField')"></i>
                                </label>
                                <Select
                                    v-model="selectedOnwayBranch"
                                    inputId="select-branch"
                                    :options="onwayBranches"
                                    :placeholder="$t('checkout.choose')"
                                    class="w-full"
                                />
                                <p v-if="errors.onwayBranch" class="mt-1.5 text-sm text-red-500 flex items-center gap-1.5">
                                    <i class="pi pi-exclamation-circle shrink-0"></i>
                                    {{ errors.onwayBranch }}
                                </p>
                            </div>

                            <!-- Zone picker for address delivery -->
                            <div v-if="selectedRegionOption === 'address'">
                                <label for="select-region" class="font-bold text-gray-700  text-sm mb-2 mt-5 block">
                                    {{ $t('checkout.chooseCityDistrictVillage') }}
                                    <i class="pi pi-exclamation-circle text-sm ml-1 text-red-500" v-tooltip.top="$t('checkout.requiredField')"></i>
                                </label>
                                <div class="relative">
                                    <i class="pi pi-search absolute left-3 top-1/2 -translate-y-1/2 text-gray-400 z-10 pointer-events-none text-sm"></i>
                                    <AutoComplete
                                        v-model="selectedZone"
                                        inputId="select-region"
                                        :suggestions="zoneSuggestions"
                                        option-label="name"
                                        dropdown
                                        :placeholder="$t('common.searchDots')"
                                        :loading="zonesLoading"
                                        force-selection
                                        class="w-full rounded-l-xl"
                                        input-class="w-full rounded-l-xl"
                                        @complete="filterZones"
                                        :emptySearchMessage="$t('checkout.notFound')"
                                        :pt="{ pcInputText: { root: { class: 'pl-8' } }, dropdown: { class: 'rounded-r-xl' } }"
                                    />
                                </div>
                                <p v-if="errors.regionZone" class="mt-1.5 text-sm text-red-500 flex items-center gap-1.5">
                                    <i class="pi pi-exclamation-circle shrink-0"></i>
                                    {{ errors.regionZone }}
                                </p>
                            </div>
                        </div>

                        <!-- Tbilisi zone picker -->
                        <div v-if="selectedDelivery?.key === 'tbilisi'" class="mb-6">
                            <label class="font-bold text-gray-700 text-sm mb-2 block">
                                {{ $t('checkout.chooseZone') }}
                                <i class="pi pi-exclamation-circle text-sm ml-1 text-red-500" v-tooltip.top="$t('checkout.requiredField')"></i>
                            </label>
                            <Select
                                v-model="selectedTbilisiZone"
                                :options="tbilisiZoneOptions"
                                optionGroupLabel="label"
                                optionGroupChildren="items"
                                optionLabel="name"
                                :placeholder="$t('checkout.chooseZone')"
                                class="w-full"
                                filter
                                showClear
                                :filterPlaceholder="$t('common.searchDots')"
                            >
                                <template #optiongroup="{ option }">
                                    <div class="flex items-center justify-between py-1">
                                        <span class="font-semibold text-gray-800 text-sm">{{ option.label }}</span>
                                        <span v-if="isFreeInZone(option.price)" class="text-xs text-emerald-600 font-medium">{{ $t('checkout.free') }}</span>
                                    </div>
                                </template>
                            </Select>
                            <p v-if="qualifiesForFreeDelivery" class="mt-1.5 text-xs text-emerald-600 flex items-center gap-1">
                                <i class="pi pi-check-circle text-sm"></i>
                                {{ $t('checkout.orderOverFreeTbilisi', { amount: freeDeliveryThreshold(selectedTbilisiZone.price) }) }}
                            </p>
                            <p v-if="errors.tbilisiZone" class="mt-1.5 text-sm text-red-500 flex items-center gap-1.5">
                                <i class="pi pi-exclamation-circle shrink-0"></i>
                                {{ errors.tbilisiZone }}
                            </p>
                        </div>

                        <div v-if="showAddressField" class="space-y-4">
                            <div>
                                <PlacesAutocomplete v-model="form.address" />
                                <p v-if="errors.address" class="mt-1.5 text-sm text-red-500 flex items-center gap-1.5">
                                    <i class="pi pi-exclamation-circle shrink-0"></i>
                                    {{ errors.address }}
                                </p>
                            </div>

                            <PrimeInputText
                                v-model="form.apartment_number"
                                :placeholder="$t('checkout.streetNumberOptional')"
                                class="py-2.5!"
                            />
                        </div>
                    </div>

                    <!-- Office pickup info -->
                    <div
                        v-if="selectedDelivery?.key === 'office'"
                        class="bg-white rounded-2xl border shadow-sm p-6"
                        :class="errors.officeBranch ? 'border-red-300' : 'border-gray-100'"
                    >
                        <h2 class="text-base font-bold text-gray-900 mb-4 flex items-center gap-2">
                            <i class="pi pi-building text-brand-500"></i>
                            {{ $t('checkout.pickupPoint') }}
                            <i class="pi pi-exclamation-circle text-sm text-red-500" v-tooltip.top="$t('checkout.requiredField')"></i>
                        </h2>

                        <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                            <button
                                v-for="branch in officeBranches"
                                :key="branch.key"
                                type="button"
                                @click="selectedOfficeBranch = branch.key"
                                class="flex flex-col items-start gap-1.5 p-4 rounded-2xl border-2 cursor-pointer transition-all duration-150 text-left"
                                :class="selectedOfficeBranch === branch.key
                                    ? 'border-brand-500 bg-brand-50/50'
                                    : 'border-gray-100 hover:border-gray-200 bg-white'"
                            >
                                <div class="flex items-center justify-between w-full">
                                    <span class="flex items-center gap-2 text-sm font-semibold text-gray-800">
                                        <i class="pi pi-map-marker text-brand-500"></i>
                                        {{ branch.label }}
                                    </span>
                                    <div
                                        class="w-4 h-4 rounded-full border-2 flex items-center justify-center shrink-0"
                                        :class="selectedOfficeBranch === branch.key ? 'border-brand-500' : 'border-gray-300'"
                                    >
                                        <div v-if="selectedOfficeBranch === branch.key" class="w-2 h-2 rounded-full bg-brand-500"></div>
                                    </div>
                                </div>
                                <p v-if="branch.address" class="text-xs text-gray-500">{{ branch.address }}</p>
                                <a :href="branch.mapUrl" target="_blank" @click.stop class="text-xs text-brand-500 underline">
                                    {{ $t('checkout.clickLinkForAddress') }}
                                </a>
                            </button>
                        </div>

                        <p v-if="errors.officeBranch" class="mt-3 text-sm text-red-500 flex items-center gap-1.5">
                            <i class="pi pi-exclamation-circle shrink-0"></i>
                            {{ errors.officeBranch }}
                        </p>

                        <div v-if="officeInventoryChecking" class="mt-4 flex items-center gap-2 text-sm text-gray-400 bg-gray-50 px-3 py-3 rounded-xl">
                            <i class="pi pi-spinner pi-spin"></i>
                            {{ $t('checkout.checkingBranchInventory') }}
                        </div>

                        <Message v-else-if="hasOfficeInventoryIssue" severity="error" icon="pi pi-exclamation-circle" :closable="false" class="mt-4">
                            {{ $t('checkout.insufficientBranchQty') }}
                        </Message>
                    </div>

                    <!-- Comment -->
                    <div class="bg-white rounded-2xl border border-gray-100 shadow-sm p-6">
                        <h2 class="text-base font-bold text-gray-900 mb-4 flex items-center gap-2">
                            <i class="pi pi-comment text-brand-500"></i>
                            {{ $t('checkout.commentHeading') }}
                        </h2>
                        <Textarea
                            v-model="form.comment"
                            :placeholder="$t('checkout.commentPlaceholder')"
                            rows="3"
                            class="w-full rounded-xl resize-none"
                        />
                    </div>

                    <!-- Payment method -->
                    <div class="bg-white rounded-2xl border shadow-sm p-6" :class="errors.provider ? 'border-red-300' : 'border-gray-100'">
                        <h2 class="text-base font-bold text-gray-900 mb-4 flex items-center gap-2">
                            <i class="pi pi-credit-card text-brand-500"></i>
                            {{ $t('checkout.paymentMethodHeading') }}
                            <i class="pi pi-exclamation-circle text-sm text-red-500" v-tooltip.top="$t('checkout.requiredField')"></i>
                        </h2>

                        <div class="grid grid-cols-1 sm:grid-cols-3 gap-3">
                            <button
                                v-for="provider in providers"
                                :key="provider.code"
                                @click="selectedProvider = provider"
                                class="flex items-center gap-3 p-4 rounded-2xl border-2 cursor-pointer transition-all duration-150 text-left"
                                :class="selectedProvider?.code === provider.code
                                    ? 'border-brand-500 bg-brand-50/50'
                                    : 'border-gray-100 hover:border-gray-200 bg-white'"
                            >
                                <img
                                    v-if="provider.icon"
                                    :src="provider.icon"
                                    :alt="provider.name"
                                    class="w-8 h-8 object-contain rounded-lg shrink-0"
                                />

                                <i v-else-if="provider.code === 'cash'" class="pi pi-money-bill text-2xl"></i>
                                <i v-else class="pi pi-credit-card text-2xl"></i>
                                <span class="text-sm font-semibold text-gray-800">{{ provider.name }}</span>
                                <div class="ml-auto">
                                    <div
                                        class="w-4 h-4 rounded-full border-2 flex items-center justify-center"
                                        :class="selectedProvider?.code === provider.code
                                            ? 'border-brand-500'
                                            : 'border-gray-300'"
                                    >
                                        <div v-if="selectedProvider?.code === provider.code" class="w-2 h-2 rounded-full bg-brand-500"></div>
                                    </div>
                                </div>
                            </button>
                        </div>

                        <p v-if="errors.provider" class="mt-3 text-sm text-red-500 flex items-center gap-1.5">
                            <i class="pi pi-exclamation-circle shrink-0"></i>
                            {{ errors.provider }}
                        </p>

                        <!-- Card logos -->
                        <div class="mt-4 flex items-center gap-3">
                            <img src="/payments/payment-cards.jpeg" class="h-6 object-contain rounded" alt="payment cards" />
                            <span class="text-xs text-gray-400">Visa, Mastercard</span>
                        </div>

                        <!-- Credit limit info -->
                        <div v-if="selectedProvider?.code === 'limit'" class="mt-4">
                            <div v-if="creditLoading" class="flex items-center gap-2 text-sm text-gray-400 bg-gray-50 px-3 py-3 rounded-xl">
                                <i class="pi pi-spinner pi-spin"></i>
                                {{ $t('checkout.checkingLimit') }}
                            </div>
                            <template v-else-if="creditInfo">
                                <!-- No credit at all -->
                                <div v-if="!creditInfo.has_credit" class="flex items-start gap-2 text-xs text-red-600 bg-red-50 px-3 py-3 rounded-xl">
                                    <i class="pi pi-times-circle mt-0.5 shrink-0"></i>
                                    <span>{{ $t('checkout.noLimitDefined') }}</span>
                                </div>
                                <!-- Has credit but not enough / Enough credit -->
                                <div v-else class="rounded-xl border border-gray-100 divide-y divide-gray-100 overflow-hidden text-xs">
                                    <div v-if="!canPayWithLimit" class="flex items-center gap-1.5 px-3 py-2 bg-red-50 text-red-500">
                                        <i class="pi pi-info-circle shrink-0"></i>
                                        <span>{{ $t('checkout.insufficientLimit') }}</span>
                                    </div>
                                    <div class="flex items-center justify-between px-3 py-2 bg-gray-50">
                                        <span class="flex items-center gap-1.5 text-gray-500">
                                            <i class="fa-solid fa-hourglass-start text-lg"></i>
                                            {{ $t('checkout.limit') }}
                                        </span>
                                        <strong class="text-gray-700">{{ formatted(creditInfo.limit) }} ₾</strong>
                                    </div>
                                    <div class="flex items-center justify-between px-3 py-2 bg-white">
                                        <span class="flex items-center gap-1.5 text-orange-500">
                                            <i class="fa-solid fa-hourglass-end text-lg"></i>
                                            {{ $t('checkout.used') }}
                                        </span>
                                        <strong class="text-orange-600">{{ formatted(creditInfo.used) }} ₾</strong>
                                    </div>
                                    <div class="bg-emerald-50 flex items-center justify-between px-3 py-2">
                                        <span class="text-emerald-600 flex items-center gap-1.5">
<!--                                            <i class="pi pi-check-circle"></i>-->
                                            <i class="fa-solid fa-hourglass-half text-lg"></i>
                                            {{ $t('checkout.available') }}
                                        </span>
                                        <strong class="text-emerald-700">{{ formatted(creditInfo.available) }} ₾</strong>
                                    </div>
                                    <div v-if="!canPayWithLimit" class="bg-amber-50 flex items-center justify-between px-3 py-2">
                                        <span class="text-amber-600 flex items-center gap-1.5">
                                            <i class="pi pi-wallet"></i>
                                            {{ $t('checkout.amountDue') }}
                                        </span>
                                        <strong class="text-amber-700">{{ formatted(total) }} ₾</strong>
                                    </div>
                                </div>
                            </template>
                        </div>
                    </div>

                </div>

                <!-- ── Right: Order summary ── -->
                <div class="lg:col-span-1">
                    <div class="bg-white rounded-2xl border border-gray-100 shadow-sm p-6 sticky top-28">
                        <h2 class="text-base font-bold text-gray-900 mb-5">{{ $t('checkout.orderSummary') }}</h2>

                        <!-- Items list -->
                        <div class="space-y-3 mb-5 h-36 border border-gray-100 rounded-xl p-2 overflow-y-auto">
                            <div
                                v-for="cartItem in items"
                                :key="cartItem.id"
                                class="flex items-center gap-3"
                            >
                                <div class="w-10 h-10 rounded-lg overflow-hidden bg-gray-50 shrink-0">
                                    <img
                                        v-if="cartItem.item.images?.length"
                                        :src="`${cartItem.item.storage_path}/${cartItem.item.images[0]}`"
                                        :alt="cartItem.item.name"
                                        class="w-full h-full object-cover"
                                    />
                                    <div v-else class="w-full h-full flex items-center justify-center">
                                        <i class="pi pi-image text-gray-300 text-xs"></i>
                                    </div>
                                </div>
                                <div class="flex-1 min-w-0">
                                    <p v-tooltip.top="cartItem.item.name" class="text-xs text-gray-700 font-medium line-clamp-1">{{ cartItem.item.name }}</p>
                                    <p class="text-xs text-gray-400 mt-0.5">
                                        {{ cartItem.qty }} ×
                                        {{ formatted(checkoutDisplayPrice(cartItem)) }} ₾
                                        <span v-if="checkoutStrikePrice(cartItem)" class="line-through text-red-500 mr-1">{{ formatted(checkoutStrikePrice(cartItem)) }} ₾</span>
                                    </p>
                                    <span
                                        v-if="cartItem.withService"
                                        class="inline-flex items-center gap-1 text-[10px] font-medium text-brand-600 bg-brand-50 px-1.5 py-0.5 rounded-full mt-0.5"
                                    >
                                        <i class="pi pi-wrench text-[9px]"></i>
                                        {{ $t('checkout.setupService') }}
                                    </span>
                                </div>
                                <span class="text-sm font-semibold text-gray-800 shrink-0">{{ formatted(cartItem.rowTotal) }} ₾</span>
                                <button
                                    type="button"
                                    @click="removeFromCheckout(cartItem.id)"
                                    v-tooltip.top="$t('checkout.remove')"
                                    class="text-gray-300 hover:text-red-500 transition-colors shrink-0 cursor-pointer"
                                >
                                    <i class="pi pi-times text-xs"></i>
                                </button>
                            </div>
                        </div>

                        <div class="h-px bg-gray-100 mb-4"></div>

                        <!-- Totals -->
                        <div class="space-y-2.5 text-sm mb-5">
                            <div class="flex justify-between text-gray-500">
                                <span>{{ $t('cart.productCount', { count: items.length }) }}</span>
                                <span class="font-medium text-gray-700">
                                    <span v-if="totalSavings > 0" class="line-through text-red-500 mr-1">{{ formatted(subtotal + totalSavings) }} ₾</span>
                                    <span>{{ formatted(subtotal) }} ₾</span>
                                </span>
                            </div>

                            <!-- Savings -->
                            <div
                                v-if="totalSavings > 0"
                                class="flex justify-between text-emerald-600"
                            >
                                <span class="flex items-center gap-1">
                                    <i class="pi pi-tag text-xs"></i>
                                    {{ $t('checkout.totalSavings') }}
                                </span>
                                <span class="font-medium">-{{ formatted(totalSavings) }} ₾</span>
                            </div>

                            <div v-if="cuttingTotal > 0" class="flex justify-between text-gray-500">
                                <span>{{ $t('services.NONINV261') }} × {{ cuttingQuantity }}</span>
                                <span class="font-medium text-gray-700">{{ formatted(cuttingTotal) }} ₾</span>
                            </div>

                            <div class="flex justify-between items-center gap-2 text-gray-500">
                                <span>{{ $t('checkout.delivery') }}</span>
                                <InputNumber
                                    v-if="editingDeliveryCost"
                                    v-model="deliveryCostOverride"
                                    :min="0"
                                    :max="10000"
                                    :min-fraction-digits="0"
                                    :max-fraction-digits="2"
                                    suffix=" ₾"
                                    ref="deliveryCostInput"
                                    size="small"
                                    :aria-label="$t('checkout.editDeliveryCost')"
                                    :input-style="{ width: '7rem', textAlign: 'right' }"
                                    @blur="editingDeliveryCost = false"
                                    @keydown.enter="editingDeliveryCost = false"
                                />
                                <span v-else class="flex items-center gap-2">
                                    <span :class="deliveryCost === 0 ? 'text-emerald-600 font-medium' : 'font-medium text-gray-700'">
                                        <template v-if="deliveryCost === null">—</template>
                                        <template v-else-if="deliveryCost === 0">{{ $t('checkout.free') }}</template>
                                        <template v-else>{{ formatted(deliveryCost) }} ₾</template>
                                    </span>
                                    <template v-if="canPlaceForCustomers && deliveryCost !== null">
                                        <button
                                            type="button"
                                            class="text-gray-400 hover:text-brand-500 transition-colors cursor-pointer"
                                            :aria-label="$t('checkout.editDeliveryCost')"
                                            v-tooltip.top="$t('checkout.editDeliveryCost')"
                                            @click="editDeliveryCost"
                                        >
                                            <i class="pi pi-pen-to-square text-xs"></i>
                                        </button>
                                        <button
                                            v-if="deliveryCostOverride !== null"
                                            type="button"
                                            class="text-gray-400 hover:text-red-500 transition-colors cursor-pointer"
                                            :aria-label="$t('checkout.resetDeliveryCost')"
                                            v-tooltip.top="$t('checkout.resetDeliveryCost')"
                                            @click="resetDeliveryCost"
                                        >
                                            <i class="pi pi-undo text-xs"></i>
                                        </button>
                                    </template>
                                </span>
                            </div>
                        </div>

                        <div class="h-px bg-gray-100 mb-4"></div>

                        <div class="flex justify-between items-center mb-6">
                            <span class="font-bold text-gray-900">{{ $t('common.total') }}</span>
                            <span class="text-xl font-bold text-brand-500">{{ formatted(total) }} ₾</span>
                        </div>


                        <!-- Agreement -->
                        <div class="px-1 space-y-1.5 rounded-2xl p-3 mb-3 border transition-colors" :class="errors.agreement ? 'border-red-300 bg-red-50/40' : 'border-transparent'">
                            <div class="flex items-start gap-3">
                                <Checkbox v-model="form.agreement" inputId="agreement" binary class="mt-0.5 cursor-pointer" />
                                <label for="agreement" class="text-sm text-gray-600 cursor-pointer leading-relaxed">
                                    {{ $t('checkout.agree') }}
                                    <a :href="route('terms-of-service')" target="_blank" class="text-brand-500 hover:underline">{{ $t('checkout.termsAndConditions') }}</a>
                                </label>
                            </div>
                            <p v-if="errors.agreement" class="text-sm text-red-500 flex items-center gap-1.5 pl-7">
                                <i class="pi pi-exclamation-circle shrink-0"></i>
                                {{ errors.agreement }}
                            </p>
                        </div>

                        <!-- Pay button -->
                        <button
                            @click="initiatePayment"
                            :disabled="payButtonDisabled"
                            class="w-full py-3.5 rounded-2xl font-semibold text-sm transition-all shadow-md cursor-pointer
                                   active:scale-[0.98] disabled:opacity-60 disabled:cursor-not-allowed"
                            :class="payButtonDisabled
                                ? 'bg-brand-400 text-white'
                                : 'bg-brand-500 hover:bg-brand-400 text-white'"
                        >
                            <i :class="loading ? 'pi pi-spinner pi-spin mr-2' : 'pi pi-lock mr-2'"></i>
                            {{ loading ? $t('checkout.processing') : $t('checkout.payAmount') + formatted(total) + ' ₾' }}
                        </button>

                        <div class="mt-3 flex items-center justify-center gap-2 text-xs text-gray-400">
                            <i class="pi pi-shield text-xs"></i>
                            {{ $t('checkout.securePaymentSsl') }}
                        </div>
                    </div>
                </div>

            </div>
        </div>
    </div>

    <!-- Office inventory shortage popup -->
    <Dialog
        v-model:visible="showOfficeInventoryDialog"
        modal
        :header="$t('checkout.insufficientBranchStockTitle')"
        class="w-[95%] lg:w-[35%]"
    >
        <p class="text-sm text-gray-600 mb-4">
            {{ $t('checkout.insufficientBranchStockText') }}
        </p>
        <ul class="space-y-2">
            <li
                v-for="shortage in officeInventoryShortages"
                :key="shortage.no"
                class="flex items-center justify-between gap-3 text-sm bg-red-50 rounded-xl px-3 py-2"
            >
                <span class="font-medium text-gray-800">{{ shortage.name }}</span>
                <span class="text-red-600 text-right shrink-0">{{ $t('checkout.inStockShort') }} {{ shortage.available }} / {{ $t('checkout.desiredShort') }} {{ shortage.requested }}</span>
            </li>
        </ul>
        <template #footer>
            <button
                type="button"
                @click="showOfficeInventoryDialog = false"
                class="w-full py-2.5 rounded-xl bg-brand-500 hover:bg-brand-400 text-white text-sm font-semibold cursor-pointer"
            >
                {{ $t('checkout.understood') }}
            </button>
        </template>
    </Dialog>
</template>
