<script setup>
import AdminLayout from '../AdminLayout.vue';
import TableSkeleton from '@/Shared/components/TableSkeleton.vue';
import OrderDetailDialog from './OrderDetailDialog.vue';
import { computed, ref } from 'vue';
import { useMediaQuery, useDebounceFn } from '@vueuse/core';
import { Deferred, router, usePoll, usePage } from '@inertiajs/vue3';
import { useToast } from 'primevue/usetoast';
import { useConfirm } from 'primevue/useconfirm';
import { FilterMatchMode } from '@primevue/core/api';
import PrimeInputText from '@/Pages/PrimevueComponents/PrimeInputText.vue';
import { usePermissions } from '@/composables/usePermissions';

defineOptions({ layout: AdminLayout });

const toast = useToast();
const confirm = useConfirm();
const { can } = usePermissions();

const props = defineProps({
    orders: Object,
    ordersSummary: Object,
    unseenCounts: Object,
    status: String,
});

usePoll(10000, {
    only: ['unseenCounts'],
    preserveScroll: true, preserveState: true
});

const isMobile = useMediaQuery('(max-width: 639px)');

const invoicedAtDates  = ref(null);
const approvedAtDates  = ref(null);
const readyAtDates     = ref(null);
const deliveredAtDates = ref(null);

const initialQuery = new URLSearchParams(usePage().url.split('?')[1] ?? '');

const filters = ref({
    invoice_no:    { value: initialQuery.get('invoice_no'), matchMode: FilterMatchMode.CONTAINS },
    'user.tax_id': { value: initialQuery.get('tax_id'), matchMode: FilterMatchMode.CONTAINS },
    'user.name':   { value: initialQuery.get('customer_name'), matchMode: FilterMatchMode.CONTAINS },
    total:         { value: initialQuery.get('amount'), matchMode: FilterMatchMode.CONTAINS },
});

function buildFilterParams() {
    const params = {};
    if (filters.value.invoice_no.value) params.invoice_no = filters.value.invoice_no.value;
    if (filters.value['user.tax_id'].value) params.tax_id = filters.value['user.tax_id'].value;
    if (filters.value['user.name'].value) params.customer_name = filters.value['user.name'].value;
    if (filters.value.total.value) params.amount = filters.value.total.value;
    return params;
}

const fmt = (d) => d.toLocaleDateString('en-CA');

function filterByInvoicedAt() {
    const start = invoicedAtDates.value?.[0];
    const end   = invoicedAtDates.value?.[1];
    if (start && end) {
        router.get(route('admin.orders.index'), { status: props.status, start_date: fmt(start), end_date: fmt(end) }, { preserveState: true, preserveScroll: true });
    }
}

function resetInvoicedAt() {
    invoicedAtDates.value = null;
    router.get(route('admin.orders.index'), { status: props.status }, { preserveState: true, preserveScroll: true });
}

function filterByApprovedAt() {
    const start = approvedAtDates.value?.[0];
    const end   = approvedAtDates.value?.[1];
    if (start && end) {
        router.get(route('admin.orders.index'), { status: props.status, start_date: fmt(start), end_date: fmt(end) }, { preserveState: true, preserveScroll: true });
    }
}

function resetApprovedAt() {
    approvedAtDates.value = null;
    router.get(route('admin.orders.index'), { status: props.status }, { preserveState: true, preserveScroll: true });
}

function filterByReadyAt() {
    const start = readyAtDates.value?.[0];
    const end   = readyAtDates.value?.[1];
    if (start && end) {
        router.get(route('admin.orders.index'), {
            status:        props.status,
            ready_start:   fmt(start),
            ready_end:     fmt(end),
            ...(approvedAtDates.value?.[0] && approvedAtDates.value?.[1] ? { approved_start: fmt(approvedAtDates.value[0]), approved_end: fmt(approvedAtDates.value[1]) } : {}),
        }, { preserveState: true, preserveScroll: true });
    }
}

function resetReadyAt() {
    readyAtDates.value = null;
    router.get(route('admin.orders.index'), {
        status: props.status,
        ...(approvedAtDates.value?.[0] && approvedAtDates.value?.[1] ? { approved_start: fmt(approvedAtDates.value[0]), approved_end: fmt(approvedAtDates.value[1]) } : {}),
    }, { preserveState: true, preserveScroll: true });
}

