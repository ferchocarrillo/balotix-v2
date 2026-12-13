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
            max_cartones_escala: 5000,
            pesos_por_punto: 100,
            paquete_default: 'familiar',
            paquetes: {},
            bolsa: {
                recarga_minima: 20000,
                precio_apertura_sala: 15000,
                precio_ronda_extra: 12000,
                precio_carton_fijo: 450,
                escala_puntos: 0.25,
                pesos_por_punto_comercial: 4000,
            },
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
            titular: 'Fernando Alexander Carrillo Leon',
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
    avalComercial: {
        type: Object,
        default: () => ({
            estado: 'no_solicitado',
            saldo_bolsa: 0,
            email_verificado_otp: false,
            whatsapp_verificado_otp: false,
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

// Recarga de Bolsa de Dinero Comercial
const montoRecargaBolsa = ref(props.tarifas?.bolsa?.recarga_minima || 20000);
const recargandoBolsa = ref(false);

// Creación de Sala desde Bolsa Comercial (por demanda)
const mostrarModalSalaBolsa = ref(false);
const creandoSalaBolsa = ref(false);

const formSalaBolsa = ref({
    nombre_sala: '',
    rondas: 1,
    cartones: 20,
    ball_type: '75',
    scheduled_at: '',
});

const resumenConsumoBolsa = computed(() => {
    const bolsa = props.tarifas?.bolsa || {};
    const apertura = Number(bolsa.precio_apertura_sala ?? 15000);
    const precioRondaExtra = Number(bolsa.precio_ronda_extra ?? 12000);
    const precioCarton = Number(bolsa.precio_carton_fijo ?? 450);
    const maxCartones = Number(bolsa.max_cartones_escala ?? props.tarifas?.max_cartones_escala ?? 5000);

    const rondas = Math.max(1, Number(formSalaBolsa.value.rondas || 1));
    const rondasExtra = Math.max(0, rondas - 1);
    const cartones = Math.max(0, Math.min(maxCartones, Number(formSalaBolsa.value.cartones || 0)));

    const costoApertura = apertura;
    const costoRondasExtra = rondasExtra * precioRondaExtra;
    const costoCartones = cartones * precioCarton;
    const total = costoApertura + costoRondasExtra + costoCartones;
    const saldoActual = Number(props.avalComercial?.saldo_bolsa || 0);

    return {
        rondas,
        rondasExtra,
        cartones,
        costoApertura,
        costoRondasExtra,
        costoCartones,
        total,
        saldoActual,
        saldoSuficiente: saldoActual >= total,
        faltante: Math.max(0, total - saldoActual),
    };
});

// Estado y formulario de Aval Comercial (Persona Natural / Promotor)
const mostrarModalAval = ref(false);
const solicitudRegistradaEnSesion = ref(false);
const enviandoAval = ref(false);
const enviandoOtp = ref({ email: false, whatsapp: false });
const verificandoOtp = ref({ email: false, whatsapp: false });
const codigoOtpEmail = ref('');
const codigoOtpWhatsapp = ref('');
const avisoOtp = ref({ email: '', whatsapp: '' });
const archivoCedula = ref(null);

const formAval = ref({
    nombre_responsable: user.value.name || '',
    numero_cedula: '',
    ciudad_departamento: '',
    correo_contacto: user.value.email || '',
    whatsapp_contacto: '',
    canal_convocatoria: '',
    frecuencia_estimada: 'Semanal (1 a 3 jornadas)',
    acepta_reglas_bolsa: false,
});

const puedeVerificarOtp = computed(() => {
    return solicitudRegistradaEnSesion.value || (props.avalComercial?.estado && props.avalComercial.estado !== 'no_solicitado');
});

const estadoAvalLabel = computed(() => {
    const mapa = {
        no_solicitado: 'Paso 1: Registro de Solicitud',
        verificando_contacto: 'Paso 2: Confirmar Correo y WhatsApp',
        pendiente_revision: 'Pendiente de Revisión',
        aprobado_comercial: 'Comercial Avalado · Bolsa Habilitada',
        rechazado: 'Aval No Aprobado',
    };
    return mapa[props.avalComercial?.estado] || 'Paso 1: Registro de Solicitud';
});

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

const onSeleccionarCedula = (event) => {
    const file = event?.target?.files?.[0] || null;
    archivoCedula.value = file;
};

const onInputOtp = (canal, event) => {
    const limpio = String(event?.target?.value || '').replace(/\D/g, '').slice(0, 6);
    if (canal === 'email') {
        codigoOtpEmail.value = limpio;
    } else {
        codigoOtpWhatsapp.value = limpio;
    }
    avisoOtp.value[canal] = '';
};

const enviarSolicitudAval = async () => {
    if (enviandoAval.value) return;

    if (!archivoCedula.value) {
        Swal.fire('Documento requerido', 'Adjunta una foto o PDF legible de tu cédula de ciudadanía.', 'warning');
        return;
    }

    if (!formAval.value.acepta_reglas_bolsa) {
        Swal.fire('Confirmación requerida', 'Debes aceptar las reglas de la Bolsa de Dinero comercial.', 'warning');
        return;
    }

    enviandoAval.value = true;
    try {
        const payload = new FormData();
        payload.append('nombre_responsable', formAval.value.nombre_responsable);
        payload.append('numero_cedula', formAval.value.numero_cedula);
        payload.append('ciudad_departamento', formAval.value.ciudad_departamento);
        payload.append('correo_contacto', formAval.value.correo_contacto);
        payload.append('whatsapp_contacto', formAval.value.whatsapp_contacto);
        payload.append('canal_convocatoria', formAval.value.canal_convocatoria || '');
        payload.append('frecuencia_estimada', formAval.value.frecuencia_estimada);
        payload.append('acepta_reglas_bolsa', formAval.value.acepta_reglas_bolsa ? '1' : '0');
        payload.append('soporte_cedula', archivoCedula.value);

        const { data } = await axios.post('/dashboard/aval-comercial/solicitar', payload, {
            headers: { 'Content-Type': 'multipart/form-data' },
        });

        solicitudRegistradaEnSesion.value = true;
        avisoOtp.value = { email: '', whatsapp: '' };

        Swal.fire(
            'Solicitud guardada',
            data.message || 'Ahora pulsa "Enviar código" en tu correo y WhatsApp para validar los códigos OTP.',
            'success'
        );
        router.reload({ only: ['avalComercial'] });
    } catch (err) {
        const errors = err?.response?.data?.errors;
        const firstError = errors ? Object.values(errors).flat()[0] : null;
        Swal.fire('Atención', firstError || err?.response?.data?.message || 'No se pudo registrar la solicitud.', 'error');
    } finally {
        enviandoAval.value = false;
    }
};

const enviarCodigoOtp = async (canal) => {
    if (!puedeVerificarOtp.value) {
        avisoOtp.value[canal] = 'Primero guarda la solicitud en el Paso 1.';
        return;
    }
    if (enviandoOtp.value[canal]) return;

    enviandoOtp.value[canal] = true;
    avisoOtp.value[canal] = '';

    try {
        const destino = canal === 'email' ? formAval.value.correo_contacto : formAval.value.whatsapp_contacto;
        const { data } = await axios.post('/dashboard/aval-comercial/otp/enviar', { canal, destino });

        avisoOtp.value[canal] = data.message || `Código enviado (${canal}). Revisa e ingresa los 6 dígitos.`;
        Swal.fire({
            toast: true,
            position: 'top-end',
            icon: 'info',
            title: data.message || `Código OTP enviado (${canal})`,
            showConfirmButton: false,
            timer: 2200,
        });
    } catch (err) {
        const msg = err?.response?.data?.message || 'No se pudo enviar el código OTP.';
        avisoOtp.value[canal] = msg;
        Swal.fire('Atención', msg, 'error');
    } finally {
        enviandoOtp.value[canal] = false;
    }
};

const verificarCodigoOtp = async (canal) => {
    if (!puedeVerificarOtp.value) {
        avisoOtp.value[canal] = 'Primero guarda la solicitud en el Paso 1.';
        return;
    }
    if (verificandoOtp.value[canal]) return;

    const codigo = (canal === 'email' ? codigoOtpEmail.value : codigoOtpWhatsapp.value).trim();

    if (!/^\d{6}$/.test(codigo)) {
        const msg = 'Primero pulsa "Enviar código" y escribe los 6 dígitos recibidos.';
        avisoOtp.value[canal] = msg;
        Swal.fire('Código pendiente', msg, 'warning');
        return;
    }

    verificandoOtp.value[canal] = true;
    avisoOtp.value[canal] = '';

    try {
        await axios.post('/dashboard/aval-comercial/otp/verificar', { canal, codigo });
        if (canal === 'email') codigoOtpEmail.value = '';
        if (canal === 'whatsapp') codigoOtpWhatsapp.value = '';

        Swal.fire({
            toast: true,
            position: 'top-end',
            icon: 'success',
            title: canal === 'email' ? 'Correo confirmado' : 'WhatsApp confirmado',
            showConfirmButton: false,
            timer: 1800,
        });

        router.reload({ only: ['avalComercial'] });
    } catch (err) {
        const msg = err?.response?.data?.message || 'Código OTP incorrecto o vencido.';
        avisoOtp.value[canal] = msg;
        Swal.fire('Atención', msg, 'error');
    } finally {
        verificandoOtp.value[canal] = false;
    }
};

const recargarBolsa = async () => {
    if (recargandoBolsa.value) return;
    const minima = Number(props.tarifas?.bolsa?.recarga_minima || 20000);
    const monto = Number(montoRecargaBolsa.value || 0);

    if (!Number.isFinite(monto) || monto < minima) {
        Swal.fire('Monto mínimo', `El monto de recarga debe ser de al menos ${formatoCOP(minima)} COP.`, 'warning');
        return;
    }

    recargandoBolsa.value = true;
    try {
        const { data } = await axios.post('/dashboard/bolsa/recargar', { monto });
        mostrarModalAval.value = false;
        ordenRecaudoActiva.value = data.orden;
        router.reload({ only: ['salasOrganizador', 'planActivo', 'statsSuperAdmin', 'avalComercial'] });
    } catch (err) {
        const errors = err?.response?.data?.errors;
        const firstError = errors ? Object.values(errors).flat()[0] : null;
        Swal.fire('Atención', firstError || err?.response?.data?.message || 'No se pudo generar la orden de recarga.', 'error');
    } finally {
        recargandoBolsa.value = false;
    }
};

const crearSalaConBolsa = async () => {
    if (creandoSalaBolsa.value) return;

    const r = resumenConsumoBolsa.value;
    if (r.rondas < 1 || r.cartones < 1) {
        Swal.fire('Datos incompletos', 'Indica al menos 1 ronda y 1 cartón para la sala.', 'warning');
        return;
    }

    if (!r.saldoSuficiente) {
        Swal.fire(
            'Saldo insuficiente en bolsa',
            `Necesitas ${formatoCOP(r.total)} COP y tienes ${formatoCOP(r.saldoActual)} COP. Te faltan ${formatoCOP(r.faltante)} COP.`,
            'warning'
        );
        return;
    }

    creandoSalaBolsa.value = true;
    try {
        const { data } = await axios.post('/dashboard/bolsa/crear-sala', {
            nombre_sala: formSalaBolsa.value.nombre_sala.trim() || null,
            rondas: r.rondas,
            cartones: r.cartones,
            ball_type: formSalaBolsa.value.ball_type,
            scheduled_at: formSalaBolsa.value.scheduled_at || null,
        });

        mostrarModalSalaBolsa.value = false;
        formSalaBolsa.value.nombre_sala = '';

        const salaId = data?.room?.id || data?.sala?.id || data?.id;
        await Swal.fire(
            '¡Sala creada!',
            'Se descontó de tu bolsa. Ahora pasarás a Caja para cargar jugadores/cartones o compartir el acceso.',
            'success'
        );

        if (salaId) {
            router.visit(route('bingo-rooms.collection.show', salaId));
        } else {
            router.reload({ only: ['salasOrganizador', 'planActivo', 'avalComercial'] });
        }
    } catch (err) {
        const errors = err?.response?.data?.errors;
        const firstError = errors ? Object.values(errors).flat()[0] : null;
        Swal.fire('Atención', firstError || err?.response?.data?.message || 'No se pudo crear la sala con bolsa.', 'error');
    } finally {
        creandoSalaBolsa.value = false;
    }
};

const solicitarOrdenManual = async (paquete) => {
    if (procesandoPago.value || !paquete) return;
    procesandoPago.value = true;

    try {
        const { data } = await axios.post('/dashboard/paquetes/solicitar-manual', paquete);
        ordenRecaudoActiva.value = data.orden;
        router.reload({ only: ['salasOrganizador', 'planActivo', 'statsSuperAdmin', 'avalComercial'] });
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

        router.reload({ only: ['salasOrganizador', 'planActivo', 'statsSuperAdmin', 'avalComercial'] });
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

                <div class="flex flex-wrap items-center gap-2.5">
                    <button v-if="!esSuperAdmin && avalComercial?.estado === 'aprobado_comercial'" type="button"
                        @click="mostrarModalSalaBolsa = true"
                        class="rounded-xl bg-emerald-500 px-3.5 py-2 text-xs sm:text-sm font-bold text-slate-950 hover:bg-emerald-400 transition shadow-[0_0_18px_rgba(16,185,129,0.3)]">
                        + Crear Sala por Bolsa
                    </button>

                    <button v-if="!esSuperAdmin" type="button" @click="mostrarModalAval = true"
                        class="rounded-xl border border-amber-400/45 bg-amber-500/15 px-3.5 py-2 text-xs sm:text-sm font-bold text-amber-200 hover:bg-amber-500/25 transition">
                        {{ avalComercial?.estado === 'aprobado_comercial' ? 'Bolsa y Aval' : 'Solicitar Aval Comercial'
                        }}
                    </button>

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
                        <div class="mt-1.5 text-[11px] text-slate-400">Paquetes por evento y bolsa comercial</div>
                    </div>

                    <div
                        class="rounded-2xl border border-blue-500/35 bg-[#0B101D]/95 p-5 backdrop-blur-xl ring-1 ring-inset ring-blue-400/15 shadow-[0_0_28px_-6px_rgba(59,130,246,0.28)]">
                        <div class="text-xs font-semibold text-blue-200/80">Organizadores Habilitados</div>
                        <div class="mt-2 text-2xl font-extrabold text-white">
                            {{ statsSuperAdmin.organizadores_activos }}
                        </div>
                        <div class="mt-1.5 text-[11px] text-slate-400">Cuentas B2B y promotores en plataforma</div>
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
                                Crea cuentas, revisa avales comerciales y controla estados activos.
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
                <div class="grid grid-cols-1 gap-5 lg:grid-cols-3">
                    <div
                        class="lg:col-span-2 rounded-2xl border border-blue-500/40 bg-gradient-to-r from-[#0B101D]/95 via-[#101930]/95 to-[#0B101D]/95 p-6 backdrop-blur-xl ring-1 ring-inset ring-blue-400/20 shadow-[0_0_32px_-5px_rgba(59,130,246,0.32)]">
                        <div class="flex flex-col md:flex-row md:items-center md:justify-between gap-4">
                            <div>
                                <span
                                    class="inline-block rounded-full bg-blue-500/15 border border-blue-400/40 px-3 py-0.5 text-[11px] font-semibold text-blue-300 mb-2">
                                    Estado de tu Cuenta
                                </span>
                                <h3 class="text-lg font-bold text-white">
                                    <template v-if="avalComercial?.estado === 'aprobado_comercial'">
                                        Operación Comercial Habilitada (Bolsa por Demanda)
                                    </template>
    <template v-else>
                                        {{ planActivo ? `Plan Activo: ${planActivo.nombre}` : 'Aún no tienes un paquete de salas activo' }}
                                    </template>
    </h3>
    <p class="mt-1 text-xs sm:text-sm text-slate-300">
        <template v-if="avalComercial?.estado === 'aprobado_comercial'">
                                        Crea salas a medida asignando <strong>rondas</strong> y <strong>cartones por
                                            demanda</strong> con cargo directo a tu saldo de bolsa ({{
                                                formatoCOP(avalComercial?.saldo_bolsa || 0) }}), o adquiere un paquete estándar
                                        si lo prefieres.
                                    </template>
        <template v-else-if="planActivo">
                                        Cupo disponible: <strong>{{ planActivo.salas_disponibles }} salas</strong> ·
                                        Hasta
                                        <strong>{{ planActivo.cartones_max }} cartones</strong> por evento.
                                    </template>
        <template v-else>
                                        Activa tu <strong>Demo Técnica Gratuita</strong> o elige un paquete
                                        (<em>Familiar y Amigos</em>, <em>Empresas, Colegios y Oficinas</em> o
                                        <em>Pequeños Eventos con Recaudo</em>) con recaudo directo.
                                    </template>
    </p>
</div>

<div class="flex flex-wrap items-center gap-3">
    <button v-if="avalComercial?.estado === 'aprobado_comercial'" type="button" @click="mostrarModalSalaBolsa = true"
        class="rounded-xl bg-emerald-500 px-4 py-2.5 text-xs sm:text-sm font-bold text-slate-950 shadow-[0_0_18px_rgba(16,185,129,0.28)] hover:bg-emerald-400 transition">
        + Crear Sala por Bolsa
    </button>

    <button v-if="!planActivo && puedeUsarDemo" type="button" @click="mostrarConfigurador = true"
        class="rounded-xl border border-emerald-400/50 bg-emerald-500/15 px-4 py-2.5 text-xs sm:text-sm font-bold text-emerald-300 shadow-[0_0_18px_rgba(16,185,129,0.2)] hover:bg-emerald-500/25 transition">
        Probar Demo Gratis
    </button>

    <button type="button" :disabled="procesandoPago" @click="mostrarConfigurador = true"
        class="rounded-xl bg-gradient-to-r from-blue-600 to-indigo-600 px-5 py-2.5 text-xs sm:text-sm font-bold text-white hover:from-blue-500 hover:to-indigo-500 disabled:opacity-50 transition shadow-[0_0_20px_rgba(59,130,246,0.4)]">
        {{ procesandoPago ? 'Generando orden...' : (planActivo ? 'Ampliar Cupo' :
        'Configurar Paquete') }}
    </button>
</div>
</div>
</div>

<div
    class="rounded-2xl border border-amber-500/35 bg-[#0B101D]/95 p-6 backdrop-blur-xl ring-1 ring-inset ring-amber-400/15 shadow-[0_0_28px_-6px_rgba(245,158,11,0.2)] flex flex-col justify-between">
    <div>
        <div class="flex items-center justify-between gap-2">
            <span
                class="inline-block rounded-full bg-amber-500/15 border border-amber-400/40 px-2.5 py-0.5 text-[11px] font-bold text-amber-300">
                {{ estadoAvalLabel }}
            </span>
            <span class="text-xs font-extrabold text-emerald-400">
                Bolsa: {{ formatoCOP(avalComercial?.saldo_bolsa || 0) }}
            </span>
        </div>

        <h4 class="mt-3 text-sm font-bold text-white">Perfil Comercial y Bolsa de Dinero</h4>
        <p class="mt-1 text-xs text-slate-300 leading-relaxed">
            <template v-if="avalComercial?.estado === 'aprobado_comercial'">
                                    Cuotas fijas: <strong>{{ formatoCOP(tarifas?.bolsa?.precio_apertura_sala || 15000)
                                        }}</strong> sala (Ronda 1),
                                    <strong>{{ formatoCOP(tarifas?.bolsa?.precio_ronda_extra || 12000) }}</strong> ronda
                                    extra y
                                    <strong>{{ formatoCOP(tarifas?.bolsa?.precio_carton_fijo || 450) }}</strong>/cartón
                                    fijo.
                                </template>
            <template v-else>
                                    Mientras validamos tu aval comercial (cédula + OTP correo/WhatsApp), puedes operar
                                    con los paquetes estándar sin interrupciones.
                                </template>
        </p>
    </div>

    <div class="mt-4 pt-3 border-t border-slate-800/80 flex flex-wrap items-center justify-between gap-2">
        <span class="text-[11px] text-slate-400">
            Recargas desde {{ formatoCOP(tarifas?.bolsa?.recarga_minima || 20000) }}
        </span>
        <div class="flex items-center gap-2">
            <button v-if="avalComercial?.estado === 'aprobado_comercial'" type="button"
                @click="mostrarModalSalaBolsa = true"
                class="rounded-lg bg-emerald-500 px-3 py-1.5 text-xs font-bold text-slate-950 hover:bg-emerald-400 transition">
                + Crear Sala
            </button>
            <button type="button" @click="mostrarModalAval = true"
                class="rounded-lg bg-amber-500/20 border border-amber-400/40 px-3 py-1.5 text-xs font-bold text-amber-200 hover:bg-amber-500/30 transition">
                {{ avalComercial?.estado === 'aprobado_comercial' ? 'Recargar / Reglas' : 'Gestionar Aval' }}
            </button>
        </div>
    </div>
</div>
</div>

<div
    class="rounded-2xl border border-blue-500/35 bg-[#0B101D]/95 p-6 backdrop-blur-xl ring-1 ring-inset ring-blue-400/15 shadow-[0_0_32px_-6px_rgba(59,130,246,0.28)]">
    <div class="flex items-center justify-between mb-6">
        <div>
            <h3 class="text-base font-bold text-white">Mis Salas de Bingo</h3>
            <p class="text-xs text-slate-400">Ingresa a Caja para cargar/importar cartones o compartir el
                QR, y luego abre Cabina para sortear</p>
        </div>
    </div>

    <div v-if="salasOrganizador.length === 0"
        class="rounded-xl border border-dashed border-blue-500/30 bg-[#070B14]/70 py-12 px-4 text-center">
        <p class="text-sm font-semibold text-white">No tienes salas creadas todavía</p>
        <p class="mt-1.5 text-xs text-slate-300 max-w-md mx-auto">
            <template v-if="avalComercial?.estado === 'aprobado_comercial'">
                                Pulsa <strong>+ Crear Sala por Bolsa</strong> para asignar rondas y cartones por demanda
                                con tu saldo disponible.
                            </template>
            <template v-else>
                                Activa tu demo gratuita o adquiere un paquete para crear tu primera sala con código
                                único y
                                cartones verificados.
                            </template>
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

                <div v-else class="flex items-center gap-2">
                    <Link :href="route('bingo-rooms.collection.show', sala.id)"
                        class="rounded-lg bg-emerald-500 px-3 py-1.5 text-xs font-bold text-slate-950 hover:bg-emerald-400 transition">
                    Caja / Cartones →
                    </Link>

                    <Link :href="`/bingo-rooms/${sala.id}/croupier`"
                        class="rounded-lg border border-blue-500/40 bg-blue-600/20 px-2.5 py-1.5 text-xs font-bold text-blue-200 hover:bg-blue-600/35 transition">
                    Cabina
                    </Link>
                </div>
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

<!-- Modal Crear Sala por Demanda con Bolsa Comercial -->
<div v-if="mostrarModalSalaBolsa"
    class="fixed inset-0 z-50 flex items-center justify-center bg-black/80 p-4 backdrop-blur-sm overflow-y-auto">
    <div
        class="w-full max-w-lg rounded-2xl border border-emerald-500/40 bg-[#0B101D] p-6 text-slate-100 shadow-2xl space-y-4">
        <div class="flex items-start justify-between border-b border-slate-800 pb-3">
            <div>
                <span
                    class="inline-block rounded-full bg-emerald-500/15 border border-emerald-400/40 px-2.5 py-0.5 text-[11px] font-bold text-emerald-300">
                    Bolsa Comercial · Por Demanda
                </span>
                <h3 class="mt-1.5 text-lg font-extrabold text-white">Crear Sala y Asignar Rondas / Cartones</h3>
                <p class="text-xs text-slate-400">
                    Saldo disponible: <strong class="text-emerald-400">{{
                        formatoCOP(resumenConsumoBolsa.saldoActual)
                        }}</strong>
                </p>
            </div>
            <button type="button" @click="mostrarModalSalaBolsa = false"
                class="text-slate-400 hover:text-white text-lg">✕</button>
        </div>

        <form @submit.prevent="crearSalaConBolsa" class="space-y-3.5 text-xs">
            <div>
                <label class="block text-slate-300 mb-1">Nombre de la sala (opcional)</label>
                <input v-model="formSalaBolsa.nombre_sala" type="text" placeholder="Ej: Bingo Nocturno Comercial"
                    class="w-full rounded-xl border border-slate-700 bg-[#0E1526] px-3 py-2 text-white" />
            </div>

            <div class="grid grid-cols-1 sm:grid-cols-3 gap-3">
                <div>
                    <label class="block text-slate-300 mb-1">Rondas (1 base + extras)</label>
                    <input v-model.number="formSalaBolsa.rondas" type="number" min="1" max="50" required
                        class="w-full rounded-xl border border-slate-700 bg-[#0E1526] px-3 py-2 text-white" />
                </div>
                <div>
                    <label class="block text-slate-300 mb-1">Cartones por demanda</label>
                    <input v-model.number="formSalaBolsa.cartones" type="number" min="1"
                        :max="tarifas?.bolsa?.max_cartones_escala || 5000" required
                        class="w-full rounded-xl border border-slate-700 bg-[#0E1526] px-3 py-2 text-white" />
                </div>
                <div>
                    <label class="block text-slate-300 mb-1">Tipo de balotas</label>
                    <select v-model="formSalaBolsa.ball_type"
                        class="w-full rounded-xl border border-slate-700 bg-[#0E1526] px-3 py-2 text-white">
                        <option value="75">75 balotas</option>
                        <option value="90">90 balotas</option>
                    </select>
                </div>
            </div>

            <div>
                <label class="block text-slate-300 mb-1">Programación (opcional)</label>
                <input v-model="formSalaBolsa.scheduled_at" type="datetime-local"
                    class="w-full rounded-xl border border-slate-700 bg-[#0E1526] px-3 py-2 text-white" />
            </div>

            <div class="rounded-xl border border-slate-800 bg-[#070B14]/85 p-3.5 space-y-1.5">
                <div class="flex justify-between text-slate-300">
                    <span>Apertura sala (Ronda 1):</span>
                    <span>{{ formatoCOP(resumenConsumoBolsa.costoApertura) }}</span>
                </div>
                <div class="flex justify-between text-slate-300">
                    <span>Rondas extra ({{ resumenConsumoBolsa.rondasExtra }}):</span>
                    <span>{{ formatoCOP(resumenConsumoBolsa.costoRondasExtra) }}</span>
                </div>
                <div class="flex justify-between text-slate-300">
                    <span>Cartones ({{ resumenConsumoBolsa.cartones }}):</span>
                    <span>{{ formatoCOP(resumenConsumoBolsa.costoCartones) }}</span>
                </div>
                <div class="pt-2 border-t border-slate-800 flex justify-between font-extrabold text-sm">
                    <span class="text-white">Total a descontar de bolsa:</span>
                    <span :class="resumenConsumoBolsa.saldoSuficiente ? 'text-emerald-400' : 'text-rose-400'">
                        {{ formatoCOP(resumenConsumoBolsa.total) }}
                    </span>
                </div>
                <p v-if="!resumenConsumoBolsa.saldoSuficiente" class="text-[11px] text-rose-300 pt-1">
                    Te faltan {{ formatoCOP(resumenConsumoBolsa.faltante) }} en tu bolsa para crear esta sala.
                </p>
            </div>

            <div class="flex justify-end gap-2.5 pt-2 border-t border-slate-800">
                <button type="button" @click="mostrarModalSalaBolsa = false"
                    class="rounded-xl bg-slate-800 px-4 py-2 text-xs font-bold text-slate-200 hover:bg-slate-700">
                    Cancelar
                </button>
                <button type="submit" :disabled="creandoSalaBolsa || !resumenConsumoBolsa.saldoSuficiente"
                    class="rounded-xl bg-emerald-500 px-4 py-2 text-xs font-bold text-slate-950 hover:bg-emerald-400 disabled:opacity-50 transition">
                    {{ creandoSalaBolsa ? 'Creando...' : 'Crear Sala y Descontar' }}
                </button>
            </div>
        </form>
    </div>
</div>

<!-- Modal Aval Comercial y Verificación OTP -->
<div v-if="mostrarModalAval"
    class="fixed inset-0 z-50 flex items-center justify-center bg-black/80 p-4 backdrop-blur-sm overflow-y-auto">
    <div
        class="w-full max-w-2xl rounded-2xl border border-amber-500/40 bg-[#0B101D] p-6 text-slate-100 shadow-2xl space-y-5 max-h-[90vh] overflow-y-auto">
        <div class="flex items-start justify-between border-b border-slate-800 pb-3.5">
            <div>
                <span
                    class="inline-block rounded-full bg-amber-500/15 border border-amber-400/40 px-2.5 py-0.5 text-[11px] font-bold text-amber-300">
                    {{ estadoAvalLabel }}
                </span>
                <h3 class="mt-1.5 text-lg font-extrabold text-white">
                    {{
                    avalComercial?.estado === 'aprobado_comercial'
                    ? 'Aval Comercial Aprobado · Bolsa de Dinero'
                    : 'Aval Comercial para Bolsa de Dinero'
                    }}
                </h3>
                <p class="text-xs text-slate-400">
                    <template v-if="avalComercial?.estado === 'aprobado_comercial'">
                                Tu aval comercial está aprobado y activo. Aquí puedes consultar el saldo de tu bolsa,
                                generar una recarga y revisar las reglas vigentes.
                            </template>
                    <template v-else>
                                1) Guarda tu solicitud con tu cédula. 2) Luego solicita y valida los códigos OTP de
                                correo y
                                WhatsApp. Mientras se revisa, puedes usar los paquetes estándar sin demoras.
                            </template>
                </p>
            </div>
            <button type="button" @click="mostrarModalAval = false"
                class="text-slate-400 hover:text-white text-lg">✕</button>
        </div>

        <!-- Vista cuando el Aval Comercial ya está aprobado -->
        <div v-if="avalComercial?.estado === 'aprobado_comercial'" class="space-y-4 text-xs">
            <div class="rounded-xl border border-emerald-500/35 bg-emerald-500/10 p-4 space-y-2">
                <div class="flex items-center justify-between gap-2">
                    <span class="text-[11px] font-bold uppercase tracking-wider text-emerald-300">
                        Perfil Comercial Habilitado
                    </span>
                    <span class="text-sm font-extrabold text-emerald-400">
                        Bolsa: {{ formatoCOP(avalComercial?.saldo_bolsa || 0) }}
                    </span>
                </div>
                <p class="text-slate-200 leading-relaxed">
                    Ya cuentas con aval comercial aprobado para operar bajo el esquema de Bolsa de Dinero
                    comercial con cuotas fijas y sin depender de paquetes estándar.
                </p>
            </div>

            <div class="rounded-xl border border-slate-800 bg-[#070B14]/80 p-4 space-y-2 text-slate-300">
                <div class="text-[11px] font-bold uppercase tracking-wider text-amber-300">
                    Reglas Vigentes de Bolsa de Dinero
                </div>
                <ul class="list-disc pl-4 space-y-1.5 text-slate-300">
                    <li>
                        Recargas desde
                        <strong class="text-white">{{ formatoCOP(tarifas?.bolsa?.recarga_minima || 20000) }}
                            COP</strong>.
                    </li>
                    <li>
                        Apertura fija de sala (Ronda 1) a
                        <strong class="text-white">{{ formatoCOP(tarifas?.bolsa?.precio_apertura_sala || 15000)
                            }}
                            COP</strong>
                        y ronda extra a
                        <strong class="text-white">{{ formatoCOP(tarifas?.bolsa?.precio_ronda_extra || 12000) }}
                            COP</strong>.
                    </li>
                    <li>
                        Cartón asignado a
                        <strong class="text-white">{{ formatoCOP(tarifas?.bolsa?.precio_carton_fijo || 450) }}
                            COP</strong>
                        fijos sin descuento por volumen y escala de puntos comercial
                        ({{ tarifas?.bolsa?.escala_puntos ?? 0.25 }}x).
                    </li>
                </ul>
            </div>

            <form @submit.prevent="recargarBolsa"
                class="rounded-xl border border-amber-500/30 bg-[#070B14]/80 p-4 space-y-3">
                <div class="flex flex-col sm:flex-row sm:items-end gap-3">
                    <div class="flex-1">
                        <label class="block text-[11px] font-bold uppercase tracking-wider text-amber-300 mb-1">
                            Monto a Recargar (COP)
                        </label>
                        <input v-model.number="montoRecargaBolsa" type="number" step="1000"
                            :min="tarifas?.bolsa?.recarga_minima || 20000" required
                            class="w-full rounded-xl border border-slate-700 bg-[#0E1526] px-3 py-2 text-xs font-semibold text-white" />
                        <p class="mt-1 text-[11px] text-slate-400">
                            Mínimo: {{ formatoCOP(tarifas?.bolsa?.recarga_minima || 20000) }} COP. Se generará
                            una orden con referencia y canales de recaudo directo.
                        </p>
                    </div>

                    <div class="flex justify-end gap-2.5">
                        <button type="button" @click="mostrarModalAval = false"
                            class="rounded-xl bg-slate-800 px-4 py-2 text-xs font-bold text-slate-200 hover:bg-slate-700">
                            Cerrar
                        </button>
                        <button type="submit" :disabled="recargandoBolsa"
                            class="rounded-xl bg-amber-500 px-4 py-2 text-xs font-bold text-slate-950 hover:bg-amber-400 disabled:opacity-50 transition whitespace-nowrap">
                            {{ recargandoBolsa ? 'Generando...' : 'Recargar Bolsa' }}
                        </button>
                    </div>
                </div>
            </form>
        </div>

        <!-- Flujo de Solicitud y OTP cuando aún no está aprobado -->
        <template v-else>
                    <form @submit.prevent="enviarSolicitudAval" class="space-y-3.5 text-xs">
                        <div class="text-[11px] font-bold uppercase tracking-wider text-amber-300">
                            Paso 1 · Datos del Responsable y Soporte
                        </div>

                        <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                            <div>
                                <label class="block text-slate-300 mb-1">Nombres y apellidos del responsable</label>
                                <input v-model="formAval.nombre_responsable" type="text" required
                                    class="w-full rounded-xl border border-slate-700 bg-[#0E1526] px-3 py-2 text-white" />
                            </div>
                            <div>
                                <label class="block text-slate-300 mb-1">Número de cédula (CC)</label>
                                <input v-model="formAval.numero_cedula" type="text" required
                                    class="w-full rounded-xl border border-slate-700 bg-[#0E1526] px-3 py-2 text-white" />
                            </div>
                            <div>
                                <label class="block text-slate-300 mb-1">Ciudad / Departamento</label>
                                <input v-model="formAval.ciudad_departamento" type="text" required
                                    class="w-full rounded-xl border border-slate-700 bg-[#0E1526] px-3 py-2 text-white" />
                            </div>
                            <div>
                                <label class="block text-slate-300 mb-1">Frecuencia estimada de bingos</label>
                                <input v-model="formAval.frecuencia_estimada" type="text" required
                                    class="w-full rounded-xl border border-slate-700 bg-[#0E1526] px-3 py-2 text-white" />
                            </div>
                            <div>
                                <label class="block text-slate-300 mb-1">Correo de contacto</label>
                                <input v-model="formAval.correo_contacto" type="email" required
                                    class="w-full rounded-xl border border-slate-700 bg-[#0E1526] px-3 py-2 text-white" />
                            </div>
                            <div>
                                <label class="block text-slate-300 mb-1">WhatsApp de contacto</label>
                                <input v-model="formAval.whatsapp_contacto" type="text" required
                                    class="w-full rounded-xl border border-slate-700 bg-[#0E1526] px-3 py-2 text-white" />
                            </div>
                            <div>
                                <label class="block text-slate-300 mb-1">Canal o grupo de convocatoria
                                    (opcional)</label>
                                <input v-model="formAval.canal_convocatoria" type="text"
                                    placeholder='Ej: Link de Facebook, TikTok, Instagram o "Grupos de WhatsApp"'
                                    class="w-full rounded-xl border border-slate-700 bg-[#0E1526] px-3 py-2 text-white placeholder:text-slate-500" />
                            </div>
                            <div>
                                <label class="block text-slate-300 mb-1">Soporte de cédula (PDF, JPG, PNG · máx 5
                                    MB)</label>
                                <input type="file" accept=".pdf,.jpg,.jpeg,.png" @change="onSeleccionarCedula"
                                    class="w-full rounded-xl border border-slate-700 bg-[#0E1526] px-3 py-1.5 text-slate-300" />
                            </div>
                        </div>

                        <label
                            class="flex items-start gap-2.5 rounded-xl border border-slate-800 bg-[#070B14]/70 p-3 text-slate-300">
                            <input v-model="formAval.acepta_reglas_bolsa" type="checkbox"
                                class="mt-0.5 rounded border-slate-600" />
                            <span>
                                Acepto las reglas de la Bolsa de Dinero comercial: recargas desde <strong>$20.000
                                    COP</strong>,
                                apertura fija de sala (Ronda 1) a <strong>$15.000 COP</strong>, ronda extra a
                                <strong>$12.000
                                    COP</strong>,
                                cartón asignado a <strong>$450 COP</strong> fijos sin descuento por volumen y escala de
                                puntos
                                comercial (0,25x).
                            </span>
                        </label>

                        <div class="flex justify-end gap-2.5 pt-2 border-t border-slate-800">
                            <button type="button" @click="mostrarModalAval = false"
                                class="rounded-xl bg-slate-800 px-4 py-2 text-xs font-bold text-slate-200 hover:bg-slate-700">
                                Cerrar
                            </button>
                            <button type="submit" :disabled="enviandoAval"
                                class="rounded-xl bg-amber-500 px-5 py-2 text-xs font-bold text-slate-950 hover:bg-amber-400 disabled:opacity-50 transition">
                                {{ enviandoAval ? 'Guardando...' : 'Guardar Solicitud de Aval' }}
                            </button>
                        </div>
                    </form>

                    <div :class="puedeVerificarOtp ? 'opacity-100' : 'opacity-60'"
                        class="space-y-3 rounded-xl border border-slate-800 bg-[#070B14]/80 p-4 text-xs transition">
                        <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-1">
                            <span class="text-[11px] font-bold uppercase tracking-wider text-blue-300">
                                Paso 2 · Confirmación de Correo y WhatsApp (Código OTP)
                            </span>
                            <span class="text-[11px] text-slate-400">
                                Primero pulsa <strong>Enviar</strong> y luego escribe los 6 dígitos para
                                <strong>Validar</strong>
                            </span>
                        </div>

                        <p v-if="!puedeVerificarOtp"
                            class="rounded-lg border border-amber-500/30 bg-amber-500/10 px-3 py-2 text-[11px] text-amber-200">
                            Guarda primero tu solicitud en el Paso 1 para habilitar el envío y confirmación de códigos
                            OTP.
                        </p>

                        <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                            <div class="space-y-1.5">
                                <div class="flex items-center justify-between">
                                    <span class="font-bold text-white">OTP Correo Electrónico</span>
                                    <span
                                        :class="avalComercial?.email_verificado_otp ? 'text-emerald-400' : 'text-amber-300'"
                                        class="text-[11px] font-semibold">
                                        {{ avalComercial?.email_verificado_otp ? 'Verificado' : 'Pendiente' }}
                                    </span>
                                </div>
                                <div class="flex gap-2">
                                    <input :value="codigoOtpEmail" @input="onInputOtp('email', $event)" type="text"
                                        inputmode="numeric" maxlength="6" :disabled="!puedeVerificarOtp"
                                        placeholder="6 dígitos"
                                        class="w-full rounded-lg border border-slate-700 bg-[#0E1526] px-2.5 py-1.5 font-mono text-xs text-white disabled:opacity-50" />
                                    <button type="button" :disabled="!puedeVerificarOtp || enviandoOtp.email"
                                        @click="enviarCodigoOtp('email')"
                                        class="rounded-lg bg-slate-800 px-2.5 py-1.5 text-[11px] font-semibold text-blue-200 hover:bg-slate-700 disabled:opacity-50">
                                        {{ enviandoOtp.email ? '...' : 'Enviar' }}
                                    </button>
                                    <button type="button" :disabled="!puedeVerificarOtp || verificandoOtp.email"
                                        @click="verificarCodigoOtp('email')"
                                        class="rounded-lg bg-blue-600 px-2.5 py-1.5 text-[11px] font-semibold text-white hover:bg-blue-500 disabled:opacity-50">
                                        {{ verificandoOtp.email ? '...' : 'Validar' }}
                                    </button>
                                </div>
                                <p v-if="avisoOtp.email" class="text-[11px] text-amber-300">{{ avisoOtp.email }}</p>
                            </div>

                            <div class="space-y-1.5">
                                <div class="flex items-center justify-between">
                                    <span class="font-bold text-white">OTP WhatsApp</span>
                                    <span
                                        :class="avalComercial?.whatsapp_verificado_otp ? 'text-emerald-400' : 'text-amber-300'"
                                        class="text-[11px] font-semibold">
                                        {{ avalComercial?.whatsapp_verificado_otp ? 'Verificado' : 'Pendiente' }}
                                    </span>
                                </div>
                                <div class="flex gap-2">
                                    <input :value="codigoOtpWhatsapp" @input="onInputOtp('whatsapp', $event)"
                                        type="text" inputmode="numeric" maxlength="6" :disabled="!puedeVerificarOtp"
                                        placeholder="6 dígitos"
                                        class="w-full rounded-lg border border-slate-700 bg-[#0E1526] px-2.5 py-1.5 font-mono text-xs text-white disabled:opacity-50" />
                                    <button type="button" :disabled="!puedeVerificarOtp || enviandoOtp.whatsapp"
                                        @click="enviarCodigoOtp('whatsapp')"
                                        class="rounded-lg bg-slate-800 px-2.5 py-1.5 text-[11px] font-semibold text-blue-200 hover:bg-slate-700 disabled:opacity-50">
                                        {{ enviandoOtp.whatsapp ? '...' : 'Enviar' }}
                                    </button>
                                    <button type="button" :disabled="!puedeVerificarOtp || verificandoOtp.whatsapp"
                                        @click="verificarCodigoOtp('whatsapp')"
                                        class="rounded-lg bg-blue-600 px-2.5 py-1.5 text-[11px] font-semibold text-white hover:bg-blue-500 disabled:opacity-50">
                                        {{ verificandoOtp.whatsapp ? '...' : 'Validar' }}
                                    </button>
                                </div>
                                <p v-if="avisoOtp.whatsapp" class="text-[11px] text-amber-300">{{ avisoOtp.whatsapp }}
                                </p>
                            </div>
                        </div>
                    </div>
                </template>
    </div>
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

            <div class="flex items-center justify-between rounded-xl border border-slate-800 bg-[#0E1526] px-4 py-3">
                <div>
                    <div class="font-bold text-white">Davivienda ({{ canalesRecaudo.davivienda.tipo }})</div>
                    <div class="font-mono text-slate-300 mt-0.5">{{ canalesRecaudo.davivienda.numero }}</div>
                </div>
                <button type="button" @click="copiarTexto(canalesRecaudo.davivienda.numero, 'Cuenta Davivienda')"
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
