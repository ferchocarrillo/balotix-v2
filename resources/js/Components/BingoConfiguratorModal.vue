<script setup>
import { ref, computed, watch } from 'vue';

const props = defineProps({
    tarifas: {
        type: Object,
        default: () => ({
            max_cartones_escala: 5000,
            pesos_por_punto: 100,
            paquete_default: 'familiar',
            paquetes: {
                familiar: {
                    codigo: 'familiar',
                    nombre: 'Familiar y Amigos',
                    precio_base: 10000,
                    salas_incluidas: 1,
                    rondas_incluidas: 1,
                    cartones_incluidos: 15,
                    max_salas: 1,
                    max_rondas: 1,
                    max_cartones: 15,
                    dias_incluidos: 1,
                    max_dias: 1,
                    precio_ronda_extra: 0,
                    precio_bloque_cartones: 0,
                    tamano_bloque_cartones: 10,
                    precio_dia_extra: 0,
                },
                empresas: {
                    codigo: 'empresas',
                    nombre: 'Empresas, Colegios y Oficinas',
                    precio_base: 30000,
                    salas_incluidas: 1,
                    rondas_incluidas: 1,
                    cartones_incluidos: 40,
                    max_salas: 1,
                    max_rondas: 3,
                    max_cartones: 50,
                    dias_incluidos: 1,
                    max_dias: 1,
                    precio_ronda_extra: 10000,
                    precio_bloque_cartones: 5000,
                    tamano_bloque_cartones: 10,
                    precio_dia_extra: 0,
                },
                eventos: {
                    codigo: 'eventos',
                    nombre: 'Pequeños Eventos con Recaudo',
                    precio_base: 80000,
                    salas_incluidas: 1,
                    rondas_incluidas: 1,
                    cartones_incluidos: 100,
                    max_salas: 1,
                    max_rondas: 5,
                    max_cartones: 5000,
                    dias_incluidos: 1,
                    max_dias: 1,
                    precio_ronda_extra: 35000,
                    precio_bloque_cartones: 5000,
                    tamano_bloque_cartones: 10,
                    precio_dia_extra: 0,
                },
            },
            tutorial_video_url: '/videos/tutorial-organizador.mp4',
        }),
    },
    puedeUsarDemo: {
        type: Boolean,
        default: true,
    },
});

const emit = defineEmits(['close', 'continuar', 'activarDemo']);

const paquetesDisponibles = computed(() => {
    const raw = props.tarifas?.paquetes || {};
    const orden = ['familiar', 'empresas', 'eventos'];
    return orden
        .map((key) => raw[key])
        .filter(Boolean);
});

const paqueteSeleccionadoCodigo = ref(props.tarifas?.paquete_default || 'familiar');

const tierActual = computed(() => {
    const raw = props.tarifas?.paquetes || {};
    return raw[paqueteSeleccionadoCodigo.value]
        || raw.familiar
        || {
        codigo: 'familiar',
        nombre: 'Familiar y Amigos',
        precio_base: 10000,
        salas_incluidas: 1,
        rondas_incluidas: 1,
        cartones_incluidos: 15,
        max_salas: 1,
        max_rondas: 1,
        max_cartones: 15,
        dias_incluidos: 1,
        max_dias: 1,
        precio_ronda_extra: 0,
        precio_bloque_cartones: 0,
        tamano_bloque_cartones: 10,
        precio_dia_extra: 0,
    };
});

const minSalas = computed(() => Math.max(1, Number(tierActual.value.salas_incluidas || 1)));
const minRondas = computed(() => Math.max(1, Number(tierActual.value.rondas_incluidas || 1)));
const minCartones = computed(() => Math.max(10, Number(tierActual.value.cartones_incluidos || 15)));
const maxCartones = computed(() =>
    Math.max(
        minCartones.value,
        Math.min(
            Number(props.tarifas?.max_cartones_escala || 5000),
            Number(tierActual.value.max_cartones || minCartones.value)
        )
    )
);
const maxRondas = computed(() => Math.max(minRondas.value, Number(tierActual.value.max_rondas || minRondas.value)));
const maxDias = computed(() => Math.max(1, Number(tierActual.value.max_dias || 1)));
const tamanoBloque = computed(() => Math.max(1, Number(tierActual.value.tamano_bloque_cartones || 10)));