function filterByApprovedAtReady() {
    const start = approvedAtDates.value?.[0];
    const end   = approvedAtDates.value?.[1];
    if (start && end) {
        router.get(route('admin.orders.index'), {
            status:         props.status,
            approved_start: fmt(start),
            approved_end:   fmt(end),
            ...(readyAtDates.value?.[0] && readyAtDates.value?.[1] ? { ready_start: fmt(readyAtDates.value[0]), ready_end: fmt(readyAtDates.value[1]) } : {}),
        }, { preserveState: true, preserveScroll: true });
    }
}

function resetApprovedAtReady() {
    approvedAtDates.value = null;
    router.get(route('admin.orders.index'), {
        status: props.status,
        ...(readyAtDates.value?.[0] && readyAtDates.value?.[1] ? { ready_start: fmt(readyAtDates.value[0]), ready_end: fmt(readyAtDates.value[1]) } : {}),
    }, { preserveState: true, preserveScroll: true });
}

function filterByApprovedAtDelivered() {
    const start = approvedAtDates.value?.[0];
    const end   = approvedAtDates.value?.[1];
    if (start && end) {
        router.get(route('admin.orders.index'), {
            status:         props.status,
            approved_start: fmt(start),
            approved_end:   fmt(end),
            ...(deliveredAtDates.value?.[0] && deliveredAtDates.value?.[1] ? { delivered_start: fmt(deliveredAtDates.value[0]), delivered_end: fmt(deliveredAtDates.value[1]) } : {}),
        }, { preserveState: true, preserveScroll: true });
    }
}

function resetApprovedAtDelivered() {
    approvedAtDates.value = null;
    router.get(route('admin.orders.index'), {
        status: props.status,
        ...(deliveredAtDates.value?.[0] && deliveredAtDates.value?.[1] ? { delivered_start: fmt(deliveredAtDates.value[0]), delivered_end: fmt(deliveredAtDates.value[1]) } : {}),
    }, { preserveState: true, preserveScroll: true });
}

function filterByDeliveredAt() {
    const start = deliveredAtDates.value?.[0];
    const end   = deliveredAtDates.value?.[1];
    if (start && end) {
        router.get(route('admin.orders.index'), {
            status:          props.status,
            delivered_start: fmt(start),
            delivered_end:   fmt(end),
            ...(approvedAtDates.value?.[0] && approvedAtDates.value?.[1] ? { approved_start: fmt(approvedAtDates.value[0]), approved_end: fmt(approvedAtDates.value[1]) } : {}),
        }, { preserveState: true, preserveScroll: true });
    }
}

function resetDeliveredAt() {
    deliveredAtDates.value = null;
    router.get(route('admin.orders.index'), {
        status: props.status,
        ...(approvedAtDates.value?.[0] && approvedAtDates.value?.[1] ? { approved_start: fmt(approvedAtDates.value[0]), approved_end: fmt(approvedAtDates.value[1]) } : {}),
    }, { preserveState: true, preserveScroll: true });
}

const currentFilterParams = computed(() => {
    const params = { status: props.status, ...buildFilterParams() };

    if (props.status === 'pending' && invoicedAtDates.value?.[0] && invoicedAtDates.value?.[1]) {
        params.start_date = fmt(invoicedAtDates.value[0]);
        params.end_date = fmt(invoicedAtDates.value[1]);
    }
    if (['paid', 'limit'].includes(props.status) && approvedAtDates.value?.[0] && approvedAtDates.value?.[1]) {
        params.start_date = fmt(approvedAtDates.value[0]);
        params.end_date = fmt(approvedAtDates.value[1]);
    }
    if (['ready', 'delivered'].includes(props.status) && approvedAtDates.value?.[0] && approvedAtDates.value?.[1]) {
        params.approved_start = fmt(approvedAtDates.value[0]);
        params.approved_end = fmt(approvedAtDates.value[1]);
    }
    if (props.status === 'ready' && readyAtDates.value?.[0] && readyAtDates.value?.[1]) {
        params.ready_start = fmt(readyAtDates.value[0]);
        params.ready_end = fmt(readyAtDates.value[1]);
    }
    if (props.status === 'delivered' && deliveredAtDates.value?.[0] && deliveredAtDates.value?.[1]) {
        params.delivered_start = fmt(deliveredAtDates.value[0]);
        params.delivered_end = fmt(deliveredAtDates.value[1]);
    }

    return params;
});

