<script setup>
import { ref, computed, watch, onMounted, onUnmounted } from 'vue';
import { useI18n } from 'vue-i18n';
import { useDebounceFn } from '@vueuse/core';
import { router } from '@inertiajs/vue3';
import axios from 'axios';
import QuickViewDialog from '@/Shared/components/QuickViewDialog.vue';
import { useCart } from '@/composables/useCart.js';
import { useGtag } from '@/composables/useGtag.js'
import { getDisplayPrice, getDisplayUOM, hasDiscount, getOriginalPrice, maxQuantity } from '@/composables/usePricing.js'
import CartCountBadge from '@/Shared/components/CartCountBadge.vue';

const props = defineProps({
    placeholder: { type: String, default: '' },
    inputClass:  { type: String, default: '' },
});

const { t, locale } = useI18n();
const placeholderText = computed(() => props.placeholder || t('common.searchPlaceholder'));

const emit = defineEmits(['close']);

const { addToCart, isInCart, getQuantity } = useCart()
const { track } = useGtag()

const query       = ref('');
const results     = ref([]);
const visibleCount = ref(20);
const loading     = ref(false);
const showDropdown = ref(false);
const inputRef    = ref(null);
const wrapperRef  = ref(null);
const quickViewOpen  = ref(false);
const quickViewItem = ref(null);

const debouncedSearch = useDebounceFn(async (val) => {
    try {
        const res = await axios.get('/api/v1/search', { params: { q: val, locale: locale.value } });
        results.value = res.data;
        visibleCount.value = 20;
        showDropdown.value = true;
    } catch {
        results.value = [];
    } finally {
        loading.value = false;
    }
}, 450);

watch(query, (val) => {
    if (val.trim().length < 2) {
        results.value = [];
        showDropdown.value = false;
        loading.value = false;
        return;
    }
    loading.value = true;
    debouncedSearch(val);
});

function goToItem(item) {
    showDropdown.value = false;
    query.value = '';
    emit('close');
    router.get(route('items.show', item.slug));
}

function goToSearch() {
    const q = query.value.trim();
    if (!q) return;
    track('search', { search_term: q })
    showDropdown.value = false;

    router.get(route('search.index', { q }));
}

function imageUrl(item) {
    return `${item.storage_path}/${item.images[0]}`;
}

// Close dropdown on outside click
function onClickOutside(e) {
    if (wrapperRef.value && !wrapperRef.value.contains(e.target)) {
        // don't close if quickview is open
        if (quickViewOpen.value) return;
        showDropdown.value = false;
    }
}

function openQuickView(item) {
    quickViewItem.value = item;
    quickViewOpen.value = true;
}

function onDetailsClick() {
    showDropdown.value = false
    query.value = ''
}

onMounted(() => document.addEventListener('mousedown', onClickOutside));
onUnmounted(() => document.removeEventListener('mousedown', onClickOutside));

defineExpose({ inputRef });
</script>

