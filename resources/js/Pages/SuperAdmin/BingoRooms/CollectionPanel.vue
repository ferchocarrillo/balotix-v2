<script setup>
import { ref, computed, watch } from 'vue';
import { Head, Link, useForm, router } from '@inertiajs/vue3';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue';
import axios from 'axios';
import Swal from 'sweetalert2';

const PHONE_DIGITS_COUNT = 10;
const phoneExactDigitsRegex = new RegExp(`^\\d{${PHONE_DIGITS_COUNT}}$`);

const sanitizePhoneDigits = (value) =>
    String(value || '').replace(/\D+/g, '').slice(0, PHONE_DIGITS_COUNT);

const isValidPhoneDigits = (value) =>
    phoneExactDigitsRegex.test(String(value || '').replace(/\D+/g, ''));

const props = defineProps({
    room: Object,
    orders: Object,
    counts: {
        type: Object,
        default: () => ({ all: 0, unpaid: 0, approved: 0, rejected: 0 }),
    },
    filters: {
        type: Object,
        default: () => ({ search: '', status: 'all', payment_method: 'all' }),
    },
    isSuperAdmin: {
        type: Boolean,
        default: false,
    },
});

const isCourtesyRoom = computed(() => (props.room?.billing_type || 'paid') === 'courtesy');
const publicEntryUrl = computed(() => {
    if (typeof window === 'undefined' || !props.room?.code) return '';
    return `${window.location.origin}/sala/${props.room.code}`;
});

const copyRoomAccessLink = async () => {
    if (!publicEntryUrl.value) return;
    try {
        await navigator.clipboard.writeText(publicEntryUrl.value);
        Swal.fire({
            toast: true,
            position: 'top-end',
            icon: 'success',
            title: 'Enlace / QR de la sala copiado',
            showConfirmButton: false,
            timer: 1800,
        });
    } catch {
        Swal.fire('Enlace de acceso', publicEntryUrl.value, 'info');
    }
};

// Importación masiva por Excel / CSV
const showImportModal = ref(false);
const importFile = ref(null);
const importDefaultMethod = ref(isCourtesyRoom.value ? 'cortesia' : 'efectivo');
const importDefaultStatus = ref('approved');
const importingFile = ref(false);
const importSummary = ref(null);

const onSelectImportFile = (event) => {
    importFile.value = event?.target?.files?.[0] || null;
    importSummary.value = null;
};

const submitImportFile = async () => {
    if (!importFile.value || importingFile.value) {
        if (!importFile.value) {
            Swal.fire('Archivo requerido', 'Selecciona un archivo .xlsx, .xls o .csv.', 'warning');
        }
        return;
    }

    importingFile.value = true;
    importSummary.value = null;

    try {
        const formData = new FormData();
        formData.append('file', importFile.value);
        formData.append('default_payment_method', importDefaultMethod.value);
        formData.append('default_status', importDefaultStatus.value);

        const { data } = await axios.post(
            route('bingo-rooms.collection.import', props.room.id),
            formData,
            { headers: { 'Content-Type': 'multipart/form-data' } }
        );

        importSummary.value = data.summary || data;
        importFile.value = null;

        router.reload({
            only: ['room', 'orders', 'counts'],
            preserveScroll: true,
        });

        Swal.fire(
            'Importación completada',
            data.message || 'Los registros del archivo fueron procesados.',
            'success'
        );
    } catch (err) {
        const msg = err?.response?.data?.message || 'No se pudo importar el archivo.';
        Swal.fire('Error al importar', msg, 'error');
    } finally {
        importingFile.value = false;
    }
};

const searchQuery = ref(props.filters.search || '');
const statusFilter = ref(props.filters.status || 'all');
const methodFilter = ref(props.filters.payment_method || 'all');
let searchTimeout = null;

const applyFilters = () => {
    router.get(
        route('bingo-rooms.collection.show', props.room.id),
        {
            search: searchQuery.value || undefined,
            status: statusFilter.value !== 'all' ? statusFilter.value : undefined,
            payment_method: methodFilter.value !== 'all' ? methodFilter.value : undefined,
        },
        {
            preserveState: true,
            preserveScroll: true,
            replace: true,
        }
    );
};

watch(searchQuery, () => {
    clearTimeout(searchTimeout);
    searchTimeout = setTimeout(() => {
        applyFilters();
    }, 350);
});

const setStatusFilter = (newStatus) => {
    statusFilter.value = newStatus;
    applyFilters();
};

const clearAllFilters = () => {
    searchQuery.value = '';
    statusFilter.value = 'all';
    methodFilter.value = 'all';
    applyFilters();
};

const stats = computed(() => props.room.financial_stats || {
    prize_target: 0,
    collected_amount: 0,
    pending_verification_amount: 0,
    missing_for_prize: 0,
    net_profit: 0,
    coverage_percentage: 0,
    approved_cards: 0,
    cards_needed: 0,
    days_remaining: 0,
    hours_remaining: 0,
    daily_money_needed: 0,
    risk_level: 'on_track',
});

const manualForm = useForm({
    player_name: '',
    player_phone: '',
    cards_quantity: 1,
    amount: isCourtesyRoom.value ? 0 : (Number(props.room.card_price) || 0),
    paid_amount: isCourtesyRoom.value ? 0 : (Number(props.room.card_price) || 0),
    payment_status: 'approved',
    payment_method: isCourtesyRoom.value ? 'cortesia' : 'nequi',
    transaction_reference: '',
});

const handlePlayerPhoneInput = (event) => {
    manualForm.player_phone = sanitizePhoneDigits(event.target.value);
};

