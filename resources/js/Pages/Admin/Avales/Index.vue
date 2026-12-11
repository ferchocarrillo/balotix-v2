<script setup>
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue';
import { Head, router } from '@inertiajs/vue3';
import { ref } from 'vue';

const props = defineProps({
    solicitudes: {
        type: Array,
        default: () => [],
    },
    counts: {
        type: Object,
        default: () => ({
            todos: 0,
            pendiente_revision: 0,
            verificando_contacto: 0,
            aprobado_comercial: 0,
            rechazado: 0,
        }),
    },
    filters: {
        type: Object,
        default: () => ({
            status: 'todos',
            search: '',
        }),
    },
});

const statusFilter = ref(props.filters.status || 'todos');
const searchQuery = ref(props.filters.search || '');
const processingId = ref(null);

const applyFilters = (nextStatus = statusFilter.value) => {
    statusFilter.value = nextStatus;
    router.get(
        route('admin.avales.index'),
        {
            status: nextStatus === 'todos' ? undefined : nextStatus,
            search: searchQuery.value.trim() || undefined,
        },
        {
            preserveState: true,
            preserveScroll: true,
            replace: true,
        }
    );
};

const approveRequest = (solicitud) => {
    if (!confirm(`¿Aprobar el aval comercial de ${solicitud.commercial_full_name || solicitud.name}?`)) {
        return;
    }
    processingId.value = solicitud.id;
    router.post(
        route('admin.avales.approve', solicitud.id),
        {},
        {
            preserveScroll: true,
            onFinish: () => {
                processingId.value = null;
            },
        }
    );
};

const rejectRequest = (solicitud) => {
    if (!confirm(`¿Rechazar la solicitud de aval de ${solicitud.commercial_full_name || solicitud.name}?`)) {
        return;
    }
    processingId.value = solicitud.id;
    router.post(
        route('admin.avales.reject', solicitud.id),
        {},
        {
            preserveScroll: true,
            onFinish: () => {
                processingId.value = null;
            },
        }
    );
};

const badgeClass = (status) => {
    switch (status) {
        case 'aprobado_comercial':
            return 'bg-emerald-100 text-emerald-800 border-emerald-200';
        case 'rechazado':
            return 'bg-rose-100 text-rose-800 border-rose-200';
        case 'pendiente_revision':
            return 'bg-amber-100 text-amber-800 border-amber-200';
        case 'verificando_contacto':
            return 'bg-sky-100 text-sky-800 border-sky-200';
        default:
            return 'bg-slate-100 text-slate-700 border-slate-200';
    }
};

const statusLabel = (status) => {
    switch (status) {
        case 'aprobado_comercial':
            return 'Aprobado';
        case 'rechazado':
            return 'Rechazado';
        case 'pendiente_revision':
            return 'Pendiente revisión';
        case 'verificando_contacto':
            return 'Verificando contacto';
        default:
            return status || 'Sin estado';
    }
};
</script>

