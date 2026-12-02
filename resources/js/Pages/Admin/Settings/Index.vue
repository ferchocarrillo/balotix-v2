<script setup>
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue';
import { Head, useForm } from '@inertiajs/vue3';

// Recibimos los settings que nos pasa el controlador de Laravel
const props = defineProps({
    settings: Object
});

// Inicializamos el formulario de Inertia con los valores actuales
const form = useForm({
    site_name: props.settings.site_name || '',
    colors: {
        primary: props.settings.colors?.primary || '#D99A24',
        secondary: props.settings.colors?.secondary || '#172A3D',
    },
    modules_status: {
        pqr: props.settings.modules_status?.pqr ?? true,
        legal: props.settings.modules_status?.legal ?? true,
    }
});

// Función para enviar los cambios al backend
const submit = () => {
    form.post(route('admin.settings.update'), {
        preserveScroll: true,
    });
};
</script>

<template>

    <Head title="Panel de Configuración General" />

    <AuthenticatedLayout>
        <template #header>
            <h2 class="font-semibold text-xl text-gray-800 leading-tight">
                ⚙️ Motor Transversal: Configuración del Sistema y Módulos
            </h2>
        </template>

        <div class="py-12">
            <div class="max-w-7xl mx-auto sm:px-6 lg:px-8">
                <div class="bg-white overflow-hidden shadow-sm sm:rounded-lg p-6 text-gray-900">

                    <form @submit.prevent="submit" class="space-y-6">

                        <!-- Sección 1: Información General -->
                        <div class="border-b pb-4">
                            <h3 class="text-lg font-medium text-gray-900">Identidad del Proyecto</h3>
                            <p class="text-sm text-gray-500">Define el nombre global que heredará la plataforma.</p>

                            <div class="mt-4 max-w-xl">
                                <label class="block font-medium text-sm text-gray-700">Nombre del Sitio /
                                    Proyecto</label>
                                <input type="text" v-model="form.site_name"
                                    class="mt-1 block w-full border-gray-300 focus:border-indigo-500 focus:ring-indigo-500 rounded-md shadow-sm"
                                    required />
                                <div v-if="form.errors.site_name" class="text-red-600 text-sm mt-1">{{
                                    form.errors.site_name }}
                                </div>
                            </div>
                        </div>

                        <!-- Sección 2: Paleta de Colores Corporativos -->
                        <div class="border-b pb-4">
                            <h3 class="text-lg font-medium text-gray-900">Estilos y Colores Corporativos</h3>
                            <p class="text-sm text-gray-500">Personaliza los tonos principales del motor.</p>

                            <div class="mt-4 flex gap-6">
                                <div>
                                    <label class="block font-medium text-sm text-gray-700">Color Primario</label>
                                    <div class="flex items-center gap-2 mt-1">
                                        <input type="color" v-model="form.colors.primary"
                                            class="h-10 w-10 rounded border cursor-pointer" />
                                        <input type="text" v-model="form.colors.primary"
                                            class="border-gray-300 rounded-md shadow-sm text-sm w-28" />
                                    </div>
                                </div>
                                <div>
                                    <label class="block font-medium text-sm text-gray-700">Color Secundario</label>
                                    <div class="flex items-center gap-2 mt-1">
                                        <input type="color" v-model="form.colors.secondary"
                                            class="h-10 w-10 rounded border cursor-pointer" />
                                        <input type="text" v-model="form.colors.secondary"
                                            class="border-gray-300 rounded-md shadow-sm text-sm w-28" />
                                    </div>
                                </div>
                            </div>
                        </div>

                        <!-- Sección 3: Interruptores de Módulos Transversales -->
                        <div class="border-b pb-4">
                            <h3 class="text-lg font-medium text-gray-900">Control de Módulos (Habilitar / Deshabilitar)
                            </h3>
                            <p class="text-sm text-gray-500">Activa o desactiva componentes globales de forma dinámica.
                            </p>

                            <div class="mt-4 space-y-3 max-w-xl">

                                <label class="flex items-center justify-between p-3 bg-gray-50 rounded-lg border">
                                    <span class="font-medium text-gray-700">Módulo PQRS (Sugerencias, Quejas y
                                        Errores)</span>
                                    <input type="checkbox" v-model="form.modules_status.pqr"
                                        class="rounded border-gray-300 text-indigo-600 shadow-sm focus:ring-indigo-500 h-5 w-5" />
                                </label>

                                <label class="flex items-center justify-between p-3 bg-gray-50 rounded-lg border">
                                    <span class="font-medium text-gray-700">Módulo Legal (Términos y Privacidad)</span>
                                    <input type="checkbox" v-model="form.modules_status.legal"
                                        class="rounded border-gray-300 text-indigo-600 shadow-sm focus:ring-indigo-500 h-5 w-5" />
                                </label>
                            </div>
                        </div>

                        <!-- Botón de Guardar -->
                        <div class="flex items-center gap-4">
                            <button type="submit" :disabled="form.processing"
                                class="inline-flex items-center px-4 py-2 bg-gray-800 border border-transparent rounded-md font-semibold text-xs text-white uppercase tracking-widest hover:bg-gray-700 focus:bg-gray-700 active:bg-gray-900 focus:outline-none focus:ring-2 focus:ring-indigo-500 focus:ring-offset-2 transition ease-in-out duration-150">
                                Guardar Cambios
                            </button>

                            <span v-if="form.recentlySuccessful" class="text-sm text-green-600 font-medium">
                                ¡Guardado con éxito!
                            </span>
                        </div>

                    </form>

                </div>
            </div>
        </div>
    </AuthenticatedLayout>
</template>