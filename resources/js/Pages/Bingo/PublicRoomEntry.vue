<script setup>
import { ref, computed, watch, onMounted, onUnmounted } from 'vue';
import { Head, useForm, usePage, router } from '@inertiajs/vue3';
import Swal from 'sweetalert2';
import axios from 'axios';
import HostAvatar2D from '@/Components/HostAvatar2D.vue';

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
const isCourtesyRoom = computed(() => (props.room?.billing_type || 'paid') === 'courtesy');

const defaultHostConfig = () => ({
    enabled: true,
    avatar_key: 'classic',
    include_auto_rules: true,
    include_patterns: true,
    voice_rate: 1.02,
    prizes_delivery_script: '',
    schedule_script: '',
    extra_rules: '',
    extra_rules_script: '',
});

const normalizeHostConfig = (raw) => {
    let parsed = raw;
    if (typeof parsed === 'string') {
        try {
            parsed = JSON.parse(parsed);
        } catch {
            parsed = {};
        }
    }
    const base = parsed && typeof parsed === 'object' ? parsed : {};
    const merged = {
        ...defaultHostConfig(),
        ...base,
    };
    merged.extra_rules = (
        merged.extra_rules ||
        merged.extra_rules_script ||
        merged.custom_script ||
        ''
    );
    return merged;
};

const hasCustomHostScripts = (cfg) =>
    Boolean(
        cfg?.prizes_delivery_script?.trim() ||
        cfg?.schedule_script?.trim() ||
        cfg?.extra_rules?.trim()
    );

const liveHostConfigOverride = ref(null);
const customHostConfigCache = ref(normalizeHostConfig(props.room?.host_config));
const hostConfigVersion = ref(0);

watch(
    () => props.room?.host_config,
    (nextCfg) => {
        const normalized = normalizeHostConfig(nextCfg);
        if (hasCustomHostScripts(normalized) || !hasCustomHostScripts(customHostConfigCache.value)) {
            customHostConfigCache.value = normalized;
            liveHostConfigOverride.value = null;
            hostConfigVersion.value += 1;
        }
    },
    { deep: true }
);

const hostConfig = computed(() => {
    if (liveHostConfigOverride.value) {
        return normalizeHostConfig(liveHostConfigOverride.value);
    }
    return customHostConfigCache.value;
});

const parseHostSegments = (rawText = '') => {
    if (!rawText) return [];
    return String(rawText)
        .split(/(\*[^*]+\*|![^!]+!)/g)
        .filter(Boolean)
        .map((chunk) => {
            if (chunk.startsWith('*') && chunk.endsWith('*')) {
                return { text: chunk.slice(1, -1), tone: 'amber' };
            }
            if (chunk.startsWith('!') && chunk.endsWith('!')) {
                return { text: chunk.slice(1, -1), tone: 'emerald' };
            }
            return { text: chunk, tone: 'plain' };
        });
};

const stripHostMarkupForSpeech = (rawText = '') =>
    String(rawText || '')
        .replace(/\*([^*]+)\*/g, ', $1, ')
        .replace(/!([^!]+)!/g, ', $1, ')
        .replace(/\$\s?(\d{1,3}(?:\.\d{3})+)/g, (_, digits) => `${digits.replace(/\./g, '')} pesos`)
        .replace(/\b(\d{1,3}(?:\.\d{3})+)\b/g, (digits) => digits.replace(/\./g, ''))
        .replace(/\bp\.\s?m\./gi, 'PM')
        .replace(/\ba\.\s?m\./gi, 'AM')
        .replace(/\s{2,}/g, ' ')
        .trim();

const localPlayerSummary = ref(props.playerSummary ? { ...props.playerSummary } : null);
watch(
    () => props.playerSummary,
    (next) => {
        localPlayerSummary.value = next ? { ...next } : null;
    },
    { deep: true }
);

const TAB_TOKEN_STORAGE_KEY = `balotix_tab_token_${props.room.code}`;
const getOrCreateTabToken = () => {
    if (typeof window === 'undefined') return '';
    let token = window.sessionStorage.getItem(TAB_TOKEN_STORAGE_KEY);
    if (!token) {
        token = `${Date.now()}_${Math.random().toString(36).slice(2, 11)}`;
        window.sessionStorage.setItem(TAB_TOKEN_STORAGE_KEY, token);
    }
    return token;
};
const tabToken = ref(getOrCreateTabToken());

const showSwapModal = ref(false);
const swappingCard = ref(false);
const swapReason = ref('missing_lucky_number');
const swapTargetCardId = ref(null);
const luckyNumberInput = ref('');
const dislikedNumberInput = ref('');

const SWAP_REASONS = [
    {
        key: 'missing_lucky_number',
        label: 'No está mi número de la suerte',
        desc: 'Elige tu número favorito y generamos un cartón que lo incluya.',
    },
    {
        key: 'dislike_number',
        label: 'No me gusta un número que aparece',
        desc: 'Indica el número que quieres evitar y generamos el cartón sin ese número.',
    },
    {
        key: 'repeated_numbers',
        label: 'Se repiten los números muchas veces',
        desc: 'Genera una combinación nueva con distinta distribución.',
    },
    {
        key: 'other_combination',
        label: 'Otro motivo / Prefiero cambiarlo',
        desc: 'Solicita una nueva combinación antes de que inicie la Ronda 1.',
    },
];

// Modal de Video Tutorial ("Cómo jugar")
const showTutorialModal = ref(false);
const tutorialVideoSrc = computed(
    () => props.room?.tutorial_video_url || '/video/tutorial_jugador.mp4'
);
const tutorialVideoFailed = ref(false);

// Desbloqueo global de audio para sesión SPA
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

// 1. CIRCUITO DE COMERCIALES EN VIDEO + ANFITRIÓN 2D
const videoPlayerRef = ref(null);
const currentAdIndex = ref(0);
const videoProgress = ref(0);
const isMuted = ref(!isAudioSessionUnlocked());
const cardsSectionRef = ref(null);
const phoneInputRef = ref(null);

const hostSpeechSupported =
    typeof window !== 'undefined' && 'speechSynthesis' in window;
const isHostSpeaking = ref(false);
const hostElapsedSeconds = ref(0);
const activeHostLabel = ref('Guía de la sala');
const activeHostSegments = ref([]);
const HOST_MIN_TURN_DURATION = 16;
let hostTickInterval = null;
let hostSpeechSession = 0;
let availableVoices = ref([]);

const refreshVoices = () => {
    if (!hostSpeechSupported) return;
    try {
        availableVoices.value = window.speechSynthesis.getVoices() || [];
    } catch (e) {
        availableVoices.value = [];
    }
};

const pickHostVoiceProfile = (avatarKey = 'classic') => {
    const voices = availableVoices.value;
    const spanishVoices = voices.filter((v) => /^es([-_]|$)/i.test(v.lang || ''));
    const pool = spanishVoices.length ? spanishVoices : voices;

    const presets = {
        classic: { pitch: 0.98, rateBoost: 0, hints: ['jorge', 'diego', 'carlos', 'enrique', 'male'] },
        energetic: { pitch: 1.12, rateBoost: 0.08, hints: ['jorge', 'carlos', 'raul', 'male'] },
        hostess: { pitch: 1.16, rateBoost: 0.02, hints: ['paulina', 'sofia', 'camila', 'elena', 'monica', 'female'] },
        vip: { pitch: 0.88, rateBoost: -0.05, hints: ['diego', 'jorge', 'pablo', 'male'] },
    };

    const preset = presets[avatarKey] || presets.classic;
    const matched =
        pool.find((v) => preset.hints.some((h) => (v.name || '').toLowerCase().includes(h))) ||
        spanishVoices[0] ||
        null;

    return {
        voice: matched,
        pitch: preset.pitch,
        rateBoost: matched ? 0 : preset.rateBoost,
    };
};

const formatCOP = (val) => {
    return new Intl.NumberFormat('es-CO', {
        style: 'currency',
        currency: 'COP',
        maximumFractionDigits: 0,
    }).format(val || 0);
};

