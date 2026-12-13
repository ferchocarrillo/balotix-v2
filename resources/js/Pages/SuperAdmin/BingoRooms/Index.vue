<script setup>
import { ref, computed } from 'vue';
import { Head, Link, router } from '@inertiajs/vue3';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue';
import axios from 'axios';
import Swal from 'sweetalert2';

const props = defineProps({
    rooms: {
        type: [Object, Array],
        default: () => ({ data: [], links: [] }),
    },
    wompiPublicKey: {
        type: String,
        default: '',
    },
});

const searchQuery = ref('');
const statusFilter = ref('all');

const roomsList = computed(() => {
    if (!props.rooms) return [];
    if (Array.isArray(props.rooms)) return props.rooms;
    return Array.isArray(props.rooms.data) ? props.rooms.data : [];
});

const paginationLinks = computed(() => {
    if (!props.rooms || Array.isArray(props.rooms)) return [];
    return Array.isArray(props.rooms.links) ? props.rooms.links : [];
});

const filteredRooms = computed(() => {
    const q = searchQuery.value.trim().toLowerCase();

    return roomsList.value.filter((room) => {
        if (!room) return false;
        const matchesStatus = statusFilter.value === 'all' || room.status === statusFilter.value;
        if (!matchesStatus) return false;
        if (!q) return true;

        const code = String(room.code || '').toLowerCase();
        const name = String(room.name || '').toLowerCase();
        const adminName = String(room.admin?.name || '').toLowerCase();
        const adminEmail = String(room.admin?.email || '').toLowerCase();

        return code.includes(q) || name.includes(q) || adminName.includes(q) || adminEmail.includes(q);
    });
});

const formatCOP = (val) => new Intl.NumberFormat('es-CO', {
    style: 'currency',
    currency: 'COP',
    maximumFractionDigits: 0,
}).format(Number(val) || 0);

const formatDateShort = (dateStr) => {
    if (!dateStr) return 'Sin programar';
    const d = new Date(dateStr);
    if (Number.isNaN(d.getTime())) return 'Sin programar';
    return d.toLocaleDateString('es-CO', {
        day: '2-digit',
        month: 'short',
        hour: '2-digit',
        minute: '2-digit',
    });
};

const statusBadgeClass = (status) => {
    if (status === 'ready') return 'bg-emerald-500/20 text-emerald-300 border-emerald-500/30';
    if (status === 'live') return 'bg-rose-500/20 text-rose-300 border-rose-500/30';
    if (status === 'finished') return 'bg-slate-500/20 text-slate-300 border-slate-500/40';
    if (status === 'cancelled') return 'bg-red-900/30 text-red-300 border-red-500/30';
    return 'bg-amber-500/20 text-amber-300 border-amber-500/30';
};

const statusLabel = (status) => {
    if (status === 'ready') return 'Lista';
    if (status === 'live') return 'En Vivo';
    if (status === 'finished') return 'Finalizada';
    if (status === 'cancelled') return 'Cancelada';
    if (status === 'pending_payment') return 'Pendiente Pago';
    return status || 'Borrador';
};

const isWalletRecharge = (room) => {
    const refCode = String(room?.payment_reference || '').toUpperCase();
    const roomName = String(room?.name || '').toLowerCase();
    return refCode.startsWith('REC-') || roomName.startsWith('recarga bolsa');
};

const openRechargeDetails = (room) => {
    const rawPhone = String(room?.admin?.commercial_contact_whatsapp || '').replace(/\D+/g, '');
    const waPhone = rawPhone
        ? (rawPhone.startsWith('57') ? rawPhone : `57${rawPhone}`)
        : '';

    const paidAmount = Number(room?.amount_paid || room?.calculated_price || 0);
    const walletBalance = Number(room?.admin?.wallet_balance ?? 0);
    const message = encodeURIComponent(
        `Hola ${room?.admin?.name || 'Organizador'}, te confirmamos el registro de tu orden/recarga ${room?.code || ''} ` +
        `(Ref: ${room?.payment_reference || 'N/A'}) por ${formatCOP(paidAmount)} en Balotix.`
    );
    const waUrl = waPhone ? `https://wa.me/${waPhone}?text=${message}` : '';

    Swal.fire({
        title: `Detalle — ${room.code || ''}`,
        html: `
            <div class="text-left text-xs space-y-2 text-slate-700">
                <div><strong>Evento / Recarga:</strong> ${room.name || ''}</div>
                <div><strong>Organizador:</strong> ${room.admin?.name || 'Sin asignar'} (${room.admin?.email || '—'})</div>
                <div><strong>Referencia:</strong> ${room.payment_reference || '—'}</div>
                <div><strong>Estado de pago:</strong> ${room.payment_status || room.status}</div>
                <div><strong>Monto orden / pagado:</strong> ${formatCOP(room.calculated_price)} / ${formatCOP(room.amount_paid)}</div>
                <div><strong>Nota / Comprobante:</strong> ${room.manual_payment_note || '—'}</div>
                <div><strong>Saldo actual en bolsa:</strong> ${formatCOP(walletBalance)}</div>
                ${waUrl
                ? `<div class="pt-2"><a href="${waUrl}" target="_blank" rel="noopener" class="inline-block px-3 py-1.5 rounded bg-emerald-600 text-white font-semibold">Confirmar por WhatsApp</a></div>`
                : `<div class="pt-2 text-amber-700">Sin número de WhatsApp registrado en el perfil del organizador.</div>`
            }
            </div>
        `,
        confirmButtonText: 'Cerrar',
    });
};

