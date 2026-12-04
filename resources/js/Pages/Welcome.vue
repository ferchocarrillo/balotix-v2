<script setup>
import { ref, computed, onMounted, onBeforeUnmount } from 'vue';
import { Head, Link, router } from '@inertiajs/vue3';
import axios from 'axios';
import BingoConfiguratorModal from '@/Components/BingoConfiguratorModal.vue';

const props = defineProps({
    canLogin: Boolean,
    canRegister: Boolean,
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
});

const DEMO_DEVICE_USED_KEY = 'balotix_landing_demo_played_v1';
const DEMO_SESSION_CARD_KEY = 'balotix_landing_demo_card_slot';
const DEMO_BALL_INTERVAL_MS = 3500;

const mostrarConfigurador = ref(false);
const mostrarModalSala = ref(false);
const mostrarModalDemo = ref(false);
const codigoSala = ref('');

// Estado del bloqueo por dispositivo (1 partida demo por dispositivo)
const demoConsumidoEnDispositivo = ref(false);
const puedeJugarDemo = computed(() => Boolean(props.puedeUsarDemo) && !demoConsumidoEnDispositivo.value);

// Pool de 3 cartones genéricos: 1 por persona/sesión
const CARTONES_GENERICOS_DEMO = [
    {
        id: 'DEMO-1',
        serial: 'DEMO-01',
        grid: [
            [4, 18, 33, 49, 62],
            [11, 24, 41, 55, 70],
            [7, 19, 'FREE', 52, 68],
            [14, 29, 38, 60, 74],
            [2, 21, 44, 47, 65],
        ],
    },
    {
        id: 'DEMO-2',
        serial: 'DEMO-02',
        grid: [
            [1, 17, 31, 46, 61],
            [9, 25, 39, 53, 67],
            [5, 22, 'FREE', 50, 72],
            [13, 28, 36, 58, 71],
            [6, 16, 42, 54, 75],
        ],
    },
    {
        id: 'DEMO-3',
        serial: 'DEMO-03',
        grid: [
            [3, 19, 32, 48, 63],
            [10, 23, 40, 56, 69],
            [8, 20, 'FREE', 51, 66],
            [12, 27, 35, 59, 73],
            [2, 26, 43, 47, 74],
        ],
    },
];

// En el demo solo se habilita 1 patrón básico; el plan de pago habilita el resto
const patronDemo = {
    id: 'diagonal',
    nombre: 'Línea Diagonal (Patrón Demo)',
    celdas: ['0-0', '1-1', '2-2', '3-3', '4-4'],
};

const indiceCartonDemo = ref(0);
const cartonDemoAsignado = computed(
    () => CARTONES_GENERICOS_DEMO[indiceCartonDemo.value] || CARTONES_GENERICOS_DEMO[0]
);

const balotasSorteadasDemo = ref([]);
const balotasMarcadasDemo = ref(['2-2']);
const partidaDemoActiva = ref(false);
const partidaDemoFinalizada = ref(false);
const ganoDemo = ref(false);
let intervaloBalotasDemo = null;

const balotaActualDemo = computed(() =>
    balotasSorteadasDemo.value.length > 0
        ? balotasSorteadasDemo.value[balotasSorteadasDemo.value.length - 1]
        : null
);

const avancePatronDemo = computed(() =>
    patronDemo.celdas.filter((coord) => balotasMarcadasDemo.value.includes(coord)).length
);

const barajarArray = (items) => {
    const copia = [...items];
    for (let i = copia.length - 1; i > 0; i -= 1) {
        const j = Math.floor(Math.random() * (i + 1));
        [copia[i], copia[j]] = [copia[j], copia[i]];
    }
    return copia;
};

const marcarDispositivoComoUsado = async () => {
    demoConsumidoEnDispositivo.value = true;
    try {
        window.localStorage.setItem(DEMO_DEVICE_USED_KEY, '1');
    } catch {
        // Ignorar si el almacenamiento está restringido
    }

    try {
        await axios.post('/demo/consumir');
    } catch {
        // Si la ruta opcional aún no está registrada, el bloqueo local sigue operando
    }
};

const detenerSorteoDemo = () => {
    if (intervaloBalotasDemo) {
        clearInterval(intervaloBalotasDemo);
        intervaloBalotasDemo = null;
    }
    partidaDemoActiva.value = false;
};

const iniciarPartidaDemo = () => {
    if (!puedeJugarDemo.value || partidaDemoActiva.value || partidaDemoFinalizada.value) return;

    unlockBrowserAudio();
    marcarDispositivoComoUsado();

    balotasSorteadasDemo.value = [];
    balotasMarcadasDemo.value = ['2-2'];
    ganoDemo.value = false;
    partidaDemoActiva.value = true;

    const todosLosNumerosCarton = cartonDemoAsignado.value.grid
        .flat()
        .filter((n) => typeof n === 'number');

    const secuencia = barajarArray(todosLosNumerosCarton);
    let paso = 0;

    intervaloBalotasDemo = setInterval(() => {
        if (paso >= secuencia.length || ganoDemo.value) {
            detenerSorteoDemo();
            partidaDemoFinalizada.value = true;
            return;
        }
        balotasSorteadasDemo.value = [...balotasSorteadasDemo.value, secuencia[paso]];
        paso += 1;
    }, DEMO_BALL_INTERVAL_MS);
};