const toLocalDatetimeInput = (isoStr) => {
    if (!isoStr) return '';
    const d = new Date(isoStr);
    if (Number.isNaN(d.getTime())) return isoStr.slice(0, 16);
    const pad = (n) => String(n).padStart(2, '0');
    return `${d.getFullYear()}-${pad(d.getMonth() + 1)}-${pad(d.getDate())}T${pad(d.getHours())}:${pad(d.getMinutes())}`;
};

const rescheduleForm = useForm({
    scheduled_at: toLocalDatetimeInput(props.room.scheduled_at),
});

watch(
    () => props.room.scheduled_at,
    (newVal) => {
        rescheduleForm.scheduled_at = toLocalDatetimeInput(newVal);
    }
);

const paymentMethodLabels = {
    por_definir: 'Por definir (Sin pago)',
    nequi: 'Nequi',
    daviplata: 'Daviplata',
    transferencia: 'Transferencia',
    efectivo: 'Efectivo',
    cortesia: 'Cortesía',
    wompi: 'Wompi',
};

const formatCOP = (val) => {
    return new Intl.NumberFormat('es-CO', {
        style: 'currency',
        currency: 'COP',
        maximumFractionDigits: 0,
    }).format(val || 0);
};

const updateCalculatedAmount = () => {
    if (manualForm.payment_method === 'cortesia') {
        manualForm.amount = 0;
        manualForm.paid_amount = 0;
        manualForm.payment_status = 'approved';
        return;
    }

    if (manualForm.payment_method === 'por_definir') {
        manualForm.payment_status = 'pending';
    } else if (manualForm.payment_status === 'pending') {
        manualForm.payment_status = 'approved';
    }

    manualForm.amount = (Number(manualForm.cards_quantity) || 1) * (Number(props.room.card_price) || 0);

    if (manualForm.payment_status === 'approved') {
        manualForm.paid_amount = manualForm.amount;
    } else if (manualForm.payment_status === 'pending') {
        manualForm.paid_amount = 0;
    }
};

const handleStatusChange = () => {
    if (manualForm.payment_status === 'pending') {
        manualForm.paid_amount = 0;
        manualForm.payment_method = 'por_definir';
    } else {
        if (manualForm.payment_method === 'por_definir') {
            manualForm.payment_method = isCourtesyRoom.value ? 'cortesia' : 'nequi';
        }
        if (manualForm.payment_status === 'approved') {
            manualForm.paid_amount = manualForm.amount;
        } else if (manualForm.payment_status === 'partial' && manualForm.paid_amount >= manualForm.amount) {
            manualForm.paid_amount = Math.round(manualForm.amount / 2);
        }
    }
};

const submitManualOrder = () => {
    manualForm.player_phone = sanitizePhoneDigits(manualForm.player_phone);

    if (!isValidPhoneDigits(manualForm.player_phone)) {
        Swal.fire(
            'Teléfono inválido',
            `El número de WhatsApp / teléfono debe tener exactamente ${PHONE_DIGITS_COUNT} dígitos.`,
            'warning'
        );
        return;
    }

    manualForm.post(route('bingo-rooms.collection.manual', props.room.id), {
        preserveScroll: true,
        onSuccess: () => {
            manualForm.reset('player_name', 'player_phone', 'transaction_reference');
            manualForm.cards_quantity = 1;
            manualForm.payment_status = 'approved';
            manualForm.payment_method = isCourtesyRoom.value ? 'cortesia' : 'nequi';
            updateCalculatedAmount();
            Swal.fire({
                toast: true,
                position: 'top-end',
                icon: 'success',
                title: 'Registro guardado en caja',
                showConfirmButton: false,
                timer: 2200,
            });
        },
        onError: (errors) => {
            const firstError = Object.values(errors)[0] || 'Revisa los campos del formulario.';
            Swal.fire('No se pudo guardar', firstError, 'warning');
        },
    });
};

const updateOrderCards = async (order) => {
    const currentQty = Number(order.cards_quantity) || 1;
    const cardPrice = isCourtesyRoom.value ? 0 : (Number(props.room.card_price) || 0);

    const { value: formValues } = await Swal.fire({
        title: `Actualizar Cartones - ${order.player_name}`,
        html: `
            <p class="text-xs text-gray-600 mb-3">
                Cantidad actual: <strong>${currentQty} cartón(es)</strong> •
                Estado: <strong>${order.status}</strong>
            </p>
            <label class="block text-xs text-left font-semibold text-gray-700 mb-1">Nueva cantidad de cartones (1 a 4)</label>
            <input id="swal-cards-qty" type="number" class="swal2-input" min="1" max="4" value="${currentQty}">
            ${!isCourtesyRoom.value ? `
                <label class="flex items-center justify-center gap-2 text-xs text-gray-700 mt-2">
                    <input id="swal-recalc-amount" type="checkbox" checked>
                    <span>Recalcular total según precio por cartón (${formatCOP(cardPrice)})</span>
                </label>
            ` : ''}
        `,
        focusConfirm: false,
        showCancelButton: true,
        confirmButtonText: 'Actualizar Cantidad',
        cancelButtonText: 'Cancelar',
        preConfirm: () => {
            const qty = Number(document.getElementById('swal-cards-qty').value);
            const recalc = !isCourtesyRoom.value
                ? Boolean(document.getElementById('swal-recalc-amount')?.checked)
                : false;

            if (!Number.isInteger(qty) || qty < 1 || qty > 4) {
                Swal.showValidationMessage('Ingresa una cantidad entera entre 1 y 4 cartones.');
                return false;
            }
            return { cards_quantity: qty, recalculate_amount: recalc };
        },
    });

    if (!formValues) return;

    router.patch(
        route('bingo-rooms.collection.update-cards', [props.room.id, order.id]),
        formValues,
        {
            preserveScroll: true,
            onSuccess: () => {
                Swal.fire({
                    toast: true,
                    position: 'top-end',
                    icon: 'success',
                    title: 'Cantidad de cartones actualizada',
                    showConfirmButton: false,
                    timer: 2200,
                });
            },
            onError: (errors) => {
                const firstError = Object.values(errors)[0] || 'No se pudo actualizar la cantidad.';
                Swal.fire('No se pudo actualizar', firstError, 'warning');
            },
        }
    );
};

