<script setup>
import { ref } from 'vue';
import { Link, useHttp } from '@inertiajs/vue3';
import { useToast } from 'primevue/usetoast';
import { useI18n } from 'vue-i18n';
import { formatDiscount } from '@/utils/numberFormat.js';

const { t } = useI18n();
const toast = useToast();
const http = useHttp();

function imageUrl(orderItem) {
    return `${orderItem.storage_path}/${orderItem.image}`;
}

const visible = ref(false);
const loading = ref(false);
const order = ref(null);

async function open(id) {
    loading.value = true;
    visible.value = true;
    order.value = null;
    try {
        const res = await http.get(route('user-orders.show', id));
        order.value = res.order;
    } catch {
        toast.add({ severity: 'error', summary: t('orders.errorSummary'), detail: t('orders.loadError'), life: 3000 });
        visible.value = false;
    } finally {
        loading.value = false;
    }
}

defineExpose({ open });

const statusSeverity = {
    awaiting_payment: 'secondary',
    pending:          'warn',
    paid:             'info',
    ready:            'success',
    dispatched:       'info',
    delivered:        'success',
    cancelled:        'danger',
};

const orderStatusLabelKey = {
    awaiting_payment: 'orders.status.awaitingPayment',
    pending:          'orders.status.pending',
    paid:             'orders.status.paid',
    ready:            'orders.status.ready',
    dispatched:       'orders.status.dispatched',
    delivered:        'orders.status.delivered',
    cancelled:        'orders.status.cancelledAlt',
    limit:            'orders.status.limit',
};

// Payment.status has its own vocabulary, distinct from Order.status above.
const paymentStatusLabelKey = {
    pending:    'orders.paymentStatusLabels.pending',
    processing: 'orders.paymentStatusLabels.processing',
    completed:  'orders.paymentStatusLabels.completed',
    failed:     'orders.paymentStatusLabels.failed',
    cancelled:  'orders.paymentStatusLabels.cancelled',
};

const deliveryLabelKey = {
    office:  'orders.deliveryTypes.office',
    tbilisi: 'orders.deliveryTypes.tbilisi',
    regions: 'orders.deliveryTypes.regions',
};

function providerText(provider) {
    const map = {
        bog: 'BOG',
        tbc: 'TBC',
        pcb: 'ProCredit',
        invoice: t('orders.providers.invoice'),
        cash: t('orders.providers.cash'),
    };
    return map[provider] ?? provider;
}
</script>