function onPage(event) {
    router.get(route('admin.orders.index'), {
        ...currentFilterParams.value,
        page: event.page + 1,
        per_page: event.rows,
    }, { preserveState: true, preserveScroll: true, only: ['orders'] });
}

const tabs = [
    { label: 'Invoiced',   value: 'pending',    badge: true,  icon: 'pi-clock' },
    { label: 'Limit',      value: 'limit',      badge: true,  icon: 'pi-credit-card' },
    { label: 'Paid',       value: 'paid',       badge: true,  icon: 'pi-check-circle' },
    // { label: 'Ready',   value: 'ready',      badge: false, icon: 'pi-box' },
    { label: 'Dispatched', value: 'dispatched', badge: false, icon: 'pi-truck' },
    { label: 'Delivered',  value: 'delivered',  badge: false, icon: 'pi-verified' },
    { label: 'Cancelled',  value: 'cancelled',  badge: false, icon: 'pi-times-circle' },
];

function switchTab(value) {
    invoicedAtDates.value  = null;
    approvedAtDates.value  = null;
    readyAtDates.value     = null;
    deliveredAtDates.value = null;
    filters.value.invoice_no.value = null;
    filters.value['user.tax_id'].value = null;
    filters.value['user.name'].value = null;
    filters.value.total.value = null;
    router.get(route('admin.orders.index'), { status: value }, {
        only: ['orders', 'ordersSummary', 'status'],
        preserveState: true,
        preserveScroll: true,
    });
}


const deliveryLabel = {
    office:  'Office Pickup',
    tbilisi: 'Tbilisi',
    regions: 'Regions',
};

const providerLabel = {
    bog:     'BOG',
    tbc:     'TBC',
    pcb:     'ProCredit',
    invoice: 'Invoice',
    limit:   'Limit',
};

const totalsSummary = computed(() => {
    const s = props.ordersSummary;
    if (s) {
        return { before: Number(s.before), after: Number(s.after), discount: Number(s.discount) };
    }

    const rows = props.orders?.data ?? [];
    const after    = rows.reduce((sum, order) => sum + Number(order.total), 0);
    const discount = rows.reduce((sum, order) => sum + Number(order.discount_total), 0);

    return { before: after + discount, after, discount };
});

const onFilter = useDebounceFn(() => {
    router.get(route('admin.orders.index'), { ...currentFilterParams.value }, {
        only: ['orders', 'ordersSummary'],
        preserveState: true,
        preserveScroll: true,
    });
}, 350);

// Detail dialog
const detailDialog = ref(null);

// Ellipsis menu
const rowMenus = ref({});

function getMenuItems(order) {
    const items = [];

    if (can('orders.process') && ['paid', 'ready', 'dispatched', 'delivered'].includes(order.status)) {
        items.push({
            label:   'Send PDF',
            icon:    'pi pi-file-pdf',
            command: () => openSendPdfDialog(order),
        });
    }

    if (can('orders.send-onway') && (order.status === 'paid' || order.status === 'limit') && order.delivery_type !== 'office') {
        items.push({
            label:   'Send to Onway',
            icon:    'pi pi-truck',
            command: () => confirmSendToOnway(order),
        });
    }

    if (can('orders.delete')) {
        items.push({
            label:   'Delete',
            icon:    'pi pi-trash',
            command: () => confirmDelete(order),
        });
    }

    return items;
}

// Delete confirm
function confirmDelete(order) {
    confirm.require({
        message: `Delete order ${order.invoice_no ?? order.id.slice(0, 8)}? This cannot be undone.`,
        header:  'Delete Order',
        icon:    'pi pi-exclamation-triangle',
        rejectProps: { label: 'No',  severity: 'secondary', outlined: true },
        acceptProps: { label: 'Yes, Delete', severity: 'danger' },
        accept: () => {
            router.delete(route('admin.orders.destroy', order.id), {
                preserveScroll: true,
                onSuccess: () => toast.add({ severity: 'success', summary: 'Deleted', detail: 'Order deleted.', life: 3000 }),
                onError:   () => toast.add({ severity: 'error',   summary: 'Error',   detail: 'Failed to delete order.', life: 3000 }),
            });
        },
    });
}

// Send PDF dialog
const sendPdfVisible    = ref(false);
const sendToEmail       = ref(true);
const sendToBC          = ref(true);
const selectedPdfOrder  = ref(null);

function openSendPdfDialog(order) {
    selectedPdfOrder.value = order;
    sendToEmail.value      = true;
    sendToBC.value         = true;
    sendPdfVisible.value   = true;
}