const approveManual = async (room) => {
    const { value: formValues } = await Swal.fire({
        title: `Activar Sala ${room.code}`,
        html: `
            <p class="text-sm text-gray-600 mb-3">Registra el pago recibido por fuera de Wompi para habilitar esta sala.</p>
            <input id="swal-amount" type="number" class="swal2-input" placeholder="Monto pagado (COP)" value="${room.calculated_price || 0}">
            <input id="swal-note" type="text" class="swal2-input" placeholder="Ej: Transferencia Nequi #84920">
        `,
        focusConfirm: false,
        showCancelButton: true,
        confirmButtonText: 'Confirmar y Activar',
        cancelButtonText: 'Cancelar',
        preConfirm: () => {
            const amount = document.getElementById('swal-amount').value;
            const note = document.getElementById('swal-note').value;
            if (!note) {
                Swal.showValidationMessage('Debes ingresar una nota o número de comprobante');
            }
            return { amount_paid: amount, manual_payment_note: note };
        },
    });

    if (formValues) {
        router.post(route('superadmin.bingo-rooms.approve-manual', room.id), formValues, {
            preserveScroll: true,
            onSuccess: () => Swal.fire('Activada', `La sala ${room.code} ya está lista para jugar.`, 'success'),
        });
    }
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

const openWompiCheckout = async (room) => {
    try {
        const { data } = await axios.get(route('superadmin.bingo-rooms.wompi', room.id));

        if (!data?.public_key || !data?.signature_integrity || !data?.reference || !data?.amount_in_cents) {
            throw new Error('Datos de Wompi incompletos');
        }

        await loadWompiWidget();

        const checkout = new window.WidgetCheckout({
            currency: data.currency,
            amountInCents: data.amount_in_cents,
            reference: data.reference,
            publicKey: data.public_key,
            signature: { integrity: data.signature_integrity },
            redirectUrl: data.redirect_url,
        });

        checkout.open((result) => {
            const transaction = result?.transaction;
            if (transaction?.status === 'APPROVED') {
                Swal.fire('¡Pago Aprobado!', 'La sala se activará en unos segundos.', 'success');
                router.reload({ only: ['rooms'] });
            } else if (transaction?.status && ['DECLINED', 'ERROR', 'VOIDED'].includes(transaction.status)) {
                Swal.fire('Pago no completado', `Estado de la transacción: ${transaction.status}`, 'warning');
            }
        });
    } catch (err) {
        const msg = err?.response?.data?.message || 'No se pudo iniciar la pasarela de pago Wompi.';
        Swal.fire('Error', msg, 'error');
    }
};

const deleteRoom = async (room) => {
    const result = await Swal.fire({
        title: `¿Eliminar sala ${room.code}?`,
        text: `Se borrará "${room.name}" permanentemente. Esta acción no se puede deshacer.`,
        icon: 'warning',
        showCancelButton: true,
        confirmButtonColor: '#e11d48',
        cancelButtonColor: '#334155',
        confirmButtonText: 'Sí, eliminar sala',
        cancelButtonText: 'Cancelar',
    });

    if (result.isConfirmed) {
        router.delete(route('superadmin.bingo-rooms.destroy', room.id), {
            preserveScroll: true,
            onSuccess: () => Swal.fire('Eliminada', `La sala ${room.code} fue eliminada.`, 'success'),
            onError: (errors) => Swal.fire('No permitido', errors.delete || 'No se pudo eliminar esta sala.', 'error'),
        });
    }
};
</script>

<template>

    <Head title="Salas Registradas - Super Admin" />

    <AuthenticatedLayout>
        <template #header>
            <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-2">
                <div>
                    <h2 class="font-bold text-xl text-white leading-tight">
                        Salas Registradas
                    </h2>
                    <p class="text-xs text-slate-400 mt-0.5">
                        Administra salas activas, caja, pagos y acceso directo al estudio de flyers
                    </p>
                </div>
                <div class="flex items-center gap-2 self-start sm:self-auto">
                    <Link :href="route('superadmin.bingo-rooms.create')"
                        class="text-xs font-bold px-3.5 py-1.5 rounded-full bg-blue-600 hover:bg-blue-500 text-white border border-white/85 shadow-[0_0_14px_rgba(255,255,255,0.45)] transition">
                        ＋ Nueva Sala & Flyer
                    </Link>
                    <span
                        class="text-xs font-semibold px-3 py-1 rounded-full bg-blue-500/15 text-blue-300 border border-white/80 shadow-[0_0_12px_rgba(255,255,255,0.45)]">
                        Consola Super Admin
                    </span>
                </div>
            </div>
        </template>

        <div class="py-5 max-w-7xl mx-auto px-4 sm:px-6 lg:px-8">
            <div
                class="rounded-2xl border-2 border-white/95 bg-[#0B0F19]/90 backdrop-blur-md p-5 shadow-[0_0_28px_rgba(255,255,255,0.65),inset_0_0_14px_rgba(255,255,255,0.22)]">
                <div
                    class="flex flex-col md:flex-row md:items-center md:justify-between gap-3 pb-4 border-b border-white/25">
                    <div>
                        <h3 class="text-base font-bold text-white">Listado de Salas ({{ filteredRooms.length }})</h3>
                        <p class="text-[11px] text-slate-400">
                            Busca por código, evento u organizador, y entra a la consola en vivo, resultados, caja o
                            flyer
                        </p>
                    </div>

                    <div class="flex flex-col sm:flex-row items-stretch sm:items-center gap-2.5">
                        <input v-model="searchQuery" type="text" placeholder="Buscar código, sala u organizador..."
                            class="rounded-xl border border-white/75 bg-[#0E1525] text-white placeholder-slate-500 text-xs px-3.5 py-2 focus:border-white focus:ring-white/40" />
                        <select v-model="statusFilter"
                            class="rounded-xl border border-white/75 bg-[#0E1525] text-white text-xs px-3 py-2 focus:border-white focus:ring-white/40">
                            <option value="all">Todos los estados</option>
                            <option value="ready">Lista</option>
                            <option value="live">En Vivo</option>
                            <option value="finished">Finalizada</option>
                            <option value="pending_payment">Pendiente Pago</option>
                        </select>
                    </div>
                </div>

                <div class="mt-4 overflow-x-auto">
                    <table class="min-w-full text-left text-xs text-slate-300">
                        <thead class="border-b border-white/20 text-[11px] uppercase text-slate-400">
                            <tr>
                                <th class="py-3 pr-4">Código / Evento</th>
                                <th class="py-3 px-4">Tipo / Organizador</th>
                                <th class="py-3 px-4">Reglas</th>
                                <th class="py-3 px-4">Programación</th>
                                <th class="py-3 px-4">Estado</th>
                                <th class="py-3 pl-4 text-right">Acciones</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-white/10">
                            <tr v-for="room in filteredRooms" :key="room.id" class="hover:bg-white/[0.03] transition">
                                <td class="py-3.5 pr-4">
                                    <div class="font-mono text-[11px] font-bold text-amber-300">{{ room.code }}</div>
                                    <div class="font-bold text-white text-sm">{{ room.name }}</div>
                                    <div v-if="room.prize_amount" class="text-[11px] text-emerald-300">
                                        Premio: {{ formatCOP(room.prize_amount) }}
                                    </div>
                                </td>

                                <td class="py-3.5 px-4">
                                    <span :class="room.billing_type === 'internal'
                                        ? 'bg-emerald-500/20 text-emerald-300 border-emerald-500/30'
                                        : 'bg-blue-500/20 text-blue-300 border-blue-500/30'"
                                        class="inline-block text-[10px] font-bold px-2 py-0.5 rounded border mb-1">
                                        {{ room.billing_type === 'internal' ? 'Autoconsumo' : 'Comercial' }}
                                    </span>
                                    <div class="text-white font-medium">{{ room.admin?.name || 'Sin asignar' }}</div>
                                    <div v-if="room.billing_type === 'paid'" class="text-[11px] text-slate-400">
                                        Orden: {{ formatCOP(room.calculated_price) }}
                                    </div>
                                </td>

                                <td class="py-3.5 px-4 text-[11px]">
                                    <div>{{ room.ball_type }} balotas • {{ room.max_rounds_allowed || 1 }} ronda(s)
                                    </div>
                                    <div class="text-slate-400">
                                        Cartones: {{ room.max_cards_allowed ? room.max_cards_allowed : 'Ilimitados' }}
                                    </div>
                                </td>

                                <td class="py-3.5 px-4 text-[11px] text-slate-300">
                                    {{ formatDateShort(room.scheduled_at) }}
                                </td>

                                <td class="py-3.5 px-4">
                                    <span :class="statusBadgeClass(room.status)"
                                        class="inline-block text-[10px] font-bold px-2.5 py-0.5 rounded-full border">
                                        {{ statusLabel(room.status) }}
                                    </span>
                                </td>

                                <td class="py-3.5 pl-4 text-right">
                                    <div class="inline-flex flex-wrap justify-end gap-1.5">
                                        <Link v-if="!isWalletRecharge(room)"
                                            :href="route('bingo-rooms.croupier', room.id)" :class="room.status === 'finished'
                                                ? 'bg-sky-600/80 hover:bg-sky-600'
                                                : 'bg-emerald-600/80 hover:bg-emerald-600'"
                                            class="px-2.5 py-1 rounded-lg text-white font-semibold transition">
                                            {{ room.status === 'finished' ? 'Resultados' : 'En Vivo' }}
                                        </Link>

                                        <Link v-if="room.enable_collection_control"
                                            :href="route('bingo-rooms.collection.show', room.id)"
                                            class="px-2.5 py-1 rounded-lg bg-amber-500/20 hover:bg-amber-500/30 text-amber-200 border border-amber-400/40 font-semibold transition">
                                            Caja
                                        </Link>

                                        <Link :href="route('superadmin.bingo-rooms.create', { room: room.id })"
                                            class="px-2.5 py-1 rounded-lg bg-indigo-600/80 hover:bg-indigo-600 text-white font-semibold transition">
                                            Flyer & QR
                                        </Link>

                                        <button v-if="isWalletRecharge(room)" type="button"
                                            @click="openRechargeDetails(room)"
                                            class="px-2.5 py-1 rounded-lg bg-cyan-600/80 hover:bg-cyan-600 text-white font-semibold transition">
                                            Bolsa / Pago
                                        </button>

                                        <template
                                            v-if="room.billing_type === 'paid' && room.payment_status !== 'approved'">
                                            <button type="button" @click="openWompiCheckout(room)"
                                                class="px-2.5 py-1 rounded-lg bg-blue-600 hover:bg-blue-500 text-white font-semibold transition">
                                                Wompi
                                            </button>
                                            <button type="button" @click="approveManual(room)"
                                                class="px-2.5 py-1 rounded-lg bg-slate-700 hover:bg-slate-600 text-white font-semibold transition">
                                                Aprobar
                                            </button>
                                        </template>

                                        <button type="button" @click="deleteRoom(room)"
                                            class="px-2.5 py-1 rounded-lg bg-rose-600/80 hover:bg-rose-600 text-white font-semibold transition">
                                            Eliminar
                                        </button>
                                    </div>
                                </td>
                            </tr>

                            <tr v-if="filteredRooms.length === 0">
                                <td colspan="6" class="py-10 text-center text-slate-400">
                                    No se encontraron salas con el filtro actual.
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>

                <div v-if="paginationLinks.length > 3"
                    class="mt-4 pt-3 border-t border-white/15 flex flex-wrap justify-end gap-1">
                    <template v-for="(link, index) in paginationLinks" :key="index">
                        <Link v-if="link.url" :href="link.url" v-html="link.label" :class="link.active
                            ? 'bg-blue-600 text-white border-white/80'
                            : 'bg-[#0E1525] text-slate-300 border-white/30 hover:border-white'"
                            class="px-3 py-1 rounded-lg border text-xs font-semibold transition" />
                        <span v-else v-html="link.label"
                            class="px-3 py-1 rounded-lg border border-white/10 text-xs text-slate-500" />
                    </template>
                </div>
            </div>
        </div>
    </AuthenticatedLayout>
</template>