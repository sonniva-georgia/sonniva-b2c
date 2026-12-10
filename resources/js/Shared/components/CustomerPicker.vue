<script setup>
import { ref } from 'vue';
import { useDebounceFn } from '@vueuse/core';
import axios from 'axios';
import { useI18n } from 'vue-i18n';
import { apiRoute } from '@/utils/apiRoute';

const props = defineProps({
    modelValue: { type: Object, default: null },
});
const emit = defineEmits(['update:modelValue']);

const { t } = useI18n();
const userTypeOptions = [
    { label: t('auth.individual'), value: 'individual' },
    { label: t('auth.legalEntity'), value: 'legal_entity' },
];

const dialogVisible = ref(false);

// ── Search ───────────────────────────────────────────────────────────────────
const searchQuery       = ref('');
const searchResults     = ref([]);
const loadingSearch     = ref(false);

function openDialog() {
    dialogVisible.value = true;
    showNewForm.value   = false;
    formErrors.value    = {};
    searchQuery.value   = '';
    searchResults.value = [];
}

const debouncedSearch = useDebounceFn(async (q) => {
    loadingSearch.value = true;
    try {
        const { data } = await axios.get(apiRoute('admin.customers.index'), { params: { q } });
        searchResults.value = data.customers ?? [];
    } finally {
        loadingSearch.value = false;
    }
}, 300);

function onSearchInput() {
    const q = searchQuery.value.trim();
    if (!q) {
        searchResults.value = [];
        return;
    }
    debouncedSearch(q);
}

// ── Select ───────────────────────────────────────────────────────────────────
function selectCustomer(customer) {
    emit('update:modelValue', customer);
    dialogVisible.value = false;
}

function clear() {
    emit('update:modelValue', null);
}

// ── New customer form ────────────────────────────────────────────────────────
const showNewForm = ref(false);
const form        = ref({ user_type: 'individual', is_foreign_resident: false, name: '', lastname: '', phone: '', email: '', tax_id: '', address: '' });
const formErrors  = ref({});
const saving      = ref(false);

async function saveCustomer() {
    formErrors.value = {};
    saving.value     = true;
    try {
        const { data } = await axios.post(apiRoute('admin.customers.store'), form.value);
        selectCustomer(data.customer);
        form.value    = { user_type: 'individual', is_foreign_resident: false, name: '', lastname: '', phone: '', email: '', tax_id: '', address: '' };
        showNewForm.value = false;
    } catch (err) {
        if (err.response?.status === 422) {
            formErrors.value = err.response.data.errors ?? {};
        }
    } finally {
        saving.value = false;
    }
}
</script>

