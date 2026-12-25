<script setup>
import { ref } from 'vue'
import { useLocalStorage, useTimeoutFn } from '@vueuse/core'

const visible = ref(false)
const dontShowAgain = ref(false)
const dismissed = useLocalStorage('checkout_holiday_notice_dismissed', false)

useTimeoutFn(() => {
    visible.value = !dismissed.value && new Date() < new Date('2027-01-04T00:00:00+04:00')
}, 1500)

const acknowledge = () => {
    dismissed.value = dontShowAgain.value
    visible.value = false
}
</script>

<template>
    <Dialog v-model:visible="visible" modal :style="{ width: '32rem' }" :breakpoints="{ '640px': '92vw' }">
        <template #header>
            <span class="font-semibold text-gray-900">{{ $t('holidayNotice.title') }}</span>
        </template>
        <p class="text-sm text-gray-700 leading-relaxed whitespace-pre-line" v-html="$t('holidayNotice.body')"></p>
        <template #footer>
            <div class="flex items-center justify-between gap-3 w-full">
                <label class="flex items-center gap-2 cursor-pointer select-none">
                    <Checkbox v-model="dontShowAgain" binary />
                    <span class="text-sm text-gray-600">{{ $t('holidayNotice.dontShowAgain') }}</span>
                </label>
                <Button :label="$t('holidayNotice.acknowledge')" icon="pi pi-check" size="small" @click="acknowledge" />
            </div>
        </template>
    </Dialog>
</template>