const hostQueueBlocks = computed(() => {
    const r = props.room || {};
    const cfg = hostConfig.value;
    const blocks = [];

    // 1. PRIORIDAD: los textos que tú escribiste
    if (cfg.prizes_delivery_script?.trim()) {
        blocks.push({ label: 'Entrega de premios', text: cfg.prizes_delivery_script.trim() });
    }
    if (cfg.schedule_script?.trim()) {
        blocks.push({ label: 'Horarios de rondas', text: cfg.schedule_script.trim() });
    }
    if (cfg.extra_rules?.trim()) {
        blocks.push({ label: 'Reglas extra', text: cfg.extra_rules.trim() });
    }

    // 2. RESPALDO: solo si NO escribiste ninguno de los tres campos
    if (blocks.length === 0 && cfg.include_auto_rules) {
        const rounds = Number(r.max_rounds_allowed || 1);
        const balls = r.ball_type || '75';
        const prizeText = r.prize_description
            ? `Premios: ${r.prize_description}.`
            : r.prize_amount
                ? `Premio mayor: ${formatCOP(r.prize_amount)}.`
                : '';

        const welcomeText = isCourtesyRoom.value
            ? `¡Bienvenidos a ${r.name || 'este bingo de cortesía'}! Modalidad de ${balls} balotas y ${rounds} ${rounds === 1 ? 'ronda' : 'rondas'}. ${prizeText} Registra tu nombre y celular para pasar a la sala de espera.`
            : `¡Bienvenidos a ${r.name || 'nuestra sala de bingo'}! Jugamos con ${balls} balotas y ${rounds} ${rounds === 1 ? 'ronda' : 'rondas'}. ${prizeText} Marca tus balotas a medida que salen y canta bingo al completar la figura.`;

        blocks.push({ label: 'Bienvenida y reglas', text: welcomeText });
    }

    // 3. Figuras solo si tampoco hubo guion propio
    if (blocks.length === 0 && cfg.include_patterns && Array.isArray(r.winning_patterns) && r.winning_patterns.length > 0) {
        const names = r.winning_patterns
            .slice(0, 4)
            .map((k) => patternsCatalog.value[k]?.name || k)
            .join(', ');
        blocks.push({ label: 'Figuras en juego', text: `Figuras en juego: ${names}.` });
    }

    if (blocks.length === 0) {
        blocks.push({
            label: 'Guía de la sala',
            text: `¡Bienvenidos a ${r.name || 'nuestra sala de bingo'}! Prepárate para jugar.`,
        });
    }

    return blocks;
});

const hostScriptText = computed(() => hostQueueBlocks.value.map((b) => b.text).join(' '));
const hostScriptSegments = computed(() => parseHostSegments(hostScriptText.value));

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

const circuitItems = computed(() => {
    const ads = activeAds.value.map((ad, idx) => ({
        uid: `ad-${ad.id ?? idx}`,
        kind: 'ad',
        ad,
    }));

    const hostTurn = {
        uid: 'host-2d-turn',
        kind: 'host',
        title: 'Anfitrión Balotix · Reglas y Premios',
        sponsor_name: 'Guía 2D',
        segments: hostScriptSegments.value,
        speechText: stripHostMarkupForSpeech(hostScriptText.value),
    };

    if (!hostConfig.value.enabled) {
        return ads;
    }

    if (ads.length === 0) return [hostTurn];

    const merged = [];
    ads.forEach((item, idx) => {
        merged.push(item);
        if (idx === 0) {
            merged.push(hostTurn);
        }
    });
    return merged;
});

watch(circuitItems, (list) => {
    if (list.length === 0) {
        currentAdIndex.value = 0;
        return;
    }
    if (currentAdIndex.value >= list.length) {
        currentAdIndex.value = 0;
    }
});

const currentCircuitItem = computed(
    () => circuitItems.value[currentAdIndex.value] || null
);
const currentAd = computed(() =>
    currentCircuitItem.value?.kind === 'ad' ? currentCircuitItem.value.ad : null
);

const stopHostSpeech = () => {
    hostSpeechSession += 1;
    isHostSpeaking.value = false;
    clearInterval(hostTickInterval);
    hostTickInterval = null;
    if (hostSpeechSupported) {
        try {
            window.speechSynthesis.cancel();
        } catch (e) {
            // Ignorar si el navegador bloquea cancelación
        }
    }
};

const attemptPlayLobbyVideo = () => {
    if (showTutorialModal.value) return;
    const el = videoPlayerRef.value;
    if (!el) return;

    el.muted = isMuted.value;
    const playPromise = el.play();
    if (playPromise !== undefined) {
        playPromise.catch(() => {
            isMuted.value = true;
            el.muted = true;
            el.play().catch(() => { });
        });
    }
};

const startHostTurn = () => {
    stopHostSpeech();
    const sessionId = hostSpeechSession;
    const blocks = hostQueueBlocks.value;
    const totalBlocks = Math.max(1, blocks.length);
    const estimatedDuration = Math.max(
        HOST_MIN_TURN_DURATION,
        blocks.reduce((acc, b) => acc + Math.max(4, Math.ceil(b.text.length / 14)), 0)
    );

    hostElapsedSeconds.value = 0;
    videoProgress.value = 0;
    activeHostLabel.value = blocks[0]?.label || 'Guía de la sala';
    activeHostSegments.value = parseHostSegments(blocks[0]?.text || '');

    let blockIndex = 0;
    let queueFinished = false;

    const speakBlockAt = (idx) => {
        if (sessionId !== hostSpeechSession) return;
        if (idx >= blocks.length) {
            queueFinished = true;
            isHostSpeaking.value = false;
            return;
        }

        const block = blocks[idx];
        activeHostLabel.value = block.label;
        activeHostSegments.value = parseHostSegments(block.text);

        const speechText = stripHostMarkupForSpeech(block.text);
        if (!hostSpeechSupported || isMuted.value || showTutorialModal.value || !speechText) {
            return;
        }

        try {
            refreshVoices();
            const profile = pickHostVoiceProfile(hostConfig.value.avatar_key);
            const utterance = new SpeechSynthesisUtterance(speechText);
            utterance.lang = 'es-CO';
            if (profile.voice) {
                utterance.voice = profile.voice;
            }
            utterance.pitch = profile.pitch;
            utterance.rate = Math.min(1.4, Math.max(0.75, Number(hostConfig.value.voice_rate || 1.02) + profile.rateBoost));

            utterance.onstart = () => {
                if (sessionId === hostSpeechSession) isHostSpeaking.value = true;
            };
            utterance.onend = () => {
                if (sessionId !== hostSpeechSession) return;
                blockIndex = idx + 1;
                if (blockIndex < blocks.length) {
                    speakBlockAt(blockIndex);
                } else {
                    queueFinished = true;
                    isHostSpeaking.value = false;
                }
            };
            utterance.onerror = () => {
                if (sessionId !== hostSpeechSession) return;
                blockIndex = idx + 1;
                if (blockIndex < blocks.length) {
                    speakBlockAt(blockIndex);
                } else {
                    queueFinished = true;
                    isHostSpeaking.value = false;
                }
            };

            isHostSpeaking.value = true;
            window.speechSynthesis.speak(utterance);
        } catch (e) {
            isHostSpeaking.value = false;
        }
    };

    speakBlockAt(0);

    hostTickInterval = setInterval(() => {
        if (sessionId !== hostSpeechSession) return;
        hostElapsedSeconds.value += 0.2;
        videoProgress.value = Math.min(100, (hostElapsedSeconds.value / estimatedDuration) * 100);

        if (!isHostSpeaking.value && blocks.length > 1 && !queueFinished) {
            const targetIdx = Math.min(
                blocks.length - 1,
                Math.floor((hostElapsedSeconds.value / estimatedDuration) * totalBlocks)
            );
            if (targetIdx !== blockIndex) {
                blockIndex = targetIdx;
                activeHostLabel.value = blocks[blockIndex].label;
                activeHostSegments.value = parseHostSegments(blocks[blockIndex].text);
            }
        }

        if (hostElapsedSeconds.value >= estimatedDuration && !isHostSpeaking.value) {
            playNextCircuitItem();
        }
    }, 200);
};

