<script setup>
import { Link } from '@inertiajs/vue3'
import HolidayNavDecoration from '@/Shared/holiday/HolidayNavDecoration.vue'
</script>

<template>
    <nav class="relative z-10 bg-[#0c0c0c] text-white border-b-[3px] border-[#efa715] shadow-[0_4px_15px_#18242a25]">
        <HolidayNavDecoration />

        <div class="relative z-10 w-full lg:max-w-11/12 2xl:max-w-9/12 mx-auto h-[53px] sm:h-[58px] px-3 sm:px-7 flex items-center justify-between gap-3 font-bold text-xs sm:text-[15px] 3xl:text-lg whitespace-nowrap">
            <Link :href="route('brands.index')" class="hidden sm:flex items-center gap-2.5">
                <span class="flex items-center justify-center size-[35px] rounded-lg bg-[#ffa70b] text-[#111]">
                    <i class="pi pi-tags"></i>
                </span>
                {{ $t('nav.brands') }}
            </Link>

            <Link
                :href="route('sales.index')"
                class="flex items-center gap-2.5 min-h-[31px] sm:min-h-[46px] px-4 sm:px-9 py-1 sm:py-2 text-[#141414] bg-[linear-gradient(120deg,#ffc42d,#ffa60b)] [clip-path:polygon(10%_0,90%_0,100%_50%,90%_100%,10%_100%,0_50%)]"
            >
                <span class="flex items-center justify-center size-[21px] sm:size-[30px] rounded-full bg-[#161616] text-[#ffa70b]">
                    <i class="pi pi-percentage text-[10px]! sm:text-sm!"></i>
                </span>
                {{ $t('nav.sales') }}
            </Link>

            <a href="tel:+995322693699" class="flex items-center gap-1.5 sm:gap-2.5">
                <span class="flex items-center justify-center size-6 sm:size-[35px] rounded-lg bg-[#ffa70b] text-[#111]">
                    <i class="pi pi-phone text-xs! sm:text-base!"></i>
                </span>
                032 269 36 99
            </a>
        </div>
    </nav>
</template>