function submitSendPdf() {
    sendPdfVisible.value = false;
    router.post(route('admin.orders.send-pdf', selectedPdfOrder.value.id), {
        send_to_email: sendToEmail.value,
        send_to_bc:    sendToBC.value,
    }, {
        preserveScroll: true,
        onSuccess: () => toast.add({ severity: 'success', summary: 'Sent', detail: 'PDF sent successfully.', life: 3000 }),
        onError:   () => toast.add({ severity: 'error',   summary: 'Error', detail: 'Failed to send PDF.', life: 3000 }),
    });
}

// Inline status change (from table row buttons)
function confirmStatusChange(order, newStatus) {
    const config = {
        paid:      { label: 'Approve',     severity: 'info',    route: 'admin.orders.approve', params: {} },
        cancelled: { label: 'Cancel',      severity: 'danger',  route: 'admin.orders.cancel',  params: {} },
    }[newStatus];

    confirm.require({
        message: `Change order ${order.invoice_no ?? order.id.slice(0, 8)} status to "${newStatus}"?`,
        header: 'Confirm Status Change',
        icon: 'pi pi-exclamation-triangle',
        rejectProps: { label: 'No', severity: 'secondary', outlined: true },
        acceptProps: { label: config.label, severity: config.severity },
        accept: () => {
            router.put(route(config.route, order.id), config.params, {
                preserveScroll: true,
                onSuccess: () => toast.add({ severity: 'success', summary: 'Updated', detail: 'Order status changed.', life: 3000 }),
                onError:   () => toast.add({ severity: 'error',   summary: 'Error',   detail: 'Failed to update status.', life: 3000 }),
            });
        },
    });
}

function confirmSendToOnway(order) {
    confirm.require({
        message: `Send order ${order.invoice_no ?? order.id.slice(0, 8)} to Onway courier?`,
        header: 'Send to Onway',
        icon: 'pi pi-truck',
        rejectProps: { label: 'No', severity: 'secondary', outlined: true },
        acceptProps: { label: 'Send', severity: 'info' },
        accept: () => {
            router.post(route('admin.orders.send-onway', order.id), {}, {
                preserveScroll: true,
                onSuccess: () => toast.add({ severity: 'success', summary: 'Sent', detail: 'Order sent to Onway.', life: 3000 }),
                onError:   (errors) => {
                    toast.add({ severity: 'error',   summary: 'Error', detail: errors?.message, life: 3000 })
                },
            });
        },
    });
}

function canBePickedUp(order) {
    return order.delivery_type === 'office' && ['paid', 'limit'].includes(order.status);
}

function isReadyForPickup(order) {
    return canBePickedUp(order) && !!order.ready_at;
}

function confirmToggleReady(order) {
    const ready = !order.ready_at;
    const orderNo = order.invoice_no ?? order.id.slice(0, 8);

    confirm.require({
        message: ready ? `Mark order ${orderNo} as ready for pickup?` : `Remove the ready mark from order ${orderNo}?`,
        header: 'Confirm',
        icon: 'pi pi-exclamation-triangle',
        rejectProps: { label: 'No', severity: 'secondary', outlined: true },
        acceptProps: ready ? { label: 'Mark Ready', severity: 'success' } : { label: 'Remove Mark', severity: 'danger' },
        accept: () => {
            router.put(route('admin.orders.ready', order.id), { ready }, {
                preserveScroll: true,
                onSuccess: () => toast.add({ severity: 'success', summary: 'Updated', detail: ready ? 'Order is ready for pickup.' : 'Ready mark removed.', life: 3000 }),
                onError:   () => toast.add({ severity: 'error',   summary: 'Error',   detail: 'Failed to update order.', life: 3000 }),
            });
        },
    });
}

// Mark Dispatched dialog (confirm + optional tracking number)
const dispatchVisible       = ref(false);
const dispatchTrackingNumber = ref('');
const selectedDispatchOrder = ref(null);

function openDispatchDialog(order) {
    selectedDispatchOrder.value  = order;
    dispatchTrackingNumber.value = '';
    dispatchVisible.value        = true;
}

