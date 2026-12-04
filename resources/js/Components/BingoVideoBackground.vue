<script setup>
defineProps({
    src: {
        type: String,
        default: '/Imagenes/fondoBalotix.jpg',
    },
    overlayClass: {
        type: String,
        default: 'bg-[#070B14]/75 backdrop-blur-[1px]',
    },
});
</script>

<template>
    <div class="fixed inset-0 -z-10 pointer-events-none select-none overflow-hidden" aria-hidden="true">
        <img :src="src || '/Imagenes/fondoBalotix.jpg'" alt="" class="w-full h-full object-cover object-center" />
        <div :class="['absolute inset-0 transition-colors duration-300', overlayClass]"></div>
    </div>
</template>