<template>

    <Head title="Solicitudes de Aval Comercial" />

    <AuthenticatedLayout>
        <template #header>
            <h2 class="font-semibold text-xl text-white leading-tight">
                🛡️ Solicitudes de Aval Comercial
            </h2>
        </template>

        <div class="py-8 space-y-6 max-w-7xl mx-auto sm:px-6 lg:px-8">
            <div class="bg-white p-6 shadow-sm sm:rounded-lg space-y-4">
                <div class="flex flex-wrap gap-2">
                    <button type="button" @click="applyFilters('todos')" :class="[
                        'px-3 py-1.5 rounded-md text-sm font-medium border',
                        statusFilter === 'todos'
                            ? 'bg-slate-900 text-white border-slate-900'
                            : 'bg-white text-slate-700 border-slate-300 hover:bg-slate-50'
                    ]">
                        Todos ({{ counts.todos }})
                    </button>
                    <button type="button" @click="applyFilters('pendiente_revision')" :class="[
                        'px-3 py-1.5 rounded-md text-sm font-medium border',
                        statusFilter === 'pendiente_revision'
                            ? 'bg-amber-600 text-white border-amber-600'
                            : 'bg-white text-slate-700 border-slate-300 hover:bg-slate-50'
                    ]">
                        Pendiente revisión ({{ counts.pendiente_revision }})
                    </button>
                    <button type="button" @click="applyFilters('verificando_contacto')" :class="[
                        'px-3 py-1.5 rounded-md text-sm font-medium border',
                        statusFilter === 'verificando_contacto'
                            ? 'bg-sky-600 text-white border-sky-600'
                            : 'bg-white text-slate-700 border-slate-300 hover:bg-slate-50'
                    ]">
                        Verificando contacto ({{ counts.verificando_contacto }})
                    </button>
                    <button type="button" @click="applyFilters('aprobado_comercial')" :class="[
                        'px-3 py-1.5 rounded-md text-sm font-medium border',
                        statusFilter === 'aprobado_comercial'
                            ? 'bg-emerald-600 text-white border-emerald-600'
                            : 'bg-white text-slate-700 border-slate-300 hover:bg-slate-50'
                    ]">
                        Aprobados ({{ counts.aprobado_comercial }})
                    </button>
                    <button type="button" @click="applyFilters('rechazado')" :class="[
                        'px-3 py-1.5 rounded-md text-sm font-medium border',
                        statusFilter === 'rechazado'
                            ? 'bg-rose-600 text-white border-rose-600'
                            : 'bg-white text-slate-700 border-slate-300 hover:bg-slate-50'
                    ]">
                        Rechazados ({{ counts.rechazado }})
                    </button>
                </div>

                <form @submit.prevent="applyFilters(statusFilter)" class="flex gap-2">
                    <input v-model="searchQuery" type="text"
                        placeholder="Buscar por nombre, cédula, correo, WhatsApp o ciudad..."
                        class="w-full rounded-md border-slate-300 shadow-sm focus:border-indigo-500 focus:ring-indigo-500 text-sm" />
                    <button type="submit"
                        class="px-4 py-2 bg-indigo-600 text-white text-sm font-medium rounded-md hover:bg-indigo-700">
                        Buscar
                    </button>
                </form>
            </div>

            <div class="bg-white shadow-sm sm:rounded-lg overflow-hidden">
                <div class="overflow-x-auto">
                    <table class="min-w-full divide-y divide-slate-200 text-sm">
                        <thead class="bg-slate-50 text-slate-600 uppercase text-xs">
                            <tr>
                                <th class="px-4 py-3 text-left">Solicitante</th>
                                <th class="px-4 py-3 text-left">Documento / Ubicación</th>
                                <th class="px-4 py-3 text-left">Contacto & OTP</th>
                                <th class="px-4 py-3 text-left">Canal / Frecuencia</th>
                                <th class="px-4 py-3 text-left">Soporte</th>
                                <th class="px-4 py-3 text-left">Estado</th>
                                <th class="px-4 py-3 text-right">Acciones</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-200">
                            <tr v-for="item in solicitudes" :key="item.id" class="hover:bg-slate-50/70">
                                <td class="px-4 py-3">
                                    <div class="font-semibold text-slate-900">
                                        {{ item.commercial_full_name || item.name }}
                                    </div>
                                    <div class="text-xs text-slate-500">
                                        Usuario #{{ item.id }} · {{ item.email }}
                                    </div>
                                </td>
                                <td class="px-4 py-3">
                                    <div class="text-slate-800">{{ item.commercial_document_number || '—' }}</div>
                                    <div class="text-xs text-slate-500">{{ item.commercial_location || '—' }}</div>
                                </td>
                                <td class="px-4 py-3 space-y-1">
                                    <div class="text-xs text-slate-700">
                                        ✉️ {{ item.commercial_contact_email || '—' }}
                                        <span
                                            :class="item.commercial_email_verified_at ? 'text-emerald-700 font-semibold' : 'text-slate-400'">
                                            ({{ item.commercial_email_verified_at ? 'OTP OK' : 'Sin OTP' }})
                                        </span>
                                    </div>
                                    <div class="text-xs text-slate-700">
                                        📱 {{ item.commercial_contact_whatsapp || '—' }}
                                        <span
                                            :class="item.commercial_whatsapp_verified_at ? 'text-emerald-700 font-semibold' : 'text-slate-400'">
                                            ({{ item.commercial_whatsapp_verified_at ? 'OTP OK' : 'Sin OTP' }})
                                        </span>
                                    </div>
                                </td>
                                <td class="px-4 py-3 text-xs text-slate-700">
                                    <div>{{ item.commercial_channel || '—' }}</div>
                                    <div class="text-slate-500">{{ item.commercial_frequency || '—' }}</div>
                                </td>
                                <td class="px-4 py-3">
                                    <a v-if="item.has_document" :href="route('admin.avales.documento', item.id)"
                                        target="_blank" class="text-indigo-600 hover:underline text-xs font-medium">
                                        Ver cédula
                                    </a>
                                    <span v-else class="text-xs text-slate-400">Sin archivo</span>
                                </td>
                                <td class="px-4 py-3">
                                    <span
                                        :class="['inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-medium border', badgeClass(item.commercial_approval_status)]">
                                        {{ statusLabel(item.commercial_approval_status) }}
                                    </span>
                                </td>
                                <td class="px-4 py-3 text-right space-x-2 whitespace-nowrap">
                                    <button type="button"
                                        :disabled="processingId === item.id || item.commercial_approval_status === 'aprobado_comercial'"
                                        @click="approveRequest(item)"
                                        class="px-3 py-1.5 rounded-md text-xs font-medium bg-emerald-600 text-white hover:bg-emerald-700 disabled:opacity-40">
                                        Aprobar
                                    </button>
                                    <button type="button"
                                        :disabled="processingId === item.id || item.commercial_approval_status === 'rechazado'"
                                        @click="rejectRequest(item)"
                                        class="px-3 py-1.5 rounded-md text-xs font-medium bg-rose-600 text-white hover:bg-rose-700 disabled:opacity-40">
                                        Rechazar
                                    </button>
                                </td>
                            </tr>
                            <tr v-if="solicitudes.length === 0">
                                <td colspan="7" class="px-4 py-8 text-center text-slate-500">
                                    No hay solicitudes de aval que coincidan con el filtro actual.
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </AuthenticatedLayout>
</template>