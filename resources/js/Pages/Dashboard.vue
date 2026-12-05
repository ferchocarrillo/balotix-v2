<script setup>
import { ref, computed, onMounted } from 'vue';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue';
import BingoConfiguratorModal from '@/Components/BingoConfiguratorModal.vue';
import { Head, Link, router, usePage } from '@inertiajs/vue3';
import axios from 'axios';
import Swal from 'sweetalert2';

const props = defineProps({
    tarifas: {
        type: Object,
        default: () => ({
            precio_base: 10000,
            salas_incluidas: 1,
            rondas_incluidas: 1,
            cartones_incluidos: 10,
            max_cartones_escala: 5000,
            precio_sala_extra: 15000,
            precio_ronda_extra: 4000,
            precio_bloque_cartones: 10000,
            precio_dia_extra: 5000,
            precio_plan_mensual: 150000,
            pesos_por_punto: 100,
        }),
    },
    puedeUsarDemo: {
        type: Boolean,
        default: true,
    },
    statsSuperAdmin: {
        type: Object,
        default: () => ({
            ingresos_mes: 0,
            organizadores_activos: 0,
            salas_en_vivo: 0,
            pqrs_pendientes: 0,
            ultimas_suscripciones: [],
        }),
    },
    planActivo: {
        type: Object,
        default: null,
    },
    salasOrganizador: {
        type: Array,
        default: () => [],
    },
    canalesRecaudo: {
        type: Object,
        default: () => ({
            titular: 'Titular de la Cuenta',
            davivienda: {
                tipo: 'Cuenta de Ahorros',
                numero: '4884 4140 9684',
            },
            nequi: {
                numero: '3187200092',
            },
            daviplata: {
                numero: '3112819811',
            },
            bre_b: {
                llave: '3112819811',
            },
        }),
    },
});

const page = usePage();
const user = computed(() => page.props.auth?.user || {});

const esSuperAdmin = computed(() => {
    const roles = user.value.roles || page.props.auth?.roles || [];
    if (Array.isArray(roles)) {
        return roles.some((r) => (typeof r === 'string' ? r === 'super-admin' : r.name === 'super-admin'));
    }
    return Boolean(user.value.is_super_admin);
});

const mostrarConfigurador = ref(false);
const procesandoPago = ref(false);
const ordenRecaudoActiva = ref(null);
const PAQUETE_PENDIENTE_KEY = 'balotix_paquete_pendiente';

const formatoCOP = (valor) => {
    return new Intl.NumberFormat('es-CO', {
        style: 'currency',
        currency: 'COP',
        maximumFractionDigits: 0,
    }).format(valor || 0);
};

const copiarTexto = async (texto, etiqueta = 'Dato') => {
    if (!texto) return;
    try {
        await navigator.clipboard.writeText(String(texto));
        Swal.fire({
            toast: true,
            position: 'top-end',
            icon: 'success',
            title: `${etiqueta} copiado`,
            showConfirmButton: false,
            timer: 1600,
        });
    } catch {
        Swal.fire('Dato de recaudo', String(texto), 'info');
    }
};

const solicitarOrdenManual = async (paquete) => {
    if (procesandoPago.value || !paquete) return;
    procesandoPago.value = true;

    try {
        const { data } = await axios.post('/dashboard/paquetes/solicitar-manual', paquete);
        ordenRecaudoActiva.value = data.orden;
        router.reload({ only: ['salasOrganizador', 'planActivo', 'statsSuperAdmin'] });
    } catch (err) {
        const msg = err?.response?.data?.message || 'No se pudo generar la orden de recaudo directo.';
        Swal.fire('Atención', msg, 'error');
    } finally {
        procesandoPago.value = false;
    }
};

const verInstruccionesSalaPendiente = async (salaId) => {
    if (procesandoPago.value) return;
    procesandoPago.value = true;

    try {
        const { data } = await axios.get(`/dashboard/ordenes/sala/${salaId}`);
        ordenRecaudoActiva.value = data.orden;
    } catch (err) {
        const msg = err?.response?.data?.message || 'No se pudieron consultar los datos de pago de esta sala.';
        Swal.fire('Error', msg, 'error');
    } finally {
        procesandoPago.value = false;
    }
};

const manejarContinuarConfiguracion = async (paquete) => {
    mostrarConfigurador.value = false;
    await solicitarOrdenManual(paquete);
};