<template>
    <Teleport to="body">
        <div
            v-if="showDropdown && results?.length > 0"
            class="fixed inset-0 z-30 backdrop-blur-sm bg-black/20"
            @clickr="results = []; showDropdown = false"
        />
    </Teleport>

    <div ref="wrapperRef" class="relative w-full">
        <!-- Input -->
        <form
            action="/search"
            method="get"
            @submit.prevent="goToSearch"
            class="flex items-center rounded-xl px-4 h-11 gap-3 transition-all focus-within:border-2 border border-brand-400"
            :class="showDropdown ? 'rounded-b-none border-2 border-brand-400' : ''"
        >
            <button type="submit" :aria-label="$t('common.search')" class="shrink-0 flex items-center justify-center cursor-pointer">
                <i v-if="!loading" class="pi pi-search text-gray-400 text-sm"></i>
                <i v-else class="pi pi-spinner pi-spin text-brand-400 text-sm"></i>
            </button>

            <input
                ref="inputRef"
                v-model="query"
                type="search"
                name="q"
                :placeholder="placeholderText"
                @keydown.escape="showDropdown = false"
                class="w-full bg-transparent outline-none text-base sm:text-sm text-gray-700 placeholder-gray-400 [&::-webkit-search-cancel-button]:cursor-pointer"
            />
        </form>

        <!-- Dropdown -->
        <div
            v-if="showDropdown"
            class="absolute left-0 right-0 top-full bg-white border-2 border-t-0 border-brand-400 rounded-b-xl shadow-xl z-50 sm:max-h-[700px] max-h-[560px] overflow-y-auto"
        >
            <div v-if="results.length > 0" class="flex flex-col sm:flex-row items-center justify-between gap-2 px-4 py-2.5 bg-gray-50 border-b border-gray-100">
                <div class="flex items-center justify-center gap-2 sticky top-0 text-xs font-medium text-gray-500">
                    <i class="pi pi-search text-xs"></i>
                    {{ $t('search.foundCount', { count: results.length }) }}
                </div>
                <button @click="goToSearch"
                     class="flex items-center justify-center rounded-lg gap-x-2 sticky top-0 px-4 py-1.5 sm:py-2.5 sm:bg-gray-50 bg-slate-100 hover:bg-gray-100 cursor-pointer transition-colors text-xs font-medium text-gray-500"
                >
                    <i class="pi pi-eye text-xs"></i>
                    <span>{{ $t('common.viewAll') }}</span>
                </button>
            </div>

            <div
                v-if="results.length === 0"
                class="flex flex-col items-center justify-center gap-2 py-10 text-gray-400"
            >
                <i class="pi pi-search text-2xl"></i>
                <p class="text-sm font-medium">{{ $t('search.noResults', { query }) }}</p>
                <p class="text-xs">{{ $t('search.tryAnother') }}</p>
            </div>

            <ul v-else>
                <li
                    v-for="item in results.slice(0, visibleCount)"
                    :key="item.id"
                    @click="goToItem(item)"
                    class="flex items-center gap-2 sm:gap-3 px-3 sm:px-4 py-2.5 sm:py-3 hover:bg-gray-50 cursor-pointer transition-colors border-b border-gray-100 last:border-0 group"
                >
                    <!-- Image -->
                    <div class="w-18 h-18 rounded-xl overflow-hidden bg-gray-100 shrink-0">
                        <img
                            v-if="item.images?.length"
                            :src="imageUrl(item)"
                            :alt="item.name"
                            class="w-full h-full object-cover"
                        />
                        <div v-else class="w-full h-full flex items-center justify-center">
                            <i class="pi pi-image text-gray-300 text-sm"></i>
                        </div>
                    </div>

                    <div class="flex flex-col flex-1 gap-3">
                        <!-- Name -->
                        <div class="flex-1">
                            <p class="text-sm text-gray-800 font-medium line-clamp-2 sm:line-clamp-2">{{ item.name }}</p>
                        </div>

                        <!-- Stock  + Price-->
                        <div class="flex items-center justify-between">
                            <div class="flex items-center gap-2">
                                <div class="flex flex-col gap-0.5">
                                    <span v-if="getDisplayUOM(item)" class="text-xs text-blue-400">{{ $t('search.pack') }}</span>
                                    <p class="text-xs sm:text-sm text-brand-500 font-bold">
                                        {{ getDisplayPrice(item) }} ₾
                                        <span v-if="getDisplayUOM(item)" class="text-xs font-normal text-gray-400">/ {{ getDisplayUOM(item) }}</span>
                                    </p>
                                    <span v-if="getOriginalPrice(item)" class="text-xs text-red-500 line-through">{{ getOriginalPrice(item) }} ₾</span>
                                </div>

                                <span
                                    class="text-xs px-2 py-0.5 rounded-full font-medium shrink-0"
                                    :class="item.inventory > 0 ? 'bg-emerald-100 text-emerald-700' : 'bg-red-100 text-red-500'"
                                >
                                {{ item.inventory > 0 ? $t('common.inStock') : $t('common.outOfStock') }}
                            </span>
                            </div>

                            <!-- Actions -->
                            <div class="flex items-center gap-1 sm:opacity-0 sm:group-hover:opacity-100 transition-opacity shrink-0">
                                <button
                                    @click.stop
                                    class="w-5 sm:w-7 h-5 sm:h-7 rounded-lg cursor-pointer flex items-center justify-center text-gray-400 hover:text-rose-500 hover:bg-rose-50 transition-colors"
                                    v-tooltip.top="$t('search.wishlist')"
                                >
                                    <i class="pi pi-heart"></i>
                                </button>
                                <button
                                    @click.stop="addToCart(item.id, 1, getDisplayUOM(item))"
                                    :disabled="(item.inventory > 0 && getQuantity(item.id, getDisplayUOM(item)) >= maxQuantity(item, getDisplayUOM(item))) || (item.inventory <= 0 && isInCart(item.id))"
                                    class="relative w-5 sm:w-7 h-5 sm:h-7 rounded-lg cursor-pointer flex items-center justify-center text-gray-400 hover:text-brand-500 hover:bg-brand-50 transition-colors disabled:opacity-40 disabled:cursor-not-allowed disabled:hover:text-gray-400 disabled:hover:bg-transparent"
                                    v-tooltip.top="$t('common.addToCart')"
                                >
                                    <i class="pi pi-cart-plus"></i>

                                    <CartCountBadge class="-top-1.5! -right-1.5! !min-w-3 !h-3 !p-0.5" :item="item" />
                                </button>
                                <button
                                    @click.stop="openQuickView(item)"
                                    class="w-5 sm:w-7 h-5 sm:h-7 rounded-lg cursor-pointer flex items-center justify-center text-gray-400 hover:text-gray-700 hover:bg-gray-100 transition-colors"
                                    v-tooltip.top="$t('search.quickView')"
                                >
                                    <i class="pi pi-eye"></i>
                                </button>
                            </div>
                        </div>
                    </div>
                </li>
            </ul>

            <button
                v-if="visibleCount < results.length"
                @click.stop="visibleCount += 20"
                class="cursor-pointer w-full py-3 text-xs font-medium text-brand-500 hover:bg-brand-50 transition-colors"
            >
                {{ $t('search.showMore') }}
            </button>
        </div>
    </div>
    <!-- QUICK VIEW DIALOG -->
    <QuickViewDialog
        v-model:visible="quickViewOpen"
        :item="quickViewItem"
        @details-clicked="onDetailsClick"
    />
</template>