const precioBase = computed(() => Number(tierActual.value.precio_base) || 10000);
const precioRondaExtra = computed(() => Number(tierActual.value.precio_ronda_extra) || 0);
const precioBloqueCartones = computed(() => Number(tierActual.value.precio_bloque_cartones) || 0);
const precioDiaExtra = computed(() => Number(tierActual.value.precio_dia_extra) || 0);

const modalidad = ref('evento');
const salas = ref(1);
const rondas = ref(1);
const dias = ref(1);
const mostrarTutorial = ref(false);

const miles = ref(0);
const centenas = ref(0);
const decenas = ref(10);
const sincronizandoSelectores = ref(false);

const opcionesMiles = [0, 1000, 2000, 3000, 4000, 5000];
const opcionesCentenas = [0, 100, 200, 300, 400, 500, 600, 700, 800, 900];
const opcionesDecenas = [0, 10, 20, 30, 40, 50, 60, 70, 80, 90];

const descomponerCartones = (total) => {
    const clamped = Math.min(maxCartones.value, Math.max(minCartones.value, total));
    if (clamped >= 5000) {
        return { miles: 5000, centenas: 0, decenas: 0 };
    }
    const m = Math.floor(clamped / 1000) * 1000;
    const restoMiles = clamped - m;
    const c = Math.floor(restoMiles / 100) * 100;
    const d = Math.round((restoMiles - c) / 10) * 10;

    return {
        miles: Math.min(5000, m),
        centenas: Math.min(900, Math.max(0, c)),
        decenas: Math.min(90, Math.max(0, d)),
    };
};

const aplicarValorCartones = (nuevoTotal) => {
    const redondeado = Math.round((Number(nuevoTotal) || 0) / 10) * 10;
    let clamped = Math.min(maxCartones.value, Math.max(minCartones.value, redondeado));

    if (clamped === 0) {
        clamped = minCartones.value;
    }

    const partes = descomponerCartones(clamped);
    sincronizandoSelectores.value = true;
    miles.value = partes.miles;
    centenas.value = partes.centenas;
    decenas.value = partes.decenas;
    sincronizandoSelectores.value = false;
};

watch(miles, (nuevoMiles) => {
    if (sincronizandoSelectores.value) return;
    if (Number(nuevoMiles) >= 5000) {
        sincronizandoSelectores.value = true;
        miles.value = 5000;
        centenas.value = 0;
        decenas.value = 0;
        sincronizandoSelectores.value = false;
        return;
    }
    const suma = (Number(nuevoMiles) || 0) + (Number(centenas.value) || 0) + (Number(decenas.value) || 0);
    aplicarValorCartones(suma);
});

watch([centenas, decenas], ([nuevaCentena, nuevaDecena]) => {
    if (sincronizandoSelectores.value) return;
    if (Number(miles.value) >= 5000) {
        sincronizandoSelectores.value = true;
        centenas.value = 0;
        decenas.value = 0;
        sincronizandoSelectores.value = false;
        return;
    }
    const suma = (Number(miles.value) || 0) + (Number(nuevaCentena) || 0) + (Number(nuevaDecena) || 0);
    aplicarValorCartones(suma);
});

watch(
    paqueteSeleccionadoCodigo,
    () => {
        salas.value = minSalas.value;
        rondas.value = minRondas.value;
        dias.value = Math.max(1, Number(tierActual.value.dias_incluidos || 1));
        aplicarValorCartones(minCartones.value);
    },
    { immediate: true }
);

const cartones = computed(() => {
    const suma = (Number(miles.value) || 0) + (Number(centenas.value) || 0) + (Number(decenas.value) || 0);
    const redondeado = Math.round(suma / 10) * 10;
    return Math.min(maxCartones.value, Math.max(minCartones.value, redondeado));
});