const alternarCeldaDemo = (fila, col, valor) => {
    if (valor === 'FREE' || partidaDemoFinalizada.value) return;
    if (!balotasSorteadasDemo.value.includes(valor)) return;

    const key = `${fila}-${col}`;
    if (balotasMarcadasDemo.value.includes(key)) {
        balotasMarcadasDemo.value = balotasMarcadasDemo.value.filter((k) => k !== key);
    } else {
        balotasMarcadasDemo.value = [...balotasMarcadasDemo.value, key];
    }
};

const cantarBingoDemo = () => {
    const completo = patronDemo.celdas.every((coord) => balotasMarcadasDemo.value.includes(coord));
    if (!completo) return;

    ganoDemo.value = true;
    detenerSorteoDemo();
    partidaDemoFinalizada.value = true;
};

const abrirDemoDesdeLanding = () => {
    unlockBrowserAudio();
    mostrarModalDemo.value = true;
};

const cerrarDemoModal = () => {
    detenerSorteoDemo();
    mostrarModalDemo.value = false;
};

const unlockBrowserAudio = () => {
    try {
        const AudioCtx = window.AudioContext || window.webkitAudioContext;
        if (AudioCtx) {
            const ctx = new AudioCtx();
            if (ctx.state === 'suspended') {
                ctx.resume().catch(() => { });
            }
        }
        sessionStorage.setItem('balotix_audio_unlocked', '1');
    } catch (e) {
        // Ignorar si el navegador restringe AudioContext
    }
};

const figurasDemo = [
    {
        id: 'diagonal',
        nombre: 'Línea Diagonal',
        categoria: 'Básicos',
        celdas: ['0-0', '1-1', '2-2', '3-3', '4-4'],
    },
    {
        id: 'letra-x',
        nombre: 'Letra X',
        categoria: 'Letras',
        celdas: ['0-0', '1-1', '2-2', '3-3', '4-4', '0-4', '1-3', '3-1', '4-0'],
    },
    {
        id: 'marco',
        nombre: 'Marco Completo',
        categoria: 'Básicos',
        celdas: [
            '0-0', '0-1', '0-2', '0-3', '0-4',
            '1-0', '1-4', '2-0', '2-4', '3-0', '3-4',
            '4-0', '4-1', '4-2', '4-3', '4-4',
        ],
    },
    {
        id: 'corazon',
        nombre: 'Corazón',
        categoria: 'Especiales',
        celdas: ['0-1', '0-3', '1-0', '1-2', '1-4', '2-0', '2-4', '3-1', '3-3', '4-2'],
    },
    {
        id: 'llena',
        nombre: 'Tabla Llena',
        categoria: 'Básicos',
        celdas: Array.from({ length: 25 }, (_, i) => `${Math.floor(i / 5)}-${i % 5}`),
    },
];

const figuraSeleccionada = ref(figurasDemo[1]);
const numerosMuestra = [
    [4, 18, 33, 49, 62],
    [11, 24, 41, 55, 70],
    [7, 19, 'FREE', 52, 68],
    [14, 29, 38, 60, 74],
    [2, 21, 44, 47, 65],
];
const letrasBingo = ['B', 'I', 'N', 'G', 'O'];

const celdaActiva = (fila, col) => {
    return figuraSeleccionada.value.celdas.includes(`${fila}-${col}`);
};

const faqAbierto = ref(0);
const preguntasFrecuentes = [
    {
        pregunta: '¿Mis invitados tienen que descargar alguna aplicación o registrarse?',
        respuesta:
            'No. Los jugadores ingresan directo desde el navegador de su celular (Chrome, Safari o Firefox) usando el enlace mágico o el código de sala que tú les compartes.',
    },
    {
        pregunta: '¿Cómo cobro o controlo quién puede jugar en mi sala?',
        respuesta:
            'Tú recaudas o gestionas la inscripción de tus invitados por tus propios medios (Nequi, efectivo, lista corporativa). Cuando un invitado solicita de 1 a 4 cartones, aparece como "Pendiente" en tu panel y tú lo apruebas en un solo clic.',
    },
    {
        pregunta: '¿Qué pasa si dos personas cantan ¡BINGO! al mismo tiempo?',
        respuesta:
            'El servidor registra cada canto validado con marca de tiempo en microsegundos y muestra al instante el ganador oficial y el orden exacto de desempate en pantalla.',
    },
    {
        pregunta: '¿Puedo jugar varias rondas con diferentes figuras usando los mismos cartones?',
        respuesta:
            'Sí. Al finalizar una ronda, reinicias el tablero con un clic manteniendo los mismos jugadores y cartones aprobados, y seleccionas la nueva figura ganadora para la siguiente ronda.',
    },
];

const formatoCOP = (valor) => {
    return new Intl.NumberFormat('es-CO', {
        style: 'currency',
        currency: 'COP',
        maximumFractionDigits: 0,
    }).format(valor);
};

const entrarASala = () => {
    if (!codigoSala.value.trim()) return;
    unlockBrowserAudio();
    router.visit(`/sala/${codigoSala.value.trim().toUpperCase()}`);
};

const manejarContinuarConfiguracion = (paquete) => {
    sessionStorage.setItem('balotix_paquete_pendiente', JSON.stringify(paquete));
    mostrarConfigurador.value = false;
    router.visit('/register');
};

const manejarActivarDemo = () => {
    mostrarConfigurador.value = false;
    abrirDemoDesdeLanding();
};

