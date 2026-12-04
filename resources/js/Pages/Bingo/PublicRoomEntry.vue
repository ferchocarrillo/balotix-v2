<script setup>
import { ref, computed, watch, onMounted, onUnmounted } from 'vue';
import { Head, useForm, usePage, router } from '@inertiajs/vue3';
import Swal from 'sweetalert2';
import axios from 'axios';

const props = defineProps({
    room: Object,
    playerSummary: Object,
    lobbyAds: {
        type: Array,
        default: () => [],
    },
    searchedPhone: {
        type: String,
        default: '',
    },
    referralCode: {
        type: String,
        default: '',
    },
    pollData: {
        type: Object,
        default: () => ({
            enabled: false,
            total_votes: 0,
            counts: {},
            percentages: {},
            user_vote: null,
        }),
    },
});

const page = usePage();
const patternsCatalog = computed(() => page.props.bingoPatternsCatalog || {});

// Modal de Video Tutorial ("Cómo jugar")
const showTutorialModal = ref(false);
const tutorialVideoSrc = computed(
    () => props.room?.tutorial_video_url || '/video/tutorial_jugador.mp4'
);
const tutorialVideoFailed = ref(false);

const openTutorialModal = () => {
    unlockBrowserAudio();
    tutorialVideoFailed.value = false;
    // Pausar el video promocional mientras se ve el tutorial
    if (videoPlayerRef.value && !videoPlayerRef.value.paused) {
        videoPlayerRef.value.pause();
    }
    showTutorialModal.value = true;
};

const closeTutorialModal = () => {
    showTutorialModal.value = false;
    if (videoPlayerRef.value && activeAds.value.length > 0) {
        videoPlayerRef.value.play().catch(() => { });
    }
};