const tutorialUrl = computed(() => props.tarifas?.tutorial_video_url || '/videos/tutorial-organizador.mp4');

const opcionesDias = computed(() => {
    const lista = [
        { value: 1, label: '1 día (24 horas desde el inicio)' },
        { value: 2, label: `2 días (+${formatoCOP(precioDiaExtra.value)})` },
        { value: 3, label: `3 días máx. (+${formatoCOP(precioDiaExtra.value * 2)})` },
    ];
    return lista.filter((item) => item.value <= maxDias.value);
});

const bloquesExtraCartones = computed(() => {
    if (cartones.value <= minCartones.value || precioBloqueCartones.value <= 0) return 0;
    return Math.ceil((cartones.value - minCartones.value) / tamanoBloque.value);
});

const desgloseAdicionales = computed(() => {
    const items = [];
    const extraRondas = Math.max(0, Number(rondas.value) - minRondas.value);
    const extraDias = Math.max(0, Number(dias.value) - Math.max(1, Number(tierActual.value.dias_incluidos || 1)));

    if (extraRondas > 0 && precioRondaExtra.value > 0) {
        items.push({
            label: `+${extraRondas} ronda(s) adicional(es)`,
            valor: extraRondas * precioRondaExtra.value,
        });
    }
    if (bloquesExtraCartones.value > 0) {
        const extraCartones = bloquesExtraCartones.value * tamanoBloque.value;
        items.push({
            label: `+${extraCartones} cartones (${bloquesExtraCartones.value} bloque(s) de ${tamanoBloque.value})`,
            valor: bloquesExtraCartones.value * precioBloqueCartones.value,
        });
    }
    if (extraDias > 0 && precioDiaExtra.value > 0) {
        items.push({
            label: `+${extraDias} día(s) extra de vigencia`,
            valor: extraDias * precioDiaExtra.value,
        });
    }

    return items;
});

const totalCalculado = computed(() => {
    const sumaExtras = desgloseAdicionales.value.reduce((acc, item) => acc + item.valor, 0);
    return precioBase.value + sumaExtras;
});

const formatoCOP = (valor) => {
    return new Intl.NumberFormat('es-CO', {
        style: 'currency',
        currency: 'COP',
        maximumFractionDigits: 0,
    }).format(valor || 0);
};

const enviarConfiguracion = () => {
    const safeSalas = Math.min(Number(tierActual.value.max_salas || 1), Math.max(minSalas.value, Number(salas.value) || minSalas.value));
    const safeRondas = Math.min(maxRondas.value, Math.max(minRondas.value, Number(rondas.value) || minRondas.value));
    const safeCartones = cartones.value;
    const safeDias = Math.min(maxDias.value, Math.max(1, Number(dias.value) || 1));

    emit('continuar', {
        paquete: tierActual.value.codigo,
        modalidad: modalidad.value,
        salas: safeSalas,
        rondas: safeRondas,
        cartones: safeCartones,
        dias: safeDias,
        total: totalCalculado.value,
    });
};
</script>

