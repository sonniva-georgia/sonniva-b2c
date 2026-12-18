<script setup>
import Footer from "./Footer.vue";
import {router, usePage} from "@inertiajs/vue3";
import {computed, onMounted} from "vue";
import Navbar from '@/Shared/menu/Navbar.vue';
import HolidayNavSubmenu from '@/Shared/holiday/HolidayNavSubmenu.vue';
import HolidaySnow from '@/Shared/holiday/HolidaySnow.vue';
import ContactButtons from '../Pages/Contact/ContactButtons.vue';

const page = usePage();
const isAuthenticated = computed(() => page.props.isLoggedIn);

</script>

<template>
    <div class="body-content flex flex-col min-h-screen">
        <Navbar />
        <HolidayNavSubmenu />

        <main class="flex-1 w-full lg:max-w-10/12 mx-auto space-y-4 mb-4">
            <slot />
        </main>

        <ContactButtons />

        <Toast position="top-right" />

        <Footer />

        <HolidaySnow />
    </div>
</template>

<style scoped>

</style>