function submitDispatch() {
    dispatchVisible.value = false;
    router.put(route('admin.orders.dispatch', selectedDispatchOrder.value.id), {
        tracking_number: dispatchTrackingNumber.value || null,
    }, {
        preserveScroll: true,
        onSuccess: () => toast.add({ severity: 'success', summary: 'Updated', detail: 'Order marked as dispatched.', life: 3000 }),
        onError:   () => toast.add({ severity: 'error',   summary: 'Error',   detail: 'Failed to update status.', life: 3000 }),
    });
}

function confirmMarkDelivered(order) {
    confirm.require({
        message: `Mark order ${order.invoice_no ?? order.id.slice(0, 8)} as delivered?`,
        header: 'Confirm',
        icon: 'pi pi-exclamation-triangle',
        rejectProps: { label: 'No', severity: 'secondary', outlined: true },
        acceptProps: { label: 'Mark Delivered', severity: 'success' },
        accept: () => {
            router.put(route('admin.orders.deliver', order.id), {}, {
                preserveScroll: true,
                onSuccess: () => toast.add({ severity: 'success', summary: 'Updated', detail: 'Order marked as delivered.', life: 3000 }),
                onError:   () => toast.add({ severity: 'error',   summary: 'Error',   detail: 'Failed to update status.', life: 3000 }),
            });
        },
    });
}
</script>

