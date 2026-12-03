<script setup>
import { computed } from 'vue'
import { useI18n } from 'vue-i18n'
import { Deferred, Head, Link } from '@inertiajs/vue3'
import GridSkeletonLoader from '@/Shared/skeletonLoaders/GridSkeletonLoader.vue'
import ItemsGrid from '@/Shared/components/ItemsGrid.vue'

const props = defineProps({
    items: Object,
    onlineOnly: Boolean,
})

const { t } = useI18n()

const filters = computed(() => [
    { label: t('common.all'), params: {}, active: !props.onlineOnly },
    { label: t('common.onlineOnly'), params: { online: 1 }, active: props.onlineOnly, icon: 'pi pi-globe' },
])
</script>

<template>
    <Head :title="$t('sales.title')">
        <meta name="description" :content="$t('sales.metaDescription')" />
    </Head>

    <div class="min-h-[calc(100vh-80px)] max-lg:mx-4">
        <div class="relative overflow-hidden rounded-2xl bg-linear-to-br from-brand-500 to-brand-600 mt-4 px-2 py-5 sm:py-10 text-center">
            <i class="pi pi-percentage absolute -right-6 -top-6 text-[9rem] text-white/10 rotate-12"></i>
            <i class="pi pi-tag absolute -left-4 -bottom-6 text-[7rem] text-white/10 -rotate-12"></i>

            <span class="inline-flex items-center gap-1.5 bg-white/15 text-white text-sm font-semibold px-3 py-1 rounded-full mb-3">
                <i class="pi pi-clock text-sm"></i>
                {{ $t('sales.limitedTime') }}
            </span>
            <h1 class="text-2xl sm:text-3xl font-bold text-white mb-2">{{ $t('sales.heading') }}</h1>
            <p class="text-white/90 text-sm sm:text-base max-w-xl mx-auto">
                {{ $t('sales.subheading') }}
            </p>
        </div>

        <div class="py-6">
            <div class="flex flex-wrap items-center gap-2 mb-4">
                <span class="text-sm font-semibold text-gray-700">{{ $t('sales.filterLabel') }}:</span>
                <Link
                    v-for="filter in filters"
                    :key="filter.label"
                    :href="route('sales.index', filter.params)"
                    preserve-scroll
                    class="inline-flex items-center gap-1.5 rounded-full border px-4 py-1.5 text-sm font-semibold transition-colors"
                    :class="filter.active ? 'border-red-500 bg-red-500 text-white' : 'border-gray-200 bg-white text-gray-700 hover:border-red-500'"
                    :aria-current="filter.active ? 'page' : undefined"
                >
                    <i v-if="filter.icon" :class="filter.icon" class="text-sm"></i>
                    {{ filter.label }}
                </Link>
            </div>

            <Deferred data="items">
                <template #default>
                    <ItemsGrid v-if="items.data?.length" :items="items" is-sale-page />

                    <div v-else class="flex flex-col items-center justify-center h-72 text-center">
                        <div class="w-20 h-20 rounded-full bg-gray-100 flex items-center justify-center mb-4">
                            <i class="pi pi-percentage text-3xl text-gray-300"></i>
                        </div>
                        <h3 class="text-lg font-medium text-gray-500">{{ onlineOnly ? $t('sales.emptyOnlineOnly') : $t('sales.empty') }}</h3>
                    </div>
                </template>
                <template #fallback>
                    <GridSkeletonLoader is-sale-page />
                </template>
            </Deferred>
        </div>
    </div>
</template>