<template>
    <div
        class="relative grid grid-cols-1 md:grid-cols-[minmax(0,1fr)_minmax(0,1fr)] bg-[#0B0F19] text-white rounded-2xl border border-white/25 ring-1 ring-white/10 shadow-[0_0_30px_rgba(255,255,255,0.12)] overflow-hidden max-w-4xl w-full">
        <!-- Columna Izquierda: Configuración -->
        <div class="min-w-0 p-6 md:p-8 border-b md:border-b-0 md:border-r border-slate-800 space-y-4">
            <div class="flex items-center justify-between gap-2">
                <h2 class="text-xl font-bold tracking-tight">Configurar Bingo</h2>
                <button type="button" @click="$emit('close')"
                    class="shrink-0 w-7 h-7 rounded-lg flex items-center justify-center text-slate-400 hover:text-white hover:bg-slate-800 text-sm transition">
                    ✕
                </button>
            </div>

            <!-- Botón de Video Tutorial / Manual Rápido (Autoservicio) -->
            <button type="button" @click="mostrarTutorial = true"
                class="w-full flex items-center justify-between gap-3 rounded-xl border border-blue-500/35 bg-blue-500/10 hover:bg-blue-500/20 px-3.5 py-2.5 text-left transition group">
                <div class="flex items-center gap-2.5 min-w-0">
                    <span
                        class="shrink-0 w-7 h-7 rounded-lg bg-blue-600 text-white flex items-center justify-center text-xs shadow">
                        ▶
                    </span>
                    <div class="min-w-0">
                        <p class="text-xs font-bold text-blue-200 truncate group-hover:text-white">
                            Video guía: Cómo configurar y operar tu sala
                        </p>
                        <p class="text-[10px] text-slate-400 truncate">
                            Tutorial rápido paso a paso antes de contratar
                        </p>
                    </div>
                </div>
                <span
                    class="shrink-0 text-[11px] font-bold text-blue-300 group-hover:translate-x-0.5 transition-transform">
                    Ver →
                </span>
            </button>

            <!-- Selector de Paquete Estándar -->
            <div>
                <label class="block text-xs font-medium text-slate-400 mb-2">Paquete de evento</label>
                <div class="grid grid-cols-1 sm:grid-cols-3 gap-2 w-full">
                    <button v-for="tier in paquetesDisponibles" :key="tier.codigo" type="button"
                        @click="paqueteSeleccionadoCodigo = tier.codigo" :class="paqueteSeleccionadoCodigo === tier.codigo
                            ? 'bg-blue-600 border-blue-500 text-white shadow-lg shadow-blue-600/20'
                            : 'bg-[#111827] border-slate-800 text-slate-300 hover:border-slate-700'"
                        class="w-full py-2.5 px-2.5 rounded-xl border text-left transition flex flex-col justify-between">
                        <span class="text-xs font-bold leading-tight">{{ tier.nombre }}</span>
                        <span class="text-[11px] font-mono mt-1 opacity-90">{{ formatoCOP(tier.precio_base) }}</span>
                    </button>
                </div>
            </div>

            <!-- Opciones del Paquete -->
            <div class="space-y-3.5">
                <div>
                    <div class="flex justify-between text-xs mb-1">
                        <span class="text-slate-300">Salas incluidas</span>
                        <span class="text-slate-400">{{ minSalas }} sala fija</span>
                    </div>
                    <input :value="salas" type="number" disabled
                        class="w-full bg-[#111827]/70 border border-slate-800 rounded-xl px-4 py-2 text-sm text-slate-300 cursor-not-allowed" />
                </div>

                <div>
                    <div class="flex justify-between text-xs mb-1">
                        <span class="text-slate-300">Rondas por sala</span>
                        <span class="text-slate-400">Mín. {{ minRondas }} · Máx. {{ maxRondas }} ({{
                            formatoCOP(precioRondaExtra) }} extra)</span>
                    </div>
                    <input v-model.number="rondas" type="number" :min="minRondas" :max="maxRondas"
                        :disabled="maxRondas <= minRondas"
                        class="w-full bg-[#111827] border border-slate-800 rounded-xl px-4 py-2 text-sm disabled:opacity-60 focus:border-blue-500 focus:outline-none" />
                </div>

                <!-- Selector modular de cartones: Miles · Centenas · Decenas (múltiplos de 10) -->
                <div>
                    <div class="flex justify-between items-center text-xs mb-1.5">
                        <span class="text-slate-300">Capacidad de cartones (múltiplos de 10)</span>
                        <span class="font-mono font-bold text-blue-300">
                            {{ cartones }} cartones
                            <template v-if="bloquesExtraCartones > 0">
                                (+{{ formatoCOP(bloquesExtraCartones * precioBloqueCartones) }})
                            </template>
                        </span>
                    </div>

                    <div class="grid grid-cols-3 gap-2">
                        <div>
                            <label class="block text-[10px] text-slate-400 mb-1">Miles</label>
                            <select v-model.number="miles" :disabled="maxCartones <= minCartones"
                                class="w-full bg-[#111827] border border-slate-800 rounded-xl px-2.5 py-2 text-xs text-white disabled:opacity-50 focus:border-blue-500 focus:outline-none">
                                <option v-for="m in opcionesMiles" :key="m" :value="m" :disabled="m > maxCartones">
                                    {{ m.toLocaleString('es-CO') }}
                                </option>
                            </select>
                        </div>

                        <div>
                            <label class="block text-[10px] text-slate-400 mb-1">Centenas</label>
                            <select v-model.number="centenas" :disabled="miles >= 5000 || maxCartones <= minCartones"
                                class="w-full bg-[#111827] border border-slate-800 rounded-xl px-2.5 py-2 text-xs text-white disabled:opacity-50 focus:border-blue-500 focus:outline-none">
                                <option v-for="c in opcionesCentenas" :key="c" :value="c">
                                    {{ c }}
                                </option>
                            </select>
                        </div>

                        <div>
                            <label class="block text-[10px] text-slate-400 mb-1">Decenas</label>
                            <select v-model.number="decenas" :disabled="miles >= 5000 || maxCartones <= minCartones"
                                class="w-full bg-[#111827] border border-slate-800 rounded-xl px-2.5 py-2 text-xs text-white disabled:opacity-50 focus:border-blue-500 focus:outline-none">
                                <option v-for="d in opcionesDecenas" :key="d" :value="d">
                                    {{ d }}
                                </option>
                            </select>
                        </div>
                    </div>

                    <p class="mt-1 text-[10px] text-slate-400">
                        Incluidos: {{ minCartones }} · Máx. del paquete: {{ maxCartones }} · Cada +{{ tamanoBloque }}
                        extra: {{
                            formatoCOP(precioBloqueCartones) }}
                    </p>
                </div>

                <div>
                    <div class="flex justify-between text-xs mb-1">
                        <label class="text-slate-300">Vigencia de la sala</label>
                        <span class="text-slate-400">Máx. {{ maxDias }} día(s)</span>
                    </div>
                    <select v-model.number="dias" :disabled="opcionesDias.length <= 1"
                        class="w-full bg-[#111827] border border-slate-800 rounded-xl px-4 py-2 text-sm disabled:opacity-70 focus:border-blue-500 focus:outline-none">
                        <option v-for="op in opcionesDias" :key="op.value" :value="op.value">
                            {{ op.label }}
                        </option>
                    </select>
                </div>
            </div>
        </div>

        <!-- Columna Derecha: Resumen y Demo -->
        <div class="min-w-0 p-6 md:p-8 flex flex-col justify-between bg-[#0E1320]">
            <div>
                <h3 class="text-lg font-bold mb-1">Resumen del Paquete</h3>
                <p class="text-xs text-blue-300 font-semibold mb-4">{{ tierActual.nombre }}</p>

                <div class="space-y-2.5 text-sm border-b border-slate-800 pb-4">
                    <div class="flex justify-between">
                        <span class="text-slate-400">Salas incluidas</span>
                        <span class="font-medium">{{ salas }}</span>
                    </div>
                    <div class="flex justify-between">
                        <span class="text-slate-400">Rondas por sala</span>
                        <span class="font-medium">{{ rondas }} / {{ maxRondas }} máx.</span>
                    </div>
                    <div class="flex justify-between">
                        <span class="text-slate-400">Cartones en sala</span>
                        <span class="font-medium">{{ cartones }} / {{ maxCartones }} máx.</span>
                    </div>
                    <div class="flex justify-between">
                        <span class="text-slate-400">Duración</span>
                        <span class="font-medium">{{ dias }} día(s)</span>
                    </div>
                </div>

                <!-- Desglose Transparente de Base y Adicionales -->
                <div class="py-3 border-b border-slate-800/80 space-y-1.5 text-xs">
                    <div class="flex justify-between gap-2 text-slate-300">
                        <span>Base ({{ minSalas }} sala · {{ minRondas }} ronda · {{ minCartones }} cart.)</span>
                        <span class="font-mono shrink-0">{{ formatoCOP(precioBase) }}</span>
                    </div>
                    <div v-for="(extra, idx) in desgloseAdicionales" :key="idx"
                        class="flex justify-between gap-2 text-emerald-300">
                        <span>{{ extra.label }}</span>
                        <span class="font-mono shrink-0">+{{ formatoCOP(extra.valor) }}</span>
                    </div>
                </div>

                <div class="flex items-baseline justify-between py-4">
                    <span class="text-base font-semibold text-slate-200">Total a Pagar (Recaudo Directo)</span>
                    <span class="text-2xl font-extrabold text-white">{{ formatoCOP(totalCalculado) }}</span>
                </div>

                <!-- Prueba Gratuita Controlada -->
                <div v-if="puedeUsarDemo"
                    class="bg-emerald-950/50 border border-emerald-800/60 rounded-xl p-4 space-y-2">
                    <div class="flex items-center justify-between">
                        <span class="text-xs font-bold text-emerald-400">🎁 Demo Técnica Gratuita</span>
                        <span class="text-[11px] text-emerald-300/70">1 uso por cuenta</span>
                    </div>
                    <p class="text-xs text-slate-300 leading-relaxed">
                        Prueba <strong>1 sala · 1 ronda · máx. 4 cartones</strong> para validar la experiencia en vivo
                        antes de contratar.
                    </p>
                    <button type="button" @click="$emit('activarDemo')"
                        class="text-xs font-semibold text-emerald-400 hover:text-emerald-300 underline">
                        Activar prueba de 4 cartones →
                    </button>
                </div>
            </div>

            <button type="button" @click="enviarConfiguracion"
                class="mt-6 w-full py-3 rounded-xl font-semibold text-sm text-white bg-gradient-to-r from-blue-600 to-indigo-600 hover:from-blue-500 hover:to-indigo-500 shadow-lg shadow-indigo-600/25 transition">
                Generar Orden de Recaudo
            </button>
        </div>

        <!-- Overlay de Video Tutorial / Manual Rápido -->
        <div v-if="mostrarTutorial"
            class="absolute inset-0 z-30 bg-[#070B14]/95 backdrop-blur-md p-5 sm:p-8 flex flex-col justify-between">
            <div class="flex items-center justify-between gap-3 border-b border-slate-800 pb-3">
                <div>
                    <span class="text-[10px] font-black uppercase tracking-wider text-blue-400">Manual Rápido de
                        Operación</span>
                    <h3 class="text-base sm:text-lg font-bold text-white">Cómo configurar y dirigir tu Bingo en Balotix
                        2.0</h3>
                </div>
                <button type="button" @click="mostrarTutorial = false"
                    class="px-3 py-1.5 rounded-xl bg-slate-800 hover:bg-slate-700 text-xs font-bold text-white transition">
                    ✕ Volver al cotizador
                </button>
            </div>

            <div
                class="my-4 flex-1 flex items-center justify-center rounded-2xl border border-slate-800 bg-black overflow-hidden">
                <video :src="tutorialUrl" controls autoplay playsinline
                    class="w-full h-full max-h-[340px] object-contain">
                    Tu navegador no soporta la reproducción de video.
                </video>
            </div>

            <div
                class="flex flex-col sm:flex-row sm:items-center justify-between gap-3 text-xs text-slate-300 border-t border-slate-800 pt-3">
                <span>1. Elige tus rondas y cartones · 2. Comparte tu enlace · 3. Aprueba pagos y canta las balotas en
                    vivo.</span>
                <button type="button" @click="mostrarTutorial = false"
                    class="shrink-0 px-4 py-2 rounded-xl bg-blue-600 hover:bg-blue-500 text-white font-bold transition">
                    Entendido, continuar
                </button>
            </div>
        </div>
    </div>
</template>