onMounted(async () => {
    if (typeof window === 'undefined' || esSuperAdmin.value) return;

    try {
        const raw = window.sessionStorage.getItem(PAQUETE_PENDIENTE_KEY);
        if (!raw) return;

        window.sessionStorage.removeItem(PAQUETE_PENDIENTE_KEY);
        const paquete = JSON.parse(raw);

        if (paquete && paquete.modalidad !== 'demo') {
            await solicitarOrdenManual(paquete);
        }
    } catch {
        window.sessionStorage.removeItem(PAQUETE_PENDIENTE_KEY);
    }
});

const eliminandoSalaId = ref(null);

const eliminarSalaPendiente = async (sala) => {
    if (!sala || sala.estado !== 'pending_payment' || eliminandoSalaId.value) return;

    const confirmacion = await Swal.fire({
        title: '¿Eliminar sala pendiente de pago?',
        html: `Se eliminará la sala <strong>${sala.nombre}</strong> (<code>${sala.codigo}</code>) y su orden de recaudo pendiente. Esta acción no se puede deshacer.`,
        icon: 'warning',
        showCancelButton: true,
        confirmButtonColor: '#e11d48',
        cancelButtonColor: '#334155',
        confirmButtonText: 'Sí, eliminar sala',
        cancelButtonText: 'Cancelar',
        background: '#0B101D',
        color: '#f1f5f9',
    });

    if (!confirmacion.isConfirmed) return;

    eliminandoSalaId.value = sala.id;
    try {
        await axios.delete(`/dashboard/ordenes/sala/${sala.id}`);

        if (ordenRecaudoActiva.value?.room_id === sala.id) {
            ordenRecaudoActiva.value = null;
        }

        Swal.fire({
            toast: true,
            position: 'top-end',
            icon: 'success',
            title: 'Sala pendiente eliminada',
            showConfirmButton: false,
            timer: 1800,
        });

        router.reload({ only: ['salasOrganizador', 'planActivo', 'statsSuperAdmin'] });
    } catch (err) {
        const msg = err?.response?.data?.message || 'No se pudo eliminar la sala pendiente de pago.';
        Swal.fire('Atención', msg, 'error');
    } finally {
        eliminandoSalaId.value = null;
    }
};

</script>