const playNextCircuitItem = () => {
    stopHostSpeech();
    videoProgress.value = 0;
    const total = circuitItems.value.length;
    if (total === 0) return;

    if (total === 1 && currentCircuitItem.value?.kind === 'ad' && videoPlayerRef.value) {
        videoPlayerRef.value.currentTime = 0;
        attemptPlayLobbyVideo();
        return;
    }

    currentAdIndex.value = (currentAdIndex.value + 1) % total;
};

watch(
    () => [currentCircuitItem.value?.uid, hostConfigVersion.value],
    ([uid]) => {
        if (uid === 'host-2d-turn') {
            startHostTurn();
        } else {
            stopHostSpeech();
            setTimeout(() => {
                attemptPlayLobbyVideo();
            }, 50);
        }
    },
    { immediate: true }
);

const openTutorialModal = () => {
    unlockBrowserAudio();
    stopHostSpeech();
    tutorialVideoFailed.value = false;
    if (videoPlayerRef.value && !videoPlayerRef.value.paused) {
        videoPlayerRef.value.pause();
    }
    showTutorialModal.value = true;
};

const closeTutorialModal = () => {
    showTutorialModal.value = false;
    if (currentCircuitItem.value?.kind === 'host') {
        startHostTurn();
    } else if (videoPlayerRef.value && currentAd.value) {
        videoPlayerRef.value.play().catch(() => { });
    }
};

const handleTimeUpdate = () => {
    const el = videoPlayerRef.value;
    if (!el || !el.duration) return;
    videoProgress.value = Math.min(100, (el.currentTime / el.duration) * 100);
};

const toggleMute = () => {
    unlockBrowserAudio();
    isMuted.value = !isMuted.value;
    if (currentCircuitItem.value?.kind === 'host') {
        if (!isMuted.value) {
            startHostTurn();
        } else {
            stopHostSpeech();
        }
        return;
    }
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

// 2. TEMPORIZADOR Y APERTURA DE SALA DE ESPERA / MESA
const nowTimestamp = ref(Date.now());
const countdownTriggered = ref(false);
let clockTimer = null;

const PRE_OPEN_SECONDS = 300;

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

const canEnterTable = computed(() => {
    if (props.room.status === 'finished') return false;
    if (props.room.status === 'live' || hasDrawnBalls.value) return true;
    if (!targetTimestamp.value) return false;
    return secondsRemainingToStart.value <= PRE_OPEN_SECONDS;
});

const isPreRoundOneSwapAvailable = computed(() => {
    const summary = localPlayerSummary.value;
    if (!summary || summary.not_found) return false;
    if (summary.overall_status !== 'approved') return false;
    if (summary.swap_used) return false;
    if (props.room.status === 'live' || props.room.status === 'finished') return false;
    if (Number(props.room.current_round || 1) !== 1) return false;
    if (hasDrawnBalls.value) return false;
    return Boolean(summary.can_swap_card ?? true);
});

watch(isPreRoundOneSwapAvailable, (available) => {
    if (!available) {
        showSwapModal.value = false;
    }
});

const openSwapModalForCard = (cardId = null) => {
    if (!isPreRoundOneSwapAvailable.value) return;
    const cards = Array.isArray(localPlayerSummary.value?.cards) ? localPlayerSummary.value.cards : [];
    swapReason.value = 'missing_lucky_number';
    luckyNumberInput.value = '';
    dislikedNumberInput.value = '';
    swapTargetCardId.value = cardId ? Number(cardId) : (cards[0]?.id ? Number(cards[0].id) : null);
    showSwapModal.value = true;
};

const submitPreGameCardSwap = async () => {
    if (!isPreRoundOneSwapAvailable.value || swappingCard.value) return;

    const maxBall = Number(props.room.ball_type) === 90 ? 90 : 75;
    let luckyNum = null;
    let dislikedNum = null;

    if (swapReason.value === 'missing_lucky_number') {
        luckyNum = Number(luckyNumberInput.value);
        if (!Number.isInteger(luckyNum) || luckyNum < 1 || luckyNum > maxBall) {
            Swal.fire('Número inválido', `Escribe un número entre 1 y ${maxBall}.`, 'warning');
            return;
        }
    } else if (swapReason.value === 'dislike_number') {
        dislikedNum = Number(dislikedNumberInput.value);
        if (!Number.isInteger(dislikedNum) || dislikedNum < 1 || dislikedNum > maxBall) {
            Swal.fire('Número inválido', `Escribe el número (1 a ${maxBall}) que deseas excluir.`, 'warning');
            return;
        }
    }

    swappingCard.value = true;
    try {
        const phoneClean = (
            localPlayerSummary.value?.player_phone ||
            phoneInput.value ||
            ''
        ).replace(/\D+/g, '');

        const { data } = await axios.post(route('bingo.swap-card', props.room.code), {
            player_phone: phoneClean,
            tab_token: tabToken.value,
            reason: swapReason.value,
            card_id: swapTargetCardId.value || null,
            lucky_number: luckyNum,
            disliked_number: dislikedNum,
        });

        if (localPlayerSummary.value) {
            localPlayerSummary.value = {
                ...localPlayerSummary.value,
                cards: Array.isArray(data.cards) ? data.cards : localPlayerSummary.value.cards,
                can_swap_card: false,
                swap_used: true,
            };
        }

        showSwapModal.value = false;
        Swal.fire('¡Cartón actualizado!', data.message || 'Se generó tu nuevo cartón para esta partida.', 'success');
    } catch (err) {
        Swal.fire(
            'No se pudo cambiar',
            err.response?.data?.message || 'El cambio ya no está disponible.',
            'warning'
        );
    } finally {
        swappingCard.value = false;
    }
};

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

const shortStartCountdownText = computed(() => {
    if (hasDrawnBalls.value) return '';
    const total = secondsRemainingToStart.value;
    if (total <= 0) return '';
    const m = Math.floor(total / 60);
    const s = total % 60;
    return `${String(m).padStart(2, '0')}:${String(s).padStart(2, '0')}`;
});

// 3. ENCUESTA DEMOCRÁTICA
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

    const cleanPhone = (localPlayerSummary.value?.player_phone || phoneInput.value || '').replace(/\D+/g, '');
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
};

// 4. MODAL DE CORTESÍA (NOMBRE + CELULAR -> SALA DE ESPERA) Y CONSULTA POR CELULAR
const showCourtesyModal = ref(false);
const phoneInput = ref(props.searchedPhone || '');
const registeredCourtesyPhone = ref('');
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

const reserveForm = useForm({
    player_name: '',
    player_phone: props.searchedPhone || '',
    cards_quantity: isCourtesyRoom.value ? 1 : 4,
    payment_method: isCourtesyRoom.value ? 'cortesia' : 'nequi',
    transaction_reference: '',
    seller_code: activeSellerCode.value,
});

const openCourtesyModal = () => {
    unlockBrowserAudio();
    if (!reserveForm.player_phone && phoneInput.value) {
        reserveForm.player_phone = phoneInput.value.replace(/\D+/g, '');
    }
    showCourtesyModal.value = true;
};

const closeCourtesyModal = () => {
    showCourtesyModal.value = false;
    setTimeout(() => {
        phoneInputRef.value?.focus();
    }, 80);
};

watch(
    () => [isCourtesyRoom.value, props.playerSummary, props.searchedPhone],
    ([courtesy, summary, searched]) => {
        if (courtesy && !summary && !searched) {
            showCourtesyModal.value = true;
        } else if (summary && !summary.not_found) {
            showCourtesyModal.value = false;
            activeTab.value = 'lookup';
        }
    },
    { immediate: true }
);

