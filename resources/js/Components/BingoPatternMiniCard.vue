<script setup>
defineProps({
    mask: {
        type: Array,
        default: () => Array(25).fill(0),
    },
    size: {
        type: String,
        default: 'md', // 'sm' | 'md' | 'lg'
    },
});
</script>

<template>
    <div :class="[
        'grid grid-cols-5 bg-slate-950 border border-slate-700/80 rounded-lg shrink-0',
        size === 'sm' ? 'w-7 h-7 gap-0.5 p-0.5' : size === 'lg' ? 'w-36 h-36 gap-1.5 p-2' : 'w-11 h-11 gap-0.5 p-1'
    ]">
        <div v-for="(active, idx) in mask" :key="idx" :class="[
            'rounded-[3px] transition-all duration-150',
            idx === 12
                ? 'bg-amber-400'
                : active
                    ? 'bg-blue-500 shadow-[0_0_8px_rgba(59,130,246,0.85)]'
                    : 'bg-slate-800/80'
        ]"></div>
    </div>
</template>