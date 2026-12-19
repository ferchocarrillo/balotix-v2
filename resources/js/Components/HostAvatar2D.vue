<script setup>
import { computed } from 'vue';

const props = defineProps({
    avatarKey: {
        type: String,
        default: 'classic',
    },
    speaking: {
        type: Boolean,
        default: false,
    },
});

const THEMES = {
    classic: {
        bg: '#1e293b',
        ring: '#38bdf8',
        suit: '#0f172a',
        accent: '#fbbf24',
        skin: '#f1c27d',
        hair: '#1e293b',
        badge: 'CL',
    },
    energetic: {
        bg: '#311042',
        ring: '#f43f5e',
        suit: '#be123c',
        accent: '#fde047',
        skin: '#e0ac69',
        hair: '#090d16',
        badge: 'AN',
    },
    hostess: {
        bg: '#132a4a',
        ring: '#34d399',
        suit: '#0f766e',
        accent: '#fef08a',
        skin: '#ffdbac',
        hair: '#451a03',
        badge: 'AF',
    },
    vip: {
        bg: '#271c09',
        ring: '#f59e0b',
        suit: '#18181b',
        accent: '#fbbf24',
        skin: '#c68642',
        hair: '#27272a',
        badge: 'VIP',
    },
};

const theme = computed(() => THEMES[props.avatarKey] || THEMES.classic);
</script>

<template>
    <div class="relative flex h-full w-full items-center justify-center overflow-hidden rounded-full border-2 transition-transform duration-200"
        :style="{
            backgroundColor: theme.bg,
            borderColor: props.speaking ? theme.accent : theme.ring,
        }" :class="props.speaking ? 'scale-105 shadow-[0_0_16px_rgba(251,191,36,0.45)]' : ''">
        <svg viewBox="0 0 120 120" class="h-full w-full" role="img" :aria-label="`Avatar ${avatarKey}`">
            <!-- Hombros / saco -->
            <path d="M20 116 C24 86, 42 76, 60 76 C78 76, 96 86, 100 116 Z" :fill="theme.suit" />
            <!-- Solapa / corbata -->
            <polygon points="60,78 51,96 60,114 69,96" :fill="theme.accent" />

            <!-- Cuello -->
            <rect x="51" y="64" width="18" height="16" rx="6" :fill="theme.skin" />

            <!-- Cabeza -->
            <circle cx="60" cy="50" r="24" :fill="theme.skin" />

            <!-- Cabello -->
            <path d="M36 48 C36 27, 84 27, 84 48 C80 37, 40 37, 36 48 Z" :fill="theme.hair" />

            <!-- Ojos -->
            <circle cx="51" cy="50" r="3.2" fill="#0f172a" />
            <circle cx="69" cy="50" r="3.2" fill="#0f172a" />
            <circle cx="52.1" cy="48.9" r="1.1" fill="#ffffff" />
            <circle cx="70.1" cy="48.9" r="1.1" fill="#ffffff" />

            <!-- Boca (animada cuando speaking=true) -->
            <ellipse v-if="speaking" cx="60" cy="62" rx="6.5" ry="5" fill="#7f1d1d" />
            <path v-else d="M52 61 Q60 67 68 61" fill="none" stroke="#7f1d1d" stroke-width="2.6"
                stroke-linecap="round" />
        </svg>

        <span
            class="pointer-events-none absolute bottom-0.5 right-0.5 rounded px-1 text-[8px] font-black leading-tight text-slate-950"
            :style="{ backgroundColor: theme.accent }">
            {{ theme.badge }}
        </span>
    </div>
</template>