<template>
    <!-- Send PDF Dialog -->
    <Dialog v-model:visible="sendPdfVisible" header="Send PDF" modal :style="{ width: '22rem' }">
        <div class="flex flex-col gap-3 py-2">
            <div class="flex items-center gap-2">
                <Checkbox v-model="sendToEmail" inputId="sendToEmail" binary />
                <label for="sendToEmail">Send to company email</label>
            </div>
            <div class="flex items-center gap-2">
                <Checkbox v-model="sendToBC" inputId="sendToBC" binary />
                <label for="sendToBC">Send to Business Central</label>
            </div>
        </div>
        <template #footer>
            <Button label="Cancel" size="small" severity="secondary" variant="text" @click="sendPdfVisible = false" />
            <Button label="Send" size="small" class="bg-brand-500 border-none" icon="pi pi-send" @click="submitSendPdf" />
        </template>
    </Dialog>

    <!-- Mark as Dispatched Dialog -->
    <Dialog v-model:visible="dispatchVisible" header="Mark as Dispatched" modal :style="{ width: '24rem' }">
        <div class="flex flex-col gap-3 py-2">
            <p class="text-sm text-gray-600">
                Mark order {{ selectedDispatchOrder?.invoice_no ?? selectedDispatchOrder?.id?.slice(0, 8) }} as dispatched?
            </p>
            <div class="flex flex-col gap-1.5">
                <label for="trackingNumber" class="text-xs font-medium text-gray-500">Tracking number (optional)</label>
                <PrimeInputText id="trackingNumber" v-model="dispatchTrackingNumber" placeholder="e.g. ON123456789" />
            </div>
        </div>
        <template #footer>
            <Button label="Cancel" size="small" severity="secondary" variant="text" @click="dispatchVisible = false" />
            <Button label="Mark Dispatched" size="small" class="bg-brand-500 border-none" icon="pi pi-truck" @click="submitDispatch" />
        </template>
    </Dialog>

    <OrderDetailDialog ref="detailDialog" />

    <div class="rounded-xl overflow-hidden">
        <!-- Status Tabs -->
        <Tabs :value="status" @update:value="switchTab">
            <TabList>
                <Tab class="flex items-center text-sm" v-for="tab in tabs" :key="tab.value" :value="tab.value">
                    <i :class="['pi text-sm', tab.icon]"></i>
                    <span>{{ tab.label }}</span>
                    <Badge
                        v-if="tab.badge && unseenCounts?.[tab.value]"
                        :value="unseenCounts[tab.value]"
                        size="small"
                        :severity="tab.value === 'pending' ? 'warn' : 'success'"
                    />
                </Tab>
            </TabList>
        </Tabs>

        <!-- Table -->
        <Deferred data="orders">
            <template #fallback>
                <TableSkeleton />
            </template>

            <DataTable
                    :value="orders?.data ?? []"
                    dataKey="id"
                    lazy
                    paginator
                    :rows="orders?.per_page ?? 20"
                    :totalRecords="orders?.total ?? 0"
                    :first="((orders?.current_page ?? 1) - 1) * (orders?.per_page ?? 20)"
                    @page="onPage"
                    @filter="onFilter"
                    :rowsPerPageOptions="[10, 20, 50]"
                    tableStyle="min-width: 50rem"
                    class="text-sm"
                    v-model:filters="filters"
                    filterDisplay="row"
                    scrollable
                >
                    <template #header>
                        <div class="flex items-center gap-2">
                            <i class="pi pi-shopping-cart text-gray-500"></i>
                            <span class="font-semibold text-gray-700">
                                {{ orders.total }} order{{ orders.total !== 1 ? 's' : '' }}
                                <span class="capitalize text-gray-400">({{ status }})</span>
                            </span>
                        </div>
                    </template>

                    <Column header="#" headerStyle="width:3rem">
                        <template #body="{ index }">
                            {{ index + 1 }}
                        </template>
                    </Column>

                    <Column v-if="status === 'dispatched' || status === 'delivered'" field="tracking_number" header="Tracking #">
                        <template #body="{ data }">
                            <span class="font-mono text-xs">{{ data.tracking_number ?? '—' }}</span>
                        </template>
                    </Column>

                    <Column field="invoice_no" header="Order №" :frozen="!isMobile" style="min-width: 12rem">
                        <template #body="{ data }">
                            <span class="font-mono text-xs">{{ data.invoice_no ?? '—' }}</span>
                        </template>
                        <template #filter="{ filterModel, filterCallback }">
                            <PrimeInputText v-model="filterModel.value" size="small" class="text-xs w-36" @input="filterCallback()" placeholder="Search order #" />
                        </template>
                    </Column>

                    <Column field="user.tax_id" header="User ID" style="min-width: 10rem;">
                        <template #body="{ data }">
                            <span class="font-mono text-xs text-gray-600">{{ data.user?.tax_id ?? '—' }}</span>
                        </template>
                        <template #filter="{ filterModel, filterCallback }">
                            <PrimeInputText v-model="filterModel.value" size="small" class="text-xs w-36" @input="filterCallback()" placeholder="Search ID" />
                        </template>
                    </Column>

                    <Column field="user.name" header="Customer" style="min-width: 10rem;">
                        <template #body="{ data }">
                            <div>
                                <p class="font-medium">{{ data.user?.name ?? '—' }}</p>
                                <p class="text-xs text-gray-400">{{ data.user?.phone }}</p>
                            </div>
                        </template>
                        <template #filter="{ filterModel, filterCallback }">
                            <PrimeInputText v-model="filterModel.value" size="small" class="text-xs w-36" @input="filterCallback()" placeholder="Search customer" />
                        </template>
                    </Column>

                    <Column header="Total" filterField="total" style="min-width: 10rem;">
                        <template #filter="{ filterModel, filterCallback }">
                            <PrimeInputText v-model="filterModel.value" size="small" class="text-xs w-24" @input="filterCallback()" placeholder="Amount" />
                        </template>
                        <template #body="{ data }">
                            <div v-if="data.discount_total > 0" class="flex flex-col gap-0.5">
                                <span class="line-through text-gray-400 text-xs">{{ (Number(data.total) + Number(data.discount_total)).toFixed(2) }} ₾</span>
                                <span class="font-semibold">{{ data.total }} ₾</span>
                                <span class="text-red-600 text-xs font-medium">-{{ Number(data.discount_total).toFixed(2) }} ₾</span>
                            </div>
                            <span v-else class="font-semibold">{{ data.total }} ₾</span>
                        </template>
                        <template #footer>
                            <div class="flex flex-col gap-0.5">
                                <span class="line-through text-gray-400 text-xs">{{ totalsSummary.before.toFixed(2) }} ₾</span>
                                <span class="font-semibold text-gray-800">{{ totalsSummary.after.toFixed(2) }} ₾</span>
                                <span v-if="totalsSummary.discount > 0" class="text-red-600 text-xs font-medium">-{{ totalsSummary.discount.toFixed(2) }} ₾</span>
                            </div>
                        </template>
                    </Column>

                    <Column header="Delivery">
                        <template #body="{ data }">
                            {{ deliveryLabel[data.delivery_type] ?? data.delivery_type }}
                        </template>
                    </Column>

                    <Column header="Payment">
                        <template #body="{ data }">
                            <span v-if="data.payment" class="uppercase text-xs font-semibold text-gray-500">
                                {{ providerLabel[data.payment.provider] ?? data.payment.provider }}
                            </span>
                            <span v-else class="text-gray-300">—</span>
                        </template>
                    </Column>

                    <Column v-if="status === 'cancelled'" field="created_at" header="Date" style="min-width: 7rem" />

                    <Column v-if="status === 'delivered'" header="Paid At" style="min-width: 14rem">
                        <template #body="{ data }">{{ data.approved_at ?? '—' }}</template>
                        <template #filter>
                            <DatePicker
                                v-model="approvedAtDates"
                                showIcon showButtonBar
                                @clear-click="resetApprovedAtDelivered"
                                @update:modelValue="filterByApprovedAtDelivered"
                                placeholder="DD/MM/YY"
                                selectionMode="range"
                                hideOnRangeSelection
                                size="small"
                                :maxDate="new Date()"
                                :manualInput="false"
                                inputClass="py-0.5 text-xs"
                            />
                        </template>
                        <template #filtericon />
                    </Column>

                    <Column v-if="status === 'delivered'" header="Delivered At" style="min-width: 14rem">
                        <template #body="{ data }">{{ data.delivered_at ?? '—' }}</template>
                        <template #filter>
                            <DatePicker
                                v-model="deliveredAtDates"
                                showIcon showButtonBar
                                @clear-click="resetDeliveredAt"
                                @update:modelValue="filterByDeliveredAt"
                                placeholder="DD/MM/YY"
                                selectionMode="range"
                                hideOnRangeSelection
                                size="small"
                                :maxDate="new Date()"
                                :manualInput="false"
                                inputClass="py-0.5 text-xs"
                            />
                        </template>
                        <template #filtericon />
                    </Column>

                    <Column v-if="status === 'pending'" header="Invoiced At" style="min-width: 14rem">
                        <template #body="{ data }">{{ data.invoiced_at ?? '—' }}</template>
                        <template #filter>
                            <DatePicker
                                v-model="invoicedAtDates"
                                showIcon showButtonBar
                                @clear-click="resetInvoicedAt"
                                @update:modelValue="filterByInvoicedAt"
                                placeholder="DD/MM/YY"
                                selectionMode="range"
                                hideOnRangeSelection
                                size="small"
                                :maxDate="new Date()"
                                :manualInput="false"
                                inputClass="py-0.5 text-xs"
                            />
                        </template>
                        <template #filtericon />
                    </Column>

                    <Column v-if="status === 'limit'" header="Approved At" style="min-width: 14rem">
                        <template #body="{ data }">{{ data.approved_at ?? '—' }}</template>
                        <template #filter>
                            <DatePicker
                                v-model="approvedAtDates"
                                showIcon showButtonBar
                                @clear-click="resetApprovedAt"
                                @update:modelValue="filterByApprovedAt"
                                placeholder="DD/MM/YY"
                                selectionMode="range"
                                hideOnRangeSelection
                                size="small"
                                :maxDate="new Date()"
                                :manualInput="false"
                                inputClass="py-0.5 text-xs"
                            />
                        </template>
                        <template #filtericon />
                    </Column>

                    <Column v-if="status === 'paid'" header="Approved At" style="min-width: 14rem">
                        <template #body="{ data }">{{ data.approved_at ?? '—' }}</template>
                        <template #filter>
                            <DatePicker
                                v-model="approvedAtDates"
                                showIcon showButtonBar
                                @clear-click="resetApprovedAt"
                                @update:modelValue="filterByApprovedAt"
                                placeholder="DD/MM/YY"
                                selectionMode="range"
                                hideOnRangeSelection
                                size="small"
                                :maxDate="new Date()"
                                :manualInput="false"
                                inputClass="py-0.5 text-xs"
                            />
                        </template>
                        <template #filtericon />
                    </Column>

                    <Column v-if="status === 'ready'" header="Approved At" style="min-width: 14rem">
                        <template #body="{ data }">{{ data.approved_at ?? '—' }}</template>
                        <template #filter>
                            <DatePicker
                                v-model="approvedAtDates"
                                showIcon showButtonBar
                                @clear-click="resetApprovedAtReady"
                                @update:modelValue="filterByApprovedAtReady"
                                placeholder="DD/MM/YY"
                                selectionMode="range"
                                hideOnRangeSelection
                                size="small"
                                :maxDate="new Date()"
                                :manualInput="false"
                                inputClass="py-0.5 text-xs"
                            />
                        </template>
                        <template #filtericon />
                    </Column>

                    <Column v-if="status === 'ready'" header="Ready At" style="min-width: 14rem">
                        <template #body="{ data }">{{ data.ready_at ?? '—' }}</template>
                        <template #filter>
                            <DatePicker
                                v-model="readyAtDates"
                                showIcon showButtonBar
                                @clear-click="resetReadyAt"
                                @update:modelValue="filterByReadyAt"
                                placeholder="DD/MM/YY"
                                selectionMode="range"
                                hideOnRangeSelection
                                size="small"
                                :maxDate="new Date()"
                                :manualInput="false"
                                inputClass="py-0.5 text-xs"
                            />
                        </template>
                        <template #filtericon />
                    </Column>

                    <Column header="Actions" :frozen="!isMobile" alignFrozen="right">
                        <template #body="{ data }">
                            <div class="flex items-center gap-1">
                                <Button
                                    v-if="can('orders.process') && canBePickedUp(data)"
                                    :icon="data.ready_at ? 'pi pi-check-square' : 'pi pi-stop'"
                                    size="small"
                                    variant="text"
                                    raised
                                    rounded
                                    :severity="data.ready_at ? 'success' : 'secondary'"
                                    :aria-label="data.ready_at ? 'Unmark ready for pickup' : 'Mark ready for pickup'"
                                    @click="confirmToggleReady(data)"
                                    v-tooltip.top="data.ready_at ? 'Ready for pickup (click to undo)' : 'Mark ready for pickup'"
                                />
                                <Button
                                    icon="pi pi-eye"
                                    size="small"
                                    variant="text"
                                    raised
                                    rounded
                                    severity="secondary"
                                    @click="detailDialog.open(data.id)"
                                    v-tooltip.top="'View'"
                                />
                                <a
                                    v-if="data.status !== 'cancelled'"
                                    :href="route('download.file', data.invoice_no)"
                                    target="_blank"
                                >
                                    <Button
                                        icon="pi pi-file-pdf"
                                        size="small"
                                        variant="text"
                                        raised
                                        rounded
                                        severity="secondary"
                                        v-tooltip.top="'Download PDF'"
                                    />
                                </a>
                                <Button
                                    v-if="can('orders.process') && data.status === 'pending'"
                                    icon="pi pi-check"
                                    size="small"
                                    variant="text"
                                    raised
                                    rounded
                                    severity="info"
                                    @click="confirmStatusChange(data, 'paid')"
                                    v-tooltip.top="'Mark Paid'"
                                />
                                <Button
                                    v-if="can('orders.process') && ['paid', 'limit'].includes(data.status) && !isReadyForPickup(data)"
                                    icon="pi pi-truck"
                                    size="small"
                                    variant="text"
                                    raised
                                    rounded
                                    severity="success"
                                    @click="openDispatchDialog(data)"
                                    v-tooltip.top="'Mark as Dispatched'"
                                />
                                <Button
                                    v-if="can('orders.process') && (data.status === 'dispatched' || isReadyForPickup(data))"
                                    icon="pi pi-verified"
                                    size="small"
                                    variant="text"
                                    raised
                                    rounded
                                    severity="success"
                                    @click="confirmMarkDelivered(data)"
                                    v-tooltip.top="'Mark as Delivered'"
                                />
                                <Button
                                    v-if="can('orders.process') && data.status === 'pending'"
                                    icon="pi pi-times"
                                    size="small"
                                    variant="text"
                                    raised
                                    rounded
                                    severity="danger"
                                    @click="confirmStatusChange(data, 'cancelled')"
                                    v-tooltip.top="'Cancel'"
                                />
                                <template v-if="getMenuItems(data).length">
                                    <Button
                                        icon="pi pi-ellipsis-v"
                                        size="small"
                                        variant="text"
                                        rounded
                                        severity="secondary"
                                        aria-haspopup="true"
                                        @click="(e) => rowMenus[data.id].toggle(e)"
                                    />
                                    <Menu
                                        :ref="(el) => { if (el) rowMenus[data.id] = el }"
                                        :model="getMenuItems(data)"
                                        popup
                                        class="text-sm"
                                    />
                                </template>
                            </div>
                        </template>
                    </Column>
                    <template #empty>
                        <div class="flex flex-col items-center justify-center h-40">
                            <i class="pi pi-inbox text-5xl text-gray-300 mb-3"></i>
                            <p class="text-gray-500">No orders found.</p>
                        </div>
                    </template>
                </DataTable>
        </Deferred>
    </div>
</template>

<style scoped>
:deep(.p-datatable-column-filter-button) {
    display: none;
}
</style>
