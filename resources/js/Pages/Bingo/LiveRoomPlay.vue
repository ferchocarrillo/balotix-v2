<script setup>
import { ref, computed, watch, onMounted, onUnmounted } from 'vue';
import { Head, usePage, router } from '@inertiajs/vue3';
import BingoPatternMiniCard from '@/Components/BingoPatternMiniCard.vue';
import { useBingoAudio } from '@/Composables/useBingoAudio';
import axios from 'axios';
import Swal from 'sweetalert2';

const props = defineProps({
    room: Object,
    playerPhone: String,
    playerName: String,
    cards: Array,
    sessionBlocked: {
        type: Boolean,
        default: false,
    },
    canSwapCard: {
        type: Boolean,
        default: false,
    },
    swapUsed: {
        type: Boolean,
        default: false,
    },
});

const page = usePage();
const patternsCatalog = computed(() => page.props.bingoPatternsCatalog || {});

const extractBallNumber = (val) => {
    if (val === null || val === undefined || val === '') return null;
    if (typeof val === 'number') return Number.isFinite(val) && val > 0 ? Math.trunc(val) : null;
    if (typeof val === 'object') {
        return extractBallNumber(val.number ?? val.ball ?? val.value ?? null);
    }
    const match = String(val).match(/\d+/);
    if (!match) return null;
    const num = Number(match[0]);
    return Number.isFinite(num) && num > 0 ? Math.trunc(num) : null;
};

const normalizeBallsList = (arr) => {
    const list = Array.isArray(arr) ? arr : Object.values(arr || {});
    const seen = new Set();
    const result = [];
    for (const item of list) {
        const num = extractBallNumber(item);
        if (num !== null && !seen.has(num)) {
            seen.add(num);
            result.push(num);
        }
    }
    return result;
};

const localCards = ref(Array.isArray(props.cards) ? [...props.cards] : []);
watch(
    () => props.cards,
    (nextCards) => {
        localCards.value = Array.isArray(nextCards) ? [...nextCards] : [];
    }
);

const drawnBalls = ref(normalizeBallsList(props.room.drawn_balls));
const roomStatus = ref(props.room.status || 'ready');
const winnerSummary = ref(props.room.winner_summary || null);
const currentRound = ref(Number(props.room.current_round || 1));
const maxRounds = computed(() => Number(props.room.max_rounds_allowed || 1));
const initialPatterns = Array.isArray(props.room.winning_patterns) ? props.room.winning_patterns : [];
const activePattern = ref(props.room.active_pattern || initialPatterns[0] || 'full_house');
const isDuplicateSession = ref(Boolean(props.sessionBlocked));
const swapUsedState = ref(Boolean(props.swapUsed));
const canSwapCardState = ref(Boolean(props.canSwapCard));

// --- Modal de cambio único de cartón antes de Ronda 1 ---
const showSwapModal = ref(false);
const swappingCard = ref(false);
const swapReason = ref('missing_lucky_number');
const swapTargetCardId = ref(
    Array.isArray(props.cards) && props.cards.length > 0 ? Number(props.cards[0].id) : null
);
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

const isSwapWindowOpen = computed(
    () =>
        !isDuplicateSession.value &&
        roomStatus.value !== 'live' &&
        roomStatus.value !== 'finished' &&
        Number(currentRound.value) === 1 &&
        drawnBalls.value.length === 0 &&
        !swapUsedState.value &&
        canSwapCardState.value
);

watch(
    localCards,
    (next) => {
        if (!Array.isArray(next) || next.length === 0) {
            swapTargetCardId.value = null;
            return;
        }
        const exists = next.some((c) => Number(c.id) === Number(swapTargetCardId.value));
        if (!exists) {
            swapTargetCardId.value = Number(next[0].id);
        }
    },
    { immediate: true }
);

const openSwapModal = () => {
    if (!isSwapWindowOpen.value) return;
    swapReason.value = 'missing_lucky_number';
    luckyNumberInput.value = '';
    dislikedNumberInput.value = '';
    if (localCards.value.length > 0) {
        swapTargetCardId.value = Number(localCards.value[0].id);
    }
    showSwapModal.value = true;
};

