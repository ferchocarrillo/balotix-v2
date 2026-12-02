<script setup>
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue';
import { Head, useForm } from '@inertiajs/vue3';
import { ref } from 'vue';

const props = defineProps({
    pqrs: Array,
    isAdmin: Boolean,
});

// Formulario para crear una nueva PQR
const form = useForm({
    subject: '',
    type: 'Sugerencia',
    description: '',
});

const submitPqr = () => {
    form.post(route('pqr.store'), {
        preserveScroll: true,
        onSuccess: () => form.reset(),
    });
};

// Formulario de respuesta para administradores
const responseForm = useForm({
    status: 'pendiente',
    admin_response: '',
});

const activePqr = ref(null);

const openResponseModal = (pqr) => {
    activePqr.value = pqr;
    responseForm.status = pqr.status;
    responseForm.admin_response = pqr.admin_response || '';
};

const updatePqr = (id) => {
    responseForm.patch(route('pqr.update', id), {
        preserveScroll: true,
        onSuccess: () => activePqr.value = null,
    });
};
</script>

<template>

    <Head title="Soporte y PQRS" />

    <AuthenticatedLayout>
        <template #header>
            <h2 class="font-semibold text-xl text-gray-800 leading-tight">
                💬 Centro de Soporte, Peticiones y PQRS
            </h2>
        </template>

        <div class="py-12 space-y-8 max-w-7xl mx-auto sm:px-6 lg:px-8">

            <!-- Formulario para crear un ticket (Visible para usuarios) -->
            <div class="bg-white p-6 shadow-sm sm:rounded-lg">
                <h3 class="text-lg font-medium text-gray-900 mb-4">Crear Nueva Solicitud o Reporte</h3>

                <form @submit.prevent="submitPqr" class="space-y-4 max-w-2xl">
                    <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                        <div>
                            <label class="block font-medium text-sm text-gray-700">Asunto</label>
                            <input type="text" v-model="form.subject"
                                class="mt-1 block w-full border-gray-300 rounded-md shadow-sm" required />
                        </div>
                        <div>
                            <label class="block font-medium text-sm text-gray-700">Tipo de Solicitud</label>
                            <select v-model="form.type" class="mt-1 block w-full border-gray-300 rounded-md shadow-sm">
                                <option value="Petición">Petición</option>
                                <option value="Queja">Queja</option>
                                <option value="Reclamo">Reclamo</option>
                                <option value="Sugerencia">Sugerencia</option>
                                <option value="Bug">Reporte de Error (Bug)</option>
                            </select>
                        </div>
                    </div>

                    <div>
                        <label class="block font-medium text-sm text-gray-700">Descripción Detallada</label>
                        <textarea v-model="form.description" rows="3"
                            class="mt-1 block w-full border-gray-300 rounded-md shadow-sm" required></textarea>
                    </div>

                    <button type="submit"
                        class="bg-slate-900 text-white px-4 py-2 rounded-md text-sm font-semibold hover:bg-slate-800">
                        Enviar Solicitud
                    </button>
                </form>
            </div>

            <!-- Listado de Tickets -->
            <div class="bg-white p-6 shadow-sm sm:rounded-lg">
                <h3 class="text-lg font-medium text-gray-900 mb-4">
                    {{ isAdmin ? 'Panel de Moderación de PQRS (Global)' : 'Mis Solicitudes Enviadas' }}
                </h3>

                <div class="space-y-4">
                    <div v-for="item in pqrs" :key="item.id"
                        class="border p-4 rounded-lg bg-gray-50 flex flex-col gap-3">
                        <div class="flex justify-between items-start">
                            <div>
                                <span
                                    class="px-2 py-0.5 rounded text-xs font-bold uppercase bg-indigo-100 text-indigo-800">
                                    {{ item.type }}
                                </span>
                                <h4 class="font-bold text-base text-gray-900 mt-1">{{ item.subject }}</h4>
                                <p v-if="isAdmin" class="text-xs text-gray-500">Enviado por: {{ item.user?.name }} ({{
                                    item.user?.email }})</p>
                            </div>
                            <span class="px-2.5 py-1 rounded-full text-xs font-semibold" :class="{
                                'bg-yellow-100 text-yellow-800': item.status === 'pendiente',
                                'bg-blue-100 text-blue-800': item.status === 'en_revision',
                                'bg-green-100 text-green-800': item.status === 'resuelto',
                                'bg-gray-200 text-gray-700': item.status === 'cerrado'
                            }">
                                {{ item.status.replace('_', ' ') }}
                            </span>
                        </div>

                        <p class="text-sm text-gray-700 bg-white p-3 rounded border">{{ item.description }}</p>

                        <!-- Respuesta del Admin -->
                        <div v-if="item.admin_response"
                            class="bg-indigo-50/50 p-3 rounded border border-indigo-100 text-sm">
                            <span class="font-semibold text-indigo-900">Respuesta del Soporte:</span>
                            <p class="text-indigo-800 mt-1">{{ item.admin_response }}</p>
                        </div>

                        <!-- Botón para moderar (Solo Admin) -->
                        <div v-if="isAdmin" class="flex justify-end pt-2">
                            <button @click="openResponseModal(item)"
                                class="text-xs bg-slate-900 text-white px-3 py-1.5 rounded hover:bg-slate-800">
                                Gestionar / Responder
                            </button>
                        </div>
                    </div>

                    <p v-if="pqrs.length === 0" class="text-gray-500 text-sm">No hay registros de PQRS disponibles.</p>
                </div>
            </div>

            <!-- Modal de Respuesta Admin -->
            <div v-if="activePqr" class="fixed inset-0 bg-black/50 flex items-center justify-center z-50 p-4">
                <div class="bg-white p-6 rounded-lg max-w-lg w-full space-y-4">
                    <h3 class="font-bold text-lg">Responder PQRS: {{ activePqr.subject }}</h3>

                    <div>
                        <label class="block text-sm font-medium text-gray-700">Estado</label>
                        <select v-model="responseForm.status"
                            class="mt-1 block w-full border-gray-300 rounded-md shadow-sm text-sm">
                            <option value="pendiente">Pendiente</option>
                            <option value="en_revision">En Revisión</option>
                            <option value="resuelto">Resuelto</option>
                            <option value="cerrado">Cerrado</option>
                        </select>
                    </div>

                    <div>
                        <label class="block text-sm font-medium text-gray-700">Respuesta al Usuario</label>
                        <textarea v-model="responseForm.admin_response" rows="4"
                            class="mt-1 block w-full border-gray-300 rounded-md shadow-sm text-sm"></textarea>
                    </div>

                    <div class="flex justify-end gap-2 pt-2">
                        <button @click="activePqr = null"
                            class="px-4 py-2 bg-gray-200 text-gray-700 rounded text-sm">Cancelar</button>
                        <button @click="updatePqr(activePqr.id)"
                            class="px-4 py-2 bg-slate-900 text-white rounded text-sm font-semibold">Guardar
                            Respuesta</button>
                    </div>
                </div>
            </div>

        </div>
    </AuthenticatedLayout>
</template>