<template>

    <Head :title="esSuperAdmin ? 'Consola Administrativa — Balotix 2.0' : 'Mi Panel de Eventos — Balotix 2.0'" />

    <AuthenticatedLayout>
        <template #header>
            <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3">
                <div class="flex items-center gap-3">
                    <h2 class="text-xl font-extrabold tracking-tight text-white">
                        {{ esSuperAdmin ? 'Consola de Administración General' : 'Centro de Operaciones de Bingo' }}
                    </h2>
                    <span
                        :class="esSuperAdmin
                            ? 'bg-amber-500/15 text-amber-300 border-amber-500/40 shadow-[0_0_12px_rgba(245,158,11,0.2)]'
                            : 'bg-blue-500/15 text-blue-300 border-blue-500/40 shadow-[0_0_12px_rgba(59,130,246,0.25)]'"
                        class="rounded-full border px-2.5 py-0.5 text-[11px] font-bold uppercase tracking-wider">
                        {{ esSuperAdmin ? 'Super Admin' : 'Organizador' }}
                    </span>
                </div>

                <div class="flex items-center gap-2.5">
                    <button v-if="!esSuperAdmin" type="button" @click="mostrarConfigurador = true"
                        class="rounded-xl bg-gradient-to-r from-blue-600 to-indigo-600 px-4 py-2 text-xs sm:text-sm font-bold text-white shadow-[0_0_20px_rgba(59,130,246,0.4)] hover:from-blue-500 hover:to-indigo-500 transition">
                        + Adquirir Paquete / Demo
                    </button>

                    <Link v-if="esSuperAdmin" href="/admin/users"
                        class="rounded-xl bg-gradient-to-r from-blue-600 to-indigo-600 px-4 py-2 text-xs sm:text-sm font-bold text-white hover:from-blue-500 hover:to-indigo-500 transition shadow-[0_0_20px_rgba(59,130,246,0.4)]">
                        + Nuevo Organizador
                    </Link>
                </div>
            </div>
        </template>

        <div class="py-8 px-4 sm:px-6 lg:px-8 mx-auto max-w-7xl space-y-8 text-slate-100">
            <!-- VISTA 1: SUPER ADMIN -->
            <template v-if="esSuperAdmin">
                <div class="grid grid-cols-1 gap-5 sm:grid-cols-2 lg:grid-cols-4">
                    <div
                        class="rounded-2xl border border-blue-500/35 bg-[#0B101D]/95 p-5 backdrop-blur-xl ring-1 ring-inset ring-blue-400/15 shadow-[0_0_28px_-6px_rgba(59,130,246,0.28)]">
                        <div class="text-xs font-semibold text-blue-200/80">Ingresos del Mes (COP)</div>
                        <div class="mt-2 text-2xl font-extrabold text-emerald-400">
                            {{ formatoCOP(statsSuperAdmin.ingresos_mes) }}
                        </div>
                        <div class="mt-1.5 text-[11px] text-slate-400">Paquetes por evento y planes mensuales</div>
                    </div>

                    <div
                        class="rounded-2xl border border-blue-500/35 bg-[#0B101D]/95 p-5 backdrop-blur-xl ring-1 ring-inset ring-blue-400/15 shadow-[0_0_28px_-6px_rgba(59,130,246,0.28)]">
                        <div class="text-xs font-semibold text-blue-200/80">Organizadores Habilitados</div>
                        <div class="mt-2 text-2xl font-extrabold text-white">
                            {{ statsSuperAdmin.organizadores_activos }}
                        </div>
                        <div class="mt-1.5 text-[11px] text-slate-400">Cuentas B2B creadas en plataforma</div>
                    </div>

                    <div
                        class="rounded-2xl border border-blue-500/35 bg-[#0B101D]/95 p-5 backdrop-blur-xl ring-1 ring-inset ring-blue-400/15 shadow-[0_0_28px_-6px_rgba(59,130,246,0.28)]">
                        <div class="text-xs font-semibold text-blue-200/80">Salas en Vivo Ahora</div>
                        <div class="mt-2 flex items-center gap-2 text-2xl font-extrabold text-blue-400">
                            <span>{{ statsSuperAdmin.salas_en_vivo }}</span>
                            <span v-if="statsSuperAdmin.salas_en_vivo > 0"
                                class="h-2.5 w-2.5 rounded-full bg-emerald-400 animate-ping" />
                        </div>
                        <div class="mt-1.5 text-[11px] text-slate-400">Sorteos activos en tiempo real</div>
                    </div>

                    <div
                        class="rounded-2xl border border-blue-500/35 bg-[#0B101D]/95 p-5 backdrop-blur-xl ring-1 ring-inset ring-blue-400/15 shadow-[0_0_28px_-6px_rgba(59,130,246,0.28)]">
                        <div class="text-xs font-semibold text-blue-200/80">PQRS Pendientes</div>
                        <div class="mt-2 text-2xl font-extrabold text-amber-300">
                            {{ statsSuperAdmin.pqrs_pendientes }}
                        </div>
                        <div class="mt-1.5 text-[11px] text-slate-400">Tickets de soporte por responder</div>
                    </div>
                </div>

                <div>
                    <h3 class="text-xs font-bold uppercase tracking-wider text-blue-300/90 mb-3.5">
                        Módulos de Administración Transversal
                    </h3>
                    <div class="grid grid-cols-1 gap-5 sm:grid-cols-2 lg:grid-cols-4">
                        <Link href="/admin/users"
                            class="group rounded-2xl border border-blue-500/30 bg-[#0B101D]/95 p-5 backdrop-blur-xl ring-1 ring-inset ring-blue-400/10 shadow-[0_0_25px_-8px_rgba(59,130,246,0.25)] hover:border-blue-400/80 hover:shadow-[0_0_30px_-4px_rgba(59,130,246,0.45)] transition-all duration-200">
                            <div class="text-base font-bold text-white group-hover:text-blue-300 transition">
                                Organizadores y Usuarios
                            </div>
                            <p class="mt-1.5 text-xs text-slate-300/90 leading-relaxed">
                                Crea cuentas B2B, asigna accesos y controla estados activos.
                            </p>
                        </Link>

                        <Link href="/admin/roles"
                            class="group rounded-2xl border border-blue-500/30 bg-[#0B101D]/95 p-5 backdrop-blur-xl ring-1 ring-inset ring-blue-400/10 shadow-[0_0_25px_-8px_rgba(59,130,246,0.25)] hover:border-blue-400/80 hover:shadow-[0_0_30px_-4px_rgba(59,130,246,0.45)] transition-all duration-200">
                            <div class="text-base font-bold text-white group-hover:text-blue-300 transition">
                                Roles y Permisos
                            </div>
                            <p class="mt-1.5 text-xs text-slate-300/90 leading-relaxed">
                                Gestiona permisos de Super Admin, Organizador y Auditores.
                            </p>
                        </Link>

                        <Link href="/admin/settings"
                            class="group rounded-2xl border border-blue-500/30 bg-[#0B101D]/95 p-5 backdrop-blur-xl ring-1 ring-inset ring-blue-400/10 shadow-[0_0_25px_-8px_rgba(59,130,246,0.25)] hover:border-blue-400/80 hover:shadow-[0_0_30px_-4px_rgba(59,130,246,0.45)] transition-all duration-200">
                            <div class="text-base font-bold text-white group-hover:text-blue-300 transition">
                                Configuración y Tarifas
                            </div>
                            <p class="mt-1.5 text-xs text-slate-300/90 leading-relaxed">
                                Ajusta precios base, cartones extra y parámetros del sistema.
                            </p>
                        </Link>

                        <Link href="/admin/legal"
                            class="group rounded-2xl border border-blue-500/30 bg-[#0B101D]/95 p-5 backdrop-blur-xl ring-1 ring-inset ring-blue-400/10 shadow-[0_0_25px_-8px_rgba(59,130,246,0.25)] hover:border-blue-400/80 hover:shadow-[0_0_30px_-4px_rgba(59,130,246,0.45)] transition-all duration-200">
                            <div class="text-base font-bold text-white group-hover:text-blue-300 transition">
                                Documentos Legales y PQRS
                            </div>
                            <p class="mt-1.5 text-xs text-slate-300/90 leading-relaxed">
                                Publica términos vigentes y atiende solicitudes de soporte.
                            </p>
                        </Link>
                    </div>
                </div>

                <div
                    class="rounded-2xl border border-blue-500/35 bg-[#0B101D]/95 p-6 backdrop-blur-xl ring-1 ring-inset ring-blue-400/15 shadow-[0_0_32px_-6px_rgba(59,130,246,0.28)]">
                    <div class="flex items-center justify-between mb-4">
                        <div>
                            <h3 class="text-base font-bold text-white">Actividad Reciente de Suscripciones y Demos</h3>
                            <p class="text-xs text-slate-400">Auditoría de paquetes activados por los organizadores</p>
                        </div>
                    </div>

                    <div v-if="statsSuperAdmin.ultimas_suscripciones.length === 0"
                        class="rounded-xl border border-dashed border-blue-500/30 bg-[#070B14]/70 py-10 px-4 text-center text-xs text-slate-300">
                        Aún no hay suscripciones o demos registradas en la base de datos. Una vez ejecutemos las
                        migraciones del módulo Bingo, aquí verás cada paquete activado en tiempo real.
                    </div>

                    <div v-else class="overflow-x-auto">
                        <table class="w-full text-left text-xs text-slate-300">
                            <thead class="border-b border-blue-500/25 text-[11px] uppercase text-blue-300">
                                <tr>
                                    <th class="py-3 px-3">Organizador</th>
                                    <th class="py-3 px-3">Modalidad</th>
                                    <th class="py-3 px-3">Capacidad</th>
                                    <th class="py-3 px-3">Valor</th>
                                    <th class="py-3 px-3">Estado</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-slate-800/80">
                                <tr v-for="sub in statsSuperAdmin.ultimas_suscripciones" :key="sub.id"
                                    class="hover:bg-blue-500/5 transition">
                                    <td class="py-3 px-3 font-semibold text-white">{{ sub.organizador }}</td>
                                    <td class="py-3 px-3 uppercase">{{ sub.modalidad }}</td>
                                    <td class="py-3 px-3">{{ sub.salas }} salas · {{ sub.cartones }} cartones</td>
                                    <td class="py-3 px-3 font-bold text-emerald-400">{{ formatoCOP(sub.total) }}</td>
                                    <td class="py-3 px-3">
                                        <span
                                            class="rounded-full border border-emerald-500/30 bg-emerald-500/15 px-2.5 py-0.5 text-[11px] text-emerald-300">
                                            {{ sub.estado }}
                                        </span>
                                    </td>
                                </tr>
                            </tbody>
                        </table>
                    </div>
                </div>
            </template>

            <!-- VISTA 2: ORGANIZADOR -->
            <template v-else>
                <div
                    class="rounded-2xl border border-blue-500/40 bg-gradient-to-r from-[#0B101D]/95 via-[#101930]/95 to-[#0B101D]/95 p-6 backdrop-blur-xl ring-1 ring-inset ring-blue-400/20 shadow-[0_0_32px_-5px_rgba(59,130,246,0.32)]">
                    <div class="flex flex-col md:flex-row md:items-center md:justify-between gap-4">
                        <div>
                            <span
                                class="inline-block rounded-full bg-blue-500/15 border border-blue-400/40 px-3 py-0.5 text-[11px] font-semibold text-blue-300 mb-2">
                                Estado de tu Cuenta
                            </span>
                            <h3 class="text-lg font-bold text-white">
                                {{ planActivo ? `Plan Activo: ${planActivo.nombre}` : 'Aún no tienes un paquete de salas activo' }}
                            </h3>
                            <p class="mt-1 text-xs sm:text-sm text-slate-300">
                                <template v-if="planActivo">
                                    Cupo disponible: <strong>{{ planActivo.salas_disponibles }} salas</strong> · Hasta
                                    <strong>{{ planActivo.cartones_max }} cartones</strong> por evento.
                                </template>
                                <template v-else>
                                    Activa tu <strong>Demo Técnica Gratuita (1 sala · 4 cartones)</strong> o arma un
                                    paquete a la medida de tu evento con recaudo directo.
                                </template>
                            </p>
                        </div>

                        <div class="flex flex-wrap items-center gap-3">
                            <button v-if="!planActivo && puedeUsarDemo" type="button"
                                @click="mostrarConfigurador = true"
                                class="rounded-xl border border-emerald-400/50 bg-emerald-500/15 px-4 py-2.5 text-xs sm:text-sm font-bold text-emerald-300 shadow-[0_0_18px_rgba(16,185,129,0.2)] hover:bg-emerald-500/25 transition">
                                Probar Demo Gratis
                            </button>

                            <button type="button" :disabled="procesandoPago" @click="mostrarConfigurador = true"
                                class="rounded-xl bg-gradient-to-r from-blue-600 to-indigo-600 px-5 py-2.5 text-xs sm:text-sm font-bold text-white hover:from-blue-500 hover:to-indigo-500 disabled:opacity-50 transition shadow-[0_0_20px_rgba(59,130,246,0.4)]">
                                {{ procesandoPago ? 'Generando orden...' : (planActivo ? 'Ampliar Cupo' : 'Configurar Paquete') }}
                            </button>
                        </div>
                    </div>
                </div>

                <div
                    class="rounded-2xl border border-blue-500/35 bg-[#0B101D]/95 p-6 backdrop-blur-xl ring-1 ring-inset ring-blue-400/15 shadow-[0_0_32px_-6px_rgba(59,130,246,0.28)]">
                    <div class="flex items-center justify-between mb-6">
                        <div>
                            <h3 class="text-base font-bold text-white">Mis Salas de Bingo</h3>
                            <p class="text-xs text-slate-400">Administra tus eventos, aprueba cartones y controla el
                                sorteo en vivo</p>
                        </div>
                    </div>

                    <div v-if="salasOrganizador.length === 0"
                        class="rounded-xl border border-dashed border-blue-500/30 bg-[#070B14]/70 py-12 px-4 text-center">
                        <p class="text-sm font-semibold text-white">No tienes salas creadas todavía</p>
                        <p class="mt-1.5 text-xs text-slate-300 max-w-md mx-auto">
                            Activa tu demo gratuita o adquiere un paquete para crear tu primera sala con código único y
                            cartones verificados.
                        </p>
                    </div>

                    <div v-else class="grid grid-cols-1 gap-5 md:grid-cols-2 lg:grid-cols-3">
                        <div v-for="sala in salasOrganizador" :key="sala.id"
                            class="flex flex-col justify-between rounded-2xl border border-blue-500/35 bg-[#0E1526]/95 p-5 ring-1 ring-inset ring-blue-400/15 shadow-[0_0_24px_-6px_rgba(59,130,246,0.3)] hover:border-blue-400/80 transition">
                            <div>
                                <div class="flex items-center justify-between">
                                    <span
                                        class="rounded-md border border-blue-400/30 bg-blue-500/15 px-2.5 py-1 font-mono text-xs font-bold text-blue-300">
                                        {{ sala.codigo }}
                                    </span>
                                    <span :class="sala.estado === 'pending_payment'
                                        ? 'text-amber-300'
                                        : 'text-emerald-400'" class="text-[11px] font-semibold uppercase">
                                        {{ sala.estado === 'pending_payment' ? 'Pendiente Pago' : sala.estado }}
                                    </span>
                                </div>
                                <h4 class="mt-3 text-base font-bold text-white">{{ sala.nombre }}</h4>
                                <p class="mt-1 text-xs text-slate-300">
                                    Cartones aprobados: {{ sala.cartones_aprobados }} / {{ sala.capacidad_cartones }}
                                </p>
                            </div>

                            <div class="mt-5 pt-4 border-t border-slate-800/80 flex items-center justify-between gap-2">
                                <span class="text-[11px] text-slate-400">Ronda {{ sala.ronda_actual }}</span>

                                <div v-if="sala.estado === 'pending_payment'" class="flex items-center gap-2">
                                    <button type="button" :disabled="procesandoPago || eliminandoSalaId === sala.id"
                                        @click="eliminarSalaPendiente(sala)"
                                        class="rounded-lg border border-rose-500/40 bg-rose-500/15 px-2.5 py-1.5 text-xs font-bold text-rose-300 hover:bg-rose-500/25 disabled:opacity-50 transition">
                                        {{ eliminandoSalaId === sala.id ? 'Eliminando...' : 'Eliminar' }}
                                    </button>

                                    <button type="button" :disabled="procesandoPago || eliminandoSalaId === sala.id"
                                        @click="verInstruccionesSalaPendiente(sala.id)"
                                        class="rounded-lg bg-amber-500 px-3 py-1.5 text-xs font-bold text-slate-950 hover:bg-amber-400 disabled:opacity-50 transition">
                                        Ver Datos de Pago
                                    </button>
                                </div>

                                <Link v-else :href="`/organizador/salas/${sala.id}`"
                                    class="rounded-lg bg-blue-600 px-3 py-1.5 text-xs font-bold text-white shadow-[0_0_14px_rgba(59,130,246,0.4)] hover:bg-blue-500 transition">
                                    Abrir Cabina →
                                </Link>
                            </div>
                        </div>
                    </div>
                </div>
            </template>
        </div>

        <!-- Modal Configurador -->
        <div v-if="mostrarConfigurador"
            class="fixed inset-0 z-50 flex items-center justify-center bg-black/75 p-4 backdrop-blur-sm overflow-y-auto">
            <BingoConfiguratorModal :tarifas="tarifas" :puede-usar-demo="puedeUsarDemo"
                @continuar="manejarContinuarConfiguracion" @close="mostrarConfigurador = false" />
        </div>

        <!-- Modal de Instrucciones de Recaudo Directo -->
        <div v-if="ordenRecaudoActiva"
            class="fixed inset-0 z-50 flex items-center justify-center bg-black/80 p-4 backdrop-blur-sm overflow-y-auto">
            <div
                class="w-full max-w-xl rounded-2xl border border-blue-500/40 bg-[#0B101D] p-6 text-slate-100 shadow-2xl space-y-5">
                <div class="flex items-start justify-between border-b border-slate-800 pb-3.5">
                    <div>
                        <span
                            class="inline-block rounded-full bg-amber-500/15 border border-amber-400/40 px-2.5 py-0.5 text-[11px] font-bold text-amber-300">
                            Orden Registrada · Pendiente de Verificación
                        </span>
                        <h3 class="mt-1.5 text-lg font-extrabold text-white">
                            Instrucciones de Recaudo Directo
                        </h3>
                        <p class="text-xs text-slate-400">
                            Realiza tu transferencia y reporta la referencia <strong class="font-mono text-blue-300">{{
                                ordenRecaudoActiva.referencia }}</strong> para activar tu sala.
                        </p>
                    </div>
                    <button type="button" @click="ordenRecaudoActiva = null"
                        class="text-slate-400 hover:text-white text-lg">✕</button>
                </div>

                <div
                    class="grid grid-cols-1 sm:grid-cols-2 gap-3 rounded-xl border border-slate-800 bg-[#070B14]/80 p-4 text-xs">
                    <div>
                        <div class="text-slate-400">Referencia de Orden</div>
                        <div class="mt-0.5 flex items-center gap-2 font-mono font-bold text-blue-300">
                            <span>{{ ordenRecaudoActiva.referencia }}</span>
                            <button type="button" @click="copiarTexto(ordenRecaudoActiva.referencia, 'Referencia')"
                                class="rounded bg-blue-500/20 px-2 py-0.5 text-[10px] text-blue-200 hover:bg-blue-500/30">
                                Copiar
                            </button>
                        </div>
                    </div>
                    <div>
                        <div class="text-slate-400">Total a Transferir</div>
                        <div class="mt-0.5 text-base font-extrabold text-emerald-400">
                            {{ formatoCOP(ordenRecaudoActiva.monto) }} COP
                        </div>
                    </div>
                    <div class="sm:col-span-2">
                        <div class="text-slate-400">Sala Vinculada</div>
                        <div class="mt-0.5 font-semibold text-white">
                            {{ ordenRecaudoActiva.sala_nombre }} ({{ ordenRecaudoActiva.sala_codigo }})
                        </div>
                    </div>
                </div>

                <div class="space-y-2.5 text-xs">
                    <div class="text-[11px] font-bold uppercase tracking-wider text-blue-300">
                        Canales de Recaudo Habilitados · Titular: {{ canalesRecaudo.titular }}
                    </div>

                    <div
                        class="flex items-center justify-between rounded-xl border border-slate-800 bg-[#0E1526] px-4 py-3">
                        <div>
                            <div class="font-bold text-white">Davivienda ({{ canalesRecaudo.davivienda.tipo }})</div>
                            <div class="font-mono text-slate-300 mt-0.5">{{ canalesRecaudo.davivienda.numero }}</div>
                        </div>
                        <button type="button"
                            @click="copiarTexto(canalesRecaudo.davivienda.numero, 'Cuenta Davivienda')"
                            class="rounded-lg bg-slate-800 px-3 py-1.5 font-semibold text-slate-200 hover:bg-slate-700">
                            Copiar
                        </button>
                    </div>

                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-2.5">
                        <div
                            class="flex items-center justify-between rounded-xl border border-slate-800 bg-[#0E1526] px-4 py-3">
                            <div>
                                <div class="font-bold text-white">Nequi</div>
                                <div class="font-mono text-slate-300 mt-0.5">{{ canalesRecaudo.nequi.numero }}</div>
                            </div>
                            <button type="button" @click="copiarTexto(canalesRecaudo.nequi.numero, 'Nequi')"
                                class="rounded-lg bg-slate-800 px-2.5 py-1 font-semibold text-slate-200 hover:bg-slate-700">
                                Copiar
                            </button>
                        </div>

                        <div
                            class="flex items-center justify-between rounded-xl border border-slate-800 bg-[#0E1526] px-4 py-3">
                            <div>
                                <div class="font-bold text-white">Daviplata</div>
                                <div class="font-mono text-slate-300 mt-0.5">{{ canalesRecaudo.daviplata.numero }}</div>
                            </div>
                            <button type="button" @click="copiarTexto(canalesRecaudo.daviplata.numero, 'Daviplata')"
                                class="rounded-lg bg-slate-800 px-2.5 py-1 font-semibold text-slate-200 hover:bg-slate-700">
                                Copiar
                            </button>
                        </div>
                    </div>

                    <div
                        class="flex items-center justify-between rounded-xl border border-blue-500/25 bg-blue-500/10 px-4 py-3">
                        <div>
                            <div class="font-bold text-blue-200">Llave Bre-B</div>
                            <div class="font-mono text-white mt-0.5">{{ canalesRecaudo.bre_b.llave }}</div>
                        </div>
                        <button type="button" @click="copiarTexto(canalesRecaudo.bre_b.llave, 'Llave Bre-B')"
                            class="rounded-lg bg-blue-600 px-3 py-1.5 font-semibold text-white hover:bg-blue-500">
                            Copiar
                        </button>
                    </div>
                </div>

                <div class="flex justify-end gap-2.5 pt-2 border-t border-slate-800">
                    <button type="button" @click="ordenRecaudoActiva = null"
                        class="rounded-xl bg-blue-600 px-5 py-2.5 text-xs font-bold text-white hover:bg-blue-500 transition">
                        Entendido, ir a mi Panel
                    </button>
                </div>
            </div>
        </div>
    </AuthenticatedLayout>
</template>