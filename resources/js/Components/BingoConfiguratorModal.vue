<script setup>
import { ref, computed, watch } from 'vue';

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
            max_rondas_por_sala: 5,
            max_dias_vigencia: 3,
            max_addon_renewals: 1,
            live_addon_surcharge_percent: 45,
            tutorial_video_url: '/videos/tutorial-organizador.mp4',
        }),
    },
    puedeUsarDemo: {
        type: Boolean,
        default: true,
    },
});

const emit = defineEmits(['close', 'continuar', 'activarDemo']);

const minSalas = computed(() => Math.max(1, Number(props.tarifas.salas_incluidas || 1)));
const minRondas = computed(() => 1);
const minCartones = computed(() => 10);
const maxCartones = computed(() => Math.max(5000, Number(props.tarifas.max_cartones_escala || 5000)));
const maxRondas = computed(() => Math.max(minRondas.value, Number(props.tarifas.max_rondas_por_sala || 5)));
const maxDias = computed(() => Math.max(1, Number(props.tarifas.max_dias_vigencia || 3)));

const precioBase = computed(() => Number(props.tarifas.precio_base) || 10000);
const precioSalaExtra = computed(() => Number(props.tarifas.precio_sala_extra) || 15000);
const precioRondaExtra = computed(() => Number(props.tarifas.precio_ronda_extra) || 4000);
const precioBloqueCartones = computed(() =>
    Number(props.tarifas.precio_bloque_cartones) || Number(props.tarifas.precio_carton_extra) || 10000
);
const precioDiaExtra = computed(() => Number(props.tarifas.precio_dia_extra) || 5000);

const modalidad = ref('evento');
const salas = ref(1);
const rondas = ref(1);
const dias = ref(1);
const mostrarTutorial = ref(false);

// Selectores modulares: inicia en 10 cartones (Miles: 0, Centenas: 0, Decenas: 10)
const miles = ref(0);
const centenas = ref(0);
const decenas = ref(10);
const sincronizandoSelectores = ref(false);

const opcionesMiles = [0, 1000, 2000, 3000, 4000, 5000];
const opcionesCentenas = [0, 100, 200, 300, 400, 500, 600, 700, 800, 900];
const opcionesDecenas = [0, 10, 20, 30, 40, 50, 60, 70, 80, 90];

const descomponerCartones = (total) => {
    const clamped = Math.min(maxCartones.value, Math.max(minCartones.value, total));
    const m = Math.floor(clamped / 1000) * 1000;
    const restoMiles = clamped - m;
    const c = Math.floor(restoMiles / 100) * 100;
    const d = Math.round((restoMiles - c) / 10) * 10;

    return {
        miles: Math.min(maxCartones.value, m),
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
    if (Number(nuevoMiles) >= maxCartones.value) {
        aplicarValorCartones(maxCartones.value);
        return;
    }
    const suma = (Number(nuevoMiles) || 0) + (Number(centenas.value) || 0) + (Number(decenas.value) || 0);
    aplicarValorCartones(suma);
});

watch([centenas, decenas], ([nuevaCentena, nuevaDecena]) => {
    if (sincronizandoSelectores.value) return;
    const suma = (Number(miles.value) || 0) + (Number(nuevaCentena) || 0) + (Number(nuevaDecena) || 0);
    aplicarValorCartones(suma);
});

const cartones = computed(() => {
    const suma = (Number(miles.value) || 0) + (Number(centenas.value) || 0) + (Number(decenas.value) || 0);
    const redondeado = Math.round(suma / 10) * 10;
    return Math.min(maxCartones.value, Math.max(minCartones.value, redondeado));
});

const tutorialUrl = computed(() => props.tarifas.tutorial_video_url || '/videos/tutorial-organizador.mp4');

const opcionesDias = computed(() => {
    const lista = [
        { value: 1, label: '1 día (24 horas desde el inicio)' },
        { value: 2, label: `2 días (+${formatoCOP(precioDiaExtra.value)} pre-registro)` },
        { value: 3, label: `3 días máx. (+${formatoCOP(precioDiaExtra.value * 2)} pre-registro)` },
    ];
    return lista.filter((item) => item.value <= maxDias.value);
});

const bloquesExtraCartones = computed(() =>
    Math.max(0, Math.floor((cartones.value - minCartones.value) / 10))
);