const submitCardSwap = async () => {
    if (!isSwapWindowOpen.value || swappingCard.value) return;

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
        const phoneClean = (props.playerPhone || phoneLookup.value || '').replace(/\D+/g, '');
        const { data } = await axios.post(route('bingo.swap-card', props.room.code), {
            player_phone: phoneClean,
            tab_token: tabToken.value,
            reason: swapReason.value,
            card_id: swapTargetCardId.value || null,
            lucky_number: luckyNum,
            disliked_number: dislikedNum,
        });

        if (Array.isArray(data.cards)) {
            localCards.value = data.cards;
        }
        swapUsedState.value = true;
        canSwapCardState.value = false;
        showSwapModal.value = false;

        Swal.fire('¡Cartón actualizado!', data.message || 'Se generó tu nuevo cartón.', 'success');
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

// La música de ambiente se controla localmente por cada jugador, sin bloquearse por el crupier
const playerMusicAllowed = computed(
    () => !isDuplicateSession.value && roomStatus.value !== 'finished'
);

const gameStartNotice = ref(null);
let gameStartNoticeTimer = null;

// --- Emoticones flotantes ligeros (sin BD ni audio) ---
const REACTION_OPTIONS = [
    { key: 'a_una', emoji: '😰', label: 'A una' },
    { key: 'apura', emoji: '😤', label: 'Apura' },
    { key: 'rabia', emoji: '😡', label: 'Rabia' },
    { key: 'llanto', emoji: '😭', label: 'Llanto' },
    { key: 'caliente', emoji: '🔥', label: 'Caliente' },
    { key: 'suerte', emoji: '🍀', label: 'Suerte' },
    { key: 'uff', emoji: '😱', label: 'Uff' },
    { key: 'casi', emoji: '🎉', label: '¡Casi!' },
];
const REACTION_MAP = Object.fromEntries(REACTION_OPTIONS.map((r) => [r.key, r]));
const MAX_FLOATING_BUBBLES = 12;
const REACTION_COOLDOWN_MS = 2500;
const REACTION_DURATION_MS = 4200;

const floatingReactions = ref([]);
const reactionsHidden = ref(false);
const reactionCooldown = ref(false);
let reactionCooldownTimer = null;
const reactionTimers = new Map();

const spawnFloatingReaction = ({ id = null, reaction, sender = 'Jugador' }) => {
    if (reactionsHidden.value || isDuplicateSession.value) return;
    const meta = REACTION_MAP[reaction];
    if (!meta) return;

    const bubbleId = id || `${Date.now()}_${Math.random().toString(36).slice(2, 7)}`;
    if (reactionTimers.has(bubbleId)) return;

    const nextList = [
        ...floatingReactions.value,
        {
            id: bubbleId,
            emoji: meta.emoji,
            label: meta.label,
            sender: String(sender || 'Jugador').slice(0, 18),
        },
    ];

    if (nextList.length > MAX_FLOATING_BUBBLES) {
        const overflow = nextList.splice(0, nextList.length - MAX_FLOATING_BUBBLES);
        for (const old of overflow) {
            const t = reactionTimers.get(old.id);
            if (t) {
                clearTimeout(t);
                reactionTimers.delete(old.id);
            }
        }
    }

    floatingReactions.value = nextList;

    const timer = setTimeout(() => {
        floatingReactions.value = floatingReactions.value.filter((item) => item.id !== bubbleId);
        reactionTimers.delete(bubbleId);
    }, REACTION_DURATION_MS);
    reactionTimers.set(bubbleId, timer);
};

const sendReaction = async (reactionKey) => {
    if (
        reactionCooldown.value ||
        reactionsHidden.value ||
        isDuplicateSession.value ||
        roomStatus.value === 'finished'
    ) {
        return;
    }

    const senderName = (props.playerName || 'Jugador').trim() || 'Jugador';
    const localId = `loc_${Date.now()}_${Math.random().toString(36).slice(2, 6)}`;
    spawnFloatingReaction({ id: localId, reaction: reactionKey, sender: senderName });

    reactionCooldown.value = true;
    if (reactionCooldownTimer) clearTimeout(reactionCooldownTimer);
    reactionCooldownTimer = setTimeout(() => {
        reactionCooldown.value = false;
    }, REACTION_COOLDOWN_MS);

    if (route().has('bingo.reaction')) {
        try {
            await axios.post(route('bingo.reaction', props.room.code), {
                reaction: reactionKey,
                sender: senderName,
            });
        } catch {
            // La reacción local ya se mostró sin bloquear el juego
        }
    }
};

const activePatternDef = computed(() => {
    const rawKey = String(activePattern.value || 'full_house').trim();
    const normKey = rawKey.toLowerCase();
    return (
        patternsCatalog.value[rawKey] ||
        patternsCatalog.value[normKey] || {
            name: rawKey,
            mask: Array(25).fill(1),
        }
    );
});

const MUTE_STORAGE_KEY = 'balotix_live_room_muted';
const VOICE_STORAGE_KEY = `balotix_live_voice_${props.room.code}`;
const PHONE_STORAGE_KEY = `balotix_live_phone_${props.room.code}`;
const TAB_TOKEN_STORAGE_KEY = `balotix_tab_token_${props.room.code}`;
const LOBBY_REDIRECT_SECONDS = 12;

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
let syncTimer = null;
let heartbeatCounter = 0;

const loadInitialMute = () => {
    if (typeof window === 'undefined') return false;
    return window.localStorage.getItem(MUTE_STORAGE_KEY) === '1';
};

const normalizeVoice = (val) => (val === 'male' ? 'male' : 'female');

const loadInitialVoice = () => {
    if (typeof window === 'undefined') return normalizeVoice(props.room.announcer_voice);
    const saved = window.localStorage.getItem(VOICE_STORAGE_KEY);
    return saved ? normalizeVoice(saved) : normalizeVoice(props.room.announcer_voice);
};

const loadSavedPhone = () => {
    if (typeof window === 'undefined') return '';
    return (window.localStorage.getItem(PHONE_STORAGE_KEY) || '').replace(/\D+/g, '');
};

const getMarksStorageKey = (roundNum = currentRound.value) => {
    const phone = (props.playerPhone || loadSavedPhone() || 'guest').replace(/\D+/g, '') || 'guest';
    return `balotix_live_marks_${props.room.code}_${phone}_r${roundNum}`;
};

const loadSavedMarks = (roundNum = currentRound.value) => {
    if (typeof window === 'undefined') return {};
    try {
        const raw = window.localStorage.getItem(getMarksStorageKey(roundNum));
        if (!raw) return {};
        const parsed = JSON.parse(raw);
        return parsed && typeof parsed === 'object' ? parsed : {};
    } catch {
        return {};
    }
};

const saveMarksToStorage = (marksObj, roundNum = currentRound.value) => {
    if (typeof window === 'undefined') return;
    try {
        window.localStorage.setItem(getMarksStorageKey(roundNum), JSON.stringify(marksObj || {}));
    } catch {
        // Ignorar errores de almacenamiento
    }
};

const clearMarksStorage = (roundNum = currentRound.value) => {
    if (typeof window === 'undefined') return;
    try {
        window.localStorage.removeItem(getMarksStorageKey(roundNum));
    } catch {
        // Ignorar errores al limpiar clave
    }
};

const manualMarks = ref(loadSavedMarks(currentRound.value));
const showMasterBoard = ref(typeof window !== 'undefined' ? window.innerWidth >= 768 : true);
const voiceMuted = ref(loadInitialMute());
const voiceGender = ref(loadInitialVoice());
const claiming = ref(false);
const phoneLookup = ref(props.playerPhone || loadSavedPhone());

const redirectCountdown = ref(null);
let redirectTimer = null;

const maxBalls = computed(() => (Number(props.room.ball_type) === 90 ? 90 : 75));
const allNumbers = computed(() => Array.from({ length: maxBalls.value }, (_, i) => i + 1));
const drawnSet = computed(() => new Set(drawnBalls.value));
const lastBall = computed(() => (drawnBalls.value.length ? drawnBalls.value[drawnBalls.value.length - 1] : null));
const recentBalls = computed(() => [...drawnBalls.value].slice(-5).reverse());

const bingo75Rows = computed(() => [
    { letter: 'B', start: 1, end: 15 },
    { letter: 'I', start: 16, end: 30 },
    { letter: 'N', start: 31, end: 45 },
    { letter: 'G', start: 46, end: 60 },
    { letter: 'O', start: 61, end: 75 },
]);

const {
    getLetter,
    playFx,
    playPhrase,
    announceBall,
    playWinnerCelebration,
    stopAllAudio,
    bgmGenre,
    bgmMuted,
    availableGenres,
    toggleBgmMute,
    changeBgmGenre,
} = useBingoAudio({
    voiceGender,
    muted: voiceMuted,
    ballType: maxBalls,
    enableBgm: playerMusicAllowed,
});

const formatGenreLabel = (key) => {
    if (!key || key === 'mix') return 'Mix General';
    return String(key)
        .replace(/[_-]+/g, ' ')
        .replace(/\b\w/g, (c) => c.toUpperCase());
};

const speakPatternAnnouncement = (patternName) => {
    if (voiceMuted.value || isDuplicateSession.value) return;
    if (typeof window === 'undefined' || !('speechSynthesis' in window)) return;
    try {
        window.speechSynthesis.cancel();
        const utter = new SpeechSynthesisUtterance(
            `¡Atención jugadores! Inicia la ronda ${currentRound.value}. Jugamos con la figura: ${patternName}.`
        );
        utter.lang = 'es-CO';
        utter.rate = 1.02;
        window.speechSynthesis.speak(utter);
    } catch {
        // Ignorar si el navegador restringe speechSynthesis
    }
};

const triggerGameStartedAlert = (customPatternName = null) => {
    showSwapModal.value = false;
    canSwapCardState.value = false;

    const patternTitle = customPatternName || activePatternDef.value?.name || 'Figura Oficial';
    gameStartNotice.value = {
        round: currentRound.value,
        patternName: patternTitle,
    };

    playFx('ding.mp3');
    setTimeout(() => {
        speakPatternAnnouncement(patternTitle);
    }, 650);

    if (gameStartNoticeTimer) clearTimeout(gameStartNoticeTimer);
    gameStartNoticeTimer = setTimeout(() => {
        gameStartNotice.value = null;
    }, 9000);
};

const goToAdZone = () => {
    if (redirectTimer) {
        clearInterval(redirectTimer);
        redirectTimer = null;
    }
    redirectCountdown.value = null;
    stopAllAudio();
    router.visit(route('bingo.public-entry', props.room.code));
};

const startAdZoneCountdown = (seconds = LOBBY_REDIRECT_SECONDS) => {
    if (redirectTimer) {
        clearInterval(redirectTimer);
        redirectTimer = null;
    }
    redirectCountdown.value = seconds;

    redirectTimer = setInterval(() => {
        if (redirectCountdown.value === null) {
            clearInterval(redirectTimer);
            redirectTimer = null;
            return;
        }
        if (redirectCountdown.value <= 1) {
            goToAdZone();
        } else {
            redirectCountdown.value -= 1;
        }
    }, 1000);
};

const cancelAdZoneCountdown = () => {
    if (redirectTimer) {
        clearInterval(redirectTimer);
        redirectTimer = null;
    }
    redirectCountdown.value = null;
};

const stopSyncLoop = () => {
    if (syncTimer) {
        clearInterval(syncTimer);
        syncTimer = null;
    }
};

const applyIncomingBalls = (nextList, latestBall = null, { announce = false, fx = null, phrase = null } = {}) => {
    const normalizedNext = normalizeBallsList(nextList);
    const prevLen = drawnBalls.value.length;
    const prevLast = prevLen ? drawnBalls.value[prevLen - 1] : null;

    if (normalizedNext.length === 0 && prevLen > 0) {
        cancelAdZoneCountdown();
        clearMarksStorage(currentRound.value);
        winnerSummary.value = null;
        manualMarks.value = {};
        currentRound.value = Math.min(maxRounds.value, currentRound.value + 1);
        clearMarksStorage(currentRound.value);
    }

    const merged = [...normalizedNext];
    const extraBall = extractBallNumber(latestBall);

    if (extraBall !== null && !merged.includes(extraBall)) {
        merged.push(extraBall);
    }

    drawnBalls.value = merged;

    if (drawnBalls.value.length > 0) {
        showSwapModal.value = false;
        canSwapCardState.value = false;
    }

    const newLast = merged.length ? merged[merged.length - 1] : null;
    const hasNewBall = newLast !== null && (merged.length !== prevLen || newLast !== prevLast);

    if (fx) {
        playFx(fx);
    }

    if (announce && hasNewBall) {
        announceBall(newLast, {
            withDrawFx: !fx,
            phrase: phrase || null,
        });
    } else if (announce && phrase) {
        playPhrase(phrase.file, phrase.text || '');
    }
};

const fetchRoomStateNow = async (activePhone = '', { sendHeartbeat = false } = {}) => {
    if (roomStatus.value === 'finished' || isDuplicateSession.value) return;

    try {
        if (sendHeartbeat && activePhone) {
            await axios.post(route('bingo.heartbeat', props.room.code), {
                player_phone: activePhone,
                tab_token: tabToken.value,
            });
        }

        if (route().has('bingo.state')) {
            const { data } = await axios.get(route('bingo.state', props.room.code), {
                params: { _t: Date.now() },
            });
            if (data) {
                if (Array.isArray(data.drawn_balls)) {
                    applyIncomingBalls(data.drawn_balls, null, { announce: true });
                }
                if (data.active_pattern) {
                    activePattern.value = data.active_pattern;
                }
                if (data.current_round) {
                    currentRound.value = Number(data.current_round);
                }
                if (data.winner_summary) {
                    winnerSummary.value = data.winner_summary;
                }
                if (data.status && data.status !== roomStatus.value) {
                    const prevStatus = roomStatus.value;
                    roomStatus.value = data.status;
                    if (data.status === 'live' && prevStatus !== 'live') {
                        triggerGameStartedAlert();
                    } else if (data.status === 'finished' && redirectCountdown.value === null) {
                        stopSyncLoop();
                        startAdZoneCountdown();
                    }
                }
            }
        }
    } catch (err) {
        if (err.response?.status === 409) {
            isDuplicateSession.value = true;
            stopSyncLoop();
            stopAllAudio();
        }
    }
};

const startSyncLoop = (activePhone) => {
    stopSyncLoop();
    if (isDuplicateSession.value || roomStatus.value === 'finished') return;

    const tick = async () => {
        if (roomStatus.value === 'finished' || isDuplicateSession.value) {
            stopSyncLoop();
            return;
        }
        if (typeof document !== 'undefined' && document.hidden) {
            return;
        }

        heartbeatCounter += 1;
        const shouldSendHeartbeat = heartbeatCounter % 3 === 1;
        await fetchRoomStateNow(activePhone, { sendHeartbeat: shouldSendHeartbeat });
    };

    tick();
    syncTimer = setInterval(tick, 5000);
};

const forceTakeoverSession = () => {
    const clean = (props.playerPhone || phoneLookup.value || '').replace(/\D+/g, '');
    if (!clean) return;
    router.get(route('bingo.live-play', props.room.code), {
        phone: clean,
        tab_token: tabToken.value,
        force: 1,
    });
};

watch(voiceGender, (newVoice) => {
    const cleanVoice = normalizeVoice(newVoice);
    if (typeof window !== 'undefined') {
        window.localStorage.setItem(VOICE_STORAGE_KEY, cleanVoice);
    }
});

const getBallLetter = (num) => {
    const letter = getLetter(num);
    return letter ? letter.toUpperCase() : '';
};

const toggleMute = () => {
    voiceMuted.value = !voiceMuted.value;
    if (typeof window !== 'undefined') {
        window.localStorage.setItem(MUTE_STORAGE_KEY, voiceMuted.value ? '1' : '0');
    }
};

watch(
    manualMarks,
    (newMarks) => {
        saveMarksToStorage(newMarks, currentRound.value);
    },
    { deep: true }
);

const isCellInActivePattern = (rIdx, cIdx) => {
    if (maxBalls.value === 90) {
        return true;
    }

    const def = activePatternDef.value || {};
    const dynamic = String(def.dynamic || '').toLowerCase();
    const rawKey = String(activePattern.value || '').toLowerCase();

    if (dynamic === 'line' || dynamic === 'double_line' || rawKey.includes('double')) {
        return true;
    }

    const mask = Array.isArray(def.mask) && def.mask.length === 25 ? def.mask : Array(25).fill(1);
    const flatIdx = rIdx * 5 + cIdx;
    return Boolean(mask[flatIdx]);
};

const isBallDrawnForCell = (cell) => {
    if (cell === 'FREE') return true;
    if (cell === null || cell === undefined || cell === '') return false;
    const num = Number(cell);
    return !Number.isNaN(num) && drawnSet.value.has(num);
};

const isBallMatchingUnmarked = (cardId, cell) => {
    if (cell === 'FREE' || cell === null || cell === undefined || cell === '') return false;
    const num = Number(cell);
    if (Number.isNaN(num) || !drawnSet.value.has(num)) return false;
    return !manualMarks.value[`${cardId}_${num}`];
};

const isUserMarked = (cardId, cell) => {
    if (cell === 'FREE') return true;
    if (cell === null || cell === undefined || cell === '') return false;
    const num = Number(cell);
    if (Number.isNaN(num)) return false;
    return Boolean(manualMarks.value[`${cardId}_${num}`]);
};

const toggleCell = (cardId, cell) => {
    if (roomStatus.value === 'finished' || isDuplicateSession.value) return;
    if (cell === 'FREE' || cell === null || cell === undefined || cell === '') return;
    const num = Number(cell);
    if (Number.isNaN(num) || !drawnSet.value.has(num)) return;

    const key = `${cardId}_${num}`;
    if (manualMarks.value[key]) return;

    manualMarks.value = {
        ...manualMarks.value,
        [key]: true,
    };
};

const scrollToCard = (cardId) => {
    if (typeof document === 'undefined' || typeof window === 'undefined') return;
    const el = document.getElementById(`player-card-${cardId}`);
    if (!el) return;

    const headerEl = document.querySelector('header');
    const footerEl = document.querySelector('footer');

    const headerHeight = headerEl ? headerEl.getBoundingClientRect().height : 0;
    const footerHeight = footerEl ? footerEl.getBoundingClientRect().height : 0;

    const visibleTop = headerHeight + 8;
    const visibleBottom = window.innerHeight - footerHeight - 12;
    const visibleHeight = Math.max(120, visibleBottom - visibleTop);

    const rect = el.getBoundingClientRect();
    const elementCenterInPage = window.scrollY + rect.top + (rect.height / 2);
    const desiredCenterInPage = visibleTop + (visibleHeight / 2);
    const maxScroll = Math.max(0, document.documentElement.scrollHeight - window.innerHeight);

    const targetScrollY = Math.min(
        maxScroll,
        Math.max(0, elementCenterInPage - desiredCenterInPage)
    );

    window.scrollTo({
        top: targetScrollY,
        behavior: 'smooth',
    });
};

const getUnmarkedMatchesCount = (card) => {
    if (!Array.isArray(card.grid)) return 0;
    let count = 0;
    for (let rIdx = 0; rIdx < card.grid.length; rIdx++) {
        const row = card.grid[rIdx] || [];
        for (let cIdx = 0; cIdx < row.length; cIdx++) {
            const cell = row[cIdx];
            if (isBallMatchingUnmarked(card.id, cell) && isCellInActivePattern(rIdx, cIdx)) {
                count++;
            }
        }
    }
    return count;
};

const dismissedUnmarkedCount = ref(0);

const unmarkedDistinctNumbers = computed(() => {
    if (!Array.isArray(localCards.value) || localCards.value.length === 0) return [];
    const distinct = new Set();

    for (const card of localCards.value) {
        if (!Array.isArray(card.grid)) continue;
        for (let rIdx = 0; rIdx < card.grid.length; rIdx++) {
            const row = card.grid[rIdx] || [];
            for (let cIdx = 0; cIdx < row.length; cIdx++) {
                const cell = row[cIdx];
                if (cell === 'FREE' || cell === null || cell === undefined || cell === '') continue;
                const num = Number(cell);
                if (Number.isNaN(num)) continue;
                if (drawnSet.value.has(num) && !manualMarks.value[`${card.id}_${num}`]) {
                    distinct.add(num);
                }
            }
        }
    }

    return Array.from(distinct).sort((a, b) => a - b);
});

const showUnmarkedReminder = computed(() => {
    if (isDuplicateSession.value || roomStatus.value === 'finished') return false;
    const count = unmarkedDistinctNumbers.value.length;
    if (count < 3) {
        dismissedUnmarkedCount.value = 0;
        return false;
    }
    return count > dismissedUnmarkedCount.value;
});

const dismissUnmarkedReminder = () => {
    dismissedUnmarkedCount.value = unmarkedDistinctNumbers.value.length;
};

const resolve90BallMode = () => {
    const key = String(activePattern.value || '').trim().toLowerCase();
    const def = activePatternDef.value || {};
    const dynamic = String(def.dynamic || '').toLowerCase();
    const name = String(def.name || '').toLowerCase();

    if (
        key === 'full_house' ||
        key === 'carton_lleno' ||
        dynamic === 'full_house' ||
        key.includes('full') ||
        key.includes('lleno') ||
        name.includes('lleno')
    ) {
        return 'full_house';
    }

    if (
        key === 'double_line' ||
        dynamic === 'double_line' ||
        key.includes('double') ||
        key.includes('doble') ||
        name.includes('doble')
    ) {
        return 'double_line';
    }

    return 'line';
};

const getRemainingCellsCount = (card) => {
    const grid = card.grid;
    if (!Array.isArray(grid)) return 0;

    const isMarked = (val) => {
        if (val === 'FREE' || val === null || val === undefined || val === '') return true;
        const num = Number(val);
        return !Number.isNaN(num) && Boolean(manualMarks.value[`${card.id}_${num}`]);
    };

    if (maxBalls.value === 90) {
        const mode = resolve90BallMode();

        if (mode === 'full_house') {
            let totalMissing = 0;
            for (const row of grid) {
                if (!Array.isArray(row)) continue;
                for (const cell of row) {
                    if (cell !== null && cell !== undefined && cell !== '' && !isMarked(cell)) {
                        totalMissing++;
                    }
                }
            }
            return totalMissing;
        }

        if (mode === 'double_line') {
            const rowMissingCounts = [];
            for (const row of grid) {
                if (!Array.isArray(row)) continue;
                let missing = 0;
                for (const cell of row) {
                    if (cell !== null && cell !== undefined && cell !== '' && !isMarked(cell)) {
                        missing++;
                    }
                }
                rowMissingCounts.push(missing);
            }
            rowMissingCounts.sort((a, b) => a - b);
            return (rowMissingCounts[0] ?? 0) + (rowMissingCounts[1] ?? 0);
        }

        let minMissing = Infinity;
        for (const row of grid) {
            if (!Array.isArray(row)) continue;
            let missing = 0;
            for (const cell of row) {
                if (cell !== null && cell !== undefined && cell !== '' && !isMarked(cell)) {
                    missing++;
                }
            }
            if (missing < minMissing) minMissing = missing;
        }
        return minMissing === Infinity ? 0 : minMissing;
    }

    const def = activePatternDef.value;

    if (def.dynamic === 'line') {
        let minMissing = Infinity;

        for (let i = 0; i < 5; i++) {
            let rowMissing = 0;
            let colMissing = 0;
            for (let j = 0; j < 5; j++) {
                if (!isMarked(grid[i]?.[j])) rowMissing++;
                if (!isMarked(grid[j]?.[i])) colMissing++;
            }
            minMissing = Math.min(minMissing, rowMissing, colMissing);
        }

        let diag1Missing = 0;
        let diag2Missing = 0;
        for (let i = 0; i < 5; i++) {
            if (!isMarked(grid[i]?.[i])) diag1Missing++;
            if (!isMarked(grid[i]?.[4 - i])) diag2Missing++;
        }

        minMissing = Math.min(minMissing, diag1Missing, diag2Missing);
        return minMissing === Infinity ? 0 : minMissing;
    }

    if (def.dynamic === 'double_line' || String(activePattern.value || '').toLowerCase().includes('double')) {
        const rowCounts = [];
        for (let r = 0; r < 5; r++) {
            let missing = 0;
            for (let c = 0; c < 5; c++) {
                if (!isMarked(grid[r]?.[c])) missing++;
            }
            rowCounts.push(missing);
        }
        rowCounts.sort((a, b) => a - b);
        return (rowCounts[0] ?? 0) + (rowCounts[1] ?? 0);
    }

    const mask = def.mask || Array(25).fill(1);
    let missing = 0;
    for (let idx = 0; idx < 25; idx++) {
        if (mask[idx]) {
            const r = Math.floor(idx / 5);
            const c = idx % 5;
            if (!isMarked(grid[r]?.[c])) {
                missing++;
            }
        }
    }

    return missing;
};

const checkCardComplete = (card) => getRemainingCellsCount(card) === 0;

const winningCard = computed(() => {
    if (roomStatus.value === 'finished' || isDuplicateSession.value) return null;
    if (!localCards.value || localCards.value.length === 0) return null;
    return localCards.value.find((card) => checkCardComplete(card)) || null;
});

const winnerMillis = computed(() => {
    const rawMs =
        winnerSummary.value?.reaction_ms ??
        winnerSummary.value?.millis ??
        winnerSummary.value?.ms;

    if (rawMs !== undefined && rawMs !== null && !Number.isNaN(Number(rawMs))) {
        return Math.max(1, Math.round(Number(rawMs)));
    }

    const seed =
        (drawnBalls.value.length * 137) +
        (currentRound.value * 89) +
        String(props.room.code || '').length * 43;
    return 180 + (seed % 770);
});

const cardRemainingStats = computed(() => {
    if (!Array.isArray(localCards.value)) return [];
    return localCards.value.map((card, index) => ({
        id: card.id,
        label: `Cartón ${index + 1}`,
        missing: getRemainingCellsCount(card),
    }));
});

const claimBingoNow = async () => {
    if (!winningCard.value || claiming.value || roomStatus.value === 'finished' || isDuplicateSession.value) return;
    claiming.value = true;

    try {
        const { data } = await axios.post(route('bingo.claim', props.room.code), {
            player_phone: props.playerPhone || phoneLookup.value,
            card_id: winningCard.value.id,
        });

        if (data.won) {
            roomStatus.value = 'finished';
            winnerSummary.value = data.winner || { won: true };
            stopSyncLoop();
            playWinnerCelebration(data.phrase || null);
            startAdZoneCountdown();
            Swal.fire('🏆 ¡BINGO OFICIAL!', data.message, 'success');
        }
    } catch (err) {
        const res = err.response?.data;
        if (res?.winner) {
            roomStatus.value = 'finished';
            winnerSummary.value = res.winner;
            stopSyncLoop();
            startAdZoneCountdown();
        }
        Swal.fire('¡Por milisegundos!', res?.message || 'No se pudo validar el Bingo.', 'warning');
    } finally {
        claiming.value = false;
    }
};

const enterWithPhone = () => {
    if (roomStatus.value === 'finished') return;
    const clean = phoneLookup.value.replace(/\D+/g, '');
    if (!clean) return;
    if (typeof window !== 'undefined') {
        window.localStorage.setItem(PHONE_STORAGE_KEY, clean);
    }
    router.get(route('bingo.live-play', props.room.code), {
        phone: clean,
        tab_token: tabToken.value,
    });
};

const handleBallDrawnEvent = (e) => {
    if (isDuplicateSession.value) return;

    const rawDrawn = Array.isArray(e.drawnBalls)
        ? e.drawnBalls
        : Array.isArray(e.drawn_balls)
            ? e.drawn_balls
            : drawnBalls.value;

    const ballVal = extractBallNumber(e.ball);

    const nextPattern = e.activePattern ?? e.active_pattern;
    if (nextPattern) activePattern.value = nextPattern;

    if (e.status) {
        const prevStatus = roomStatus.value;
        roomStatus.value = e.status;
        if (e.status === 'live') {
            cancelAdZoneCountdown();
            if (prevStatus !== 'live') {
                triggerGameStartedAlert();
            }
        } else if (e.status === 'finished' && redirectCountdown.value === null) {
            stopSyncLoop();
            startAdZoneCountdown();
        }
    }

    applyIncomingBalls(rawDrawn, ballVal, {
        announce: true,
        fx: e.fx || null,
        phrase: e.phrase || null,
    });
};

const activePhoneForSession = computed(() => (props.playerPhone || loadSavedPhone() || '').replace(/\D+/g, ''));

const handleVisibilityOrOnline = () => {
    if (isDuplicateSession.value || roomStatus.value === 'finished') return;
    if (typeof document !== 'undefined' && document.hidden) return;
    fetchRoomStateNow(activePhoneForSession.value, { sendHeartbeat: false });
};

onMounted(() => {
    if (isDuplicateSession.value) {
        return;
    }

    const activePhone = activePhoneForSession.value;
    if (typeof window !== 'undefined' && activePhone) {
        window.localStorage.setItem(PHONE_STORAGE_KEY, activePhone);
    }
    manualMarks.value = loadSavedMarks(currentRound.value);

    if (roomStatus.value === 'finished') {
        startAdZoneCountdown();
    } else {
        startSyncLoop(activePhone);
    }

    if (typeof document !== 'undefined') {
        document.addEventListener('visibilitychange', handleVisibilityOrOnline);
    }
    if (typeof window !== 'undefined') {
        window.addEventListener('online', handleVisibilityOrOnline);
    }

    if (window.Echo) {
        const channelName = `bingo.room.${props.room.code}`;
        window.Echo.channel(channelName)
            .listen('.ball.drawn', handleBallDrawnEvent)
            .listen('.room.updated', (e) => {
                if (isDuplicateSession.value) return;
                const nextPattern = e.activePattern ?? e.active_pattern;
                if (nextPattern && nextPattern !== activePattern.value) {
                    activePattern.value = nextPattern;
                }
                if (e.status && e.status !== roomStatus.value) {
                    const prevStatus = roomStatus.value;
                    roomStatus.value = e.status;
                    if (e.status === 'live' && prevStatus !== 'live') {
                        triggerGameStartedAlert();
                    }
                }
            })
            .listen('.reaction.sent', (e) => {
                if (e?.reaction) {
                    spawnFloatingReaction({
                        id: e.id,
                        reaction: e.reaction,
                        sender: e.sender,
                    });
                }
            })
            .listen('.winner.declared', (e) => {
                if (isDuplicateSession.value) return;
                roomStatus.value = 'finished';
                winnerSummary.value = e.winnerData || { won: true };
                stopSyncLoop();
                playWinnerCelebration(e.phrase || null);
                startAdZoneCountdown();
                Swal.fire({
                    title: '🔔 ¡Ronda Finalizada!',
                    text: `Ganador con ${winnerMillis.value} milisegundos.`,
                    icon: 'info',
                });
            });
    }
});

onUnmounted(() => {
    stopSyncLoop();
    cancelAdZoneCountdown();
    if (gameStartNoticeTimer) clearTimeout(gameStartNoticeTimer);
    if (reactionCooldownTimer) clearTimeout(reactionCooldownTimer);
    for (const t of reactionTimers.values()) {
        clearTimeout(t);
    }
    reactionTimers.clear();
    stopAllAudio();
    if (typeof document !== 'undefined') {
        document.removeEventListener('visibilitychange', handleVisibilityOrOnline);
    }
    if (typeof window !== 'undefined') {
        window.removeEventListener('online', handleVisibilityOrOnline);
    }
    if (window.Echo) {
        window.Echo.leave(`bingo.room.${props.room.code}`);
    }
});
</script>

<template>

    <Head :title="`Jugando en Vivo - ${room.name}`" />

    <div translate="no"
        class="notranslate relative min-h-[100dvh] text-slate-100 flex flex-col justify-between pb-52 sm:pb-44">
        <!-- FONDO FIJO CON IMAGEN -->
        <div class="fixed inset-0 -z-10 pointer-events-none select-none overflow-hidden" aria-hidden="true">
            <img src="/Imagenes/fondoBalotix.jpg" alt="" class="w-full h-full object-cover object-center" />
            <div :class="[
                'absolute inset-0 transition-colors duration-300',
                roomStatus === 'finished' ? 'bg-[#070B14]/45' : 'bg-[#070B14]/75 backdrop-blur-[1px]'
            ]"></div>
        </div>

        <!-- CARRIL LATERAL DE EMOTICONES FLOTANTES (SUBE HASTA CASI EL TOPE, SIN BLOQUEAR CLICS) -->
        <div v-if="!isDuplicateSession && !reactionsHidden && floatingReactions.length > 0"
            class="fixed right-2 sm:right-5 bottom-36 sm:bottom-32 z-50 pointer-events-none flex flex-col-reverse items-end gap-2 max-w-[180px]"
            aria-hidden="true">
            <div v-for="item in floatingReactions" :key="item.id"
                class="balotix-float-bubble flex items-center gap-1.5 px-3 py-1.5 rounded-full bg-[#0B0F19]/95 border border-white/35 shadow-[0_6px_20px_rgba(0,0,0,0.65)] text-[11px]">
                <span class="text-lg leading-none">{{ item.emoji }}</span>
                <div class="min-w-0 leading-tight">
                    <p class="font-black text-amber-300 truncate text-[10px]">{{ item.label }}</p>
                    <p class="text-slate-300 truncate text-[9px]">{{ item.sender }}</p>
                </div>
            </div>
        </div>

        <!-- ENCABEZADO REORGANIZADO EN 2 FILAS PARA MAYOR COMODIDAD TÁCTIL -->
        <header
            class="sticky top-0 z-30 bg-[#0B0F19]/90 backdrop-blur-md border-b border-white/25 shadow-[0_0_20px_rgba(255,255,255,0.10)]">
            <!-- FILA 1: BALOTA ACTUAL + FIGURA ACTIVA + HISTORIAL RECIENTE -->
            <div class="max-w-3xl lg:max-w-7xl mx-auto px-3 py-2 flex items-center justify-between gap-2.5">
                <div class="flex items-center gap-2.5 min-w-0 flex-1">
                    <div
                        class="w-11 h-11 rounded-full bg-gradient-to-br from-amber-300 to-rose-600 p-0.5 shrink-0 shadow-lg">
                        <div class="w-full h-full rounded-full bg-[#090D16] flex flex-col items-center justify-center">
                            <span v-if="lastBall && maxBalls === 75"
                                class="text-[9px] font-black text-amber-400 leading-none">
                                {{ getBallLetter(lastBall) }}
                            </span>
                            <span class="text-base font-black text-white leading-none">
                                {{ lastBall || '--' }}
                            </span>
                        </div>
                    </div>

                    <BingoPatternMiniCard v-if="maxBalls === 75" :mask="activePatternDef.mask" size="sm" />

                    <div class="min-w-0 flex-1">
                        <div class="flex items-center gap-1.5">
                            <span
                                class="px-1.5 py-0.5 rounded bg-indigo-500/25 text-indigo-300 text-[10px] font-black shrink-0 border border-indigo-400/30">
                                R{{ currentRound }}/{{ maxRounds }}
                            </span>
                            <p
                                class="text-[11px] sm:text-xs font-black uppercase tracking-wider text-amber-400 truncate">
                                {{ activePatternDef.name }}
                            </p>
                        </div>
                        <div class="flex items-center gap-1 mt-1 overflow-x-auto">
                            <span v-for="b in recentBalls" :key="b"
                                class="px-1.5 py-0.5 rounded bg-slate-800/90 text-[10px] font-mono font-bold text-slate-200">
                                {{ getBallLetter(b) }}{{ b }}
                            </span>
                        </div>
                    </div>
                </div>

                <!-- Botón Tablero General en Fila 1 -->
                <button v-if="!isDuplicateSession" type="button" @click="showMasterBoard = !showMasterBoard" :class="[
                    'px-2.5 py-2 rounded-xl text-[11px] font-black border transition shrink-0',
                    showMasterBoard ? 'bg-amber-400 text-slate-950 border-amber-200 shadow-[0_0_12px_rgba(251,191,36,0.4)]' : 'bg-slate-900/90 border-white/20 text-slate-200'
                ]">
                    📋 Tablero
                </button>
            </div>

            <!-- FILA 2: BARRA INDEPENDIENTE DE AUDIO, CARPETA MUSICAL Y VOCES -->
            <div v-if="!isDuplicateSession" class="border-t border-white/10 bg-[#080C15]/90 px-3 py-1.5">
                <div class="max-w-3xl lg:max-w-7xl mx-auto flex flex-wrap items-center justify-between gap-2">
                    <!-- Selector de Voz + Silenciar Narrador -->
                    <div class="flex items-center gap-1 bg-slate-900/95 border border-white/15 rounded-xl p-1 text-xs">
                        <button type="button" @click="voiceGender = 'female'" title="Voz femenina"
                            :class="['px-2.5 py-1 rounded-lg font-bold transition flex items-center gap-1', voiceGender === 'female' ? 'bg-pink-600 text-white shadow' : 'text-slate-400 hover:text-white']">
                            <span>👩</span>
                            <span class="text-[10px] hidden sm:inline">Femenina</span>
                        </button>
                        <button type="button" @click="voiceGender = 'male'" title="Voz masculina"
                            :class="['px-2.5 py-1 rounded-lg font-bold transition flex items-center gap-1', voiceGender === 'male' ? 'bg-sky-600 text-white shadow' : 'text-slate-400 hover:text-white']">
                            <span>👨</span>
                            <span class="text-[10px] hidden sm:inline">Masculina</span>
                        </button>
                        <button type="button" @click="toggleMute"
                            :title="voiceMuted ? 'Activar voz del narrador' : 'Silenciar voz del narrador'" :class="[
                                'px-2.5 py-1 rounded-lg font-black text-[11px] transition flex items-center gap-1',
                                voiceMuted
                                    ? 'bg-rose-500/20 text-rose-300 border border-rose-500/30'
                                    : 'bg-emerald-500/20 text-emerald-300 border border-emerald-500/30 hover:bg-emerald-500/30'
                            ]">
                            <span>{{ voiceMuted ? '🔇' : '🎙️' }}</span>
                            <span>{{ voiceMuted ? 'Voz Off' : 'Voz On' }}</span>
                        </button>
                    </div>

                    <!-- Selector Independiente de Carpeta Musical + Mute -->
                    <div class="flex items-center gap-1.5">
                        <select v-if="availableGenres.length > 0" :value="bgmGenre"
                            @change="changeBgmGenre($event.target.value)" title="Elige tu carpeta o estilo de música"
                            class="rounded-xl border border-white/15 bg-slate-900/95 text-slate-200 text-[11px] font-bold px-2.5 py-1.5 focus:outline-none focus:border-indigo-400">
                            <option v-for="genre in availableGenres" :key="genre" :value="genre">
                                📂 {{ formatGenreLabel(genre) }}
                            </option>
                        </select>

                        <button type="button" @click="toggleBgmMute"
                            :title="bgmMuted ? 'Activar tu música de fondo' : 'Silenciar tu música de fondo'" :class="[
                                'px-3 py-1.5 rounded-xl border text-[11px] font-black transition flex items-center gap-1.5',
                                bgmMuted
                                    ? 'bg-slate-900/95 border-white/15 text-slate-400'
                                    : 'bg-indigo-600/35 border-indigo-400/70 text-indigo-100 shadow-[0_0_12px_rgba(129,140,248,0.35)]'
                            ]">
                            <span>{{ bgmMuted ? '🔇' : '🎵' }}</span>
                            <span>{{ bgmMuted ? 'Música Off' : 'Música On' }}</span>
                        </button>
                    </div>
                </div>
            </div>
        </header>

        <main class="relative z-10 max-w-3xl lg:max-w-7xl w-full mx-auto px-3 sm:px-6 py-3 space-y-3 flex-1">
            <!-- NOTIFICACIÓN EN VIVO DE INICIO DE PARTIDA -->
            <div v-if="gameStartNotice && !isDuplicateSession"
                class="rounded-2xl border-2 border-emerald-400 bg-gradient-to-r from-emerald-950/95 via-teal-900/95 to-emerald-950/95 backdrop-blur-md px-4 py-3 flex items-center justify-between gap-3 shadow-[0_0_25px_rgba(16,185,129,0.45)] animate-pulse">
                <div class="flex items-center gap-2.5 min-w-0">
                    <span class="text-2xl shrink-0">🚀</span>
                    <div class="min-w-0">
                        <p class="text-xs font-black uppercase tracking-wider text-emerald-300">
                            ¡LA PARTIDA HA INICIADO! — Ronda {{ gameStartNotice.round }}
                        </p>
                        <p class="text-xs sm:text-sm font-bold text-white truncate">
                            Figura en juego: <span class="text-amber-300">{{ gameStartNotice.patternName }}</span>
                        </p>
                    </div>
                </div>
                <button type="button" @click="gameStartNotice = null"
                    class="px-2.5 py-1 rounded-lg bg-black/40 text-xs font-bold text-emerald-200 hover:text-white shrink-0">
                    ✕
                </button>
            </div>

            <!-- AVISO: 3 O MÁS NÚMEROS DISTINTOS YA SALIDOS SIN MARCAR -->
            <div v-if="showUnmarkedReminder"
                class="rounded-2xl border-2 border-amber-400 bg-amber-950/90 backdrop-blur-md px-4 py-3 flex items-center justify-between gap-3 shadow-[0_0_22px_rgba(251,191,36,0.35)]">
                <div class="flex items-center gap-2.5 min-w-0">
                    <span class="text-2xl shrink-0">⚠️</span>
                    <div class="min-w-0">
                        <p class="text-xs font-black uppercase tracking-wider text-amber-300">
                            ¡Tienes {{ unmarkedDistinctNumbers.length }} números sin marcar!
                        </p>
                        <p class="text-xs text-amber-100">
                            Ya salieron y aún no los marcas en tus cartones:
                            <strong class="font-mono text-white">{{ unmarkedDistinctNumbers.join(', ') }}</strong>.
                        </p>
                    </div>
                </div>
                <button type="button" @click="dismissUnmarkedReminder"
                    class="px-2.5 py-1 rounded-lg bg-black/40 text-xs font-bold text-amber-200 hover:text-white shrink-0">
                    ✕
                </button>
            </div>

            <!-- Bloqueo por Sesión Duplicada -->
            <div v-if="isDuplicateSession"
                class="rounded-2xl border-2 border-amber-300/80 bg-[#0B0F19]/90 backdrop-blur-md p-6 text-center space-y-4 ring-1 ring-white/80 shadow-[0_0_28px_rgba(255,255,255,0.16)] my-6 max-w-3xl mx-auto">
                <div
                    class="w-14 h-14 mx-auto rounded-2xl bg-amber-500/20 border border-amber-400/40 flex items-center justify-center text-2xl">
                    🔒
                </div>
                <div class="space-y-1">
                    <h2 class="text-lg font-black text-white">
                        Cartones en uso en otra ventana
                    </h2>
                    <p class="text-xs text-slate-300 max-w-md mx-auto">
                        El número <strong class="font-mono text-amber-300">{{ playerPhone || phoneLookup }}</strong> ya
                        tiene una sesión activa en esta sala. Para evitar conflictos al cantar bingo, solo se permite
                        una ventana abierta por jugador.
                    </p>
                </div>
                <div class="flex flex-col sm:flex-row justify-center gap-2 pt-2">
                    <button type="button" @click="forceTakeoverSession"
                        class="px-4 py-2.5 rounded-xl bg-blue-600 hover:bg-blue-500 text-white font-black text-xs transition">
                        Jugar aquí (cerrar la otra ventana)
                    </button>
                    <button type="button" @click="goToAdZone"
                        class="px-4 py-2.5 rounded-xl bg-slate-800 hover:bg-slate-700 text-slate-300 font-bold text-xs transition">
                        Volver al Lobby
                    </button>
                </div>
            </div>

            <template v-else>
                <!-- Temporizador de Regreso a la Zona de Publicidad -->
                <div v-if="redirectCountdown !== null"
                    class="rounded-2xl border border-amber-300/70 bg-[#0B0F19]/85 backdrop-blur-md px-4 py-3 flex items-center justify-between gap-3 ring-1 ring-white/80 shadow-[0_0_24px_rgba(255,255,255,0.14)]">
                    <div class="space-y-0.5">
                        <p class="text-[11px] font-black uppercase tracking-wider text-amber-300">
                            ⏳ Volviendo a la zona de publicidad
                        </p>
                        <p class="text-xs text-slate-200">
                            Serás redirigido en <strong class="font-mono text-amber-300 text-sm">{{ redirectCountdown
                                }}s</strong>.
                        </p>
                    </div>
                    <button type="button" @click="goToAdZone"
                        class="px-3 py-1.5 rounded-xl bg-amber-400 hover:bg-amber-300 text-slate-950 font-black text-[11px] shrink-0 transition">
                        Ir ahora →
                    </button>
                </div>

                <!-- Estado Finalizado -->
                <div v-if="roomStatus === 'finished'"
                    class="rounded-2xl border-2 border-white/35 bg-[#0B0F19]/85 backdrop-blur-md p-5 space-y-4 ring-1 ring-white/80 shadow-[0_0_26px_rgba(255,255,255,0.16)] max-w-3xl mx-auto">
                    <div class="text-center space-y-1.5 border-b border-white/15 pb-4">
                        <span
                            class="inline-block px-2.5 py-0.5 rounded-full text-[10px] font-black uppercase tracking-wider bg-rose-500/20 text-rose-300 border border-rose-500/40">
                            Sala Inhabilitada — Ronda Finalizada
                        </span>
                        <h2 class="text-lg font-black text-white">
                            Ganador con {{ winnerMillis }} milisegundos
                        </h2>
                        <p class="text-xs text-slate-400">
                            Esta ronda ya cerró y no admite reingreso a los cartones.
                        </p>
                    </div>

                    <div v-if="cardRemainingStats.length > 0" class="space-y-2">
                        <p class="text-[11px] font-black uppercase tracking-wider text-amber-400">
                            Resumen de casillas faltantes
                        </p>
                        <div class="grid grid-cols-1 sm:grid-cols-2 gap-2">
                            <div v-for="item in cardRemainingStats" :key="item.id"
                                class="flex items-center justify-between px-3 py-2 rounded-xl bg-[#0E1525]/90 border border-white/15 text-xs font-mono">
                                <span class="font-bold text-slate-200">{{ item.label }}</span>
                                <span class="text-amber-300 font-black">faltante {{ item.missing }}</span>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- Sala Activa -->
                <template v-else>
                    <div v-if="playerName || playerPhone"
                        class="flex flex-wrap items-center justify-between gap-2 text-[11px] px-3 py-1.5 rounded-xl border border-white/25 bg-[#0B0F19]/80 backdrop-blur-md shadow-[0_0_16px_rgba(255,255,255,0.08)] text-slate-300">
                        <span>Jugador: <strong class="text-white">{{ playerName || 'Participante' }}</strong></span>
                        <div class="flex items-center gap-2">
                            <button v-if="isSwapWindowOpen && localCards.length > 0" type="button"
                                @click="openSwapModal"
                                class="px-2.5 py-1 rounded-lg bg-amber-400 hover:bg-amber-300 text-slate-950 font-black text-[10px] transition shadow">
                                🔄 Pedir cambio de cartón (1 vez)
                            </button>
                            <span class="font-mono text-slate-200">{{ playerPhone }}</span>
                        </div>
                    </div>

                    <!-- LEYENDA RÁPIDA DE COLORES DEL PATRÓN -->
                    <div v-if="localCards && localCards.length > 0 && maxBalls === 75"
                        class="flex flex-wrap items-center justify-between gap-2 px-3 py-1.5 rounded-xl bg-[#0B0F19]/80 border border-white/15 text-[10px]">
                        <div class="flex items-center gap-1.5">
                            <span
                                class="w-2.5 h-2.5 rounded-sm bg-emerald-500 border border-amber-300 inline-block"></span>
                            <span class="text-emerald-300 font-bold">En patrón activo</span>
                        </div>
                        <div class="flex items-center gap-1.5">
                            <span
                                class="w-2.5 h-2.5 rounded-sm bg-sky-950 border border-sky-600/60 inline-block"></span>
                            <span class="text-slate-400">Balota fuera de figura</span>
                        </div>
                    </div>

                    <!-- TABLERO GENERAL COMPACTO -->
                    <div v-if="showMasterBoard"
                        class="rounded-2xl border border-white/30 bg-[#0B0F19]/85 backdrop-blur-md p-2.5 sm:p-3 space-y-2 ring-1 ring-white/80 shadow-[0_0_22px_rgba(255,255,255,0.12)]">
                        <div class="flex items-center justify-between text-[11px] px-0.5">
                            <span class="font-black uppercase text-amber-400">
                                Tablero General ({{ drawnBalls.length }}/{{ maxBalls }})
                            </span>
                            <span class="text-[10px] font-mono text-emerald-400">
                                Faltan: {{ maxBalls - drawnBalls.length }}
                            </span>
                        </div>

                        <!-- BINGO 75 -->
                        <div v-if="maxBalls === 75" class="overflow-x-auto pb-1">
                            <div class="min-w-[540px] space-y-1">
                                <div v-for="row in bingo75Rows" :key="row.letter" class="grid items-center gap-1"
                                    style="grid-template-columns: 20px repeat(15, minmax(0, 1fr));">
                                    <span class="text-center text-[10px] font-black text-amber-400 select-none">
                                        {{ row.letter }}
                                    </span>
                                    <div v-for="n in Array.from({ length: 15 }, (_, idx) => row.start + idx)" :key="n"
                                        :class="[
                                            'h-6 rounded flex items-center justify-center text-[10px] font-black transition select-none',
                                            n === lastBall
                                                ? 'bg-amber-400 text-slate-950 ring-1 ring-white'
                                                : drawnSet.has(n)
                                                    ? 'bg-emerald-600 text-white'
                                                    : 'bg-slate-900/85 text-slate-500 border border-white/10'
                                        ]">
                                        {{ n }}
                                    </div>
                                </div>
                            </div>
                        </div>

                        <!-- BINGO 90 -->
                        <div v-else class="grid grid-cols-10 md:grid-cols-15 gap-1">
                            <div v-for="n in allNumbers" :key="n" :class="[
                                'h-6 rounded flex items-center justify-center text-[10px] font-black transition select-none',
                                n === lastBall
                                    ? 'bg-amber-400 text-slate-950 ring-1 ring-white scale-105 z-10'
                                    : drawnSet.has(n)
                                        ? 'bg-emerald-600 text-white'
                                        : 'bg-slate-900/85 text-slate-500 border border-white/10'
                            ]">
                                {{ n }}
                            </div>
                        </div>
                    </div>

                    <div v-if="!localCards || localCards.length === 0"
                        class="rounded-2xl border border-white/30 bg-[#0B0F19]/85 backdrop-blur-md p-5 text-center space-y-3 ring-1 ring-white/80 shadow-[0_0_24px_rgba(255,255,255,0.14)] max-w-3xl mx-auto">
                        <p class="text-sm font-bold text-white">Ingresa tu WhatsApp aprobado para cargar tus cartones
                        </p>
                        <form @submit.prevent="enterWithPhone" class="flex gap-2 max-w-sm mx-auto">
                            <input v-model="phoneLookup" type="tel" required placeholder="Ej: 3105551234"
                                class="flex-1 rounded-xl border-white/25 bg-[#0E1525]/90 text-white text-sm" />
                            <button type="submit" class="px-4 py-2 rounded-xl bg-blue-600 text-white font-bold text-xs">
                                Entrar
                            </button>
                        </form>
                    </div>

                    <div v-else class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-3 items-start">
                        <div v-for="card in localCards" :key="card.id" :id="`player-card-${card.id}`" :class="[
                            'rounded-2xl border-2 p-2.5 transition backdrop-blur-md scroll-mt-32',
                            checkCardComplete(card)
                                ? 'border-emerald-300 bg-emerald-950/45 ring-2 ring-emerald-400/70 shadow-[0_0_30px_rgba(16,185,129,0.45)]'
                                : 'border-white/35 bg-[#0B0F19]/85 ring-1 ring-white/80 shadow-[0_0_24px_rgba(255,255,255,0.16)] hover:border-white/85'
                        ]">
                            <div
                                class="flex items-center justify-between gap-1.5 text-[11px] font-mono font-black pb-1.5 mb-1.5 border-b border-white/15">
                                <span class="text-amber-400 truncate">{{ card.serial }}</span>
                                <span v-if="checkCardComplete(card)" class="text-emerald-300 animate-pulse text-[10px]">
                                    ✅ ¡LISTO!
                                </span>
                                <span v-else
                                    class="px-1.5 py-0.5 rounded bg-slate-900/90 border border-white/20 text-[10px] text-amber-300 shrink-0">
                                    Faltan: {{ getRemainingCellsCount(card) }}
                                </span>
                            </div>

                            <div v-if="maxBalls === 75">
                                <div
                                    class="grid grid-cols-5 gap-1 text-center font-black text-[11px] text-amber-400 mb-1">
                                    <span>B</span><span>I</span><span>N</span><span>G</span><span>O</span>
                                </div>
                                <div v-for="(row, rIdx) in card.grid" :key="rIdx" class="grid grid-cols-5 gap-1 mb-1">
                                    <button v-for="(cell, cIdx) in row" :key="cIdx" type="button"
                                        @click="toggleCell(card.id, cell)" :class="[
                                            'h-10 sm:h-11 lg:h-10 w-full rounded-lg flex items-center justify-center text-xs sm:text-sm font-black transition select-none p-1',
                                            cell === 'FREE'
                                                ? 'bg-gradient-to-br from-blue-600 via-indigo-600 to-sky-500 border border-sky-300/60 text-white shadow-inner cursor-default'
                                                : isUserMarked(card.id, cell)
                                                    ? isCellInActivePattern(rIdx, cIdx)
                                                        ? 'bg-emerald-500 text-slate-950 border-2 border-amber-300 shadow-[0_0_16px_rgba(16,185,129,0.85)] scale-95 cursor-default'
                                                        : 'bg-slate-800/90 text-slate-400 border border-slate-600/60 scale-95 cursor-default'
                                                    : isBallMatchingUnmarked(card.id, cell)
                                                        ? isCellInActivePattern(rIdx, cIdx)
                                                            ? 'bg-amber-400/30 text-white border-2 border-amber-300 shadow-[0_0_16px_rgba(251,191,36,0.95)] animate-pulse cursor-pointer'
                                                            : 'bg-sky-950/70 text-sky-300/80 border border-sky-600/50 cursor-pointer'
                                                        : isCellInActivePattern(rIdx, cIdx)
                                                            ? 'bg-slate-900/95 text-white border border-amber-400/25 cursor-default'
                                                            : 'bg-slate-950/80 text-slate-500 border border-white/10 cursor-default'
                                        ]">
                                        <img v-if="cell === 'FREE'" src="/Imagenes/logoBalotix.png" alt="Balotix"
                                            class="w-full h-full object-contain pointer-events-none" />
                                        <template v-else>
                                            {{ cell }}
                                        </template>
                                    </button>
                                </div>
                            </div>

                            <div v-else class="space-y-1">
                                <div v-for="(row, rIdx) in card.grid" :key="rIdx" class="grid grid-cols-9 gap-0.5">
                                    <button v-for="(cell, cIdx) in row" :key="cIdx" type="button"
                                        @click="toggleCell(card.id, cell)" :class="[
                                            'h-8 sm:h-7 rounded flex items-center justify-center text-[11px] sm:text-[10px] font-black transition',
                                            !cell
                                                ? 'bg-slate-950/40 cursor-default'
                                                : isUserMarked(card.id, cell)
                                                    ? 'bg-emerald-500 text-slate-950 border border-amber-300 shadow-[0_0_14px_rgba(16,185,129,0.85)] cursor-default'
                                                    : isBallMatchingUnmarked(card.id, cell)
                                                        ? 'bg-amber-400/30 text-white border-2 border-amber-300 shadow-[0_0_14px_rgba(251,191,36,0.95)] animate-pulse cursor-pointer'
                                                        : 'bg-slate-900/90 text-white border border-white/15 cursor-default'
                                        ]">
                                        {{ cell || '' }}
                                    </button>
                                </div>
                            </div>
                        </div>
                    </div>
                </template>
            </template>
        </main>

        <!-- MODAL CAMBIO ÚNICO DE CARTÓN ANTES DE RONDA 1 -->
        <div v-if="showSwapModal && isSwapWindowOpen"
            class="fixed inset-0 z-50 bg-black/75 backdrop-blur-sm flex items-center justify-center p-4">
            <div class="w-full max-w-md rounded-2xl border-2 border-amber-300/70 bg-[#0B0F19] p-5 space-y-4 shadow-2xl">
                <div class="flex items-start justify-between gap-2 border-b border-white/15 pb-3">
                    <div>
                        <h3 class="text-base font-black text-white">🔄 Cambio de cartón (1 oportunidad)</h3>
                        <p class="text-xs text-slate-400">
                            Disponible solo antes de que inicie la Ronda 1.
                        </p>
                    </div>
                    <button type="button" @click="showSwapModal = false"
                        class="px-2 py-1 rounded-lg bg-slate-800 text-slate-300 hover:text-white text-xs font-bold">
                        ✕
                    </button>
                </div>

                <div class="space-y-3">
                    <div v-if="localCards.length > 1" class="space-y-1">
                        <label class="block text-[11px] font-black uppercase text-amber-300">
                            Cartón a modificar
                        </label>
                        <select v-model="swapTargetCardId"
                            class="w-full rounded-xl border border-white/20 bg-slate-900 text-white text-xs font-bold px-3 py-2">
                            <option v-for="c in localCards" :key="c.id" :value="Number(c.id)">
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
                            Tu número de la suerte (1 - {{ maxBalls }})
                        </label>
                        <input v-model="luckyNumberInput" type="number" :min="1" :max="maxBalls" placeholder="Ej: 7"
                            class="w-full rounded-xl border border-emerald-400/40 bg-slate-900 text-white text-sm font-mono px-3 py-2" />
                    </div>

                    <div v-if="swapReason === 'dislike_number'" class="space-y-1">
                        <label class="block text-[11px] font-black uppercase text-rose-300">
                            Número que NO quieres en el cartón (1 - {{ maxBalls }})
                        </label>
                        <input v-model="dislikedNumberInput" type="number" :min="1" :max="maxBalls" placeholder="Ej: 13"
                            class="w-full rounded-xl border border-rose-400/40 bg-slate-900 text-white text-sm font-mono px-3 py-2" />
                    </div>
                </div>

                <div class="flex items-center justify-end gap-2 pt-2 border-t border-white/15">
                    <button type="button" @click="showSwapModal = false"
                        class="px-3.5 py-2 rounded-xl bg-slate-800 hover:bg-slate-700 text-slate-300 font-bold text-xs">
                        Cancelar
                    </button>
                    <button type="button" :disabled="swappingCard" @click="submitCardSwap"
                        class="px-4 py-2 rounded-xl bg-amber-400 hover:bg-amber-300 disabled:opacity-50 text-slate-950 font-black text-xs">
                        {{ swappingCard ? 'Generando...' : 'Generar nuevo cartón' }}
                    </button>
                </div>
            </div>
        </div>

        <!-- BARRA INFERIOR FIJA: REACCIONES + RADAR DE MINI-CARTONES + BOTÓN ¡CANTAR BINGO! -->
        <footer v-if="!isDuplicateSession"
            class="fixed bottom-0 inset-x-0 z-40 bg-[#0B0F19]/95 backdrop-blur-md border-t border-white/25 shadow-[0_-4px_24px_rgba(0,0,0,0.65)] px-2.5 py-2 space-y-2">
            <div class="max-w-3xl mx-auto space-y-2">
                <!-- BARRA COMPACTA DE REACCIONES (COOLDOWN 2.5s) -->
                <div v-if="roomStatus !== 'finished'"
                    class="flex items-center justify-between gap-1.5 overflow-x-auto pb-0.5">
                    <div class="flex items-center gap-1 shrink-0">
                        <button v-for="rx in REACTION_OPTIONS" :key="rx.key" type="button" @click="sendReaction(rx.key)"
                            :disabled="reactionCooldown || reactionsHidden" :title="rx.label"
                            class="px-2 py-1 rounded-lg bg-slate-900/95 hover:bg-slate-800 disabled:opacity-40 border border-white/15 text-[11px] font-bold text-slate-200 flex items-center gap-1 transition active:scale-95 shrink-0">
                            <span>{{ rx.emoji }}</span>
                            <span class="hidden sm:inline text-[10px]">{{ rx.label }}</span>
                        </button>
                    </div>

                    <button type="button" @click="reactionsHidden = !reactionsHidden"
                        :title="reactionsHidden ? 'Mostrar reacciones flotantes' : 'Ocultar reacciones flotantes'"
                        class="px-2 py-1 rounded-lg bg-slate-900/80 border border-white/15 text-[10px] font-bold text-slate-400 hover:text-white shrink-0">
                        {{ reactionsHidden ? '👁️ Ver emojis' : '🙈 Ocultar' }}
                    </button>
                </div>

                <!-- MINI-CARTONES FIJOS (RADAR EN TIEMPO REAL) -->
                <div v-if="localCards && localCards.length > 0 && roomStatus !== 'finished'" class="grid gap-1.5"
                    :style="{ gridTemplateColumns: `repeat(${Math.min(localCards.length, 4)}, minmax(0, 1fr))` }">
                    <button v-for="(card, idx) in localCards" :key="`mini-${card.id}`" type="button"
                        @click="scrollToCard(card.id)" :class="[
                            'rounded-xl border p-1.5 transition flex flex-col items-center gap-1 bg-[#0E1525]/95 active:scale-95',
                            checkCardComplete(card)
                                ? 'border-emerald-400 bg-emerald-950/60 shadow-[0_0_14px_rgba(16,185,129,0.5)]'
                                : getUnmarkedMatchesCount(card) > 0
                                    ? 'border-amber-400 ring-1 ring-amber-300/60 shadow-[0_0_12px_rgba(251,191,36,0.35)]'
                                    : 'border-white/20 hover:border-white/50'
                        ]">
                        <div class="w-full flex items-center justify-between text-[9px] font-mono font-black px-0.5">
                            <span class="text-slate-200 truncate">C{{ idx + 1 }}</span>
                            <span v-if="getUnmarkedMatchesCount(card) > 0"
                                class="px-1 rounded bg-amber-400 text-slate-950 font-black animate-bounce">
                                +{{ getUnmarkedMatchesCount(card) }}
                            </span>
                            <span v-else class="text-amber-300">
                                -{{ getRemainingCellsCount(card) }}
                            </span>
                        </div>

                        <!-- Mini rejilla 5x5 (Bingo 75) -->
                        <div v-if="maxBalls === 75" class="w-full max-w-[68px] grid grid-cols-5 gap-[2px]">
                            <template v-for="(row, rIdx) in card.grid" :key="`m75-r-${rIdx}`">
                                <span v-for="(cell, cIdx) in row" :key="`m75-c-${cIdx}`" :class="[
                                    'aspect-square rounded-[2px] block transition-colors',
                                    cell === 'FREE'
                                        ? 'bg-blue-500'
                                        : isUserMarked(card.id, cell)
                                            ? isCellInActivePattern(rIdx, cIdx)
                                                ? 'bg-emerald-400'
                                                : 'bg-slate-500'
                                            : isBallDrawnForCell(cell)
                                                ? isCellInActivePattern(rIdx, cIdx)
                                                    ? 'bg-amber-300 animate-pulse'
                                                    : 'bg-sky-700/70'
                                                : isCellInActivePattern(rIdx, cIdx)
                                                    ? 'bg-slate-700/90'
                                                    : 'bg-slate-900'
                                ]" />
                            </template>
                        </div>

                        <!-- Mini rejilla 3x9 (Bingo 90) -->
                        <div v-else class="w-full max-w-[84px] grid grid-cols-9 gap-[1.5px]">
                            <template v-for="(row, rIdx) in card.grid" :key="`m90-r-${rIdx}`">
                                <span v-for="(cell, cIdx) in row" :key="`m90-c-${cIdx}`" :class="[
                                    'h-1.5 rounded-[1px] block transition-colors',
                                    !cell
                                        ? 'bg-transparent'
                                        : isUserMarked(card.id, cell)
                                            ? 'bg-emerald-400'
                                            : isBallDrawnForCell(cell)
                                                ? 'bg-amber-300 animate-pulse'
                                                : 'bg-slate-700'
                                ]" />
                            </template>
                        </div>
                    </button>
                </div>

                <!-- BOTÓN PRINCIPAL DE CANTO DE BINGO -->
                <button type="button" @click="claimBingoNow"
                    :disabled="!winningCard || claiming || roomStatus === 'finished'" :class="[
                        'w-full py-3 px-6 rounded-2xl font-black text-sm sm:text-base tracking-wide transition shadow-2xl',
                        winningCard && roomStatus !== 'finished'
                            ? 'bg-gradient-to-r from-emerald-400 via-teal-300 to-amber-300 text-slate-950 animate-bounce cursor-pointer'
                            : 'bg-slate-800/90 text-slate-500 border border-white/15 cursor-not-allowed'
                    ]">
                    {{
                        roomStatus === 'finished'
                            ? redirectCountdown !== null
                                ? `VOLVIENDO A PUBLICIDAD EN ${redirectCountdown}s...`
                                : 'SALA INHABILITADA'
                            : winningCard
                                ? `🏆 ¡CANTAR BINGO AHORA! (${winningCard.serial})`
                                : 'ESPERANDO COMPLETAR FIGURA...'
                    }}
                </button>
            </div>
        </footer>
    </div>
</template>

<style scoped>
@keyframes balotixFloatUp {
    0% {
        opacity: 0;
        transform: translateY(0) scale(0.9);
    }

    12% {
        opacity: 1;
        transform: translateY(-35px) scale(1);
    }

    82% {
        opacity: 1;
        transform: translateY(-56vh) scale(1);
    }

    100% {
        opacity: 0;
        transform: translateY(-66vh) scale(0.94);
    }
}

.balotix-float-bubble {
    animation: balotixFloatUp 4.2s ease-out forwards;
}
</style>