<template>
    <!-- Selected state -->
    <div v-if="modelValue" class="rounded-xl border-2 border-emerald-400 bg-gradient-to-r from-emerald-50 to-white p-4 shadow-sm">
        <div class="flex items-start justify-between gap-3">
            <div class="flex items-center gap-3 min-w-0">
                <div class="w-11 h-11 rounded-full bg-emerald-500 flex items-center justify-center shrink-0 shadow">
                    <i class="pi pi-user text-white text-base"></i>
                </div>
                <div class="min-w-0">
                    <p class="font-bold text-gray-900 text-base truncate">{{ modelValue.name }} {{ modelValue.lastname }}</p>
                    <div class="flex flex-wrap gap-x-4 gap-y-0.5 mt-1">
                        <span class="flex items-center gap-1 text-sm text-gray-500">
                            <i class="pi pi-phone text-emerald-500 text-sm"></i>
                            {{ modelValue.local_phone || modelValue.phone }}
                        </span>
                        <span v-if="modelValue.tax_id" class="flex items-center gap-1 text-sm text-gray-500">
                            <i class="pi pi-id-card text-emerald-500 text-sm"></i>
                            {{ modelValue.tax_id }}
                        </span>
                    </div>
                </div>
            </div>
            <div class="flex flex-col gap-1.5 shrink-0">
                <button
                    type="button"
                    class="flex items-center gap-1.5 px-3 py-1.5 rounded-lg text-xs font-semibold bg-white border border-gray-300 text-gray-600 hover:border-emerald-400 hover:text-emerald-600 transition-colors shadow-sm"
                    @click="openDialog"
                >
                    <i class="pi pi-pencil text-xs"></i> {{ $t('customerPicker.edit') }}
                </button>
                <button
                    type="button"
                    class="flex items-center gap-1.5 px-3 py-1.5 rounded-lg text-xs font-semibold bg-white border border-gray-300 text-gray-400 hover:border-red-400 hover:text-red-500 transition-colors shadow-sm"
                    @click="clear"
                >
                    <i class="pi pi-times text-xs"></i> {{ $t('customerPicker.remove') }}
                </button>
            </div>
        </div>
    </div>

    <!-- Empty state trigger -->
    <button
        v-else
        type="button"
        class="w-full flex flex-col items-center justify-center gap-1 px-4 py-4 rounded-xl border-2 border-dashed border-emerald-400 bg-emerald-50 text-emerald-700 hover:bg-emerald-100 hover:border-emerald-500 transition-colors"
        @click="openDialog"
    >
        <span class="flex items-center gap-2 font-semibold text-sm">
            <i class="pi pi-user-plus text-base"></i>
            {{ $t('customerPicker.selectCustomer') }}
        </span>
        <span class="text-xs text-emerald-600 font-normal text-center leading-snug">
            {{ $t('customerPicker.selectCustomerHint') }}
        </span>
    </button>

    <!-- Dialog -->
    <Dialog
        v-model:visible="dialogVisible"
        modal
        :header="$t('customerPicker.selectCustomer')"
        :style="{ width: '540px' }"
        :breakpoints="{ '640px': '95vw' }"
    >
        <!-- Search -->
        <div class="mb-4">
            <IconField>
                <InputIcon class="pi pi-search" />
                <InputText
                    v-model="searchQuery"
                    class="w-full pl-9!"
                    :placeholder="$t('customerPicker.searchPlaceholder')"
                    @input="onSearchInput"
                />
            </IconField>
        </div>

        <!-- List -->
        <div class="mb-5">
            <p v-if="searchQuery.trim()" class="text-xs font-medium text-gray-400 uppercase tracking-wide mb-2">
                {{ $t('customerPicker.searchResults') }}
            </p>

            <div v-if="loadingSearch" class="flex justify-center py-6">
                <i class="pi pi-spinner pi-spin text-2xl text-gray-400"></i>
            </div>

            <div v-else-if="searchResults.length" class="flex flex-col gap-1.5 max-h-60 overflow-y-auto pr-1">
                <button
                    v-for="c in searchResults"
                    :key="c.id"
                    type="button"
                    class="flex items-center gap-3 w-full text-left rounded-xl border-2 px-3 py-2.5 transition-all"
                    :class="modelValue?.id === c.id
                        ? 'border-emerald-400 bg-emerald-50 shadow-sm'
                        : 'border-transparent bg-gray-50 hover:bg-gray-100 hover:border-gray-200'"
                    @click="selectCustomer(c)"
                >
                    <div
                        class="w-9 h-9 rounded-full flex items-center justify-center shrink-0 text-sm font-bold"
                        :class="modelValue?.id === c.id ? 'bg-emerald-500 text-white' : 'bg-gray-200 text-gray-500'"
                    >
                        {{ c.name?.charAt(0).toUpperCase() }}
                    </div>
                    <div class="min-w-0 flex-1">
                        <p class="text-sm font-semibold text-gray-800 truncate">{{ c.name }} {{ c.lastname }}</p>
                        <div class="flex gap-3 mt-0.5">
                            <span class="flex items-center gap-1 text-xs text-gray-400">
                                <i class="pi pi-phone text-xs"></i>
                                {{ c.local_phone || c.phone }}
                            </span>
                            <span v-if="c.tax_id" class="flex items-center gap-1 text-xs text-gray-400">
                                <i class="pi pi-id-card text-xs"></i>
                                {{ c.tax_id }}
                            </span>
                        </div>
                    </div>
                    <div
                        class="w-5 h-5 rounded-full flex items-center justify-center shrink-0 transition-all"
                        :class="modelValue?.id === c.id ? 'bg-emerald-500' : 'bg-gray-200'"
                    >
                        <i class="pi pi-check text-white" style="font-size:0.6rem"></i>
                    </div>
                </button>
            </div>

            <p v-else class="text-sm text-gray-400 text-center py-5">
                {{ searchQuery.trim() ? $t('customerPicker.noCustomerFound') : $t('customerPicker.searchToBegin') }}
            </p>
        </div>

        <Divider />

        <!-- New customer form -->
        <div>
            <button
                type="button"
                class="flex items-center gap-2 text-sm font-medium text-brand-600 hover:text-brand-700 mb-4"
                @click="showNewForm = !showNewForm"
            >
                <i :class="showNewForm ? 'pi pi-minus' : 'pi pi-plus'" class="text-xs"></i>
                {{ showNewForm ? $t('common.cancel') : $t('customerPicker.addNewCustomer') }}
            </button>

            <div v-if="showNewForm" class="flex flex-col gap-4">
                <div class="flex flex-col gap-1">
                    <label class="text-xs font-medium text-gray-600">{{ $t('auth.individual') }} / {{ $t('auth.legalEntity') }}</label>
                    <SelectButton
                        v-model="form.user_type"
                        :options="userTypeOptions"
                        optionLabel="label"
                        optionValue="value"
                        :allowEmpty="false"
                    />
                </div>

                <div class="flex items-center gap-2">
                    <Checkbox v-model="form.is_foreign_resident" inputId="picker_is_foreign_resident" binary />
                    <label for="picker_is_foreign_resident" class="text-sm">{{ $t('auth.nonResident') }}</label>
                </div>

                <div class="grid gap-3" :class="form.user_type === 'individual' ? 'grid-cols-2' : 'grid-cols-1'">
                    <div class="flex flex-col gap-1">
                        <label class="text-xs font-medium text-gray-600">
                            {{ form.user_type === 'individual' ? $t('customerPicker.firstName') : $t('auth.companyName') }} <span class="text-red-500">*</span>
                        </label>
                        <InputText v-model="form.name" class="w-full" :class="{ 'p-invalid': formErrors.name }" :placeholder="form.user_type === 'individual' ? $t('customerPicker.firstName') : $t('auth.companyName')" />
                        <small v-if="formErrors.name" class="text-red-500 text-xs">{{ formErrors.name[0] }}</small>
                    </div>
                    <div v-if="form.user_type === 'individual'" class="flex flex-col gap-1">
                        <label class="text-xs font-medium text-gray-600">{{ $t('customerPicker.lastName') }} <span class="text-red-500">*</span></label>
                        <InputText v-model="form.lastname" class="w-full" :class="{ 'p-invalid': formErrors.lastname }" :placeholder="$t('customerPicker.lastName')" />
                        <small v-if="formErrors.lastname" class="text-red-500 text-xs">{{ formErrors.lastname[0] }}</small>
                    </div>
                </div>

                <div class="flex flex-col gap-1">
                    <label class="text-xs font-medium text-gray-600">{{ $t('customerPicker.mobile') }} <span class="text-red-500">*</span></label>
                    <InputText v-model="form.phone" class="w-full" :class="{ 'p-invalid': formErrors.phone }" placeholder="5XX XXX XXX" />
                    <small v-if="formErrors.phone" class="text-red-500 text-xs">{{ formErrors.phone[0] }}</small>
                </div>

                <div class="grid grid-cols-2 gap-3">
                    <div class="flex flex-col gap-1">
                        <label class="text-xs font-medium text-gray-600">{{ $t('customerPicker.email') }}</label>
                        <InputText v-model="form.email" type="email" class="w-full" :class="{ 'p-invalid': formErrors.email }" placeholder="email@example.com" />
                        <small v-if="formErrors.email" class="text-red-500 text-xs">{{ formErrors.email[0] }}</small>
                    </div>
                    <div class="flex flex-col gap-1">
                        <label class="text-xs font-medium text-gray-600">
                            {{ form.user_type === 'individual' ? $t('auth.personalId') : $t('auth.identificationNumber') }} <span class="text-red-500">*</span>
                        </label>
                        <InputText v-model="form.tax_id" :maxlength="form.is_foreign_resident ? 20 : (form.user_type === 'individual' ? 11 : 9)" class="w-full" :class="{ 'p-invalid': formErrors.tax_id }" :placeholder="$t('customerPicker.idCodePlaceholder')" />
                        <small v-if="formErrors.tax_id" class="text-red-500 text-xs">{{ formErrors.tax_id[0] }}</small>
                    </div>
                </div>

                <div class="flex flex-col gap-1">
                    <label class="text-xs font-medium text-gray-600">{{ $t('customerPicker.address') }} <span class="text-red-500">*</span></label>
                    <InputText v-model="form.address" :maxlength="100" class="w-full" :class="{ 'p-invalid': formErrors.address }" :placeholder="$t('customerPicker.addressPlaceholder')" />
                    <small v-if="formErrors.address" class="text-red-500 text-xs">{{ formErrors.address[0] }}</small>
                </div>

                <Button
                    :label="$t('customerPicker.saveAndSelect')"
                    icon="pi pi-check"
                    class="w-full bg-brand-500 border-none mt-1"
                    :loading="saving"
                    :disabled="saving"
                    @click="saveCustomer"
                />
            </div>
        </div>
    </Dialog>
</template>