const desgloseAdicionales = computed(() => {
    if (modalidad.value === 'mensual') {
        return [];
    }

    const items = [];
    const extraSalas = Math.max(0, Number(salas.value) - minSalas.value);
    const extraRondas = Math.max(0, Number(rondas.value) - minRondas.value);
    const extraDias = Math.max(0, Number(dias.value) - 1);

    if (extraSalas > 0) {
        items.push({
            label: `+${extraSalas} sala(s) adicional(es)`,
            valor: extraSalas * precioSalaExtra.value,
        });
    }
    if (extraRondas > 0) {
        items.push({
            label: `+${extraRondas} ronda(s) adicional(es)`,
            valor: extraRondas * precioRondaExtra.value,
        });
    }
    if (bloquesExtraCartones.value > 0) {
        const extraCartones = bloquesExtraCartones.value * 10;
        items.push({
            label: `+${extraCartones} cartones (${bloquesExtraCartones.value} bloque(s) de 10)`,
            valor: bloquesExtraCartones.value * precioBloqueCartones.value,
        });
    }
    if (extraDias > 0) {
        items.push({
            label: `+${extraDias} día(s) extra de vigencia`,
            valor: extraDias * precioDiaExtra.value,
        });
    }

    return items;
});

const totalCalculado = computed(() => {
    if (modalidad.value === 'mensual') {
        return Number(props.tarifas.precio_plan_mensual) || 150000;
    }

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
    const safeSalas = Math.min(20, Math.max(minSalas.value, Number(salas.value) || minSalas.value));
    const safeRondas = Math.min(maxRondas.value, Math.max(minRondas.value, Number(rondas.value) || minRondas.value));
    const safeCartones = cartones.value;
    const safeDias = Math.min(maxDias.value, Math.max(1, Number(dias.value) || 1));

    emit('continuar', {
        modalidad: modalidad.value,
        salas: modalidad.value === 'mensual' ? 8 : safeSalas,
        rondas: modalidad.value === 'mensual' ? 5 : safeRondas,
        cartones: modalidad.value === 'mensual' ? 150 : safeCartones,
        dias: modalidad.value === 'mensual' ? 30 : safeDias,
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

            <!-- Selector de Modalidad (tamaño fijo blindado) -->
            <div>
                <label class="block text-xs font-medium text-slate-400 mb-2">Modalidad de servicio</label>
                <div class="grid grid-cols-2 gap-2.5 w-full">
                    <button type="button" @click="modalidad = 'evento'" :class="modalidad === 'evento'
                        ? 'bg-blue-600 border-blue-500 text-white shadow-lg shadow-blue-600/20'
                        : 'bg-[#111827] border-slate-800 text-slate-300 hover:border-slate-700'"
                        class="w-full h-10 px-3 rounded-xl border text-sm font-semibold flex items-center justify-center whitespace-nowrap transition">
                        Por Evento
                    </button>
                    <button type="button" @click="modalidad = 'mensual'" :class="modalidad === 'mensual'
                        ? 'bg-blue-600 border-blue-500 text-white shadow-lg shadow-blue-600/20'
                        : 'bg-[#111827] border-slate-800 text-slate-300 hover:border-slate-700'"
                        class="w-full h-10 px-3 rounded-xl border text-sm font-semibold flex items-center justify-center whitespace-nowrap transition">
                        Plan Mensual
                    </button>
                </div>
            </div>

            <!-- Opciones Por Evento -->
            <div v-if="modalidad === 'evento'" class="space-y-3.5">
                <div>
                    <div class="flex justify-between text-xs mb-1">
                        <span class="text-slate-300">Salas simultáneas</span>
                        <span class="text-slate-500">Mín. {{ minSalas }} ({{ formatoCOP(precioSalaExtra) }}
                            extra)</span>
                    </div>
                    <input v-model.number="salas" type="number" :min="minSalas" max="20"
                        class="w-full bg-[#111827] border border-slate-800 rounded-xl px-4 py-2 text-sm focus:border-blue-500 focus:outline-none" />
                </div>

                <div>
                    <div class="flex justify-between text-xs mb-1">
                        <span class="text-slate-300">Rondas por sala</span>
                        <span class="text-slate-500">Mín. {{ minRondas }} · Máx. {{ maxRondas }} ({{
                            formatoCOP(precioRondaExtra) }} c/u)</span>
                    </div>
                    <input v-model.number="rondas" type="number" :min="minRondas" :max="maxRondas"
                        class="w-full bg-[#111827] border border-slate-800 rounded-xl px-4 py-2 text-sm focus:border-blue-500 focus:outline-none" />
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
                            <select v-model.number="miles"
                                class="w-full bg-[#111827] border border-slate-800 rounded-xl px-2.5 py-2 text-xs text-white focus:border-blue-500 focus:outline-none">
                                <option v-for="m in opcionesMiles" :key="m" :value="m">
                                    {{ m.toLocaleString('es-CO') }}
                                </option>
                            </select>
                        </div>

                        <div>
                            <label class="block text-[10px] text-slate-400 mb-1">Centenas</label>
                            <select v-model.number="centenas" :disabled="miles >= maxCartones"
                                class="w-full bg-[#111827] border border-slate-800 rounded-xl px-2.5 py-2 text-xs text-white disabled:opacity-50 focus:border-blue-500 focus:outline-none">
                                <option v-for="c in opcionesCentenas" :key="c" :value="c">
                                    {{ c }}
                                </option>
                            </select>
                        </div>

                        <div>
                            <label class="block text-[10px] text-slate-400 mb-1">Decenas</label>
                            <select v-model.number="decenas" :disabled="miles >= maxCartones"
                                class="w-full bg-[#111827] border border-slate-800 rounded-xl px-2.5 py-2 text-xs text-white disabled:opacity-50 focus:border-blue-500 focus:outline-none">
                                <option v-for="d in opcionesDecenas" :key="d" :value="d">
                                    {{ d }}
                                </option>
                            </select>
                        </div>
                    </div>

                    <p class="mt-1 text-[10px] text-slate-400">
                        Mín. {{ minCartones }} incluidos · Máx. {{ maxCartones }} · Cada +10 extra: {{
                            formatoCOP(precioBloqueCartones) }}
                    </p>
                </div>

                <div>
                    <div class="flex justify-between text-xs mb-1">
                        <label class="text-slate-300">Vigencia de la sala</label>
                        <span class="text-slate-500">Máx. {{ maxDias }} días</span>
                    </div>
                    <select v-model.number="dias"
                        class="w-full bg-[#111827] border border-slate-800 rounded-xl px-4 py-2 text-sm focus:border-blue-500 focus:outline-none">
                        <option v-for="op in opcionesDias" :key="op.value" :value="op.value">
                            {{ op.label }}
                        </option>
                    </select>
                </div>

                <!-- Aviso de política de ampliación (sin afectar botones superiores) -->
                <div
                    class="rounded-xl border border-amber-500/30 bg-amber-500/10 p-3 text-[11px] text-amber-200 leading-snug">
                    <strong class="text-amber-300">⚠️ Política de ampliación posterior:</strong>
                    Cada sala admite <strong>máximo {{ tarifas.max_addon_renewals ?? 1 }} única ampliación</strong>
                    después de creada,
                    con un recargo operativo del <strong>+{{ tarifas.live_addon_surcharge_percent ?? 45 }}%</strong>.
                    Contrata hoy tus
                    rondas y cartones completos para asegurar la tarifa preferencial.
                </div>
            </div>

            <!-- Opciones Plan Mensual -->
            <div v-else class="bg-[#111827] border border-slate-800 rounded-xl p-4 space-y-2.5 text-sm text-slate-300">
                <p class="font-semibold text-white">Ideal para organizadores frecuentes y streamers</p>
                <ul class="space-y-1.5 text-xs text-slate-400">
                    <li>✓ Hasta 8 salas al mes (24 h de vigencia c/u)</li>
                    <li>✓ Hasta 5 rondas por cada sala</li>
                    <li>✓ Hasta 150 cartones por sala incluidos</li>
                    <li>✓ 30 días de acceso continuo con Estudio Flyer IA</li>
                </ul>
            </div>
        </div>

        <!-- Columna Derecha: Resumen y Demo -->
        <div class="min-w-0 p-6 md:p-8 flex flex-col justify-between bg-[#0E1320]">
            <div>
                <h3 class="text-lg font-bold mb-5">Resumen del Paquete</h3>

                <div class="space-y-2.5 text-sm border-b border-slate-800 pb-4">
                    <div class="flex justify-between">
                        <span class="text-slate-400">Salas simultáneas</span>
                        <span class="font-medium">{{ modalidad === 'mensual' ? 'Hasta 8 / mes' : salas }}</span>
                    </div>
                    <div class="flex justify-between">
                        <span class="text-slate-400">Rondas por sala</span>
                        <span class="font-medium">{{ modalidad === 'mensual' ? 'Hasta 5 / sala' : rondas }}</span>
                    </div>
                    <div class="flex justify-between">
                        <span class="text-slate-400">Cartones por sala</span>
                        <span class="font-medium">{{ modalidad === 'mensual' ? 'Hasta 150 / sala' : cartones }}</span>
                    </div>
                    <div class="flex justify-between">
                        <span class="text-slate-400">Duración</span>
                        <span class="font-medium">{{ modalidad === 'mensual' ? '30 días' : `${dias} día(s)` }}</span>
                    </div>
                </div>

                <!-- Desglose Transparente de Base y Adicionales -->
                <div v-if="modalidad === 'evento'" class="py-3 border-b border-slate-800/80 space-y-1.5 text-xs">
                    <div class="flex justify-between gap-2 text-slate-300">
                        <span>Paquete base ({{ minSalas }} sala · {{ minRondas }} ronda · {{ minCartones }}
                            cart.)</span>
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
                        antes de
                        contratar.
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
```[cite: 6, 7]

### Próximos pasos para compilar y desplegar

1. **En tu máquina local (`Herd`):**
```powershell
cd C:\Users\Admin\Herd\sites\balotix-v2
npm run build
git status
git add resources/js/Components/BingoConfiguratorModal.vue public/build/manifest.json
git commit -m "fix(configurator): sync miles, centenas and decenas with 5000 max cap"
git push origin main