// Desbloqueo global de audio para sesión SPA (videos del lobby + música y narrador en mesa)
const isAudioSessionUnlocked = () => {
    try {
        return typeof window !== 'undefined' && sessionStorage.getItem('balotix_audio_unlocked') === '1';
    } catch (e) {
        return false;
    }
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

// 1. REPRODUCTOR DE COMERCIALES EN VIDEO (BUCLE CONTINUO + TELEMETRÍA)
const videoPlayerRef = ref(null);
const currentAdIndex = ref(0);
const videoProgress = ref(0);
const isMuted = ref(!isAudioSessionUnlocked());
const cardsSectionRef = ref(null);

const activeAds = computed(() => {
    if (props.lobbyAds && props.lobbyAds.length > 0) {
        return props.lobbyAds;
    }
    if (props.room.lobby_video_url) {
        return [{
            id: 'legacy',
            title: 'Transmisión Oficial Balotix',
            sponsor_name: 'Balotix Oficial',
            category: 'platform',
            resolved_video_url: props.room.lobby_video_url,
            cta_label: 'Organiza tu Bingo',
            cta_url: '/',
        }];
    }
    return [];
});

const currentAd = computed(() => activeAds.value[currentAdIndex.value] || null);

const attemptPlayLobbyVideo = () => {
    if (showTutorialModal.value) return;
    const el = videoPlayerRef.value;
    if (!el) return;

    el.muted = isMuted.value;
    const playPromise = el.play();
    if (playPromise !== undefined) {
        playPromise.catch(() => {
            // Si entró directo por enlace y el navegador bloquea autoplay con sonido,
            // arrancamos en silencio para no congelar el video y activamos audio al primer toque
            isMuted.value = true;
            el.muted = true;
            el.play().catch(() => { });
        });
    }
};

const playNextAd = () => {
    if (activeAds.value.length === 0) return;
    videoProgress.value = 0;

    if (activeAds.value.length === 1 && videoPlayerRef.value) {
        videoPlayerRef.value.currentTime = 0;
        attemptPlayLobbyVideo();
        return;
    }

    currentAdIndex.value = (currentAdIndex.value + 1) % activeAds.value.length;
};

watch(currentAdIndex, () => {
    setTimeout(() => {
        attemptPlayLobbyVideo();
    }, 40);
});

const handleTimeUpdate = () => {
    const el = videoPlayerRef.value;
    if (!el || !el.duration) return;
    videoProgress.value = Math.min(100, (el.currentTime / el.duration) * 100);
};

const toggleMute = () => {
    unlockBrowserAudio();
    isMuted.value = !isMuted.value;
    if (videoPlayerRef.value) {
        videoPlayerRef.value.muted = isMuted.value;
        if (!isMuted.value && videoPlayerRef.value.paused && !showTutorialModal.value) {
            videoPlayerRef.value.play().catch(() => { });
        }
    }
};

let lastTrackedAdId = null;
let lastTrackedAt = 0;

const registerAdImpression = (ad) => {
    if (!ad || typeof ad.id !== 'number') return;

    const now = Date.now();
    if (lastTrackedAdId === ad.id && now - lastTrackedAt < 3000) return;

    lastTrackedAdId = ad.id;
    lastTrackedAt = now;

    axios.post(route('lobby-ads.impression', ad.id)).catch(() => { });
};

const registerAdClick = (ad) => {
    if (!ad || typeof ad.id !== 'number') return;
    axios.post(route('lobby-ads.click', ad.id)).catch(() => { });
};

const categoryBadge = {
    platform: { label: 'BALOTIX', cls: 'bg-amber-400 text-slate-950' },
    service: { label: 'DESTACADO', cls: 'bg-blue-400 text-slate-950' },
    sponsor: { label: 'PATROCINADOR', cls: 'bg-emerald-400 text-slate-950' },
};

// 2. TEMPORIZADOR EN CUENTA REGRESIVA EN VIVO Y APERTURA DE MESA (5 MIN ANTES)
const nowTimestamp = ref(Date.now());
const countdownTriggered = ref(false);
let clockTimer = null;

const PRE_OPEN_SECONDS = 300; // 5 minutos antes de la hora programada

const hasDrawnBalls = computed(() =>
    Array.isArray(props.room.drawn_balls) && props.room.drawn_balls.length > 0
);

const targetTimestamp = computed(() => {
    if (!props.room.scheduled_at) return null;
    const parsed = new Date(props.room.scheduled_at).getTime();
    return Number.isNaN(parsed) ? null : parsed;
});

const secondsRemainingToStart = computed(() => {
    if (!targetTimestamp.value) return 0;
    return Math.max(0, Math.floor((targetTimestamp.value - nowTimestamp.value) / 1000));
});

const countdown = computed(() => {
    if (!targetTimestamp.value) {
        return { active: false, expired: false, days: '00', hours: '00', minutes: '00', seconds: '00' };
    }

    const totalSeconds = secondsRemainingToStart.value;
    if (totalSeconds <= 0) {
        return { active: true, expired: true, days: '00', hours: '00', minutes: '00', seconds: '00' };
    }

    const days = Math.floor(totalSeconds / 86400);
    const hours = Math.floor((totalSeconds % 86400) / 3600);
    const minutes = Math.floor((totalSeconds % 3600) / 60);
    const seconds = totalSeconds % 60;

    return {
        active: true,
        expired: false,
        days: String(days).padStart(2, '0'),
        hours: String(hours).padStart(2, '0'),
        minutes: String(minutes).padStart(2, '0'),
        seconds: String(seconds).padStart(2, '0'),
    };
});

// Se habilita si ya empezó el sorteo (salieron balotas), si no hay fecha fija, o si faltan <= 5 minutos
const canEnterTable = computed(() => {
    if (props.room.status === 'finished') return false;
    if (hasDrawnBalls.value) return true;
    if (!targetTimestamp.value) return true;
    return secondsRemainingToStart.value <= PRE_OPEN_SECONDS;
});

// Tiempo restante hasta que se habilite el botón (5 min antes de scheduled_at)
const tableUnlockCountdownText = computed(() => {
    const secsToUnlock = Math.max(0, secondsRemainingToStart.value - PRE_OPEN_SECONDS);
    const d = Math.floor(secsToUnlock / 86400);
    const h = Math.floor((secsToUnlock % 86400) / 3600);
    const m = Math.floor((secsToUnlock % 3600) / 60);
    const s = secsToUnlock % 60;

    const parts = [];
    if (d > 0) parts.push(`${d}d`);
    if (h > 0 || d > 0) parts.push(`${String(h).padStart(2, '0')}h`);
    parts.push(`${String(m).padStart(2, '0')}m`);
    parts.push(`${String(s).padStart(2, '0')}s`);
    return parts.join(' ');
});

// Cuenta regresiva corta dentro de los últimos 5 minutos antes del inicio oficial
const shortStartCountdownText = computed(() => {
    if (hasDrawnBalls.value) return '';
    const total = secondsRemainingToStart.value;
    if (total <= 0) return '';
    const m = Math.floor(total / 60);
    const s = total % 60;
    return `${String(m).padStart(2, '0')}:${String(s).padStart(2, '0')}`;
});

// 3. ENCUESTA DEMOCRÁTICA CON TODAS LAS FIGURAS HABILITADAS (CATÁLOGO DE 70)
const livePoll = ref({ ...props.pollData });
const selectedVote = ref(props.pollData?.user_vote || null);
const previewVoteKey = ref(props.pollData?.user_vote || null);
const voting = ref(false);
const pollCategory = ref('Todas');
const pollSearch = ref('');

watch(
    () => props.pollData,
    (nextPoll) => {
        if (nextPoll) {
            livePoll.value = { ...nextPoll };
            if (nextPoll.user_vote) {
                selectedVote.value = nextPoll.user_vote;
                previewVoteKey.value = nextPoll.user_vote;
            }
        }
    },
    { deep: true }
);

const showPollSection = computed(() => {
    const maxRounds = Number(props.room.max_rounds_allowed || 1);
    return maxRounds > 1 || Boolean(livePoll.value?.enabled);
});

const pollCategories = ['Todas', 'Líneas', 'Clásicas', 'Letras', 'Números', 'Especiales'];

const pollOptions = computed(() => {
    const allowedKeys = props.room.winning_patterns?.length
        ? props.room.winning_patterns
        : Object.keys(patternsCatalog.value);

    const query = pollSearch.value.trim().toLowerCase();

    return allowedKeys
        .map((key) => {
            const def = patternsCatalog.value[key];
            if (!def) return null;
            return { key, ...def };
        })
        .filter((item) => {
            if (!item) return false;
            const matchCat = pollCategory.value === 'Todas' || item.category === pollCategory.value;
            const matchText = !query || item.name.toLowerCase().includes(query);
            return matchCat && matchText;
        });
});

const activePreviewPattern = computed(() => {
    const key = previewVoteKey.value || selectedVote.value || pollOptions.value[0]?.key;
    return patternsCatalog.value[key] || { name: 'Selecciona una figura', mask: Array(25).fill(0) };
});

const castPatternVote = async (patternKey) => {
    previewVoteKey.value = patternKey;

    const cleanPhone = (props.playerSummary?.player_phone || phoneInput.value || '').replace(/\D+/g, '');
    if (!cleanPhone) {
        Swal.fire(
            'Identifica tu cartón',
            'Primero consulta tu número de WhatsApp arriba para verificar que tienes cartones aprobados en esta sala.',
            'info'
        );
        return;
    }

    if (voting.value) return;
    voting.value = true;

    try {
        const { data } = await axios.post(route('bingo.vote-pattern', props.room.code), {
            player_phone: cleanPhone,
            pattern: patternKey,
        });

        selectedVote.value = patternKey;
        if (data.poll) {
            livePoll.value = data.poll;
        }
    } catch (err) {
        Swal.fire(
            'No se pudo registrar el voto',
            err.response?.data?.message || 'Verifica que tu cartón ya esté aprobado.',
            'warning'
        );
    } finally {
        voting.value = false;
    }
};

const handleFirstUserGesture = () => {
    unlockBrowserAudio();
    if (isMuted.value && videoPlayerRef.value) {
        isMuted.value = false;
        videoPlayerRef.value.muted = false;
    }
};

onMounted(() => {
    attemptPlayLobbyVideo();
    window.addEventListener('pointerdown', handleFirstUserGesture, { once: true });

    clockTimer = setInterval(() => {
        nowTimestamp.value = Date.now();
        if (countdown.value.expired && !countdownTriggered.value && props.room.auto_start_on_countdown) {
            countdownTriggered.value = true;
            router.reload({ preserveScroll: true });
        }
    }, 1000);

    if (props.playerSummary && cardsSectionRef.value) {
        setTimeout(() => {
            cardsSectionRef.value.scrollIntoView({ behavior: 'smooth' });
        }, 200);
    }

    if (window.Echo) {
        window.Echo.channel(`bingo.room.${props.room.code}`)
            .listen('.poll.updated', (e) => {
                if (e.pollResults) {
                    livePoll.value = e.pollResults;
                }
            })
            .listen('.ball.drawn', (e) => {
                if (e.status === 'live' && props.room.status !== 'live') {
                    router.reload({ preserveScroll: true });
                }
            });
    }
});

onUnmounted(() => {
    window.removeEventListener('pointerdown', handleFirstUserGesture);
    clearInterval(clockTimer);
    if (window.Echo) {
        window.Echo.leave(`bingo.room.${props.room.code}`);
    }
});

const scrollToCards = (tab = null) => {
    unlockBrowserAudio();
    if (tab) activeTab.value = tab;
    if (cardsSectionRef.value) {
        cardsSectionRef.value.scrollIntoView({ behavior: 'smooth' });
    }
};

// 4. CONSULTA DE CARTONES, ESCALA PROGRESIVA Y REFERIDOS
const phoneInput = ref(props.searchedPhone || '');
const activeTab = ref('lookup');

const REF_STORAGE_KEY = `balotix_ref_${props.room.code}`;

const resolveInitialSellerCode = () => {
    if (props.referralCode) {
        if (typeof window !== 'undefined') {
            window.localStorage.setItem(REF_STORAGE_KEY, props.referralCode.toUpperCase());
        }
        return props.referralCode.toUpperCase();
    }
    if (typeof window !== 'undefined') {
        return (window.localStorage.getItem(REF_STORAGE_KEY) || '').toUpperCase();
    }
    return '';
};

const activeSellerCode = ref(resolveInitialSellerCode());

const pricingTiers = computed(() => {
    const tiers = props.room.pricing_tiers || {};
    const base = Number(props.room.card_price || 10000);
    if (Math.round(base) === 10000) {
        return {
            1: Number(tiers[1] ?? 10000),
            2: Number(tiers[2] ?? 15000),
            3: Number(tiers[3] ?? 18000),
            4: Number(tiers[4] ?? 20000),
        };
    }
    return {
        1: Number(tiers[1] ?? base),
        2: Number(tiers[2] ?? base * 1.5),
        3: Number(tiers[3] ?? base * 1.8),
        4: Number(tiers[4] ?? base * 2.0),
    };
});

watch(
    () => props.searchedPhone,
    (nextPhone) => {
        if (nextPhone) {
            phoneInput.value = nextPhone;
        }
    }
);

const searchPlayer = () => {
    unlockBrowserAudio();
    const clean = phoneInput.value.replace(/\D+/g, '');
    if (!clean) {
        Swal.fire('Ingresa tu celular', 'Escribe el número de WhatsApp con el que registraste tus cartones.', 'info');
        return;
    }

    const query = { phone: clean };
    if (activeSellerCode.value) {
        query.ref = activeSellerCode.value;
    }

    router.get(
        route('bingo.public-entry', props.room.code),
        query,
        { preserveScroll: true }
    );
};

const reserveForm = useForm({
    player_name: '',
    player_phone: props.searchedPhone || '',
    cards_quantity: 4,
    payment_method: 'nequi',
    transaction_reference: '',
    seller_code: activeSellerCode.value,
});

const submitReservation = () => {
    unlockBrowserAudio();
    if (reserveForm.seller_code && typeof window !== 'undefined') {
        const cleanRef = reserveForm.seller_code.trim().toUpperCase();
        reserveForm.seller_code = cleanRef;
        activeSellerCode.value = cleanRef;
        window.localStorage.setItem(REF_STORAGE_KEY, cleanRef);
    }

    reserveForm.post(route('bingo.public-reserve', props.room.code), {
        preserveScroll: true,
        onSuccess: () => {
            activeTab.value = 'lookup';
            phoneInput.value = reserveForm.player_phone;
            Swal.fire(
                '¡Cartones Apartados!',
                'Tu solicitud quedó registrada en la caja del organizador. En cuanto validen tu transferencia/Nequi se liberarán tus cartones aquí.',
                'success'
            );
        },
        onError: (errors) => {
            const first = Object.values(errors)[0] || 'Verifica los datos ingresados.';
            Swal.fire('Atención', first, 'warning');
        },
    });
};

const formatCOP = (val) => {
    return new Intl.NumberFormat('es-CO', {
        style: 'currency',
        currency: 'COP',
        maximumFractionDigits: 0,
    }).format(val || 0);
};

const formatFullDate = (iso) => {
    if (!iso) return 'Fecha por confirmar';
    const d = new Date(iso);
    return d.toLocaleDateString('es-CO', {
        weekday: 'short',
        day: 'numeric',
        month: 'short',
        hour: '2-digit',
        minute: '2-digit',
    });
};

const formatHourOnly = (iso) => {
    if (!iso) return '';
    const d = new Date(iso);
    if (Number.isNaN(d.getTime())) return '';
    return d.toLocaleTimeString('es-CO', {
        hour: '2-digit',
        minute: '2-digit',
    });
};

const tickerItems = computed(() => {
    const items = [
        { icon: '🏆', label: 'PREMIO MAYOR', value: formatCOP(props.room.prize_amount), highlight: true },
        { icon: '🎟️', label: '1 CARTÓN', value: formatCOP(pricingTiers.value[1]), highlight: false },
        { icon: '🔥', label: 'COMBO 4 CARTONES', value: `${formatCOP(pricingTiers.value[4])} (Ahorra ${formatCOP(pricingTiers.value[1] * 4 - pricingTiers.value[4])})`, highlight: true },
        { icon: '🎱', label: 'MODALIDAD', value: `${props.room.ball_type} Balotas`, highlight: false },
        { icon: '👤', label: 'ORGANIZA', value: props.room.organizer_name, highlight: false },
        { icon: '📅', label: 'INICIO', value: formatFullDate(props.room.scheduled_at), highlight: false },
    ];

    if (props.room.winning_patterns?.length) {
        const count = props.room.winning_patterns.length;
        const sample = props.room.winning_patterns
            .slice(0, 3)
            .map((k) => patternsCatalog.value[k]?.name || k)
            .join(' • ');
        items.splice(4, 0, {
            icon: '✨',
            label: `FIGURAS (${count})`,
            value: count > 3 ? `${sample} +${count - 3} más` : sample,
            highlight: false,
        });
    }

    return items;
});
</script>

<template>

    <Head :title="`${room.name} (${room.code}) - Sala de Espera`" />

    <div translate="no"
        class="notranslate min-h-[100dvh] bg-[#070B14] text-slate-100 selection:bg-amber-400 selection:text-slate-950">
        <!-- PANTALLA PRINCIPAL INMERSIVA AJUSTADA A 100dvh EN MÓVIL Y ESCRITORIO -->
        <section class="min-h-[100dvh] sm:h-[100dvh] flex flex-col justify-between overflow-hidden bg-black">
            <div>
                <!-- 1. BARRA SUPERIOR ULTRA-COMPACTA CON ACCESO AL VIDEO TUTORIAL -->
                <header
                    class="shrink-0 border-b border-slate-800/90 bg-[#0B0F19] px-3 py-2 flex items-center justify-between gap-2 z-30">
                    <div class="flex items-center gap-2 min-w-0">
                        <div
                            class="w-7 h-7 shrink-0 rounded-lg bg-gradient-to-br from-amber-400 to-rose-600 flex items-center justify-center font-black text-slate-950 text-xs">
                            B
                        </div>
                        <div class="truncate">
                            <div class="flex items-center gap-1.5">
                                <span class="font-black tracking-tight text-white text-xs sm:text-sm truncate">
                                    {{ room.name }}
                                </span>
                                <span
                                    class="shrink-0 text-[10px] font-mono px-1.5 py-0.5 rounded bg-slate-800 text-amber-300 border border-slate-700">
                                    {{ room.code }}
                                </span>
                            </div>
                        </div>
                    </div>

                    <div class="flex items-center gap-1.5 shrink-0">
                        <button type="button" @click="openTutorialModal"
                            class="inline-flex items-center gap-1 px-2.5 py-1 rounded-lg text-[10px] sm:text-[11px] font-black bg-sky-500/20 hover:bg-sky-500/30 text-sky-200 border border-sky-400/40 transition">
                            <span>🎬</span>
                            <span>Cómo jugar</span>
                        </button>

                        <span v-if="hasDrawnBalls"
                            class="inline-flex items-center gap-1 px-2.5 py-1 rounded-full text-[10px] font-black bg-rose-600 text-white animate-pulse">
                            ● EN VIVO
                        </span>
                        <span v-else
                            class="px-2 py-0.5 rounded-full text-[10px] font-bold bg-amber-500/15 text-amber-300 border border-amber-500/30">
                            Espera
                        </span>
                    </div>
                </header>

                <!-- 2. FRANJA ROTATIVA CON DATOS DEL BINGO -->
                <div
                    class="shrink-0 bg-gradient-to-r from-[#0E1525] via-[#131C31] to-[#0E1525] border-b border-slate-800/90 py-1.5 overflow-hidden relative">
                    <div class="marquee-track flex items-center whitespace-nowrap">
                        <div v-for="copy in 2" :key="copy" class="flex items-center gap-6 px-3">
                            <div v-for="(item, idx) in tickerItems" :key="`${copy}-${idx}`"
                                class="inline-flex items-center gap-1.5 text-xs">
                                <span>{{ item.icon }}</span>
                                <span class="text-[10px] font-bold uppercase tracking-wider text-slate-400">
                                    {{ item.label }}:
                                </span>
                                <span :class="item.highlight ? 'font-black text-amber-400' : 'font-bold text-white'">
                                    {{ item.value }}
                                </span>
                                <span class="text-slate-700 ml-3">•</span>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- 3. CONTADOR DE TIEMPO COMPACTO -->
                <div class="shrink-0 bg-[#090D16] border-b border-slate-800/90 px-3 py-1.5 sm:py-2">
                    <div v-if="countdown.active && !countdown.expired && !hasDrawnBalls"
                        class="max-w-xl mx-auto flex items-center justify-between gap-2">
                        <span
                            class="text-[10px] sm:text-xs font-extrabold uppercase tracking-wider text-amber-400 shrink-0">
                            ⏳ Inicia en:
                        </span>

                        <div class="flex items-center gap-1.5 sm:gap-2">
                            <div
                                class="flex items-baseline gap-1 bg-[#111827] border border-slate-800 rounded-lg px-2 py-1">
                                <span class="text-xs sm:text-base font-mono font-black text-white">{{ countdown.days
                                    }}</span>
                                <span class="text-[9px] uppercase text-slate-400">d</span>
                            </div>
                            <span class="text-slate-600 font-bold">:</span>
                            <div
                                class="flex items-baseline gap-1 bg-[#111827] border border-slate-800 rounded-lg px-2 py-1">
                                <span class="text-xs sm:text-base font-mono font-black text-white">{{ countdown.hours
                                    }}</span>
                                <span class="text-[9px] uppercase text-slate-400">h</span>
                            </div>
                            <span class="text-slate-600 font-bold">:</span>
                            <div
                                class="flex items-baseline gap-1 bg-[#111827] border border-slate-800 rounded-lg px-2 py-1">
                                <span class="text-xs sm:text-base font-mono font-black text-amber-400">{{
                                    countdown.minutes
                                    }}</span>
                                <span class="text-[9px] uppercase text-slate-400">m</span>
                            </div>
                            <span class="text-slate-600 font-bold">:</span>
                            <div
                                class="flex items-baseline gap-1 bg-[#111827] border border-slate-800 rounded-lg px-2 py-1">
                                <span class="text-xs sm:text-base font-mono font-black text-emerald-400">{{
                                    countdown.seconds }}</span>
                                <span class="text-[9px] uppercase text-slate-400">s</span>
                            </div>
                        </div>
                    </div>

                    <div v-else class="text-center py-0.5">
                        <span class="text-xs font-black text-emerald-400">
                            🎱 ¡Sala abierta! Desliza abajo para ver tus cartones y entrar a jugar.
                        </span>
                    </div>
                </div>
            </div>

            <!-- 4. VIDEO PROMOCIONAL CON ALTURA CONTENIDA EN MÓVIL (100dvh) -->
            <div
                class="flex-1 max-h-[44dvh] sm:max-h-none relative bg-black overflow-hidden flex flex-col justify-between min-h-[210px]">
                <template v-if="currentAd">
                    <video :key="`bg-${currentAd.resolved_video_url}`" :src="currentAd.resolved_video_url" autoplay
                        muted loop playsinline
                        class="absolute inset-0 w-full h-full object-cover opacity-25 blur-xl scale-110 pointer-events-none"></video>

                    <video ref="videoPlayerRef" :key="currentAd.resolved_video_url" :src="currentAd.resolved_video_url"
                        autoplay :muted="isMuted" playsinline @play="registerAdImpression(currentAd)"
                        @timeupdate="handleTimeUpdate" @ended="playNextAd" @error="playNextAd"
                        class="relative z-10 w-full h-full object-contain"></video>

                    <div
                        class="absolute inset-0 z-20 bg-gradient-to-t from-black/90 via-transparent to-black/60 pointer-events-none">
                    </div>

                    <div class="absolute top-0 inset-x-0 z-30 p-2.5 sm:p-3 flex items-center justify-between gap-2">
                        <div class="flex items-center gap-1.5 min-w-0">
                            <span
                                :class="['shrink-0 text-[9px] font-black px-2 py-0.5 rounded-full uppercase tracking-wider', categoryBadge[currentAd.category]?.cls || 'bg-amber-400 text-slate-950']">
                                {{ categoryBadge[currentAd.category]?.label || 'PUBLICIDAD' }}
                            </span>
                            <span class="text-xs font-bold text-white truncate drop-shadow">
                                {{ currentAd.sponsor_name }}
                            </span>
                        </div>

                        <div class="flex items-center gap-1.5 shrink-0">
                            <span v-if="activeAds.length > 1"
                                class="text-[10px] font-mono text-white/90 bg-black/60 px-2 py-0.5 rounded-md border border-white/10">
                                {{ currentAdIndex + 1 }}/{{ activeAds.length }}
                            </span>
                            <button type="button" @click="toggleMute"
                                class="px-2.5 py-1 rounded-lg bg-black/70 hover:bg-black text-white text-[11px] font-bold border border-white/20 backdrop-blur-sm transition">
                                {{ isMuted ? '🔇 Activar sonido' : '🔊 Silenciar' }}
                            </button>
                        </div>
                    </div>

                    <div class="absolute bottom-0 inset-x-0 z-30 p-2.5 sm:p-4 space-y-2">
                        <div class="flex items-end justify-between gap-2">
                            <div class="min-w-0 flex-1">
                                <p
                                    class="text-xs sm:text-sm font-black text-white line-clamp-1 sm:line-clamp-2 drop-shadow">
                                    {{ currentAd.title }}
                                </p>
                            </div>

                            <a v-if="currentAd.cta_url" :href="currentAd.cta_url" target="_blank" rel="noopener"
                                @click="registerAdClick(currentAd)"
                                class="shrink-0 px-3 py-1.5 rounded-xl bg-amber-400 hover:bg-amber-300 text-slate-950 font-black text-xs shadow-lg transition">
                                {{ currentAd.cta_label || 'Ver más' }} ↗
                            </a>
                        </div>

                        <div class="w-full h-1 bg-white/20 rounded-full overflow-hidden">
                            <div class="h-full bg-amber-400 transition-all duration-150 ease-linear"
                                :style="{ width: `${videoProgress}%` }"></div>
                        </div>
                    </div>
                </template>

                <div v-else
                    class="flex-1 flex flex-col items-center justify-center p-4 text-center bg-gradient-to-br from-slate-900 via-[#0B0F19] to-slate-950">
                    <span class="text-3xl mb-1.5">🎬</span>
                    <p class="text-sm font-bold text-white">Espacio Publicitario Oficial Balotix</p>
                    <p class="text-xs text-slate-400 max-w-xs mt-1">
                        Aquí se reproducirán los comerciales en video mientras inicia el sorteo.
                    </p>
                </div>
            </div>

            <!-- 5. ACCIONES RÁPIDAS INFERIORES SIEMPRE VISIBLES EN EL 100dvh INICIAL -->
            <div class="shrink-0 bg-[#0B0F19] border-t border-slate-800/90 px-3 py-2.5 z-30">
                <div class="max-w-xl mx-auto grid grid-cols-3 gap-2">
                    <button type="button" @click="scrollToCards('lookup')"
                        class="py-2.5 px-2 rounded-xl bg-blue-600 hover:bg-blue-500 text-white font-bold text-xs shadow-lg transition truncate">
                        🎟️ Mis Cartones
                    </button>
                    <button type="button" @click="scrollToCards('reserve')"
                        class="py-2.5 px-2 rounded-xl bg-emerald-600 hover:bg-emerald-500 text-white font-bold text-xs shadow-lg transition truncate">
                        + Apartar
                    </button>
                    <button type="button" @click="openTutorialModal"
                        class="py-2.5 px-2 rounded-xl bg-slate-800 hover:bg-slate-700 text-sky-300 border border-sky-400/30 font-bold text-xs transition truncate">
                        🎬 Tutorial
                    </button>
                </div>
            </div>
        </section>

        <!-- MODAL DE VIDEO TUTORIAL ("CÓMO JUGAR") -->
        <div v-if="showTutorialModal"
            class="fixed inset-0 z-50 bg-black/85 backdrop-blur-sm flex items-center justify-center p-4"
            @click.self="closeTutorialModal">
            <div
                class="w-full max-w-2xl rounded-2xl border border-white/25 bg-[#0B0F19] shadow-2xl overflow-hidden space-y-4 p-4 sm:p-5">
                <div class="flex items-center justify-between gap-2 border-b border-slate-800 pb-3">
                    <div>
                        <span class="text-[10px] font-black uppercase tracking-wider text-sky-400">
                            Guía rápida para jugadores
                        </span>
                        <h3 class="text-base sm:text-lg font-black text-white">
                            🎬 ¿Cómo jugar en Balotix?
                        </h3>
                    </div>
                    <button type="button" @click="closeTutorialModal"
                        class="px-3 py-1.5 rounded-xl bg-slate-800 hover:bg-slate-700 text-slate-200 text-xs font-bold">
                        ✕ Cerrar
                    </button>
                </div>

                <div v-if="!tutorialVideoFailed" class="rounded-xl overflow-hidden bg-black border border-slate-800">
                    <video :src="tutorialVideoSrc" controls autoplay playsinline @error="tutorialVideoFailed = true"
                        class="w-full max-h-[55dvh] object-contain mx-auto"></video>
                </div>

                <div v-else
                    class="rounded-xl bg-[#0E1525] border border-slate-800 p-4 space-y-2 text-xs text-slate-300">
                    <p class="font-bold text-amber-400">
                        Pasos rápidos para jugar en esta sala:
                    </p>
                    <p>1. Consulta tu número de WhatsApp en <strong>Mis cartones</strong> o aparta tus cartones en
                        <strong>Apartar</strong>.
                    </p>
                    <p>2. Una vez aprobado tu pago y habilitada la mesa (hasta 5 min antes del inicio), entra a la
                        partida en
                        vivo.</p>
                    <p>3. Marca las casillas de las balotas que vayan saliendo en la figura activa y presiona
                        <strong>¡CANTAR
                            BINGO AHORA!</strong> al completar tu cartón.</p>
                </div>

                <div class="flex justify-end">
                    <button type="button" @click="closeTutorialModal"
                        class="px-5 py-2 rounded-xl bg-amber-400 hover:bg-amber-300 text-slate-950 font-black text-xs">
                        Entendido, volver a la sala
                    </button>
                </div>
            </div>
        </div>

        <!-- SECCIÓN INFERIOR: CARTONES Y ENCUESTA CON TABLERO B-I-N-G-O -->
        <main ref="cardsSectionRef" class="max-w-4xl mx-auto px-3 sm:px-6 py-6 space-y-6">
            <div class="rounded-2xl border border-slate-800 bg-[#0B0F19] p-4 sm:p-6 space-y-5 shadow-2xl">
                <div
                    class="flex flex-col sm:flex-row sm:items-center justify-between gap-3 border-b border-slate-800 pb-4">
                    <div>
                        <h3 class="text-base font-bold text-white">Mis Cartones y Estado de Pago</h3>
                        <p class="text-xs text-slate-400">
                            Consulta tus cartones asignados o aparta nuevos (máx. 4 por jugador).
                        </p>
                    </div>

                    <div class="grid grid-cols-2 sm:flex rounded-xl bg-[#0E1525] p-1 border border-slate-800 text-xs">
                        <button type="button" @click="activeTab = 'lookup'"
                            :class="['px-3 py-2 rounded-lg font-bold transition', activeTab === 'lookup' ? 'bg-blue-600 text-white' : 'text-slate-400 hover:text-white']">
                            🎟️ Mis cartones
                        </button>
                        <button type="button" @click="activeTab = 'reserve'"
                            :class="['px-3 py-2 rounded-lg font-bold transition', activeTab === 'reserve' ? 'bg-emerald-600 text-white' : 'text-slate-400 hover:text-white']">
                            + Apartar
                        </button>
                    </div>
                </div>

                <!-- PESTAÑA A: CONSULTAR ESTADO POR CELULAR -->
                <div v-if="activeTab === 'lookup'" class="space-y-5">
                    <form @submit.prevent="searchPlayer" class="flex flex-col sm:flex-row gap-2.5">
                        <input v-model="phoneInput" type="tel" required
                            placeholder="Tu número de WhatsApp (Ej: 3105551234)"
                            class="flex-1 rounded-xl border-slate-700 bg-[#0E1525] text-white text-sm py-2.5" />
                        <button type="submit"
                            class="px-5 py-2.5 rounded-xl bg-blue-600 hover:bg-blue-500 text-white font-bold text-xs transition">
                            Ver mis cartones
                        </button>
                    </form>

                    <div v-if="playerSummary">
                        <div v-if="playerSummary.not_found"
                            class="p-4 rounded-xl border border-slate-800 bg-[#0E1525] text-xs text-slate-300 flex flex-col sm:flex-row sm:items-center justify-between gap-3">
                            <span>No encontramos cartones registrados con el número <strong>{{
                                playerSummary.searched_phone
                                    }}</strong>.</span>
                            <button type="button"
                                @click="activeTab = 'reserve'; reserveForm.player_phone = playerSummary.searched_phone"
                                class="px-3.5 py-2 rounded-lg bg-emerald-600 text-white font-bold text-center">
                                Apartar cartones ahora →
                            </button>
                        </div>

                        <div v-else class="space-y-5">
                            <div
                                class="grid grid-cols-1 sm:grid-cols-3 gap-3 p-4 rounded-xl bg-[#0E1525] border border-slate-800">
                                <div>
                                    <p class="text-[11px] text-slate-400">Jugador Registrado</p>
                                    <p class="text-sm font-bold text-white">{{ playerSummary.player_name }}</p>
                                    <p class="text-xs text-slate-400">{{ playerSummary.player_phone }}</p>
                                </div>

                                <div>
                                    <p class="text-[11px] text-slate-400">Cantidad de Cartones</p>
                                    <p class="text-xl font-black text-blue-400">{{ playerSummary.total_cards }}
                                        cartón(es)</p>
                                    <p class="text-[11px] text-slate-400">Valor total: {{
                                        formatCOP(playerSummary.total_amount)
                                        }}</p>
                                </div>

                                <div>
                                    <p class="text-[11px] text-slate-400">Estado de tu Pago</p>
                                    <div class="mt-1">
                                        <span v-if="playerSummary.overall_status === 'approved'"
                                            class="inline-block px-2.5 py-1 rounded-full text-[11px] font-black bg-emerald-500/20 text-emerald-300 border border-emerald-500/40">
                                            ✅ PAGADO 100% — LISTO
                                        </span>
                                        <span v-else-if="playerSummary.overall_status === 'partial'"
                                            class="inline-block px-2.5 py-1 rounded-full text-[11px] font-black bg-blue-500/20 text-blue-300 border border-blue-500/40">
                                            ⏳ ABONADO: {{ formatCOP(playerSummary.total_paid) }}
                                        </span>
                                        <span v-else
                                            class="inline-block px-2.5 py-1 rounded-full text-[11px] font-black bg-amber-500/20 text-amber-300 border border-amber-500/40">
                                            ⚠️ PENDIENTE DE PAGO
                                        </span>
                                    </div>
                                    <p v-if="playerSummary.balance_due > 0"
                                        class="text-xs text-amber-300 font-semibold mt-1">
                                        Saldo pendiente: {{ formatCOP(playerSummary.balance_due) }}
                                    </p>
                                </div>
                            </div>

                            <!-- Botón de ingreso controlado por el temporizador (se habilita 5 min antes) -->
                            <div v-if="playerSummary.overall_status === 'approved'">
                                <a v-if="canEnterTable" @click="unlockBrowserAudio"
                                    :href="route('bingo.live-play', { code: room.code, phone: playerSummary.player_phone })"
                                    class="block w-full text-center py-3.5 px-4 rounded-xl bg-gradient-to-r from-amber-400 to-emerald-400 hover:brightness-110 text-slate-950 font-black text-sm shadow-xl transition">
                                    🎮 ENTRAR A LA MESA DE JUEGO EN VIVO
                                    <span v-if="shortStartCountdownText" class="font-mono">
                                        (INICIA EN {{ shortStartCountdownText }})
                                    </span>
                                    →
                                </a>

                                <button v-else type="button" disabled
                                    class="w-full py-3.5 px-4 rounded-xl bg-slate-800/90 border border-slate-700 text-slate-400 font-black text-xs sm:text-sm cursor-not-allowed flex flex-col sm:flex-row items-center justify-center gap-1 sm:gap-2">
                                    <span>🔒 INGRESO HABILITADO EN <strong class="font-mono text-amber-400">{{
                                        tableUnlockCountdownText }}</strong></span>
                                    <span v-if="formatHourOnly(room.scheduled_at)"
                                        class="text-[11px] font-normal text-slate-500">
                                        (5 min antes de las {{ formatHourOnly(room.scheduled_at) }})
                                    </span>
                                </button>
                            </div>

                            <div v-if="playerSummary.cards && playerSummary.cards.length > 0" class="space-y-3">
                                <h4 class="text-xs font-bold uppercase tracking-wider text-emerald-400">
                                    Tus Cartones Oficiales Asignados ({{ playerSummary.cards.length }})
                                </h4>

                                <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-3">
                                    <div v-for="card in playerSummary.cards" :key="card.id"
                                        class="rounded-xl border-2 border-amber-500/50 bg-[#0E1525] p-3 shadow-lg">
                                        <div
                                            class="flex items-center justify-between text-xs font-mono font-black text-amber-300 pb-2 border-b border-slate-800">
                                            <span>CARTÓN</span>
                                            <span>{{ card.serial }}</span>
                                        </div>

                                        <div v-if="String(room.ball_type) === '75'" class="mt-2">
                                            <div
                                                class="grid grid-cols-5 gap-1 text-center font-black text-xs text-amber-400 mb-1">
                                                <span>B</span><span>I</span><span>N</span><span>G</span><span>O</span>
                                            </div>
                                            <div v-for="(row, rIdx) in card.grid" :key="rIdx"
                                                class="grid grid-cols-5 gap-1 mb-1">
                                                <div v-for="(cell, cIdx) in row" :key="cIdx" :class="[
                                                    'aspect-square rounded-lg flex items-center justify-center text-xs font-black p-1',
                                                    cell === 'FREE'
                                                        ? 'bg-gradient-to-br from-blue-600 via-indigo-600 to-sky-500 border border-sky-300/60 text-white shadow-inner'
                                                        : 'bg-slate-900 text-white border border-slate-800'
                                                ]">
                                                    <img v-if="cell === 'FREE'" src="/Imagenes/logoBalotix.png"
                                                        alt="Balotix"
                                                        class="w-full h-full object-contain pointer-events-none" />
                                                    <template v-else>
                                                        {{ cell }}
                                                    </template>
                                                </div>
                                            </div>
                                        </div>

                                        <div v-else class="mt-2 space-y-1">
                                            <div v-for="(row, rIdx) in card.grid" :key="rIdx"
                                                class="grid grid-cols-9 gap-0.5">
                                                <div v-for="(cell, cIdx) in row" :key="cIdx" :class="[
                                                    'h-7 rounded flex items-center justify-center text-[11px] font-bold',
                                                    cell ? 'bg-slate-900 text-white border border-slate-800' : 'bg-slate-950/50'
                                                ]">
                                                    {{ cell || '' }}
                                                </div>
                                            </div>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- PESTAÑA B: APARTAR CARTONES NUEVOS CON ESCALA PROGRESIVA -->
                <form v-else @submit.prevent="submitReservation" class="space-y-4">
                    <!-- Selector visual de paquetes (1, 2, 3 y Combo 4) -->
                    <div class="space-y-2">
                        <div class="flex items-center justify-between">
                            <label class="block text-xs font-bold uppercase tracking-wider text-amber-400">
                                Elige tu paquete de cartones (Máx. 4)
                            </label>
                            <span v-if="activeSellerCode"
                                class="px-2 py-0.5 rounded-full text-[10px] font-mono font-bold bg-indigo-500/20 text-indigo-300 border border-indigo-400/40">
                                Promotor: {{ activeSellerCode }}
                            </span>
                        </div>

                        <div class="grid grid-cols-2 sm:grid-cols-4 gap-2.5">
                            <button v-for="qty in [1, 2, 3, 4]" :key="qty" type="button"
                                @click="reserveForm.cards_quantity = qty" :class="[
                                    'relative rounded-xl border-2 p-3 text-left transition',
                                    reserveForm.cards_quantity === qty
                                        ? qty === 4
                                            ? 'border-amber-400 bg-amber-400/15 shadow-[0_0_20px_rgba(251,191,36,0.25)]'
                                            : 'border-emerald-400 bg-emerald-500/15'
                                        : 'border-slate-800 bg-[#0E1525] hover:border-slate-700'
                                ]">
                                <span v-if="qty === 4"
                                    class="inline-block mb-1 px-1.5 py-0.5 rounded text-[9px] font-black uppercase bg-amber-400 text-slate-950">
                                    🔥 Más vendido
                                </span>
                                <p class="text-xs font-black text-white">
                                    {{ qty }} {{ qty === 1 ? 'Cartón' : 'Cartones' }}
                                </p>
                                <p class="text-base font-mono font-black text-emerald-400 mt-0.5">
                                    {{ formatCOP(pricingTiers[qty]) }}
                                </p>
                                <p class="text-[10px] text-slate-400 mt-0.5">
                                    {{ formatCOP(Math.round(pricingTiers[qty] / qty)) }} c/u
                                </p>
                            </button>
                        </div>
                    </div>

                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-3.5">
                        <div>
                            <label class="block text-xs font-semibold text-slate-300">Tu Nombre Completo *</label>
                            <input v-model="reserveForm.player_name" type="text" required placeholder="Ej: Laura Gómez"
                                class="mt-1 block w-full rounded-xl border-slate-700 bg-[#0E1525] text-white text-sm" />
                        </div>

                        <div>
                            <label class="block text-xs font-semibold text-slate-300">Tu WhatsApp (Llave de acceso)
                                *</label>
                            <input v-model="reserveForm.player_phone" type="tel" required placeholder="Ej: 3105551234"
                                class="mt-1 block w-full rounded-xl border-slate-700 bg-[#0E1525] text-white text-sm" />
                        </div>

                        <div>
                            <label class="block text-xs font-semibold text-slate-300">¿Cómo vas a pagar?</label>
                            <select v-model="reserveForm.payment_method"
                                class="mt-1 block w-full rounded-xl border-slate-700 bg-[#0E1525] text-white text-sm">
                                <option value="nequi">Nequi</option>
                                <option value="daviplata">Daviplata</option>
                                <option value="transferencia">Transferencia Bancaria</option>
                                <option value="efectivo">Efectivo al organizador / promotor</option>
                                <option value="por_definir">Apartar ahora y pagar después</option>
                            </select>
                        </div>

                        <div>
                            <label class="block text-xs font-semibold text-slate-300">Código Promotor / Vendedor
                                (opcional)</label>
                            <input v-model="reserveForm.seller_code" type="text" placeholder="Ej: CARLOS"
                                class="mt-1 block w-full rounded-xl border-slate-700 bg-[#0E1525] text-white text-sm uppercase font-mono" />
                        </div>

                        <div class="sm:col-span-2">
                            <label class="block text-xs font-semibold text-slate-300">Número de Comprobante o Nota
                                (opcional)</label>
                            <input v-model="reserveForm.transaction_reference" type="text"
                                placeholder="Ej: Ref Nequi M94821 o 'Pago enviado al promotor'"
                                class="mt-1 block w-full rounded-xl border-slate-700 bg-[#0E1525] text-white text-sm" />
                        </div>

                        <div class="sm:col-span-2 flex flex-col sm:flex-row sm:items-center justify-between gap-3 pt-1">
                            <p class="text-xs text-slate-300">
                                Total a pagar por <strong class="text-white">{{ reserveForm.cards_quantity }}
                                    cartón(es)</strong>:
                                <strong class="text-base font-mono text-amber-400">{{
                                    formatCOP(pricingTiers[reserveForm.cards_quantity]) }}</strong>
                            </p>
                            <button type="submit" :disabled="reserveForm.processing"
                                class="w-full sm:w-auto px-6 py-3 rounded-xl bg-emerald-600 hover:bg-emerald-500 text-white font-black text-xs transition">
                                Confirmar Reserva ({{ formatCOP(pricingTiers[reserveForm.cards_quantity]) }})
                            </button>
                        </div>
                    </div>
                </form>
            </div>

            <!-- MINI ENCUESTA DEMOCRÁTICA CON TABLERO B-I-N-G-O INTERACTIVO -->
            <div v-if="showPollSection"
                class="rounded-2xl border border-slate-800 bg-[#0B0F19] p-4 sm:p-6 space-y-4 shadow-2xl">
                <div
                    class="flex flex-col sm:flex-row sm:items-center justify-between gap-2 border-b border-slate-800 pb-3">
                    <div>
                        <div class="flex items-center gap-2">
                            <span
                                class="px-2 py-0.5 rounded-full text-[10px] font-black bg-amber-400/20 text-amber-300 border border-amber-400/30">
                                EVENTO MULTI-RONDA ({{ room.max_rounds_allowed }} RONDAS)
                            </span>
                            <span class="text-[11px] font-mono text-slate-400">
                                {{ livePoll.total_votes || 0 }} voto(s)
                            </span>
                        </div>
                        <h3 class="text-base font-bold text-white mt-1">
                            🗳️ Elige la figura de la siguiente ronda ({{ (room.winning_patterns || []).length }}
                            disponibles)
                        </h3>
                        <p class="text-xs text-slate-400">
                            Toca cualquier figura para ver su dibujo en el tablero B-I-N-G-O y registrar tu voto.
                        </p>
                    </div>
                </div>

                <!-- Filtro por categoría y buscador de figuras -->
                <div class="flex flex-col sm:flex-row gap-2">
                    <input v-model="pollSearch" type="text"
                        placeholder="Buscar figura (Ej: Corazón, Letra A, Diamante...)"
                        class="flex-1 rounded-xl border-slate-700 bg-[#0E1525] text-white text-xs py-2" />
                    <div class="flex flex-wrap gap-1">
                        <button v-for="cat in pollCategories" :key="cat" type="button" @click="pollCategory = cat"
                            :class="[
                                'px-2.5 py-1.5 rounded-lg text-[10px] font-bold transition',
                                pollCategory === cat
                                    ? 'bg-amber-400 text-slate-950'
                                    : 'bg-[#0E1525] text-slate-400 hover:text-white border border-slate-800'
                            ]">
                            {{ cat }}
                        </button>
                    </div>
                </div>

                <!-- Tablero B-I-N-G-O Grande + Opciones Votables -->
                <div class="grid grid-cols-1 md:grid-cols-12 gap-4 items-center">
                    <div
                        class="md:col-span-4 flex flex-col items-center p-3.5 rounded-xl bg-[#0E1525] border border-slate-800">
                        <span class="text-[10px] font-black uppercase text-blue-400 mb-1">Figura en Pantalla</span>
                        <p class="text-xs font-black text-white text-center mb-2 truncate w-full">
                            {{ activePreviewPattern.name }}
                        </p>
                        <div class="w-36">
                            <div class="grid grid-cols-5 gap-1 text-center font-black text-[11px] text-slate-300 mb-1">
                                <span>B</span><span>I</span><span>N</span><span>G</span><span>O</span>
                            </div>
                            <div class="grid grid-cols-5 gap-1 bg-slate-950 p-1.5 rounded-xl border border-slate-800">
                                <div v-for="(active, idx) in (activePreviewPattern.mask || [])" :key="idx" :class="[
                                    'aspect-square rounded-[4px] transition-all duration-150 flex items-center justify-center p-0.5',
                                    idx === 12
                                        ? 'bg-gradient-to-br from-blue-600 to-sky-500'
                                        : active
                                            ? 'bg-blue-500 shadow-[0_0_8px_rgba(59,130,246,0.9)]'
                                            : 'bg-slate-800/80'
                                ]">
                                    <img v-if="idx === 12" src="/Imagenes/logoBalotix.png" alt="Balotix"
                                        class="w-full h-full object-contain pointer-events-none" />
                                </div>
                            </div>
                        </div>
                    </div>

                    <div class="md:col-span-8 grid grid-cols-1 sm:grid-cols-2 gap-2 max-h-64 overflow-y-auto pr-1">
                        <button v-for="opt in pollOptions" :key="opt.key" type="button"
                            @mouseenter="previewVoteKey = opt.key" @click="castPatternVote(opt.key)" :disabled="voting"
                            :class="[
                                'relative overflow-hidden text-left p-2.5 rounded-xl border transition',
                                selectedVote === opt.key
                                    ? 'border-blue-400 bg-blue-600/20 text-white'
                                    : 'border-slate-800 bg-[#0E1525] hover:border-slate-700'
                            ]">
                            <div class="absolute inset-y-0 left-0 bg-blue-500/15 transition-all duration-300 pointer-events-none"
                                :style="{ width: `${livePoll.percentages?.[opt.key] || 0}%` }"></div>

                            <div class="relative z-10 flex items-center justify-between gap-2">
                                <div class="min-w-0">
                                    <p class="text-xs font-black text-white truncate">{{ opt.name }}</p>
                                    <p class="text-[10px] text-slate-400">{{ opt.category }}</p>
                                </div>

                                <div class="text-right shrink-0">
                                    <span class="text-xs font-mono font-black text-amber-400">
                                        {{ livePoll.percentages?.[opt.key] || 0 }}%
                                    </span>
                                    <p class="text-[10px] text-slate-400">
                                        {{ livePoll.counts?.[opt.key] || 0 }} votos
                                    </p>
                                </div>
                            </div>
                        </button>
                    </div>
                </div>
            </div>
        </main>
    </div>
</template>

<style scoped>
@keyframes marqueeScroll {
    0% {
        transform: translateX(0%);
    }

    100% {
        transform: translateX(-50%);
    }
}

.marquee-track {
    display: flex;
    width: max-content;
    animation: marqueeScroll 24s linear infinite;
}

.marquee-track:hover {
    animation-play-state: paused;
}
</style>