const registerAbono = async (order) => {
    const remaining = Math.max(0, Number(order.amount) - Number(order.paid_amount || 0));
    const defaultMethod = order.payment_method && order.payment_method !== 'por_definir' ? order.payment_method : 'nequi';

    const { value: formValues } = await Swal.fire({
        title: `Registrar Pago / Abono - ${order.player_name}`,
        html: `
            <p class="text-xs text-gray-600 mb-3">
                Total orden: <strong>${formatCOP(order.amount)}</strong> •
                Abonado: <strong>${formatCOP(order.paid_amount)}</strong> •
                Saldo pendiente: <strong class="text-rose-600">${formatCOP(remaining)}</strong>
            </p>
            <input id="swal-abono" type="number" class="swal2-input" min="1" max="${remaining}" value="${remaining}" placeholder="Valor recibido (COP)">
            <select id="swal-method" class="swal2-input">
                <option value="nequi" ${defaultMethod === 'nequi' ? 'selected' : ''}>Nequi</option>
                <option value="daviplata" ${defaultMethod === 'daviplata' ? 'selected' : ''}>Daviplata</option>
                <option value="transferencia" ${defaultMethod === 'transferencia' ? 'selected' : ''}>Transferencia</option>
                <option value="efectivo" ${defaultMethod === 'efectivo' ? 'selected' : ''}>Efectivo</option>
            </select>
            <input id="swal-ref" type="text" class="swal2-input" placeholder="Ref. comprobante / nota (opcional)">
        `,
        focusConfirm: false,
        showCancelButton: true,
        confirmButtonText: 'Guardar Pago',
        cancelButtonText: 'Cancelar',
        preConfirm: () => {
            const abono = Number(document.getElementById('swal-abono').value);
            const method = document.getElementById('swal-method').value;
            const ref = document.getElementById('swal-ref').value;
            if (!abono || abono <= 0) {
                Swal.showValidationMessage('Ingresa un valor válido mayor a $0');
            }
            return { abono_amount: abono, payment_method: method, transaction_reference: ref };
        },
    });

    if (formValues) {
        router.post(
            route('bingo-rooms.collection.abono', [props.room.id, order.id]),
            formValues,
            {
                preserveScroll: true,
                onSuccess: () => {
                    Swal.fire({
                        toast: true,
                        position: 'top-end',
                        icon: 'success',
                        title: 'Pago registrado correctamente',
                        showConfirmButton: false,
                        timer: 2200,
                    });
                },
            }
        );
    }
};

const approveOrder = (order) => {
    router.post(
        route('bingo-rooms.collection.approve', [props.room.id, order.id]),
        {},
        {
            preserveScroll: true,
            onSuccess: () => {
                Swal.fire({
                    toast: true,
                    position: 'top-end',
                    icon: 'success',
                    title: `Pago de ${order.player_name} aprobado`,
                    showConfirmButton: false,
                    timer: 2000,
                });
            },
        }
    );
};

const rejectOrder = async (order) => {
    const { value: reason } = await Swal.fire({
        title: 'Rechazar comprobante',
        input: 'text',
        inputLabel: `Motivo del rechazo para ${order.player_name}`,
        inputPlaceholder: 'Ej: Comprobante duplicado o valor incompleto',
        showCancelButton: true,
        confirmButtonText: 'Rechazar',
        cancelButtonText: 'Cancelar',
        inputValidator: (value) => {
            if (!value) return 'Debes indicar un motivo';
        },
    });

    if (reason) {
        router.post(
            route('bingo-rooms.collection.reject', [props.room.id, order.id]),
            { rejection_reason: reason },
            { preserveScroll: true }
        );
    }
};

const submitReschedule = () => {
    if (!rescheduleForm.scheduled_at) {
        Swal.fire('Fecha requerida', 'Selecciona una fecha y hora válida para reprogramar.', 'warning');
        return;
    }

    rescheduleForm.patch(route('bingo-rooms.collection.reschedule', props.room.id), {
        preserveScroll: true,
        onSuccess: () => {
            rescheduleForm.scheduled_at = toLocalDatetimeInput(props.room.scheduled_at);
            Swal.fire('Fecha Actualizada', 'El cronograma del sorteo y la meta diaria se han recalculado.', 'success');
        },
        onError: (errors) => {
            const firstError = Object.values(errors)[0] || 'No se pudo reprogramar la fecha seleccionada.';
            Swal.fire('No se pudo reprogramar', firstError, 'warning');
        },
    });
};

