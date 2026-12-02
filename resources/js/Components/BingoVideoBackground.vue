<script setup>
defineProps({
    src: {
        type: String,
        default: '/video/balotix_bg.mp4',
    },
    overlayClass: {
        type: String,
        default: 'bg-[#070B14]/75 backdrop-blur-[1px]',
    },
});
</script>

<template>
    <div class="fixed inset-0 z-0 pointer-events-none overflow-hidden bg-[#070B14]" aria-hidden="true">
        <video :src="src" autoplay loop muted playsinline preload="metadata"
            class="w-full h-full object-cover scale-105" />
        <div :class="['absolute inset-0 transition-opacity duration-500', overlayClass]" />
        <div class="absolute inset-0 bg-gradient-to-b from-[#070B14]/60 via-transparent to-[#070B14]/85" />
    </div>
</template>