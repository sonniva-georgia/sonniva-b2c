<script setup>
import { ref, computed, nextTick, onMounted } from 'vue'
import {Link, usePage} from '@inertiajs/vue3';
import SmallDeviceMegaMenu from '@/Shared/menu/SmallDeviceMegaMenu.vue';
import SearchBar from '@/Shared/components/SearchBar.vue';
import WishlistNavIcon from '@/Shared/components/WishlistNavIcon.vue';
import LocaleSwitcher from '@/Shared/components/LocaleSwitcher.vue';
import CartNavIcon from '@/Shared/components/CartNavIcon.vue';
import UserMenu from '@/Shared/components/UserMenu.vue';
import DotsMenu from '@/Shared/components/DotsMenu.vue';
import NavbarContactMenu from '@/Shared/components/NavbarContactMenu.vue';

const page = usePage();
const user = computed(() => page.props.user);
const isAuthenticated = computed(() => page.props.isLoggedIn);
const categories = page.props.categories ?? []

const searchOpen = ref(false)
const searchBar = ref(null)
const mobileMenuRef = ref(null)

const linguiseMountPoint = ref(null)

onMounted(() => {
    const slot = document.getElementById('linguise-slot')
    if (slot && linguiseMountPoint.value) {
        slot.style.display = ''
        linguiseMountPoint.value.appendChild(slot)
    }
})

const openSearch = async () => {
    searchOpen.value = true
    await nextTick()
    searchBar.value?.inputRef?.focus()
}
</script>

<template>
    <div class="flex-col sticky top-0 z-50">
        <nav class="bg-white shadow-sm">
            <div class="w-full lg:max-w-11/12 2xl:max-w-9/12 mx-auto max-sm:pl-4 h-16 sm:h-20 px-3 flex items-center gap-4">

                <!-- ── SMALL DEVICE: search open state ── -->
                <template v-if="searchOpen">
                    <div class="flex lg:hidden items-center w-full gap-1">
                        <div class="flex-1">
                            <SearchBar ref="searchBar" @close="searchOpen = false" :placeholder="$t('common.searchShort')" />
                        </div>
                        <button @click="searchOpen = false" class="p-2 text-gray-500 hover:text-gray-900">
                            <i class="pi pi-times text-"></i>
                        </button>
                    </div>
                </template>

                <!-- ── SMALL DEVICE: default state ── -->
                <template v-else>
                    <div class="flex lg:hidden items-center justify-between w-full">
                        <div class="flex items-center gap-x-4">
                            <!-- Left: hamburger -->
                            <SmallDeviceMegaMenu :categories="categories" />

                            <!-- Center: logo -->
                            <Link :href="route('home')">
                                <img src="/logo/festive-logo.webp" alt="logo" class="w-20 object-contain">
                            </Link>
                        </div>

                        <!-- Right: search + user + cart -->
                        <div class="flex items-center">
<!--                            <NavbarContactMenu />-->
                            <button @click="openSearch" class="flex items-center justify-center w-10 h-10 rounded-full text-gray-600 hover:bg-gray-100">
                                <i class="pi pi-search text-xl"></i>
                            </button>


                            <CartNavIcon />

                            <UserMenu />

                            <DotsMenu />
                        </div>
                    </div>
                </template>

                <!-- ── LARGE DEVICE: always shown ── -->
                <template class="hidden lg:contents">
                    <SmallDeviceMegaMenu :categories="categories" />

                    <Link :href="route('home')" class="hidden lg:flex items-center">
                        <img src="/logo/festive-logo.webp" alt="logo" class="w-24 h-full object-contain">
                    </Link>

                    <div class="hidden lg:flex flex-4">
                        <SearchBar />
                    </div>

<!--                    <a href="tel:+995591047372" class="hidden lg:flex items-center gap-2 text-gray-600 hover:text-gray-900 shrink-0">-->
<!--                        <i class="pi pi-phone text-brand-500"></i>-->
<!--                        <span class="text-sm font-medium whitespace-nowrap">032 269 36 99</span>-->
<!--                    </a>-->

                    <div class="hidden lg:flex items-center gap-1 shrink-0">
                        <LocaleSwitcher />

                        <WishlistNavIcon></WishlistNavIcon>

                        <CartNavIcon />

                        <UserMenu />

                        <DotsMenu />
                    </div>
                </template>
            </div>
        </nav>
    </div>
</template>