const riskBannerConfig = computed(() => {
    const map = {
        safe: {
            border: 'border-emerald-500/40 bg-emerald-500/10',
            badge: 'bg-emerald-500/20 text-emerald-300',
            title: '✅ Punto de Equilibrio Alcanzado',
            desc: 'El premio mayor ya está 100% cubierto. Todo ingreso adicional es ganancia neta.',
        },
        on_track: {
            border: 'border-blue-500/40 bg-blue-500/10',
            badge: 'bg-blue-500/20 text-blue-300',
            title: '📈 Ritmo Saludable',
            desc: `Quedan ${stats.value.days_remaining} día(s). Meta sugerida: ${formatCOP(stats.value.daily_money_needed)} por día.`,
        },
        warning: {
            border: 'border-amber-500/40 bg-amber-500/10',
            badge: 'bg-amber-500/20 text-amber-300',
            title: '⚠️ Atención: Acelerar Recaudo',
            desc: `Faltan ${stats.value.days_remaining} día(s) y aún falta el ${(100 - stats.value.coverage_percentage).toFixed(1)}% del premio. Impulsa el flyer o evalúa ampliar fecha.`,
        },
        critical: {
            border: 'border-rose-500/50 bg-rose-500/15',
            badge: 'bg-rose-500/20 text-rose-300',
            title: '🚨 Riesgo de Pérdida Financiera',
            desc: 'Tiempo crítico y el premio aún no está cubierto. Recomendado reprogramar fecha o reforzar difusión urgente.',
        },
    };
    return map[stats.value.risk_level] || map.on_track;
});
</script>

