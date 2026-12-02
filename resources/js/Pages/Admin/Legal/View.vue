<script setup>
import { Head, Link } from '@inertiajs/vue3';

defineProps({
    document: Object,
});
</script>

<template>

    <Head title="Términos y Condiciones" />

    <div class="min-h-screen bg-gray-100 py-12 px-4 sm:px-6 lg:px-8">
        <div class="max-w-4xl mx-auto bg-white p-8 shadow-sm rounded-lg space-y-6">
            <div class="flex justify-between items-center border-b pb-4">
                <h1 class="text-2xl font-bold text-gray-900">
                    {{ document ? document.title : 'Documento Legal' }}
                </h1>
                <Link href="/" class="text-sm bg-slate-900 text-white px-4 py-2 rounded hover:bg-slate-800">Volver al
                    Inicio</Link>
            </div>

            <div v-if="document" class="space-y-4">
                <!-- Visor integrado de PDF -->
                <iframe :src="`/storage/${document.file_path}`" class="w-full h-[700px] rounded border shadow-inner"
                    frameborder="0"></iframe>
            </div>

            <div v-else class="text-center py-12 text-gray-500">
                <p>No hay ningún documento legal activo registrado en este momento.</p>
            </div>
        </div>
    </div>
</template>