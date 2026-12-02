<script setup>
import { Link } from '@inertiajs/vue3';
</script>

<template>
    <div class="relative min-h-screen flex flex-col justify-center items-center px-4 py-8 text-slate-100 selection:bg-blue-600 selection:text-white">
        <!-- Capa de Fondo Fija con Imagen y Velo de Contraste -->
        <div class="fixed inset-0 -z-20 bg-[#070B14]">
            <img
                src="/Imagenes/fondoBalotix.jpg"
                alt="Fondo Balotix 2.0"
                class="h-full w-full object-cover object-center"
            />
            <div class="absolute inset-0 bg-gradient-to-b from-[#070B14]/85 via-[#070B14]/75 to-[#070B14]/95" />
        </div>

        <!-- Logo Superior -->
        <div class="mb-6 flex flex-col items-center">
            <Link href="/" class="flex items-center gap-2.5">
                <div class="h-12 w-36 overflow-hidden rounded-xl shadow-lg shadow-blue-950/50 border border-slate-800/70">
                    <img
                        src="/Imagenes/logoBalotix.png"
                        alt="Balotix 2.0"
                        class="h-full w-full object-cover object-center scale-110"
                    />
                </div>
                <span class="rounded-md bg-blue-500/15 px-2 py-0.5 text-[11px] font-semibold text-blue-300 border border-blue-500/30">
                    2.0
                </span>
            </Link>
        </div>

        <!-- Contenedor Glassmorphism -->
        <div class="w-full max-w-md rounded-2xl border border-slate-800/90 bg-[#0B0F19]/90 px-6 py-8 shadow-2xl backdrop-blur-md sm:px-8">
            <slot />
        </div>

        <!-- Enlace de regreso -->
        <div class="mt-6 text-center text-xs text-slate-400">
            <Link href="/" class="hover:text-white transition">
                ← Volver al inicio
            </Link>
        </div>
    </div>
</template>