onMounted(() => {
    refreshVoices();
    if (hostSpeechSupported && typeof window.speechSynthesis.addEventListener === 'function') {
        window.speechSynthesis.addEventListener('voiceschanged', refreshVoices);
    }

    if (currentCircuitItem.value?.kind === 'host') {
        startHostTurn();
    } else {
        attemptPlayLobbyVideo();
    }
    window.addEventListener('pointerdown', handleFirstUserGesture, { once: true });

    clockTimer = setInterval(() => {
        nowTimestamp.value = Date.now();
        if (countdown.value.expired && !countdownTriggered.value && props.room.auto_start_on_countdown) {
            countdownTriggered.value = true;
            router.reload({ preserveScroll: true });
        }
    }, 1000);

    if (localPlayerSummary.value && cardsSectionRef.value) {
        setTimeout(() => {
            cardsSectionRef.value.scrollIntoView({ behavior: 'smooth' });
        }, 200);
    }

    if (window.Echo) {
        window.Echo.channel(`bingo.room.${props.room.code}`)
            .listen('.room.updated', (e) => {
                if (e?.host_config) {
                    const nextNorm = normalizeHostConfig(e.host_config);
                    if (hasCustomHostScripts(nextNorm)) {
                        liveHostConfigOverride.value = nextNorm;
                        customHostConfigCache.value = nextNorm;
                        hostConfigVersion.value += 1;
                    }
                }
            })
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
    stopHostSpeech();
    if (hostSpeechSupported && typeof window.speechSynthesis.removeEventListener === 'function') {
        window.speechSynthesis.removeEventListener('voiceschanged', refreshVoices);
    }
    window.removeEventListener('pointerdown', handleFirstUserGesture);
    clearInterval(clockTimer);
    if (window.Echo) {
        window.Echo.leave(`bingo.room.${props.room.code}`);
    }
});

const activateQuickAction = (tab) => {
    unlockBrowserAudio();
    if (tab === 'reserve' && isCourtesyRoom.value) {
        openCourtesyModal();
        return;
    }
    activeTab.value = tab;
    if (tab === 'lookup' && phoneInputRef.value) {
        phoneInputRef.value.focus();
    } else if (cardsSectionRef.value) {
        cardsSectionRef.value.scrollIntoView({ behavior: 'smooth' });
    }
};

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
        Swal.fire('Ingresa tu número', 'Escribe el número de celular con el que te registraste.', 'info');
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

watch(isCourtesyRoom, (courtesy) => {
    if (courtesy) {
        reserveForm.payment_method = 'cortesia';
        if (!reserveForm.cards_quantity || reserveForm.cards_quantity < 1) {
            reserveForm.cards_quantity = 1;
        }
    } else if (reserveForm.payment_method === 'cortesia') {
        reserveForm.payment_method = 'nequi';
    }
});

const submitReservation = () => {
    unlockBrowserAudio();
    const cleanPhone = reserveForm.player_phone.replace(/\D+/g, '');
    reserveForm.player_phone = cleanPhone;

    if (isCourtesyRoom.value) {
        reserveForm.payment_method = 'cortesia';
        reserveForm.cards_quantity = reserveForm.cards_quantity || 1;
    }

    if (reserveForm.seller_code && typeof window !== 'undefined') {
        const cleanRef = reserveForm.seller_code.trim().toUpperCase();
        reserveForm.seller_code = cleanRef;
        activeSellerCode.value = cleanRef;
        window.localStorage.setItem(REF_STORAGE_KEY, cleanRef);
    }

    reserveForm.post(route('bingo.public-reserve', props.room.code), {
        preserveScroll: true,
        onSuccess: () => {
            showCourtesyModal.value = false;
            registeredCourtesyPhone.value = cleanPhone;
            phoneInput.value = '';
            activeTab.value = 'lookup';

            if (isCourtesyRoom.value) {
                router.get(
                    route('bingo.public-entry', props.room.code),
                    { waiting: 1 },
                    {
                        preserveScroll: true,
                        onSuccess: () => {
                            setTimeout(() => {
                                phoneInputRef.value?.focus();
                            }, 120);
                        },
                    }
                );
                return;
            }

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
    const items = isCourtesyRoom.value
        ? [
            { icon: '🎁', label: 'ACCESO', value: 'BINGO DE CORTESÍA', highlight: true },
            { icon: '🎱', label: 'MODALIDAD', value: `${props.room.ball_type} Balotas`, highlight: false },
            { icon: '👤', label: 'ORGANIZA', value: props.room.organizer_name, highlight: false },
            { icon: '📅', label: 'INICIO', value: formatFullDate(props.room.scheduled_at), highlight: false },
        ]
        : [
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
        items.splice(isCourtesyRoom.value ? 2 : 4, 0, {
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
        <!-- BLOQUE SUPERIOR COMPACTO -->
        <section class="min-h-[100dvh] flex flex-col bg-[#070B14]">
            <!-- 1. BARRA SUPERIOR COMPACTA -->
            <header
                class="border-b border-slate-800/90 bg-[#0B0F19] px-3 py-1.5 flex items-center justify-between gap-2">
                <div class="flex items-center gap-2 min-w-0">
                    <div
                        class="w-6 h-6 shrink-0 rounded-lg bg-gradient-to-br from-amber-400 to-rose-600 flex items-center justify-center font-black text-slate-950 text-[11px]">
                        B
                    </div>
                    <span class="font-black tracking-tight text-white text-xs sm:text-sm truncate">
                        {{ room.name }}
                    </span>
                    <span
                        class="shrink-0 text-[10px] font-mono px-1.5 py-0.5 rounded bg-slate-800 text-amber-300 border border-slate-700">
                        {{ room.code }}
                    </span>
                    <span v-if="isCourtesyRoom"
                        class="shrink-0 text-[10px] font-black px-1.5 py-0.5 rounded bg-emerald-500/20 text-emerald-300 border border-emerald-500/35">
                        CORTESÍA
                    </span>
                </div>

                <div class="flex items-center gap-1.5 shrink-0">
                    <button type="button" @click="openTutorialModal"
                        class="inline-flex items-center gap-1 px-2 py-0.5 rounded-lg text-[10px] font-black bg-sky-500/20 hover:bg-sky-500/30 text-sky-200 border border-sky-400/40 transition">
                        <span>🎬</span>
                        <span>Cómo jugar</span>
                    </button>

                    <span v-if="hasDrawnBalls"
                        class="inline-flex items-center gap-1 px-2 py-0.5 rounded-full text-[10px] font-black bg-rose-600 text-white animate-pulse">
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
                class="bg-gradient-to-r from-[#0E1525] via-[#131C31] to-[#0E1525] border-b border-slate-800/90 py-1 overflow-hidden relative">
                <div class="marquee-track flex items-center whitespace-nowrap">
                    <div v-for="copy in 2" :key="copy" class="flex items-center gap-5 px-3">
                        <div v-for="(item, idx) in tickerItems" :key="`${copy}-${idx}`"
                            class="inline-flex items-center gap-1 text-[11px]">
                            <span>{{ item.icon }}</span>
                            <span class="text-[9px] font-bold uppercase tracking-wider text-slate-400">
                                {{ item.label }}:
                            </span>
                            <span :class="item.highlight ? 'font-black text-amber-400' : 'font-bold text-white'">
                                {{ item.value }}
                            </span>
                            <span class="text-slate-700 ml-2">•</span>
                        </div>
                    </div>
                </div>
            </div>

            <!-- 3. CONTADOR DE TIEMPO / AVISO DE SALA -->
            <div class="bg-[#090D16] border-b border-slate-800/90 px-3 py-1">
                <div v-if="countdown.active && !countdown.expired && !hasDrawnBalls"
                    class="max-w-xl mx-auto flex items-center justify-between gap-2">
                    <span class="text-[10px] font-extrabold uppercase tracking-wider text-amber-400 shrink-0">
                        ⏳ Inicia en:
                    </span>

                    <div class="flex items-center gap-1">
                        <div
                            class="flex items-baseline gap-0.5 bg-[#111827] border border-slate-800 rounded px-1.5 py-0.5">
                            <span class="text-xs font-mono font-black text-white">{{ countdown.days }}</span>
                            <span class="text-[9px] uppercase text-slate-400">d</span>
                        </div>
                        <span class="text-slate-600 font-bold text-xs">:</span>
                        <div
                            class="flex items-baseline gap-0.5 bg-[#111827] border border-slate-800 rounded px-1.5 py-0.5">
                            <span class="text-xs font-mono font-black text-white">{{ countdown.hours }}</span>
                            <span class="text-[9px] uppercase text-slate-400">h</span>
                        </div>
                        <span class="text-slate-600 font-bold text-xs">:</span>
                        <div
                            class="flex items-baseline gap-0.5 bg-[#111827] border border-slate-800 rounded px-1.5 py-0.5">
                            <span class="text-xs font-mono font-black text-amber-400">{{ countdown.minutes }}</span>
                            <span class="text-[9px] uppercase text-slate-400">m</span>
                        </div>
                        <span class="text-slate-600 font-bold text-xs">:</span>
                        <div
                            class="flex items-baseline gap-0.5 bg-[#111827] border border-slate-800 rounded px-1.5 py-0.5">
                            <span class="text-xs font-mono font-black text-emerald-400">{{ countdown.seconds }}</span>
                            <span class="text-[9px] uppercase text-slate-400">s</span>
                        </div>
                    </div>
                </div>

                <div v-else class="text-center">
                    <span class="text-[11px] font-black text-emerald-400">
                        {{ isCourtesyRoom
                            ? '🎁 ¡Bingo de cortesía! Registra tu nombre y celular para pasar a la sala de espera.'
                            : '🎱 ¡Sala abierta! Consulta tus cartones o aparta aquí mismo.' }}
                    </span>
                </div>
            </div>

            <!-- 4. VENTANA DE VIDEO / ANFITRIÓN 2D COMPACTA -->
            <div class="px-3 pt-2 pb-1.5 flex justify-center">
                <template v-if="currentCircuitItem">
                    <div
                        class="w-full max-w-xl h-44 sm:h-56 rounded-2xl overflow-hidden bg-black border border-slate-800 relative flex items-center justify-center shadow-lg">
                        <div v-if="currentCircuitItem.kind === 'host'"
                            class="w-full h-full bg-gradient-to-br from-[#0F172A] via-[#172554] to-[#090D16] px-3 py-2 flex items-center gap-3">
                            <div class="w-24 sm:w-28 h-full shrink-0 flex items-center justify-center">
                                <HostAvatar2D :avatar-key="hostConfig.avatar_key" :speaking="isHostSpeaking" />
                            </div>

                            <div class="flex-1 min-w-0 pr-1 text-left space-y-1">
                                <div class="flex items-center gap-1.5">
                                    <span
                                        class="text-[9px] font-black px-1.5 py-0.5 rounded-full bg-sky-400 text-slate-950 uppercase tracking-wider">
                                        ANFITRIÓN 2D
                                    </span>
                                    <span class="text-[10px] font-bold text-sky-300 truncate">
                                        {{ isHostSpeaking ? `Hablando · ${activeHostLabel}` : activeHostLabel }}
                                    </span>
                                </div>
                                <p
                                    class="text-[11px] sm:text-xs font-semibold text-slate-100 leading-snug line-clamp-4">
                                    <span
                                        v-for="(seg, i) in (activeHostSegments.length ? activeHostSegments : currentCircuitItem.segments)"
                                        :key="i" :class="seg.tone === 'amber'
                                            ? 'font-black text-amber-300'
                                            : seg.tone === 'emerald'
                                                ? 'font-black text-emerald-300'
                                                : ''">
                                        {{ seg.text }}
                                    </span>
                                </p>
                            </div>
                        </div>

                        <template v-else>
                            <video ref="videoPlayerRef" :key="currentCircuitItem.ad.resolved_video_url"
                                :src="currentCircuitItem.ad.resolved_video_url" autoplay :muted="isMuted" playsinline
                                preload="metadata" @play="registerAdImpression(currentCircuitItem.ad)"
                                @timeupdate="handleTimeUpdate" @ended="playNextCircuitItem" @error="playNextCircuitItem"
                                class="w-full h-full object-contain bg-black"></video>
                        </template>

                        <div
                            class="absolute inset-0 bg-gradient-to-t from-black/85 via-transparent to-black/55 pointer-events-none">
                        </div>

                        <div class="absolute top-0 inset-x-0 p-2 flex items-center justify-between gap-2 z-10">
                            <div class="flex items-center gap-1.5 min-w-0">
                                <template v-if="currentCircuitItem.kind === 'ad'">
                                    <span
                                        :class="['shrink-0 text-[9px] font-black px-1.5 py-0.5 rounded-full uppercase tracking-wider', categoryBadge[currentCircuitItem.ad.category]?.cls || 'bg-amber-400 text-slate-950']">
                                        {{ categoryBadge[currentCircuitItem.ad.category]?.label || 'PUBLICIDAD' }}
                                    </span>
                                    <span class="text-[11px] font-bold text-white truncate drop-shadow">
                                        {{ currentCircuitItem.ad.sponsor_name }}
                                    </span>
                                </template>
                                <template v-else>
                                    <span
                                        class="shrink-0 text-[9px] font-black px-1.5 py-0.5 rounded-full bg-sky-400 text-slate-950 uppercase tracking-wider">
                                        ANFITRIÓN 2D
                                    </span>
                                    <span class="text-[11px] font-bold text-white truncate drop-shadow">
                                        {{ currentCircuitItem.title }}
                                    </span>
                                </template>
                            </div>

                            <div class="flex items-center gap-1 shrink-0">
                                <span v-if="circuitItems.length > 1"
                                    class="text-[10px] font-mono text-white/90 bg-black/65 px-1.5 py-0.5 rounded border border-white/10">
                                    {{ currentAdIndex + 1 }}/{{ circuitItems.length }}
                                </span>
                                <button type="button" @click="toggleMute"
                                    class="px-2 py-0.5 rounded-lg bg-black/75 hover:bg-black text-white text-[10px] font-bold border border-white/20 transition">
                                    {{ isMuted ? '🔇 Sonido' : '🔊 Silencio' }}
                                </button>
                            </div>
                        </div>

                        <div class="absolute bottom-0 inset-x-0 p-2 space-y-1 z-10">
                            <div class="flex items-end justify-between gap-2">
                                <p class="text-[11px] sm:text-xs font-black text-white line-clamp-1 drop-shadow">
                                    {{ currentCircuitItem.kind === 'ad' ? currentCircuitItem.ad.title :
                                        currentCircuitItem.title }}
                                </p>

                                <button v-if="currentCircuitItem.kind === 'host'" type="button"
                                    @click="playNextCircuitItem"
                                    class="shrink-0 px-2 py-0.5 rounded-lg bg-slate-800/90 hover:bg-slate-700 text-sky-200 font-bold text-[10px] border border-sky-400/30 transition">
                                    Siguiente →
                                </button>

                                <a v-else-if="currentCircuitItem.ad.cta_url" :href="currentCircuitItem.ad.cta_url"
                                    target="_blank" rel="noopener" @click="registerAdClick(currentCircuitItem.ad)"
                                    class="shrink-0 px-2.5 py-1 rounded-lg bg-amber-400 hover:bg-amber-300 text-slate-950 font-black text-[10px] sm:text-xs shadow transition">
                                    {{ currentCircuitItem.ad.cta_label || 'Ver más' }} ↗
                                </a>
                            </div>

                            <div class="w-full h-1 bg-white/20 rounded-full overflow-hidden">
                                <div class="h-full bg-amber-400 transition-all duration-150 ease-linear"
                                    :style="{ width: `${videoProgress}%` }"></div>
                            </div>
                        </div>
                    </div>
                </template>

                <div v-else
                    class="w-full max-w-xl h-44 sm:h-56 rounded-2xl border border-slate-800 flex flex-col items-center justify-center p-4 text-center bg-gradient-to-br from-slate-900 via-[#0B0F19] to-slate-950">
                    <span class="text-2xl mb-1">🎬</span>
                    <p class="text-xs sm:text-sm font-bold text-white">Espacio Publicitario Oficial Balotix</p>
                    <p class="text-[11px] text-slate-400 max-w-xs mt-0.5">
                        Aquí se reproducirán los comerciales en video mientras inicia el sorteo.
                    </p>
                </div>
            </div>

            <!-- 5. BOTONES RÁPIDOS + MÓDULO COMPACTO -->
            <div class="px-3 pb-3 pt-1 space-y-2 max-w-2xl w-full mx-auto">
                <div class="grid grid-cols-3 gap-2">
                    <button type="button" @click="activateQuickAction('lookup')"
                        class="py-1.5 px-2 rounded-xl bg-blue-600 hover:bg-blue-500 text-white font-bold text-xs shadow transition truncate">
                        {{ isCourtesyRoom ? '🔢 Ingresar Celular' : '🎟️ Mis Cartones' }}
                    </button>
                    <button type="button" @click="activateQuickAction('reserve')"
                        class="py-1.5 px-2 rounded-xl bg-emerald-600 hover:bg-emerald-500 text-white font-bold text-xs shadow transition truncate">
                        {{ isCourtesyRoom ? '🎁 Registro QR' : '+ Apartar' }}
                    </button>
                    <button type="button" @click="openTutorialModal"
                        class="py-1.5 px-2 rounded-xl bg-slate-800 hover:bg-slate-700 text-sky-300 border border-sky-400/30 font-bold text-xs transition truncate">
                        🎬 Tutorial
                    </button>
                </div>

                <div ref="cardsSectionRef"
                    class="rounded-2xl border border-slate-800 bg-[#0B0F19] p-3 sm:p-4 space-y-3 shadow-xl">
                    <div class="flex items-center justify-between gap-2">
                        <div class="min-w-0">
                            <h3 class="text-sm font-bold text-white leading-tight">
                                {{ isCourtesyRoom ? 'Sala de Espera · Acceso por Cortesía' : 'Mis Cartones y Estado de Pago' }}
                            </h3>
                            <p v-if="!isCourtesyRoom" class="text-[11px] text-slate-400 truncate">
                                1 cartón: <strong class="text-slate-200">{{ formatCOP(pricingTiers[1]) }}</strong> ·
                                Combo 4:
                                <strong class="text-amber-400">{{ formatCOP(pricingTiers[4]) }}</strong>
                            </p>
                            <p v-else class="text-[11px] text-emerald-300/90 truncate">
                                Ya estás en la sala de espera: ingresa el número de celular recién registrado para
                                continuar.
                            </p>
                        </div>

                        <div class="flex rounded-lg bg-[#0E1525] p-0.5 border border-slate-800 text-[11px] shrink-0">
                            <button type="button" @click="activeTab = 'lookup'"
                                :class="['px-2.5 py-1 rounded-md font-bold transition', activeTab === 'lookup' ? 'bg-blue-600 text-white' : 'text-slate-400 hover:text-white']">
                                {{ isCourtesyRoom ? 'Mi celular' : 'Mis cartones' }}
                            </button>
                            <button type="button"
                                @click="isCourtesyRoom ? openCourtesyModal() : (activeTab = 'reserve')"
                                :class="['px-2.5 py-1 rounded-md font-bold transition', (!isCourtesyRoom && activeTab === 'reserve') ? 'bg-emerald-600 text-white' : 'text-slate-400 hover:text-white']">
                                {{ isCourtesyRoom ? 'Registro QR' : '+ Apartar' }}
                            </button>
                        </div>
                    </div>

                    <!-- AVISO DE SALA DE ESPERA TRAS REGISTRO DE CORTESÍA -->
                    <div v-if="isCourtesyRoom && registeredCourtesyPhone && !localPlayerSummary"
                        class="rounded-xl border border-amber-400/50 bg-amber-500/10 p-3 text-xs text-amber-200 space-y-1">
                        <p class="font-black text-amber-300">
                            ⏳ Estás en la Sala de Espera
                        </p>
                        <p>
                            Tu registro quedó listo. Ahora ingresa el número de celular recién ingresado (
                            <strong class="font-mono text-white">{{ registeredCourtesyPhone }}</strong>
                            ) aquí abajo para entrar a la sala en vivo.
                        </p>
                    </div>

                    <!-- PESTAÑA A: CONSULTAR POR CELULAR / CONTINUAR -->
                    <div v-if="activeTab === 'lookup' || isCourtesyRoom" class="space-y-3">
                        <form @submit.prevent="searchPlayer" class="space-y-2">
                            <input ref="phoneInputRef" v-model="phoneInput" type="tel" required
                                :placeholder="isCourtesyRoom ? 'Ingresa el número de celular recién registrado (Ej: 3105551234)' : 'Tu número de celular / WhatsApp (Ej: 3105551234)'"
                                class="block w-full rounded-xl border-slate-700 bg-[#0E1525] text-white text-sm py-2" />
                            <div class="flex gap-2">
                                <button type="submit"
                                    class="flex-1 py-2 px-4 rounded-xl bg-blue-600 hover:bg-blue-500 text-white font-bold text-xs transition">
                                    {{ isCourtesyRoom ? 'Entrar con mi celular' : 'Ver mis cartones' }}
                                </button>
                                <button v-if="isCourtesyRoom" type="button" @click="openCourtesyModal"
                                    class="py-2 px-3 rounded-xl bg-emerald-600 hover:bg-emerald-500 text-white font-bold text-xs transition shrink-0">
                                    + Registrarme
                                </button>
                            </div>
                        </form>

                        <div v-if="localPlayerSummary">
                            <div v-if="localPlayerSummary.not_found"
                                class="p-3 rounded-xl border border-slate-800 bg-[#0E1525] text-xs text-slate-300 flex flex-col sm:flex-row sm:items-center justify-between gap-2">
                                <span>No encontramos un registro con <strong>{{
                                    localPlayerSummary.searched_phone
                                        }}</strong>.</span>
                                <button type="button" @click="() => {
                                    reserveForm.player_phone = localPlayerSummary.searched_phone;
                                    if (isCourtesyRoom) openCourtesyModal();
                                    else activeTab = 'reserve';
                                }" class="px-3 py-1.5 rounded-lg bg-emerald-600 text-white font-bold text-center">
                                    {{ isCourtesyRoom ? 'Registrar nombre y celular →' : 'Apartar cartones ahora →' }}
                                </button>
                            </div>

                            <div v-else class="space-y-4">
                                <div
                                    class="grid grid-cols-1 sm:grid-cols-3 gap-2.5 p-3 rounded-xl bg-[#0E1525] border border-slate-800">
                                    <div>
                                        <p class="text-[11px] text-slate-400">Jugador Registrado</p>
                                        <p class="text-sm font-bold text-white">{{ localPlayerSummary.player_name }}</p>
                                        <p class="text-xs text-slate-400">{{ localPlayerSummary.player_phone }}</p>
                                    </div>

                                    <div>
                                        <p class="text-[11px] text-slate-400">Cantidad de Cartones</p>
                                        <p class="text-lg font-black text-blue-400">{{ localPlayerSummary.total_cards }}
                                            cartón(es)</p>
                                        <p v-if="!isCourtesyRoom" class="text-[11px] text-slate-400">Valor total: {{
                                            formatCOP(localPlayerSummary.total_amount)
                                        }}</p>
                                        <p v-else class="text-[11px] text-emerald-400 font-semibold">
                                            Cortesía sin cobro
                                        </p>
                                    </div>

                                    <div>
                                        <p class="text-[11px] text-slate-400">Estado de Acceso</p>
                                        <div class="mt-1">
                                            <span v-if="localPlayerSummary.overall_status === 'approved'"
                                                class="inline-block px-2.5 py-0.5 rounded-full text-[11px] font-black bg-emerald-500/20 text-emerald-300 border border-emerald-500/40">
                                                {{ isCourtesyRoom ? '🎁 CORTESÍA ACTIVA — LISTO' : '✅ PAGADO 100% — LISTO' }}
                                            </span>
                                            <span v-else-if="localPlayerSummary.overall_status === 'partial'"
                                                class="inline-block px-2.5 py-0.5 rounded-full text-[11px] font-black bg-blue-500/20 text-blue-300 border border-blue-500/40">
                                                ⏳ ABONADO: {{ formatCOP(localPlayerSummary.total_paid) }}
                                            </span>
                                            <span v-else
                                                class="inline-block px-2.5 py-0.5 rounded-full text-[11px] font-black bg-amber-500/20 text-amber-300 border border-amber-500/40">
                                                ⚠️ PENDIENTE DE PAGO
                                            </span>
                                        </div>
                                        <p v-if="!isCourtesyRoom && localPlayerSummary.balance_due > 0"
                                            class="text-xs text-amber-300 font-semibold mt-1">
                                            Saldo pendiente: {{ formatCOP(localPlayerSummary.balance_due) }}
                                        </p>
                                    </div>
                                </div>

                                <div v-if="localPlayerSummary.overall_status === 'approved'">
                                    <a v-if="canEnterTable" @click="unlockBrowserAudio"
                                        :href="route('bingo.live-play', { code: room.code, phone: localPlayerSummary.player_phone })"
                                        class="block w-full text-center py-3 px-4 rounded-xl bg-gradient-to-r from-amber-400 to-emerald-400 hover:brightness-110 text-slate-950 font-black text-sm shadow-xl transition">
                                        🎮 CONTINUAR A LA SALA DE ESPERA / JUEGO EN VIVO
                                        <span v-if="shortStartCountdownText && !isCourtesyRoom" class="font-mono">
                                            (INICIA EN {{ shortStartCountdownText }})
                                        </span>
                                        →
                                    </a>

                                    <button v-else type="button" disabled
                                        class="w-full py-3 px-4 rounded-xl bg-slate-800/90 border border-slate-700 text-slate-400 font-black text-xs sm:text-sm cursor-not-allowed flex flex-col sm:flex-row items-center justify-center gap-1 sm:gap-2">
                                        <span>🔒 INGRESO HABILITADO EN <strong class="font-mono text-amber-400">{{
                                            tableUnlockCountdownText }}</strong></span>
                                        <span v-if="formatHourOnly(room.scheduled_at)"
                                            class="text-[11px] font-normal text-slate-500">
                                            (5 min antes de las {{ formatHourOnly(room.scheduled_at) }})
                                        </span>
                                    </button>
                                </div>

                                <div v-if="localPlayerSummary.cards && localPlayerSummary.cards.length > 0"
                                    class="space-y-3">
                                    <div class="flex flex-wrap items-center justify-between gap-2">
                                        <h4 class="text-xs font-bold uppercase tracking-wider text-emerald-400">
                                            Tus Cartones Oficiales Asignados ({{ localPlayerSummary.cards.length }})
                                        </h4>
                                        <button v-if="isPreRoundOneSwapAvailable" type="button"
                                            @click="openSwapModalForCard(localPlayerSummary.cards[0]?.id)"
                                            class="px-2.5 py-1 rounded-lg bg-amber-400 hover:bg-amber-300 text-slate-950 font-black text-[11px] transition shadow">
                                            🔄 Pedir cambio de cartón (1 vez)
                                        </button>
                                    </div>

                                    <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-3">
                                        <div v-for="card in localPlayerSummary.cards" :key="card.id"
                                            class="rounded-xl border-2 border-amber-500/50 bg-[#0E1525] p-3 shadow-lg space-y-2">
                                            <div
                                                class="flex items-center justify-between gap-1 text-xs font-mono font-black text-amber-300 pb-2 border-b border-slate-800">
                                                <span>CARTÓN</span>
                                                <span>{{ card.serial }}</span>
                                            </div>

                                            <div v-if="isPreRoundOneSwapAvailable" class="flex justify-end">
                                                <button type="button" @click="openSwapModalForCard(card.id)"
                                                    class="px-2 py-0.5 rounded-md bg-amber-400/20 hover:bg-amber-400/35 text-amber-300 border border-amber-400/40 font-black text-[10px] transition">
                                                    🔄 Cambiar este cartón
                                                </button>
                                            </div>

                                            <div v-if="String(room.ball_type) === '75'" class="mt-1">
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

                                            <div v-else class="mt-1 space-y-1">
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

                    <!-- PESTAÑA B: APARTADO DE CARTONES (SALAS DE PAGO) -->
                    <form v-else @submit.prevent="submitReservation" class="space-y-3">
                        <div class="space-y-1.5">
                            <div class="flex items-center justify-between">
                                <label class="block text-[11px] font-bold uppercase tracking-wider text-amber-400">
                                    Elige tu paquete (Máx. 4)
                                </label>
                                <span v-if="activeSellerCode"
                                    class="px-2 py-0.5 rounded-full text-[10px] font-mono font-bold bg-indigo-500/20 text-indigo-300 border border-indigo-400/40">
                                    Promotor: {{ activeSellerCode }}
                                </span>
                            </div>

                            <div class="grid grid-cols-2 sm:grid-cols-4 gap-2">
                                <button v-for="qty in [1, 2, 3, 4]" :key="qty" type="button"
                                    @click="reserveForm.cards_quantity = qty" :class="[
                                        'relative rounded-xl border-2 p-2.5 text-left transition',
                                        reserveForm.cards_quantity === qty
                                            ? qty === 4
                                                ? 'border-amber-400 bg-amber-400/15'
                                                : 'border-emerald-400 bg-emerald-500/15'
                                            : 'border-slate-800 bg-[#0E1525] hover:border-slate-700'
                                    ]">
                                    <p class="text-xs font-black text-white">
                                        {{ qty }} {{ qty === 1 ? 'Cartón' : 'Cartones' }}
                                    </p>
                                    <p class="text-sm font-mono font-black text-emerald-400">
                                        {{ formatCOP(pricingTiers[qty]) }}
                                    </p>
                                </button>
                            </div>
                        </div>

                        <div class="grid grid-cols-1 sm:grid-cols-2 gap-2.5">
                            <div>
                                <label class="block text-xs font-semibold text-slate-300">Tu Nombre Completo *</label>
                                <input v-model="reserveForm.player_name" type="text" required
                                    placeholder="Ej: Laura Gómez"
                                    class="mt-1 block w-full rounded-xl border-slate-700 bg-[#0E1525] text-white text-sm py-2" />
                            </div>

                            <div>
                                <label class="block text-xs font-semibold text-slate-300">Tu WhatsApp (Llave de acceso)
                                    *</label>
                                <input v-model="reserveForm.player_phone" type="tel" required
                                    placeholder="Ej: 3105551234"
                                    class="mt-1 block w-full rounded-xl border-slate-700 bg-[#0E1525] text-white text-sm py-2" />
                            </div>

                            <div>
                                <label class="block text-xs font-semibold text-slate-300">¿Cómo vas a pagar?</label>
                                <select v-model="reserveForm.payment_method"
                                    class="mt-1 block w-full rounded-xl border-slate-700 bg-[#0E1525] text-white text-sm py-2">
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
                                    class="mt-1 block w-full rounded-xl border-slate-700 bg-[#0E1525] text-white text-sm py-2 uppercase font-mono" />
                            </div>

                            <div class="sm:col-span-2">
                                <label class="block text-xs font-semibold text-slate-300">Número de Comprobante o Nota
                                    (opcional)</label>
                                <input v-model="reserveForm.transaction_reference" type="text"
                                    placeholder="Ej: Ref Nequi M94821 o 'Pago enviado al promotor'"
                                    class="mt-1 block w-full rounded-xl border-slate-700 bg-[#0E1525] text-white text-sm py-2" />
                            </div>

                            <div
                                class="sm:col-span-2 flex flex-col sm:flex-row sm:items-center justify-between gap-2 pt-1">
                                <p class="text-xs text-slate-300">
                                    Total: <strong class="text-sm font-mono text-amber-400">{{
                                        formatCOP(pricingTiers[reserveForm.cards_quantity]) }}</strong>
                                </p>
                                <button type="submit" :disabled="reserveForm.processing"
                                    class="w-full sm:w-auto px-5 py-2.5 rounded-xl bg-emerald-600 hover:bg-emerald-500 text-white font-black text-xs transition">
                                    Confirmar Reserva ({{ formatCOP(pricingTiers[reserveForm.cards_quantity]) }})
                                </button>
                            </div>
                        </div>
                    </form>
                </div>
            </div>
        </section>

        <!-- MODAL DE REGISTRO DE CORTESÍA AL ESCANEAR QR (NOMBRE + CELULAR -> SALA DE ESPERA) -->
        <div v-if="isCourtesyRoom && showCourtesyModal"
            class="fixed inset-0 z-50 bg-black/80 backdrop-blur-sm flex items-center justify-center p-4"
            @click.self="closeCourtesyModal">
            <div
                class="w-full max-w-md rounded-2xl border-2 border-emerald-400/60 bg-[#0B0F19] p-5 space-y-4 shadow-2xl">
                <div class="flex items-start justify-between gap-2 border-b border-slate-800 pb-3">
                    <div>
                        <span
                            class="inline-block text-[10px] font-black uppercase tracking-wider px-2 py-0.5 rounded bg-emerald-500/20 text-emerald-300 border border-emerald-500/30">
                            BINGO DE CORTESÍA · SALA {{ room.code }}
                        </span>
                        <h3 class="text-base font-black text-white mt-1">
                            Registra tus datos para entrar
                        </h3>
                        <p class="text-xs text-slate-400">
                            Ingresa tu nombre y número de celular para pasar a la sala de espera.
                        </p>
                    </div>
                    <button type="button" @click="closeCourtesyModal"
                        class="px-2 py-1 rounded-lg bg-slate-800 hover:bg-slate-700 text-slate-300 hover:text-white text-xs font-bold">
                        ✕
                    </button>
                </div>

                <form @submit.prevent="submitReservation" class="space-y-3">
                    <div>
                        <label class="block text-xs font-semibold text-slate-300">Nombre *</label>
                        <input v-model="reserveForm.player_name" type="text" required autofocus
                            placeholder="Ej: Laura Gómez"
                            class="mt-1 block w-full rounded-xl border-slate-700 bg-[#0E1525] text-white text-sm py-2.5" />
                    </div>

                    <div>
                        <label class="block text-xs font-semibold text-slate-300">Número de celular *</label>
                        <input v-model="reserveForm.player_phone" type="tel" required placeholder="Ej: 3105551234"
                            class="mt-1 block w-full rounded-xl border-slate-700 bg-[#0E1525] text-white text-sm py-2.5" />
                    </div>

                    <div class="flex items-center justify-between gap-2 pt-2 border-t border-slate-800">
                        <button type="button" @click="closeCourtesyModal"
                            class="px-3 py-2 rounded-xl bg-slate-800 hover:bg-slate-700 text-slate-300 text-xs font-bold">
                            Ir a sala de espera
                        </button>
                        <button type="submit" :disabled="reserveForm.processing"
                            class="px-4 py-2.5 rounded-xl bg-emerald-500 hover:bg-emerald-400 disabled:opacity-50 text-slate-950 font-black text-xs transition">
                            {{ reserveForm.processing ? 'Registrando...' : 'Continuar a sala de espera →' }}
                        </button>
                    </div>
                </form>
            </div>
        </div>

        <!-- MODAL DE CAMBIO ÚNICO DE CARTÓN ANTES DE ENTRAR A JUGAR -->
        <div v-if="showSwapModal && isPreRoundOneSwapAvailable"
            class="fixed inset-0 z-50 bg-black/80 backdrop-blur-sm flex items-center justify-center p-4"
            @click.self="showSwapModal = false">
            <div class="w-full max-w-md rounded-2xl border-2 border-amber-300/70 bg-[#0B0F19] p-5 space-y-4 shadow-2xl">
                <div class="flex items-start justify-between gap-2 border-b border-white/15 pb-3">
                    <div>
                        <h3 class="text-base font-black text-white">🔄 Cambio de cartón (1 oportunidad)</h3>
                        <p class="text-xs text-slate-400">
                            Disponible antes de entrar a jugar y antes de iniciar la Ronda 1.
                        </p>
                    </div>
                    <button type="button" @click="showSwapModal = false"
                        class="px-2 py-1 rounded-lg bg-slate-800 text-slate-300 hover:text-white text-xs font-bold">
                        ✕
                    </button>
                </div>

                <div class="space-y-3">
                    <div v-if="localPlayerSummary?.cards?.length > 1" class="space-y-1">
                        <label class="block text-[11px] font-black uppercase text-amber-300">
                            Cartón a modificar
                        </label>
                        <select v-model="swapTargetCardId"
                            class="w-full rounded-xl border border-white/20 bg-slate-900 text-white text-xs font-bold px-3 py-2">
                            <option v-for="c in localPlayerSummary.cards" :key="c.id" :value="Number(c.id)">
                                {{ c.serial }}
                            </option>
                        </select>
                    </div>

                    <div class="space-y-1.5">
                        <label class="block text-[11px] font-black uppercase text-amber-300">
                            ¿Por qué deseas cambiar el cartón?
                        </label>
                        <div class="space-y-1.5">
                            <button v-for="opt in SWAP_REASONS" :key="opt.key" type="button"
                                @click="swapReason = opt.key" :class="[
                                    'w-full text-left p-2.5 rounded-xl border transition',
                                    swapReason === opt.key
                                        ? 'border-amber-400 bg-amber-400/15 text-white'
                                        : 'border-white/15 bg-slate-900/80 text-slate-300 hover:border-white/30'
                                ]">
                                <p class="text-xs font-black">{{ opt.label }}</p>
                                <p class="text-[11px] text-slate-400">{{ opt.desc }}</p>
                            </button>
                        </div>
                    </div>

                    <div v-if="swapReason === 'missing_lucky_number'" class="space-y-1">
                        <label class="block text-[11px] font-black uppercase text-emerald-300">
                            Tu número de la suerte (1 - {{ Number(room.ball_type) === 90 ? 90 : 75 }})
                        </label>
                        <input v-model="luckyNumberInput" type="number" :min="1"
                            :max="Number(room.ball_type) === 90 ? 90 : 75" placeholder="Ej: 7"
                            class="w-full rounded-xl border border-emerald-400/40 bg-slate-900 text-white text-sm font-mono px-3 py-2" />
                    </div>

                    <div v-if="swapReason === 'dislike_number'" class="space-y-1">
                        <label class="block text-[11px] font-black uppercase text-rose-300">
                            Número que NO quieres en el cartón (1 - {{ Number(room.ball_type) === 90 ? 90 : 75 }})
                        </label>
                        <input v-model="dislikedNumberInput" type="number" :min="1"
                            :max="Number(room.ball_type) === 90 ? 90 : 75" placeholder="Ej: 13"
                            class="w-full rounded-xl border border-rose-400/40 bg-slate-900 text-white text-sm font-mono px-3 py-2" />
                    </div>
                </div>

                <div class="flex items-center justify-end gap-2 pt-2 border-t border-white/15">
                    <button type="button" @click="showSwapModal = false"
                        class="px-3.5 py-2 rounded-xl bg-slate-800 hover:bg-slate-700 text-slate-300 font-bold text-xs">
                        Cancelar
                    </button>
                    <button type="button" :disabled="swappingCard" @click="submitPreGameCardSwap"
                        class="px-4 py-2 rounded-xl bg-amber-400 hover:bg-amber-300 disabled:opacity-50 text-slate-950 font-black text-xs">
                        {{ swappingCard ? 'Generando...' : 'Generar nuevo cartón' }}
                    </button>
                </div>
            </div>
        </div>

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
                    <video :src="tutorialVideoSrc" controls autoplay playsinline preload="metadata"
                        @error="tutorialVideoFailed = true" class="w-full max-h-[55dvh] object-contain mx-auto"></video>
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
                        partida en vivo.</p>
                    <p>3. Marca las casillas de las balotas que vayan saliendo en la figura activa y presiona
                        <strong>¡CANTAR BINGO AHORA!</strong> al completar tu cartón.
                    </p>
                </div>

                <div class="flex justify-end">
                    <button type="button" @click="closeTutorialModal"
                        class="px-5 py-2 rounded-xl bg-amber-400 hover:bg-amber-300 text-slate-950 font-black text-xs">
                        Entendido, volver a la sala
                    </button>
                </div>
            </div>
        </div>

        <!-- ENCUESTA DEMOCRÁTICA CON TABLERO B-I-N-G-O INTERACTIVO -->
        <main v-if="showPollSection" class="max-w-4xl mx-auto px-3 sm:px-6 pb-6 space-y-6">
            <div class="rounded-2xl border border-slate-800 bg-[#0B0F19] p-4 sm:p-6 space-y-4 shadow-2xl">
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