const seleccionarPlanDirecto = (tipo) => {
    if (tipo === 'demo') {
        abrirDemoDesdeLanding();
        return;
    }
    if (tipo === 'mensual') {
        manejarContinuarConfiguracion({
            modalidad: 'mensual',
            salas: 5,
            rondas: 99,
            cartones: 500,
            dias: 30,
            total: props.tarifas.precio_plan_mensual,
        });
        return;
    }
    mostrarConfigurador.value = true;
};

onMounted(() => {
    if (typeof window === 'undefined') return;
    try {
        demoConsumidoEnDispositivo.value = window.localStorage.getItem(DEMO_DEVICE_USED_KEY) === '1';

        let savedSlot = Number(window.sessionStorage.getItem(DEMO_SESSION_CARD_KEY));
        if (!Number.isInteger(savedSlot) || savedSlot < 0 || savedSlot >= CARTONES_GENERICOS_DEMO.length) {
            savedSlot = Math.floor(Math.random() * CARTONES_GENERICOS_DEMO.length);
            window.sessionStorage.setItem(DEMO_SESSION_CARD_KEY, String(savedSlot));
        }
        indiceCartonDemo.value = savedSlot;
    } catch {
        indiceCartonDemo.value = 0;
    }
});

onBeforeUnmount(() => {
    detenerSorteoDemo();
});
</script>

