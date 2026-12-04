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
            precio_base: 29900,
            salas_incluidas: 1,
            rondas_incluidas: 2,
            cartones_incluidos: 30,
            precio_sala_extra: 15000,
            precio_ronda_extra: 4000,
            precio_carton_extra: 350,
            precio_dia_extra: 5000,
            precio_plan_mensual: 149900,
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
    wompiPublicKey: {
        type: String,
        default: '',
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
const PAQUETE_PENDIENTE_KEY = 'balotix_paquete_pendiente';

const formatoCOP = (valor) => {
    return new Intl.NumberFormat('es-CO', {
        style: 'currency',
        currency: 'COP',
        maximumFractionDigits: 0,
    }).format(valor || 0);
};

const loadWompiWidget = () => new Promise((resolve, reject) => {
    if (window.WidgetCheckout) return resolve();

    const existing = document.querySelector('script[src="https://checkout.wompi.co/widget.js"]');
    if (existing) {
        existing.addEventListener('load', resolve, { once: true });
        existing.addEventListener('error', reject, { once: true });
        return;
    }

    const script = document.createElement('script');
    script.src = 'https://checkout.wompi.co/widget.js';
    script.onload = resolve;
    script.onerror = reject;
    document.head.appendChild(script);
});

const abrirWidgetConPayload = async (wompiData) => {
    const publicKey = wompiData.public_key || props.wompiPublicKey;
    if (!publicKey || !wompiData.signature_integrity || !wompiData.reference || !wompiData.amount_in_cents) {
        throw new Error('Datos de Wompi incompletos');
    }

    await loadWompiWidget();

    const checkout = new window.WidgetCheckout({
        currency: wompiData.currency || 'COP',
        amountInCents: wompiData.amount_in_cents,
        reference: wompiData.reference,
        publicKey,
        signature: { integrity: wompiData.signature_integrity },
        redirectUrl: wompiData.redirect_url || `${window.location.origin}/dashboard`,
    });

    checkout.open((result) => {
        const transaction = result?.transaction;
        if (transaction?.status === 'APPROVED') {
            Swal.fire('¡Pago Aprobado!', 'Estamos activando tu sala y cupo en Balotix.', 'success');
            router.reload({ only: ['salasOrganizador', 'planActivo', 'statsSuperAdmin'] });
        } else if (transaction?.status && ['DECLINED', 'ERROR', 'VOIDED'].includes(transaction.status)) {
            Swal.fire('Pago no completado', `Estado de Wompi: ${transaction.status}. Puedes reintentar desde tus salas.`, 'warning');
            router.reload({ only: ['salasOrganizador', 'planActivo'] });
        }
    });
};

const iniciarPagoPaquete = async (paquete) => {
    if (procesandoPago.value || !paquete) return;
    procesandoPago.value = true;

    try {
        // Endpoint de backend que crea la sala/orden en estado pending_payment y firma en Wompi
        const { data } = await axios.post('/dashboard/wompi/iniciar-paquete', paquete);
        await abrirWidgetConPayload(data);
    } catch (err) {
        const msg = err?.response?.data?.message || 'No se pudo iniciar el checkout de Wompi para el paquete seleccionado.';
        Swal.fire('Atención', msg, 'error');
    } finally {
        procesandoPago.value = false;
    }
};

const pagarSalaPendiente = async (salaId) => {
    if (procesandoPago.value) return;
    procesandoPago.value = true;

    try {
        const { data } = await axios.get(`/dashboard/wompi/sala/${salaId}`);
        await abrirWidgetConPayload(data);
    } catch (err) {
        const msg = err?.response?.data?.message || 'No se pudo abrir Wompi para esta sala.';
        Swal.fire('Error', msg, 'error');
    } finally {
        procesandoPago.value = false;
    }
};

const manejarContinuarConfiguracion = async (paquete) => {
    mostrarConfigurador.value = false;
    await iniciarPagoPaquete(paquete);
};

onMounted(async () => {
    if (typeof window === 'undefined' || esSuperAdmin.value) return;

    try {
        const raw = window.sessionStorage.getItem(PAQUETE_PENDIENTE_KEY);
        if (!raw) return;

        // Se consume de inmediato para evitar reabrir Wompi si el usuario recarga la página
        window.sessionStorage.removeItem(PAQUETE_PENDIENTE_KEY);
        const paquete = JSON.parse(raw);

        if (paquete && paquete.modalidad !== 'demo') {
            await iniciarPagoPaquete(paquete);
        }
    } catch {
        window.sessionStorage.removeItem(PAQUETE_PENDIENTE_KEY);
    }
});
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
                                    paquete a la medida de tu evento.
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
                                {{ procesandoPago ? 'Conectando con Wompi...' : (planActivo ? 'Ampliar Cupo' :
                                'Configurar Paquete') }}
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
                            cartones
                            verificados.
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

                                <button v-if="sala.estado === 'pending_payment'" type="button"
                                    :disabled="procesandoPago" @click="pagarSalaPendiente(sala.id)"
                                    class="rounded-lg bg-amber-500 px-3 py-1.5 text-xs font-bold text-slate-950 hover:bg-amber-400 disabled:opacity-50 transition">
                                    Pagar con Wompi
                                </button>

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

        <div v-if="mostrarConfigurador"
            class="fixed inset-0 z-50 flex items-center justify-center bg-black/75 p-4 backdrop-blur-sm overflow-y-auto">
            <BingoConfiguratorModal :tarifas="tarifas" :puede-usar-demo="puedeUsarDemo"
                @continuar="manejarContinuarConfiguracion" @close="mostrarConfigurador = false" />
        </div>
    </AuthenticatedLayout>
</template>