<template>

    <Head :title="`Caja & Recaudo - ${room.code}`" />

    <AuthenticatedLayout>
        <template #header>
            <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3">
                <div>
                    <div class="flex items-center gap-2">
                        <Link :href="isSuperAdmin ? route('superadmin.bingo-rooms.index') : route('dashboard')"
                            class="text-xs text-slate-400 hover:text-white transition">
                            ← Volver a Salas
                        </Link>
                        <span class="text-slate-600">/</span>
                        <span class="text-xs font-mono text-amber-400 font-bold">{{ room.code }}</span>
                        <span v-if="isCourtesyRoom"
                            class="px-2 py-0.5 rounded-full text-[10px] font-black bg-emerald-500/20 text-emerald-300 border border-emerald-500/35">
                            CORTESÍA
                        </span>
                    </div>
                    <h2 class="font-bold text-xl text-white leading-tight mt-1">
                        Control de Recaudo: {{ room.name }}
                    </h2>
                </div>

                <div class="flex flex-wrap items-center gap-2 text-xs">
                    <button type="button" @click="showImportModal = true"
                        class="px-3.5 py-1.5 rounded-xl bg-emerald-500 hover:bg-emerald-400 text-slate-950 font-black transition shadow">
                        📥 Importar Excel / CSV
                    </button>

                    <button type="button" @click="copyRoomAccessLink"
                        class="px-3 py-1.5 rounded-xl bg-slate-800 hover:bg-slate-700 text-amber-300 border border-amber-400/30 font-bold transition">
                        🔗 Enlace / QR Sala
                    </button>

                    <Link :href="`/bingo-rooms/${room.id}/croupier`"
                        class="px-3.5 py-1.5 rounded-xl bg-blue-600 hover:bg-blue-500 text-white font-bold transition">
                        Abrir Cabina →
                    </Link>
                </div>
            </div>
        </template>

        <div class="py-8 max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 space-y-6">
            <!-- ACCESO RÁPIDO PARA JUGADORES (AUTOREGISTRO QR / ENLACE) -->
            <div
                class="rounded-2xl border border-slate-800 bg-[#0B0F19]/90 p-4 flex flex-col sm:flex-row sm:items-center justify-between gap-3 text-xs">
                <div class="space-y-0.5 min-w-0">
                    <p class="font-bold text-white">
                        {{ isCourtesyRoom
                            ? '🎁 Autoregistro por QR / Enlace (Bingo de Cortesía): el jugador ingresa solo nombre y celular' : '🎟️ Enlace Público de Jugadores (Consulta de cartones y apartados)' }}
                    </p>
                    <p class="font-mono text-amber-300 truncate">{{ publicEntryUrl }}</p>
                </div>
                <div class="flex items-center gap-2 shrink-0">
                    <button type="button" @click="copyRoomAccessLink"
                        class="px-3 py-1.5 rounded-lg bg-slate-800 hover:bg-slate-700 text-white font-semibold">
                        Copiar enlace
                    </button>
                    <a :href="publicEntryUrl" target="_blank" rel="noopener"
                        class="px-3 py-1.5 rounded-lg bg-emerald-600 hover:bg-emerald-500 text-white font-semibold">
                        Abrir vista jugador ↗
                    </a>
                </div>
            </div>

            <!-- BANNER DE ALERTA Y REPROGRAMACIÓN -->
            <div
                :class="['rounded-2xl border p-5 flex flex-col lg:flex-row lg:items-center justify-between gap-4', riskBannerConfig.border]">
                <div class="space-y-1">
                    <div class="flex items-center gap-2">
                        <span :class="['text-xs font-bold px-2.5 py-0.5 rounded-full', riskBannerConfig.badge]"> {{
                            stats.days_remaining > 0 ? `${stats.days_remaining} día(s) restantes` : 'Fecha próxima / vencida' }}
                        </span>
                        <h3 class="font-bold text-white text-base">{{ riskBannerConfig.title }}</h3>
                    </div>
                    <p class="text-xs text-slate-300">{{ riskBannerConfig.desc }}</p>
                </div>

                <form @submit.prevent="submitReschedule" class="flex items-center gap-2 shrink-0">
                    <input v-model="rescheduleForm.scheduled_at" type="datetime-local"
                        class="rounded-xl border-slate-700 bg-[#0E1525] text-white text-xs" />
                    <button type="submit" :disabled="rescheduleForm.processing"
                        class="px-3.5 py-2 rounded-xl bg-slate-800 hover:bg-slate-700 text-white font-semibold text-xs border border-slate-600 transition">
                        📅 Reprogramar
                    </button>
                </form>
            </div>

            <!-- TARJETAS KPI FINANCIERAS -->
            <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-4">
                <div class="rounded-2xl border border-slate-800 bg-[#0B0F19]/90 p-5">
                    <p class="text-xs text-slate-400">Recaudo Confirmado (Caja Real)</p>
                    <p class="text-2xl font-black text-emerald-400 mt-1">{{ formatCOP(stats.collected_amount) }}</p>
                    <p class="text-[11px] text-slate-400 mt-1">
                        {{ stats.approved_cards }} cartones pagados al 100%
                    </p>
                </div>

                <div class="rounded-2xl border border-slate-800 bg-[#0B0F19]/90 p-5">
                    <p class="text-xs text-slate-400">Faltante Punto Equilibrio</p>
                    <p class="text-2xl font-black text-amber-400 mt-1">{{ formatCOP(stats.missing_for_prize) }}</p>
                    <p class="text-[11px] text-slate-400 mt-1">
                        {{ stats.cards_needed > 0 ? `Equivale a ~${stats.cards_needed} cartones` : 'Meta superada' }}
                    </p>
                </div>

                <div class="rounded-2xl border border-slate-800 bg-[#0B0F19]/90 p-5">
                    <p class="text-xs text-slate-400">Saldo por Cobrar (Pendientes/Abonos)</p>
                    <p class="text-2xl font-black text-blue-400 mt-1">{{ formatCOP(stats.pending_verification_amount) }}
                    </p>
                    <p class="text-[11px] text-slate-400 mt-1">Cartera pendiente de recaudo</p>
                </div>

                <div class="rounded-2xl border border-slate-800 bg-[#0B0F19]/90 p-5">
                    <p class="text-xs text-slate-400">Ganancia Neta Actual</p>
                    <p class="text-2xl font-black text-white mt-1">{{ formatCOP(stats.net_profit) }}</p>
                    <p class="text-[11px] text-emerald-400 mt-1">Libre después de cubrir premio</p>
                </div>
            </div>

            <!-- BARRA DE PROGRESO PUNTO DE EQUILIBRIO -->
            <div class="rounded-2xl border border-slate-800 bg-[#0B0F19]/90 p-5">
                <div class="flex items-center justify-between text-xs mb-2">
                    <span class="font-bold text-slate-200">Progreso hacia el Punto de Equilibrio del Premio</span>
                    <span class="font-mono font-bold text-amber-300">{{ stats.coverage_percentage }}%</span>
                </div>
                <div class="w-full h-3.5 bg-slate-800 rounded-full overflow-hidden">
                    <div class="h-full transition-all duration-500 rounded-full"
                        :class="stats.coverage_percentage >= 100 ? 'bg-emerald-500' : 'bg-gradient-to-r from-amber-500 to-emerald-400'"
                        :style="{ width: `${stats.coverage_percentage}%` }"></div>
                </div>
            </div>

            <!-- REGISTRO DIRECTO + LISTADO DE REPORTES DE PAGO -->
            <div class="grid grid-cols-1 lg:grid-cols-12 gap-6">
                <!-- Formulario Venta Directa / Abono / Pendiente (4 cols) -->
                <div class="lg:col-span-4 rounded-2xl border border-slate-800 bg-[#0B0F19]/90 p-5 h-fit">
                    <div class="flex items-center justify-between gap-2 mb-1">
                        <h3 class="text-sm font-bold text-white">+ Registrar Venta / Abono</h3>
                        <button type="button" @click="showImportModal = true"
                            class="text-[11px] font-bold text-emerald-400 hover:underline">
                            📥 Importar archivo
                        </button>
                    </div>
                    <p class="text-xs text-slate-400 mb-4">
                        Registra jugadores uno a uno o carga un lote desde Excel / CSV.
                    </p>

                    <form @submit.prevent="submitManualOrder" class="space-y-3.5">
                        <div>
                            <label class="block text-[11px] font-semibold text-slate-300">Nombre del Jugador *</label>
                            <input v-model="manualForm.player_name" type="text" required
                                placeholder="Ej: Carlos Mendoza"
                                class="mt-1 block w-full rounded-xl border-slate-700 bg-[#0E1525] text-white text-xs" />
                        </div>

                        <div>
                            <label class="block text-[11px] font-semibold text-slate-300">WhatsApp / Teléfono ({{
                                PHONE_DIGITS_COUNT }} dígitos) *</label>
                            <input :value="manualForm.player_phone" @input="handlePlayerPhoneInput" type="tel"
                                inputmode="numeric" autocomplete="tel-national" :maxlength="PHONE_DIGITS_COUNT"
                                :pattern="`\\d{${PHONE_DIGITS_COUNT}}`" required placeholder="Ej: 3105551234"
                                class="mt-1 block w-full rounded-xl border-slate-700 bg-[#0E1525] text-white text-xs" />
                        </div>

                        <div class="grid grid-cols-2 gap-3">
                            <div>
                                <label class="block text-[11px] font-semibold text-slate-300">Cartones (1-4)</label>
                                <input v-model.number="manualForm.cards_quantity" @input="updateCalculatedAmount"
                                    type="number" min="1" max="4" required
                                    class="mt-1 block w-full rounded-xl border-slate-700 bg-[#0E1525] text-white text-xs" />
                            </div>

                            <div>
                                <label class="block text-[11px] font-semibold text-slate-300">Total Orden (COP)</label>
                                <input v-model.number="manualForm.amount" @input="handleStatusChange" type="number"
                                    min="0" required
                                    class="mt-1 block w-full rounded-xl border-slate-700 bg-[#0E1525] text-white text-xs" />
                            </div>
                        </div>

                        <div class="grid grid-cols-2 gap-3">
                            <div>
                                <label class="block text-[11px] font-semibold text-slate-300">Estado del Pago</label>
                                <select v-model="manualForm.payment_status" @change="handleStatusChange"
                                    :disabled="manualForm.payment_method === 'cortesia'"
                                    class="mt-1 block w-full rounded-xl border-slate-700 bg-[#0E1525] text-white text-xs disabled:opacity-50">
                                    <option value="approved">Pagado 100%</option>
                                    <option value="partial">Pago Parcial (Abono)</option>
                                    <option value="pending">Pendiente (Sin pago)</option>
                                </select>
                            </div>

                            <div>
                                <label class="block text-[11px] font-semibold text-slate-300">Medio de Pago</label>
                                <select v-model="manualForm.payment_method" @change="updateCalculatedAmount"
                                    :disabled="manualForm.payment_status === 'pending'"
                                    class="mt-1 block w-full rounded-xl border-slate-700 bg-[#0E1525] text-white text-xs disabled:opacity-60">
                                    <option v-if="manualForm.payment_status === 'pending'" value="por_definir">
                                        Por definir (Sin pago)
                                    </option>
                                    <template v-else>
                                        <option value="nequi">Nequi</option>
                                        <option value="daviplata">Daviplata</option>
                                        <option value="transferencia">Transferencia</option>
                                        <option value="efectivo">Efectivo</option>
                                        <option value="cortesia">Cortesía ($0)</option>
                                    </template>
                                </select>
                            </div>
                        </div>

                        <div v-if="manualForm.payment_status === 'partial' && manualForm.payment_method !== 'cortesia'"
                            class="p-3 rounded-xl bg-blue-950/30 border border-blue-500/30 space-y-1">
                            <label class="block text-[11px] font-semibold text-blue-300">Valor Abonado Hoy (COP)
                                *</label>
                            <input v-model.number="manualForm.paid_amount" type="number" min="1"
                                :max="manualForm.amount" required
                                class="block w-full rounded-xl border-slate-700 bg-[#0E1525] text-white text-xs" />
                            <p class="text-[10px] text-slate-300">
                                Saldo pendiente por cobrar: <strong class="text-amber-300">{{ formatCOP(Math.max(0,
                                    manualForm.amount - manualForm.paid_amount)) }}</strong>
                            </p>
                        </div>

                        <div>
                            <label class="block text-[11px] font-semibold text-slate-300">
                                {{ manualForm.payment_status === 'pending' ? 'Nota / Compromiso de pago' : 'Comprobante / Nota' }}
                            </label>
                            <input v-model="manualForm.transaction_reference" type="text"
                                :placeholder="manualForm.payment_status === 'pending' ? 'Ej: Apartado por WhatsApp, paga el viernes' : 'Ej: Ref Nequi #48291'"
                                class="mt-1 block w-full rounded-xl border-slate-700 bg-[#0E1525] text-white text-xs" />
                        </div>

                        <button type="submit" :disabled="manualForm.processing"
                            class="w-full py-2.5 rounded-xl bg-emerald-600 hover:bg-emerald-500 text-white font-bold text-xs transition">
                            {{ manualForm.payment_status === 'approved' ? 'Guardar y Aprobar en Caja' : (manualForm.payment_status === 'partial' ? 'Registrar Abono Parcial' : 'Apartar como Pendiente') }}
                        </button>
                    </form>
                </div>

                <!-- Tabla de Pagos Reportados de esta Sala (8 cols) -->
                <div
                    class="lg:col-span-8 rounded-2xl border border-slate-800 bg-[#0B0F19]/90 overflow-hidden flex flex-col">
                    <div class="p-4 border-b border-slate-800 space-y-3">
                        <div class="flex flex-wrap items-center justify-between gap-2">
                            <div class="flex flex-wrap items-center gap-1.5 text-xs">
                                <button type="button" @click="setStatusFilter('all')"
                                    :class="['px-3 py-1.5 rounded-lg font-semibold transition', statusFilter === 'all' ? 'bg-blue-600 text-white' : 'bg-[#0E1525] text-slate-400 hover:text-white border border-slate-800']">
                                    Todos ({{ counts.all }})
                                </button>
                                <button type="button" @click="setStatusFilter('unpaid')"
                                    :class="['px-3 py-1.5 rounded-lg font-semibold transition', statusFilter === 'unpaid' ? 'bg-amber-500 text-slate-950' : 'bg-[#0E1525] text-amber-300 hover:bg-amber-500/10 border border-slate-800']">
                                    ⏳ Por Cobrar / Abonos ({{ counts.unpaid }})
                                </button>
                                <button type="button" @click="setStatusFilter('approved')"
                                    :class="['px-3 py-1.5 rounded-lg font-semibold transition', statusFilter === 'approved' ? 'bg-emerald-600 text-white' : 'bg-[#0E1525] text-emerald-300 hover:bg-emerald-500/10 border border-slate-800']">
                                    ✅ Pagados ({{ counts.approved }})
                                </button>
                                <button v-if="counts.rejected > 0" type="button" @click="setStatusFilter('rejected')"
                                    :class="['px-3 py-1.5 rounded-lg font-semibold transition', statusFilter === 'rejected' ? 'bg-rose-600 text-white' : 'bg-[#0E1525] text-rose-300 hover:bg-rose-500/10 border border-slate-800']">
                                    Rechazados ({{ counts.rejected }})
                                </button>
                            </div>

                            <span class="text-[11px] text-slate-400">
                                Mostrando {{ orders.from || 0 }}–{{ orders.to || 0 }} de {{ orders.total }}
                            </span>
                        </div>

                        <div class="flex flex-col sm:flex-row gap-2">
                            <div class="relative flex-1">
                                <input v-model="searchQuery" type="text"
                                    placeholder="🔍 Buscar por nombre, WhatsApp o referencia..."
                                    class="w-full rounded-xl border-slate-700 bg-[#0E1525] text-white placeholder-slate-500 text-xs" />
                            </div>

                            <select v-model="methodFilter" @change="applyFilters"
                                class="rounded-xl border-slate-700 bg-[#0E1525] text-white text-xs sm:w-44">
                                <option value="all">Todos los medios</option>
                                <option value="nequi">Nequi</option>
                                <option value="daviplata">Daviplata</option>
                                <option value="transferencia">Transferencia</option>
                                <option value="efectivo">Efectivo</option>
                                <option value="wompi">Wompi</option>
                                <option value="cortesia">Cortesía</option>
                                <option value="por_definir">Por definir</option>
                            </select>

                            <button v-if="searchQuery || statusFilter !== 'all' || methodFilter !== 'all'" type="button"
                                @click="clearAllFilters"
                                class="px-3 py-1.5 rounded-xl bg-slate-800 hover:bg-slate-700 text-slate-300 text-xs font-semibold transition">
                                Limpiar
                            </button>
                        </div>
                    </div>

                    <div class="overflow-x-auto">
                        <table class="min-w-full divide-y divide-slate-800 text-xs">
                            <thead class="bg-[#0E1525] text-slate-400 uppercase text-[10px]">
                                <tr>
                                    <th class="px-4 py-3 text-left">Jugador</th>
                                    <th class="px-4 py-3 text-left">Cartones / Medio</th>
                                    <th class="px-4 py-3 text-left">Total / Abonado</th>
                                    <th class="px-4 py-3 text-left">Estado</th>
                                    <th class="px-4 py-3 text-right">Acciones</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-slate-800/70 text-slate-200">
                                <tr v-for="order in orders.data" :key="order.id" class="hover:bg-slate-800/30">
                                    <td class="px-4 py-3">
                                        <div class="font-bold text-white">{{ order.player_name }}</div>
                                        <div class="text-[11px] text-slate-400">{{ order.player_phone }}</div>
                                    </td>
                                    <td class="px-4 py-3">
                                        <div class="flex items-center gap-2">
                                            <span class="font-semibold">{{ order.cards_quantity }} cartón(es)</span>
                                            <button type="button" @click="updateOrderCards(order)"
                                                class="px-1.5 py-0.5 rounded bg-slate-800 hover:bg-slate-700 text-amber-300 border border-amber-400/30 text-[10px] font-bold transition">
                                                ✏️ Cant.
                                            </button>
                                        </div>
                                        <div class="text-[11px] text-slate-400 mt-0.5">
                                            {{ paymentMethodLabels[order.payment_method] || order.payment_method }}
                                            <span v-if="order.transaction_reference">• {{ order.transaction_reference
                                                }}</span>
                                        </div>
                                    </td>
                                    <td class="px-4 py-3">
                                        <div class="font-bold text-white">{{ formatCOP(order.amount) }}</div>
                                        <div v-if="order.status === 'partial'" class="text-[10px] space-y-0.5 mt-0.5">
                                            <div class="text-emerald-400">Abonado: {{ formatCOP(order.paid_amount) }}
                                            </div>
                                            <div class="text-amber-300 font-semibold">Debe: {{ formatCOP(order.amount -
                                                order.paid_amount) }}</div>
                                        </div>
                                        <div v-else-if="order.status === 'pending'" class="text-[10px] text-amber-300">
                                            Debe: {{ formatCOP(order.amount) }}
                                        </div>
                                    </td>
                                    <td class="px-4 py-3">
                                        <span v-if="order.status === 'approved'"
                                            class="px-2 py-0.5 rounded-full text-[10px] font-bold bg-emerald-500/15 text-emerald-300 border border-emerald-500/30">
                                            Pagado 100%
                                        </span>
                                        <span v-else-if="order.status === 'partial'"
                                            class="px-2 py-0.5 rounded-full text-[10px] font-bold bg-blue-500/15 text-blue-300 border border-blue-500/30">
                                            Pago Parcial
                                        </span>
                                        <span v-else-if="order.status === 'pending'"
                                            class="px-2 py-0.5 rounded-full text-[10px] font-bold bg-amber-500/15 text-amber-300 border border-amber-500/30">
                                            Pendiente
                                        </span>
                                        <span v-else
                                            class="px-2 py-0.5 rounded-full text-[10px] font-bold bg-rose-500/15 text-rose-300 border border-rose-500/30">
                                            Rechazado
                                        </span>
                                    </td>
                                    <td class="px-4 py-3 text-right space-x-1.5 whitespace-nowrap">
                                        <template v-if="order.status === 'pending' || order.status === 'partial'">
                                            <button @click="registerAbono(order)"
                                                class="px-2.5 py-1 rounded-lg bg-blue-600 hover:bg-blue-500 text-white font-semibold">
                                                💵 Abonar
                                            </button>
                                            <button v-if="order.status === 'pending'" @click="approveOrder(order)"
                                                title="Aprobar pago completo"
                                                class="px-2 py-1 rounded-lg bg-emerald-600 hover:bg-emerald-500 text-white font-semibold">
                                                ✅
                                            </button>
                                            <button v-if="order.status === 'pending'" @click="rejectOrder(order)"
                                                title="Rechazar"
                                                class="px-2 py-1 rounded-lg bg-rose-600/80 hover:bg-rose-600 text-white font-semibold">
                                                ✕
                                            </button>
                                        </template>
                                        <span v-else class="text-[11px] text-slate-500">
                                            {{ order.verifier?.name || 'Verificado' }}
                                        </span>
                                    </td>
                                </tr>
                                <tr v-if="orders.data.length === 0">
                                    <td colspan="5" class="px-4 py-8 text-center text-slate-400">
                                        No se encontraron registros con los filtros actuales.
                                    </td>
                                </tr>
                            </tbody>
                        </table>
                    </div>

                    <div v-if="orders.last_page > 1"
                        class="px-5 py-3.5 border-t border-slate-800 bg-[#0E1525]/60 flex flex-wrap items-center justify-between gap-2 text-xs">
                        <span class="text-slate-400">
                            Página <strong class="text-white">{{ orders.current_page }}</strong> de <strong
                                class="text-white">{{ orders.last_page }}</strong>
                        </span>

                        <div class="flex flex-wrap items-center gap-1">
                            <template v-for="(link, idx) in orders.links" :key="idx">
                                <Link v-if="link.url" :href="link.url" preserve-scroll preserve-state
                                    v-html="link.label" :class="[
                                        'px-2.5 py-1 rounded-lg border transition',
                                        link.active
                                            ? 'bg-blue-600 border-blue-500 text-white font-bold'
                                            : 'bg-[#0B0F19] border-slate-800 text-slate-300 hover:bg-slate-800'
                                    ]" />
                                <span v-else v-html="link.label"
                                    class="px-2.5 py-1 rounded-lg border border-slate-800/50 text-slate-600 cursor-not-allowed" />
                            </template>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <!-- MODAL DE IMPORTACIÓN MASIVA (EXCEL / CSV) -->
        <div v-if="showImportModal"
            class="fixed inset-0 z-50 flex items-center justify-center bg-black/80 p-4 backdrop-blur-sm overflow-y-auto"
            @click.self="showImportModal = false">
            <div
                class="w-full max-w-lg rounded-2xl border border-emerald-500/40 bg-[#0B101D] p-6 text-slate-100 shadow-2xl space-y-4 text-xs">
                <div class="flex items-start justify-between border-b border-slate-800 pb-3">
                    <div>
                        <span
                            class="inline-block rounded-full bg-emerald-500/15 border border-emerald-400/40 px-2.5 py-0.5 text-[10px] font-bold text-emerald-300">
                            Carga Masiva · Caja
                        </span>
                        <h3 class="mt-1 text-base font-extrabold text-white">
                            📥 Importar Jugadores y Cartones (.xlsx / .csv)
                        </h3>
                        <p class="text-[11px] text-slate-400 mt-0.5">
                            Lee <strong>nombre</strong>, <strong>telefono</strong> (10 dígitos),
                            <strong>cartones</strong> y el
                            <strong>estatus / medio</strong> que venga en cada fila (o aplica respaldo si falta).
                        </p>
                    </div>
                    <button type="button" @click="showImportModal = false"
                        class="text-slate-400 hover:text-white text-lg">✕</button>
                </div>

                <form @submit.prevent="submitImportFile" class="space-y-3.5">
                    <div>
                        <label class="block text-slate-300 mb-1">Archivo Excel o CSV *</label>
                        <input type="file" accept=".xlsx,.xls,.csv,.txt" @change="onSelectImportFile"
                            class="w-full rounded-xl border border-slate-700 bg-[#0E1526] px-3 py-2 text-slate-200" />
                    </div>

                    <p class="text-[11px] text-slate-400">
                        Si una fila ya especifica <em>Pagado 100%</em>, <em>Pago Parcial (Abono)</em> o <em>Pendiente
                            (Sin
                            pago)</em>, se respetará ese estado por fila.
                    </p>

                    <div v-if="importSummary"
                        class="rounded-xl border border-slate-800 bg-[#070B14]/90 p-3 space-y-1.5">
                        <p class="font-bold text-emerald-400">Resumen de importación:</p>
                        <p class="text-slate-200">
                            Importados: <strong>{{ importSummary.imported ?? importSummary.created ?? 'OK' }}</strong>
                            <span v-if="importSummary.skipped !== undefined"> · Omitidos: <strong>{{
                                importSummary.skipped }}</strong></span>
                        </p>
                        <ul v-if="Array.isArray(importSummary.errors) && importSummary.errors.length > 0"
                            class="list-disc pl-4 text-[11px] text-rose-300 space-y-0.5 max-h-28 overflow-y-auto">
                            <li v-for="(errMsg, i) in importSummary.errors" :key="i">{{ errMsg }}</li>
                        </ul>
                    </div>

                    <div class="flex justify-end gap-2 pt-2 border-t border-slate-800">
                        <button type="button" @click="showImportModal = false"
                            class="rounded-xl bg-slate-800 px-4 py-2 font-bold text-slate-200 hover:bg-slate-700">
                            Cerrar
                        </button>
                        <button type="submit" :disabled="importingFile || !importFile"
                            class="rounded-xl bg-emerald-500 px-4 py-2 font-black text-slate-950 hover:bg-emerald-400 disabled:opacity-50 transition">
                            {{ importingFile ? 'Importando...' : 'Subir e Importar' }}
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </AuthenticatedLayout>
</template>