<template>
    <Dialog
        v-model:visible="visible"
        modal
        :header="order ? $t('orders.orderHash', { no: order.invoice_no ?? order.id?.slice(0, 8) }) : $t('orders.detailTitle')"
        class="w-[95%] sm:w-[75%] lg:w-[68%]"
        pt:header:class="border-b border-gray-100"
    >
        <!-- Loading -->
        <div v-if="loading" class="flex flex-col items-center justify-center py-16 gap-3">
            <i class="pi pi-spinner pi-spin text-4xl text-brand-400"></i>
            <span class="text-sm text-gray-400">{{ $t('common.loading') }}</span>
        </div>

        <div v-else-if="order" class="text-sm">

            <!-- Status banner -->
            <div class="flex items-center justify-between bg-brand-50 border-b border-brand-100 px-5 py-3 -mx-5 -mt-1 mb-5">
                <div class="flex items-center gap-2 text-brand-700">
                    <i class="pi pi-calendar text-xs"></i>
                    <span class="text-xs">{{ order.created_at }}</span>
                </div>
                <Tag :value="orderStatusLabelKey[order.status] ? $t(orderStatusLabelKey[order.status]) : order.status" :severity="statusSeverity[order.status]" />
            </div>

            <!-- Delivery & Payment -->
            <div class="grid grid-cols-1 sm:grid-cols-2 gap-3 mb-4">
                <div class="border border-gray-200 rounded-xl overflow-hidden">
                    <div class="flex items-center gap-2 bg-gray-50 border-b border-gray-200 px-3 py-2">
                        <i class="pi pi-truck text-brand-500 text-xs"></i>
                        <span class="font-semibold text-gray-700 text-xs uppercase tracking-wide">{{ $t('orders.delivery') }}</span>
                    </div>
                    <div class="px-3 py-3 space-y-1.5">
                        <p class="font-semibold text-gray-800">{{ deliveryLabelKey[order.delivery_type] ? $t(deliveryLabelKey[order.delivery_type]) : order.delivery_type }}</p>
                        <p v-if="order.address" class="flex items-start gap-1.5 text-gray-500">
                            <i class="pi pi-map-marker text-xs text-brand-400 mt-0.5"></i>
                            {{ order.address }}<span v-if="order.apartment_number">, apt {{ order.apartment_number }}</span>
                        </p>
                        <p class="flex items-center gap-1.5 text-gray-500">
                            <i class="pi pi-tag text-xs text-brand-400"></i>
                            {{ $t('orders.deliveryLine') }} <span class="font-medium text-gray-700 ml-1">{{ order.delivery_cost }} ₾</span>
                        </p>
                        <p v-if="order.tracking_number" class="flex items-center gap-1.5 text-gray-500">
                            <i class="pi pi-hashtag text-xs text-brand-400"></i>
                            {{ $t('orders.trackingLine') }} <span class="font-medium text-gray-700 ml-1">{{ order.tracking_number }}</span>
                        </p>
                    </div>
                </div>

                <div v-if="order.payment" class="border border-blue-200 rounded-xl overflow-hidden">
                    <div class="flex items-center gap-2 bg-blue-50 border-b border-blue-200 px-3 py-2">
                        <i class="pi pi-credit-card text-blue-500 text-xs"></i>
                        <span class="font-semibold text-blue-700 text-xs uppercase tracking-wide">{{ $t('orders.payment') }}</span>
                    </div>
                    <div class="px-3 py-3 flex flex-wrap gap-5 text-gray-600">
                        <div>
                            <p class="text-xs text-gray-400 mb-0.5">{{ $t('orders.paymentMethod') }}</p>
                            <p class="font-semibold text-gray-800">{{ providerText(order.payment.provider) }}</p>
                        </div>
                        <div>
                            <p class="text-xs text-gray-400 mb-0.5">{{ $t('orders.paymentStatus') }}</p>
                            <Tag
                                :value="paymentStatusLabelKey[order.payment.status] ? $t(paymentStatusLabelKey[order.payment.status]) : order.payment.status"
                                :severity="order.payment.status === 'completed' ? 'success' : 'warn'"
                                class="text-xs"
                            />
                        </div>
                        <div v-if="order.payment.transaction_id">
                            <p class="text-xs text-gray-400 mb-0.5">{{ $t('orders.transactionId') }}</p>
                            <code class="text-xs bg-gray-100 px-2 py-0.5 rounded text-gray-700">{{ order.payment.transaction_id }}</code>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Comment -->
            <div v-if="order.comment" class="border border-brand-200 rounded-xl overflow-hidden mb-4">
                <div class="flex items-center gap-2 bg-brand-50 border-b border-brand-200 px-3 py-2">
                    <i class="pi pi-comment text-brand-500 text-xs"></i>
                    <span class="font-semibold text-brand-700 text-xs uppercase tracking-wide">{{ $t('orders.comment') }}</span>
                </div>
                <p class="px-3 py-3 text-gray-600 italic">{{ order.comment }}</p>
            </div>

            <!-- Items -->
            <div class="border border-gray-200 rounded-xl overflow-hidden mb-4">
                <div class="flex items-center gap-2 bg-gray-50 border-b border-gray-200 px-3 py-2">
                    <i class="pi pi-shopping-cart text-brand-500 text-xs"></i>
                    <span class="font-semibold text-gray-700 text-xs uppercase tracking-wide">{{ $t('orders.products') }}</span>
                </div>
                <div class="grid grid-cols-1 sm:grid-cols-2 gap-3 p-3">
                    <div
                        v-for="data in order.items"
                        :key="data.id"
                        class="border border-gray-200 rounded-xl p-3 flex flex-col gap-2"
                    >
                        <div class="flex items-start justify-between gap-3">

                            <div class="flex flex-col gap-0.5 min-w-0">
                                <Link
                                    :href="route('items.show', data.item_slug)"
                                    class="font-semibold text-gray-800 hover:text-brand-600"
                                >
                                    {{ data.item_name }}
                                </Link>
                                <span class="text-xs text-gray-400 font-mono">{{ data.item_no }}</span>
                            </div>

                            <div class="relative w-14 h-14 rounded-lg border border-gray-100 bg-gray-50 shrink-0">
                                <img
                                    v-if="data.image"
                                    :src="imageUrl(data)"
                                    :alt="data.item_name"
                                    class="w-full h-full object-cover rounded-lg"
                                />
                                <div v-else class="w-full h-full flex items-center justify-center text-gray-300">
                                    <i class="pi pi-image text-sm"></i>
                                </div>
                                <span class="absolute -top-1.5 -right-1.5 min-w-[1.1rem] h-[1.1rem] px-1 rounded-full bg-red-500 text-white text-[10px] leading-[1.1rem] font-semibold text-center shadow">x{{ data.quantity }}</span>
                            </div>
                        </div>

                        <span
                            v-if="data.with_service"
                            class="inline-flex items-center gap-1 text-xs font-medium text-brand-600 bg-brand-50 px-1.5 py-0.5 rounded-full w-fit"
                        >
                            <i class="pi pi-wrench text-xs"></i>
                            {{ $t('orders.setupServiceLine') }} {{ data.service_price }} ₾
                        </span>

                        <div class="flex items-end justify-between border-t border-gray-100 pt-2 mt-auto">
                            <div>
                                <p class="text-xs text-gray-400 mb-0.5">{{ $t('orders.unitPrice') }}</p>
                                <div v-if="data.wholesale_discount > 0" class="flex flex-col gap-0.5">
                                    <div class="flex items-center gap-1.5">
                                        <span class="line-through text-gray-400 text-xs">{{ (Number(data.unit_price) + Number(data.wholesale_discount) / data.quantity).toFixed(2) }} ₾</span>
                                        <span class="font-medium text-emerald-600">{{ data.unit_price }} ₾</span>
                                    </div>
                                    <span class="text-[10px] px-1.5 py-0.5 rounded-full bg-emerald-100 text-emerald-700 font-semibold w-fit">{{ $t('orders.wholesale') }}</span>
                                </div>
                                <div v-else-if="data.discount > 0" class="flex flex-col gap-0.5">
                                    <div class="flex items-center gap-1.5">
                                        <span class="line-through text-gray-400 text-xs">{{ (Number(data.unit_price) / (1 - Number(data.discount) / 100)).toFixed(2) }} ₾</span>
                                        <span class="font-medium text-red-600">{{ data.unit_price }} ₾</span>
                                    </div>
                                    <span class="text-[10px] px-1.5 py-0.5 rounded-full bg-red-100 text-red-600 font-semibold w-fit">-{{ formatDiscount(data.discount) }}%</span>
                                </div>
                                <div v-else-if="data.fake_price > 0" class="flex items-center gap-1.5">
                                    <span class="line-through text-gray-400 text-xs">{{ Number(data.fake_price).toFixed(2) }} ₾</span>
                                    <span class="font-medium text-red-600">{{ data.unit_price }} ₾</span>
                                </div>
                                <span v-else class="text-gray-700">{{ data.unit_price }} ₾</span>
                            </div>

                            <div class="text-right">
                                <p class="text-xs text-gray-400 mb-0.5">{{ $t('common.total') }}</p>
                                <span class="font-semibold text-gray-800">{{ data.subtotal }} ₾</span>
                            </div>
                        </div>
                    </div>
                </div>

                <div class="px-4 py-3 border-t border-gray-200 bg-gray-50 space-y-1.5">
                    <div v-if="order.wholesale_discount > 0" class="flex justify-between text-sm text-gray-500">
                        <span>{{ $t('orders.subtotal') }}</span>
                        <span>
                            <span class="line-through text-gray-400 mr-1">{{ (Number(order.subtotal) + Number(order.wholesale_discount)).toFixed(2) }} ₾</span>
                            <span class="font-medium text-emerald-600">{{ order.subtotal }} ₾</span>
                        </span>
                    </div>
                    <div v-else class="flex justify-between text-sm text-gray-500">
                        <span>{{ $t('orders.subtotal') }}</span>
                        <span class="font-medium text-gray-700">{{ order.subtotal }} ₾</span>
                    </div>
                    <div v-if="order.wholesale_discount > 0" class="flex justify-between text-sm text-emerald-600">
                        <span>{{ $t('orders.wholesaleDiscount') }}</span>
                        <span class="font-medium">-{{ order.wholesale_discount }} ₾</span>
                    </div>
                    <div v-if="order.discount_total > 0" class="flex justify-between text-sm text-emerald-600">
                        <span>{{ $t('orders.totalSavings') }}</span>
                        <span class="font-medium">-{{ Number(order.discount_total).toFixed(2) }} ₾</span>
                    </div>
                    <div v-for="service in order.services" :key="service.id" class="flex justify-between text-sm text-gray-500">
                        <span>{{ $te(`services.${service.no}`) ? $t(`services.${service.no}`) : service.name }}</span>
                        <span class="font-medium text-gray-700">{{ service.subtotal }} ₾</span>
                    </div>
                    <div class="flex justify-between text-sm text-gray-500">
                        <span>{{ $t('orders.delivery') }}</span>
                        <span class="font-medium text-gray-700">{{ order.delivery_cost }} ₾</span>
                    </div>
                    <div class="flex justify-between text-sm font-bold text-gray-800 border-t border-gray-200 pt-1.5 mt-1">
                        <span>{{ $t('common.total') }}</span>
                        <span class="text-brand-600 text-base">{{ order.total }} ₾</span>
                    </div>
                </div>
            </div>

            <!-- Actions -->
            <div v-if="order.payment?.provider === 'invoice' && order.payment?.invoice_no" class="flex justify-end gap-2">
                <a :href="route('download.file', order.payment.invoice_no)" target="_blank">
                    <Button :label="$t('orders.downloadInvoice')" icon="pi pi-download" severity="secondary" size="small" outlined />
                </a>
            </div>
        </div>
    </Dialog>
</template>