<template>

    <Head title="Balotix 2.0 — Plataforma SaaS para Bingos en Vivo" />

    <div class="relative min-h-screen text-slate-100 selection:bg-blue-600 selection:text-white">
        <div class="fixed inset-0 -z-20 bg-[#070B14]">
            <img src="/Imagenes/fondoBalotix.jpg" alt="Fondo Balotix 2.0"
                class="h-full w-full object-cover object-center" />
            <div class="absolute inset-0 bg-gradient-to-b from-[#070B14]/85 via-[#070B14]/70 to-[#070B14]/95" />
        </div>

        <header class="sticky top-0 z-40 border-b border-slate-800/70 bg-[#070B14]/80 backdrop-blur-md">
            <div class="mx-auto flex max-w-7xl items-center justify-between px-4 py-3.5 sm:px-6 lg:px-8">
                <Link href="/" class="flex items-center gap-2">
                    <div class="h-9 w-24 sm:w-28 overflow-hidden rounded-lg">
                        <img src="/Imagenes/logoBalotix.png" alt="Balotix 2.0"
                            class="h-full w-full object-cover object-center" />
                    </div>
                    <span
                        class="rounded-md bg-blue-500/15 px-2 py-0.5 text-[8px] font-semibold text-blue-300 border border-blue-500/30">
                        2.0
                    </span>
                </Link>

                <nav class="hidden md:flex items-center gap-7 text-sm font-medium text-slate-200">
                    <a href="#como-funciona" class="hover:text-white transition">Cómo funciona</a>
                    <a href="#figuras" class="hover:text-white transition">Figuras</a>
                    <a href="#planes" class="hover:text-white transition">Planes</a>
                    <a href="#faq" class="hover:text-white transition">Preguntas</a>
                </nav>

                <div class="flex items-center gap-3">
                    <button @click="mostrarModalSala = true"
                        class="rounded-xl border border-slate-600/80 bg-[#0B0F19]/85 px-3.5 py-2 text-xs sm:text-sm font-semibold text-slate-100 hover:border-blue-400 hover:text-white backdrop-blur-sm transition">
                        Entrar a Sala
                    </button>

                    <template v-if="$page.props.auth?.user">
                        <Link href="/dashboard"
                            class="rounded-xl bg-blue-600 px-4 py-2 text-xs sm:text-sm font-semibold text-white hover:bg-blue-500 transition shadow-lg shadow-blue-600/25">
                            Mi Panel
                        </Link>
                    </template>
                    <template v-else>
                        <Link v-if="canLogin" href="/login"
                            class="hidden sm:inline-block px-3 py-2 text-sm font-medium text-slate-200 hover:text-white transition">
                            Ingresar
                        </Link>
                        <button @click="mostrarConfigurador = true"
                            class="rounded-xl bg-gradient-to-r from-blue-600 to-indigo-600 px-4 py-2 text-xs sm:text-sm font-semibold text-white hover:from-blue-500 hover:to-indigo-500 transition shadow-lg shadow-indigo-600/30">
                            Crear Bingo
                        </button>
                    </template>
                </div>
            </div>
        </header>

        <section class="relative overflow-hidden pt-12 pb-20 sm:pt-16 sm:pb-28">
            <div class="mx-auto max-w-7xl px-4 sm:px-6 lg:px-8 text-center">
                <div
                    class="mx-auto mb-5 h-24 w-64 sm:h-28 sm:w-80 overflow-hidden rounded-2xl shadow-2xl shadow-blue-950/60 border border-slate-800/60">
                    <img src="/Imagenes/logoBalotix.png" alt="Balotix 2.0"
                        class="h-full w-full object-cover object-center scale-110" />
                </div>

                <div
                    class="inline-flex items-center gap-2 rounded-full border border-blue-400/30 bg-[#0B0F19]/80 px-4 py-1.5 text-xs font-semibold text-blue-300 backdrop-blur-md mb-6">
                    <span class="h-2 w-2 rounded-full bg-emerald-400 animate-pulse" />
                    Tecnología B2B para Eventos, Streamers y Empresas
                </div>

                <h1
                    class="mx-auto max-w-4xl text-4xl font-extrabold tracking-tight text-white sm:text-6xl leading-[1.1] drop-shadow-[0_4px_24px_rgba(0,0,0,0.85)]">
                    Organiza bingos digitales en tiempo real sin fricción y con
                    <span
                        class="bg-gradient-to-r from-blue-400 via-indigo-300 to-amber-300 bg-clip-text text-transparent">
                        precisión de microsegundos
                    </span>
                </h1>

                <p
                    class="mx-auto mt-6 max-w-2xl text-base sm:text-lg text-slate-200 leading-relaxed drop-shadow-[0_2px_12px_rgba(0,0,0,0.9)]">
                    Tú gestionas tus jugadores y tus reglas; nosotros ponemos el motor de cartones únicos,
                    el sorteo sincronizado en vivo y la auditoría instantánea de ganadores.
                </p>

                <div class="mt-10 flex flex-col sm:flex-row items-center justify-center gap-4">
                    <button @click="mostrarConfigurador = true"
                        class="w-full sm:w-auto rounded-2xl bg-gradient-to-r from-blue-600 to-indigo-600 px-8 py-4 text-base font-bold text-white shadow-xl shadow-indigo-600/35 hover:from-blue-500 hover:to-indigo-500 transition">
                        Configurar mi Evento
                    </button>

                    <button @click="abrirDemoDesdeLanding"
                        class="w-full sm:w-auto rounded-2xl border border-emerald-500/50 bg-[#0B0F19]/85 px-8 py-4 text-base font-semibold text-emerald-300 hover:border-emerald-400 backdrop-blur-md transition">
                        Probar Demo en Vivo
                    </button>
                </div>

                <div class="mx-auto mt-16 grid max-w-4xl grid-cols-2 gap-4 sm:grid-cols-4">
                    <div class="rounded-2xl border border-slate-700/70 bg-[#0B0F19]/80 p-4 backdrop-blur-md shadow-lg">
                        <div class="text-2xl font-extrabold text-white">1 a 4</div>
                        <div class="mt-1 text-xs text-slate-300">Cartones simultáneos por celular sin scroll</div>
                    </div>
                    <div class="rounded-2xl border border-slate-700/70 bg-[#0B0F19]/80 p-4 backdrop-blur-md shadow-lg">
                        <div class="text-2xl font-extrabold text-blue-400">100%</div>
                        <div class="mt-1 text-xs text-slate-300">Cartones únicos verificados por firma SHA-256</div>
                    </div>
                    <div class="rounded-2xl border border-slate-700/70 bg-[#0B0F19]/80 p-4 backdrop-blur-md shadow-lg">
                        <div class="text-2xl font-extrabold text-emerald-400">1 Clic</div>
                        <div class="mt-1 text-xs text-slate-300">Control de talonera (Pendiente / Aprobado)</div>
                    </div>
                    <div class="rounded-2xl border border-slate-700/70 bg-[#0B0F19]/80 p-4 backdrop-blur-md shadow-lg">
                        <div class="text-2xl font-extrabold text-amber-300">+65</div>
                        <div class="mt-1 text-xs text-slate-300">Figuras listas: Líneas, Letras A–Z y Especiales</div>
                    </div>
                </div>
            </div>
        </section>

        <section id="como-funciona" class="border-t border-slate-800/80 bg-[#070B14]/90 backdrop-blur-md py-20">
            <div class="mx-auto max-w-7xl px-4 sm:px-6 lg:px-8">
                <div class="text-center max-w-2xl mx-auto mb-14">
                    <h2 class="text-3xl font-bold text-white">Diseñado para la logística real de tu evento</h2>
                    <p class="mt-3 text-sm sm:text-base text-slate-300">
                        Sin descargas de apps ni registros eternos para tus invitados.
                    </p>
                </div>

                <div class="grid grid-cols-1 gap-6 md:grid-cols-3">
                    <div class="rounded-2xl border border-slate-800 bg-[#0E1525]/90 p-6 backdrop-blur-sm">
                        <div
                            class="mb-4 inline-flex h-10 w-10 items-center justify-center rounded-xl bg-blue-600/20 text-blue-400 font-bold">
                            1
                        </div>
                        <h3 class="text-lg font-bold text-white">Arma tu sala y tus rondas</h3>
                        <p class="mt-2 text-sm text-slate-300 leading-relaxed">
                            Define la capacidad de cartones, el tope por jugador (de 1 a 4) y elige la figura ganadora
                            de cada
                            ronda desde nuestro catálogo visual.
                        </p>
                    </div>

                    <div class="rounded-2xl border border-slate-800 bg-[#0E1525]/90 p-6 backdrop-blur-sm">
                        <div
                            class="mb-4 inline-flex h-10 w-10 items-center justify-center rounded-xl bg-indigo-600/20 text-indigo-400 font-bold">
                            2
                        </div>
                        <h3 class="text-lg font-bold text-white">Comparte el enlace y aprueba</h3>
                        <p class="mt-2 text-sm text-slate-300 leading-relaxed">
                            Tus jugadores entran con el código de sala, piden sus cartones y tú los habilitas en un clic
                            desde
                            tu panel de control administrativo.
                        </p>
                    </div>

                    <div class="rounded-2xl border border-slate-800 bg-[#0E1525]/90 p-6 backdrop-blur-sm">
                        <div
                            class="mb-4 inline-flex h-10 w-10 items-center justify-center rounded-xl bg-emerald-600/20 text-emerald-400 font-bold">
                            3
                        </div>
                        <h3 class="text-lg font-bold text-white">Juega en vivo y audita al instante</h3>
                        <p class="mt-2 text-sm text-slate-300 leading-relaxed">
                            Saca balotas manual o automáticamente. Cuando alguien canta ¡BINGO!, el sistema valida la
                            matriz y
                            ordena los empates al microsegundo.
                        </p>
                    </div>
                </div>
            </div>
        </section>

        <section id="figuras" class="border-t border-slate-800/80 bg-[#090E1A]/95 py-20">
            <div class="mx-auto max-w-6xl px-4 sm:px-6 lg:px-8">
                <div class="grid grid-cols-1 lg:grid-cols-2 gap-12 items-center">
                    <div>
                        <span
                            class="inline-block rounded-full bg-indigo-500/15 border border-indigo-500/30 px-3 py-1 text-xs font-semibold text-indigo-300 mb-4">
                            Catálogo Dinámico de Rondas
                        </span>
                        <h2 class="text-3xl font-bold text-white">
                            Más de 93 figuras preconfiguradas para cada ronda
                        </h2>
                        <p class="mt-3 text-sm sm:text-base text-slate-300 leading-relaxed">
                            Haz que cada ronda sea distinta sin explicar reglas confusas: el cartón del jugador le
                            muestra
                            exactamente qué figura está buscando en tiempo real.
                        </p>

                        <div class="mt-6 flex flex-wrap gap-2.5">
                            <button v-for="fig in figurasDemo" :key="fig.id" type="button"
                                @click="figuraSeleccionada = fig" :class="figuraSeleccionada.id === fig.id
                                    ? 'bg-blue-600 border-blue-400 text-white shadow-lg shadow-blue-600/25'
                                    : 'bg-[#0E1525] border-slate-800 text-slate-300 hover:border-slate-600'"
                                class="rounded-xl border px-4 py-2 text-xs sm:text-sm font-semibold transition">
                                {{ fig.nombre }}
                            </button>
                        </div>

                        <div class="mt-6 rounded-xl border border-slate-800 bg-[#0E1525]/80 p-4 text-xs text-slate-300">
                            <span class="font-bold text-blue-400">Categoría {{ figuraSeleccionada.categoria }}:</span>
                            Incluye líneas horizontales, verticales, diagonales, abecedario completo (A–Z) y figuras
                            temáticas.
                        </div>
                    </div>

                    <div
                        class="mx-auto w-full max-w-sm rounded-3xl border border-slate-700/80 bg-[#0B111E] p-5 shadow-2xl">
                        <div class="flex items-center justify-between mb-3">
                            <span class="text-xs font-bold uppercase tracking-wider text-slate-400">Vista previa de
                                cartón</span>
                            <span
                                class="rounded-full bg-emerald-500/15 px-2.5 py-0.5 text-[11px] font-semibold text-emerald-400">
                                {{ figuraSeleccionada.nombre }}
                            </span>
                        </div>

                        <div class="grid grid-cols-5 gap-1.5 mb-2">
                            <div v-for="letra in letrasBingo" :key="letra"
                                class="flex h-10 items-center justify-center rounded-lg bg-gradient-to-b from-blue-600 to-indigo-700 font-black text-white text-base shadow">
                                {{ letra }}
                            </div>
                        </div>

                        <div class="grid grid-cols-5 gap-1.5">
                            <template v-for="(fila, fIdx) in numerosMuestra" :key="fIdx">
                                <div v-for="(num, cIdx) in fila" :key="`${fIdx}-${cIdx}`" :class="celdaActiva(fIdx, cIdx)
                                    ? 'bg-gradient-to-br from-emerald-500 to-teal-600 border-emerald-300 text-white scale-[1.03] shadow-lg shadow-emerald-600/30'
                                    : 'bg-[#121A2C] border-slate-800 text-slate-400'"
                                    class="flex h-12 items-center justify-center rounded-xl border font-bold text-sm transition-all duration-200">
                                    {{ num === 'FREE' ? '★' : num }}
                                </div>
                            </template>
                        </div>
                    </div>
                </div>
            </div>
        </section>

        <section id="planes" class="border-t border-slate-800/80 bg-[#070B14]/95 py-20">
            <div class="mx-auto max-w-7xl px-4 sm:px-6 lg:px-8">
                <div class="text-center max-w-2xl mx-auto mb-14">
                    <h2 class="text-3xl font-bold text-white">Planes transparentes para cada tamaño de evento</h2>
                    <p class="mt-3 text-sm sm:text-base text-slate-300">
                        Prueba el motor gratis antes de contratar o arma un paquete exacto según tus cartones y rondas.
                    </p>
                </div>

                <div class="grid grid-cols-1 gap-6 lg:grid-cols-3">
                    <div class="flex flex-col justify-between rounded-2xl border border-slate-800 bg-[#0C1220]/90 p-7">
                        <div>
                            <div class="flex items-center justify-between">
                                <span class="text-sm font-bold text-emerald-400">Demo Técnica</span>
                                <span
                                    class="rounded-full bg-emerald-500/10 px-2.5 py-0.5 text-[11px] font-semibold text-emerald-300 border border-emerald-500/20">
                                    1 partida por dispositivo
                                </span>
                            </div>
                            <div class="mt-4 flex items-baseline gap-1">
                                <span class="text-4xl font-extrabold text-white">$0</span>
                                <span class="text-xs text-slate-400">COP</span>
                            </div>
                            <p class="mt-2 text-xs text-slate-400">
                                1 cartón genérico por persona (de 3 disponibles) y patrón base. El plan de pago habilita
                                todos
                                los patrones y más cartones.
                            </p>

                            <ul class="mt-6 space-y-2.5 text-sm text-slate-300">
                                <li>✓ 1 partida de prueba por dispositivo</li>
                                <li>✓ 1 cartón genérico asignado (pool de 3)</li>
                                <li>✓ Patrón básico incluido en el demo</li>
                                <li>🔒 Plan de pago: +patrones y +cartones</li>
                            </ul>
                        </div>

                        <button v-if="puedeJugarDemo" type="button" @click="seleccionarPlanDirecto('demo')"
                            class="mt-8 w-full rounded-xl border border-emerald-500/40 bg-emerald-500/10 py-3 text-sm font-bold text-emerald-300 hover:bg-emerald-500/20 transition">
                            Probar Demo Gratis
                        </button>
                        <div v-else
                            class="mt-8 w-full rounded-xl border border-slate-800 bg-slate-900/60 py-3 text-center text-xs font-medium text-slate-500">
                            Demo ya utilizada en este dispositivo
                        </div>
                    </div>

                    <div
                        class="relative flex flex-col justify-between rounded-2xl border-2 border-blue-500 bg-[#0E1628] p-7 shadow-2xl shadow-blue-600/15">
                        <div
                            class="absolute -top-3.5 right-6 rounded-full bg-gradient-to-r from-blue-600 to-indigo-600 px-3 py-0.5 text-[11px] font-bold text-white shadow">
                            Más elegido
                        </div>

                        <div>
                            <span class="text-sm font-bold text-blue-400">Paquete Por Evento</span>
                            <div class="mt-4 flex items-baseline gap-1.5">
                                <span class="text-xs text-slate-400">Desde</span>
                                <span class="text-4xl font-extrabold text-white">{{ formatoCOP(tarifas.precio_base)
                                }}</span>
                                <span class="text-xs text-slate-400">COP</span>
                            </div>
                            <p class="mt-2 text-xs text-slate-300">
                                Habilita todos los patrones y aumenta la cantidad de cartones para tu evento.
                            </p>

                            <ul class="mt-6 space-y-2.5 text-sm text-slate-200">
                                <li>✓ Desde <strong>{{ tarifas.cartones_incluidos }} hasta 1,000 cartones</strong> por
                                    sala</li>
                                <li>✓ Desde <strong>{{ tarifas.rondas_incluidas }} rondas</strong> con figuras a
                                    elección</li>
                                <li>✓ Hasta 4 cartones por jugador sin scroll</li>
                                <li>✓ Panel de aprobación en 1 clic y ranking en microsegundos</li>
                            </ul>
                        </div>

                        <button type="button" @click="seleccionarPlanDirecto('evento')"
                            class="mt-8 w-full rounded-xl bg-gradient-to-r from-blue-600 to-indigo-600 py-3 text-sm font-bold text-white hover:from-blue-500 hover:to-indigo-500 shadow-lg shadow-indigo-600/30 transition">
                            Armar mi Paquete
                        </button>
                    </div>

                    <div class="flex flex-col justify-between rounded-2xl border border-slate-800 bg-[#0C1220]/90 p-7">
                        <div>
                            <span class="text-sm font-bold text-amber-300">Plan Mensual</span>
                            <div class="mt-4 flex items-baseline gap-1">
                                <span class="text-4xl font-extrabold text-white">{{
                                    formatoCOP(tarifas.precio_plan_mensual)
                                }}</span>
                                <span class="text-xs text-slate-400">COP / mes</span>
                            </div>
                            <p class="mt-2 text-xs text-slate-400">
                                Todos los patrones desbloqueados y mayor capacidad de cartones para eventos recurrentes.
                            </p>

                            <ul class="mt-6 space-y-2.5 text-sm text-slate-300">
                                <li>✓ Hasta <strong>5 salas activas</strong> en simultáneo</li>
                                <li>✓ <strong>Rondas ilimitadas</strong> por cada sala</li>
                                <li>✓ Hasta <strong>500 cartones</strong> por evento</li>
                                <li>✓ 30 días de acceso continuo</li>
                            </ul>
                        </div>

                        <button type="button" @click="seleccionarPlanDirecto('mensual')"
                            class="mt-8 w-full rounded-xl border border-slate-700 bg-slate-900 py-3 text-sm font-bold text-white hover:border-amber-400/60 hover:text-amber-200 transition">
                            Contratar Plan Mensual
                        </button>
                    </div>
                </div>
            </div>
        </section>

        <section id="faq" class="border-t border-slate-800/80 bg-[#090E1A]/95 py-20">
            <div class="mx-auto max-w-3xl px-4 sm:px-6 lg:px-8">
                <div class="text-center mb-12">
                    <h2 class="text-3xl font-bold text-white">Preguntas Frecuentes</h2>
                    <p class="mt-2 text-sm text-slate-400">Todo lo que necesitas saber antes de abrir tu primera sala.
                    </p>
                </div>

                <div class="space-y-3">
                    <div v-for="(item, index) in preguntasFrecuentes" :key="index"
                        class="rounded-2xl border border-slate-800 bg-[#0E1525]/90 overflow-hidden">
                        <button type="button" @click="faqAbierto = faqAbierto === index ? -1 : index"
                            class="flex w-full items-center justify-between px-6 py-4 text-left text-sm sm:text-base font-semibold text-white hover:bg-slate-800/40 transition">
                            <span>{{ item.pregunta }}</span>
                            <span class="ml-4 text-blue-400 font-bold">{{ faqAbierto === index ? '−' : '+' }}</span>
                        </button>
                        <div v-if="faqAbierto === index"
                            class="px-6 pb-5 text-xs sm:text-sm text-slate-300 leading-relaxed border-t border-slate-800/60 pt-3">
                            {{ item.respuesta }}
                        </div>
                    </div>
                </div>
            </div>
        </section>

        <footer class="border-t border-slate-800/80 bg-[#070B14] py-12 text-xs text-slate-400">
            <div class="mx-auto max-w-7xl px-4 sm:px-6 lg:px-8">
                <div
                    class="flex flex-col md:flex-row items-center justify-between gap-4 pb-6 border-b border-slate-800/70">
                    <Link href="/" class="flex items-center gap-2.5">
                        <div class="h-10 w-36 overflow-hidden rounded-lg">
                            <img src="/Imagenes/logoBalotix.png" alt="Balotix 2.0"
                                class="h-full w-full object-cover object-center scale-110" />
                        </div>
                        <span
                            class="rounded-md bg-blue-500/15 px-2 py-0.5 text-[11px] font-semibold text-blue-300 border border-blue-500/30">
                            2.0
                        </span>
                    </Link>

                    <div class="flex flex-wrap items-center justify-center gap-6 text-slate-300">
                        <Link href="/terminos-y-condiciones" class="hover:text-white transition">
                            Términos y Condiciones
                        </Link>
                        <Link href="/pqr" class="hover:text-white transition">
                            Soporte y PQRS
                        </Link>
                        <button @click="mostrarConfigurador = true" class="hover:text-white transition">
                            Cotizador B2B
                        </button>
                    </div>
                </div>

                <div class="mt-6 text-center space-y-2">
                    <p class="text-slate-300 font-medium">
                        Balotix 2.0 es una plataforma tecnológica B2B de gestión logística para eventos recreativos y
                        corporativos. No opera juegos de azar ni intermedia recaudos de jugadores.
                    </p>
                    <p>© {{ new Date().getFullYear() }} Balotix · Todos los derechos reservados.</p>
                </div>
            </div>
        </footer>

        <div v-if="mostrarModalDemo"
            class="fixed inset-0 z-50 flex items-center justify-center bg-black/80 p-4 backdrop-blur-sm overflow-y-auto">
            <div class="w-full max-w-lg rounded-2xl border border-slate-700 bg-[#0E1422] p-6 shadow-2xl space-y-4">
                <div class="flex items-center justify-between border-b border-slate-800 pb-3">
                    <div>
                        <span class="text-[11px] font-bold uppercase tracking-wider text-emerald-400">
                            Demo en Vivo · 1 partida por dispositivo
                        </span>
                        <h3 class="text-lg font-bold text-white">
                            Patrón: {{ patronDemo.nombre }}
                        </h3>
                    </div>
                    <button @click="cerrarDemoModal" class="text-slate-400 hover:text-white">✕</button>
                </div>

                <div class="rounded-xl border border-amber-500/35 bg-amber-500/10 p-3 text-xs text-amber-200 space-y-1">
                    <p class="font-bold">
                        Modo Demo: 1 cartón genérico asignado (de 3 disponibles) y solo patrón básico.
                    </p>
                    <p class="text-amber-100/90">
                        El <strong>servicio de pago</strong> habilita todos los demás patrones y te permite aumentar la
                        cantidad
                        de cartones para tu evento.
                    </p>
                </div>

                <div v-if="!puedeJugarDemo && !partidaDemoActiva && !partidaDemoFinalizada"
                    class="rounded-xl border border-slate-800 bg-[#090E1A] p-5 text-center space-y-3">
                    <p class="text-sm font-bold text-white">
                        Ya utilizaste tu partida demo gratuita en este dispositivo.
                    </p>
                    <p class="text-xs text-slate-400">
                        Activa un plan de pago para acceder a todos los patrones y aumentar la cantidad de cartones.
                    </p>
                    <button type="button" @click="cerrarDemoModal(); mostrarConfigurador = true;"
                        class="w-full rounded-xl bg-blue-600 py-2.5 text-xs font-bold text-white hover:bg-blue-500 transition">
                        Ver Planes y Aumentar Cartones
                    </button>
                </div>

                <template v-else>
                    <div
                        class="flex items-center justify-between rounded-xl bg-[#090E1A] border border-slate-800 px-3.5 py-2 text-xs">
                        <span class="text-slate-400 font-semibold">Últimas balotas:</span>
                        <div class="flex items-center gap-1.5 flex-wrap justify-end">
                            <span v-for="b in balotasSorteadasDemo.slice(-5)" :key="b"
                                class="px-2 py-0.5 rounded-md bg-emerald-600/25 border border-emerald-400/50 font-mono font-black text-emerald-300">
                                {{ b }}
                            </span>
                            <span v-if="balotasSorteadasDemo.length === 0" class="text-slate-500">
                                Pulsa Iniciar Demo
                            </span>
                        </div>
                    </div>

                    <div class="flex items-center justify-between text-[11px] text-slate-300 px-1">
                        <span>
                            Balota actual:
                            <strong
                                class="ml-1 px-2 py-0.5 rounded bg-amber-400/20 border border-amber-300/50 text-amber-200 font-mono">
                                {{ balotaActualDemo ?? '—' }}
                            </strong>
                        </span>
                        <span>
                            Avance patrón:
                            <strong class="text-emerald-300">
                                {{ avancePatronDemo }} / {{ patronDemo.celdas.length }}
                            </strong>
                        </span>
                    </div>

                    <div class="rounded-2xl border border-slate-700 bg-[#090E1A] p-4">
                        <div class="flex items-center justify-between text-xs mb-2">
                            <span class="font-mono font-bold text-amber-300">
                                Cartón {{ cartonDemoAsignado.serial }} (1 cartón asignado)
                            </span>
                            <span class="text-[11px] text-slate-400">Toca balotas salidas</span>
                        </div>

                        <div class="grid grid-cols-5 gap-1.5 mb-1.5">
                            <div v-for="letra in letrasBingo" :key="letra"
                                class="flex h-8 items-center justify-center rounded-lg bg-slate-800 font-black text-xs text-amber-300">
                                {{ letra }}
                            </div>
                        </div>

                        <div class="grid grid-cols-5 gap-1.5">
                            <template v-for="(fila, fIdx) in cartonDemoAsignado.grid" :key="`d-${fIdx}`">
                                <button v-for="(celda, cIdx) in fila" :key="`d-${fIdx}-${cIdx}`" type="button"
                                    @click="alternarCeldaDemo(fIdx, cIdx, celda)" :class="[
                                        'flex h-10 items-center justify-center rounded-lg border text-xs font-black transition',
                                        balotasMarcadasDemo.includes(`${fIdx}-${cIdx}`)
                                            ? 'bg-emerald-500 border-emerald-200 text-slate-950'
                                            : patronDemo.celdas.includes(`${fIdx}-${cIdx}`)
                                                ? 'bg-[#121C31] border-amber-400/40 text-white'
                                                : 'bg-[#0E1525] border-slate-800 text-slate-400'
                                    ]">
                                    {{ celda === 'FREE' ? '★' : celda }}
                                </button>
                            </template>
                        </div>
                    </div>

                    <div v-if="ganoDemo"
                        class="rounded-xl bg-emerald-500/15 border border-emerald-400/40 p-3 text-center text-xs font-bold text-emerald-300">
                        ¡Línea diagonal completada en el demo! Contrata el servicio de pago para más patrones y más
                        cartones.
                    </div>

                    <div class="flex flex-col sm:flex-row gap-2.5 pt-1">
                        <button v-if="!partidaDemoActiva && !partidaDemoFinalizada && puedeJugarDemo" type="button"
                            @click="iniciarPartidaDemo"
                            class="flex-1 rounded-xl bg-emerald-600 hover:bg-emerald-500 py-2.5 text-xs font-bold text-white transition">
                            Iniciar Partida Demo (1 uso)
                        </button>
                        <button v-if="partidaDemoActiva" type="button" @click="cantarBingoDemo"
                            :disabled="!patronDemo.celdas.every((c) => balotasMarcadasDemo.includes(c))"
                            class="flex-1 rounded-xl bg-amber-400 hover:bg-amber-300 disabled:opacity-40 py-2.5 text-xs font-black text-slate-950 transition">
                            ¡Cantar Demo!
                        </button>
                        <button type="button" @click="cerrarDemoModal(); mostrarConfigurador = true;"
                            class="flex-1 rounded-xl bg-blue-600 hover:bg-blue-500 py-2.5 text-xs font-bold text-white transition">
                            Ver Plan de Pago
                        </button>
                    </div>
                </template>
            </div>
        </div>

        <div v-if="mostrarConfigurador"
            class="fixed inset-0 z-50 flex items-center justify-center bg-black/75 p-4 backdrop-blur-sm overflow-y-auto">
            <BingoConfiguratorModal :tarifas="tarifas" :puede-usar-demo="puedeJugarDemo"
                @close="mostrarConfigurador = false" @continuar="manejarContinuarConfiguracion"
                @activar-demo="manejarActivarDemo" />
        </div>

        <div v-if="mostrarModalSala"
            class="fixed inset-0 z-50 flex items-center justify-center bg-black/75 p-4 backdrop-blur-sm">
            <div class="w-full max-w-md rounded-2xl border border-slate-800 bg-[#0E1422] p-6 shadow-2xl">
                <div class="flex items-center justify-between mb-4">
                    <h3 class="text-lg font-bold text-white">Ingresar a una Sala</h3>
                    <button @click="mostrarModalSala = false" class="text-slate-400 hover:text-white">✕</button>
                </div>
                <p class="text-xs text-slate-400 mb-4">
                    Escribe el código que te compartió el organizador del evento para abrir tus cartones.
                </p>
                <form @submit.prevent="entrarASala" class="space-y-4">
                    <input v-model="codigoSala" type="text" placeholder="Ej. BINGO-2026"
                        class="w-full rounded-xl border border-slate-700 !bg-[#141C2E] px-4 py-3 text-center text-lg font-bold uppercase tracking-widest !text-white focus:border-blue-500 focus:outline-none"
                        required />
                    <button type="submit"
                        class="w-full rounded-xl bg-blue-600 py-3 text-sm font-bold text-white hover:bg-blue-500 transition">
                        Entrar Ahora
                    </button>
                </form>
            </div>
        </div>
    </div>
</template>