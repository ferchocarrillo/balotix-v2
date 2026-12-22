<script setup>
import { ref, computed, watch, onMounted, onUnmounted } from 'vue';
import { Head, usePage, router, Link } from '@inertiajs/vue3';
import BingoPatternMiniCard from '@/Components/BingoPatternMiniCard.vue';
import BingoVideoBackground from '@/Components/BingoVideoBackground.vue';
import { useBingoAudio } from '@/Composables/useBingoAudio';
import axios from 'axios';
import Swal from 'sweetalert2';

const MIN_AUTO_SECONDS = 10;
const MAX_AUTO_SECONDS = 30;
const RADAR_PAGE_SIZE = 50;

const clampAutoSeconds = (val) => {
    const n = Number(val);
    if (!Number.isFinite(n)) return MIN_AUTO_SECONDS;
    return Math.min(MAX_AUTO_SECONDS, Math.max(MIN_AUTO_SECONDS, Math.round(n)));
};

const props = defineProps({
    room: Object,
    stats: Object,
    auditStats: {
        type: Object,
        default: () => ({
            summary: {
                total_cards: 0,
                has_winner: 0,
                completed_unclaimed: 0,
                missing_1: 0,
                missing_2: 0,
                missing_3_plus: 0,
                radar_threshold: 5,
                cards_near_threshold: 0,
            },
        }),
    },
    pollData: {
        type: Object,
        default: () => ({
            enabled: false,
            total_votes: 0,
            counts: {},
            percentages: {},
        }),
    },
});

const page = usePage();
const patternsCatalog = computed(() => page.props.bingoPatternsCatalog || {});

const drawnBalls = ref([...(props.room.drawn_balls || [])]);
const roomStatus = ref(props.room.status || 'ready');
const winnerSummary = ref(props.room.winner_summary || null);
const roundsHistory = ref([...(props.room.rounds_history || [])]);
const currentRound = ref(Number(props.room.current_round || 1));
const maxRounds = computed(() => Number(props.room.max_rounds_allowed || 1));
const pendingRounds = computed(() => Math.max(0, maxRounds.value - currentRound.value));
const isPrivateRoom = computed(() => props.room.billing_type !== 'internal' || Number(props.room.prize_amount || 0) > 0);

const activePattern = ref(props.room.active_pattern || (props.room.winning_patterns && props.room.winning_patterns[0]) || 'full_house');
const patternFilter = ref('');
const livePoll = ref({ ...props.pollData });
const drawing = ref(false);

// Contador y radar de jugadores conectados en vivo
const connectedPlayersCount = ref(Number(props.stats?.connected_players ?? props.stats?.online_players ?? 0));
const connectedPlayersList = ref(Array.isArray(props.stats?.connected_list) ? props.stats.connected_list : []);
const radarThreshold = ref(Number(props.auditStats?.summary?.radar_threshold ?? 5));
const radarSortMode = ref('missing_asc'); // 'missing_asc' | 'missing_desc' | 'name'
const radarFilterMode = ref('auto'); // 'auto' | 'alert' | 'zero' | 'all'
const radarSearch = ref('');
const radarPage = ref(1);
const expandedPhones = ref({});
const selectedRadarPlayer = ref(null);
let presenceTimer = null;

const drawMode = ref(props.room.draw_mode || 'manual');
const autoSeconds = ref(clampAutoSeconds(props.room.auto_draw_seconds ?? MIN_AUTO_SECONDS));
const autoRunning = ref(false);
const autoCountdown = ref(autoSeconds.value);
const voiceGender = ref(props.room.announcer_voice || 'female');
const voiceMuted = ref(false);

// Estado local de música ambiental en consola (sin imponer sobre la experiencia de cada jugador)
const roomMusicEnabled = ref(props.room.bgm_enabled !== undefined ? Boolean(props.room.bgm_enabled) : true);
const togglingMusic = ref(false);

let autoTimer = null;

watch(autoSeconds, (val) => {
    const clean = clampAutoSeconds(val);
    if (clean !== val) {
        autoSeconds.value = clean;
        return;
    }
    if (!autoRunning.value) {
        autoCountdown.value = clean;
    }
});

watch([radarFilterMode, radarSearch, radarSortMode], () => {
    radarPage.value = 1;
});

const maxBalls = computed(() => Number(props.room.ball_type || 75));
const allNumbers = computed(() => Array.from({ length: maxBalls.value }, (_, i) => i + 1));
const lastBall = computed(() => (drawnBalls.value.length ? drawnBalls.value[drawnBalls.value.length - 1] : null));

const bingo75Rows = computed(() => [
    { letter: 'B', start: 1, end: 15 },
    { letter: 'I', start: 16, end: 30 },
    { letter: 'N', start: 31, end: 45 },
    { letter: 'G', start: 46, end: 60 },
    { letter: 'O', start: 61, end: 75 },
]);

const formatBallLabel = (num, ballType = maxBalls.value) => {
    const n = Number(num);
    if (!Number.isFinite(n) || n <= 0) return String(num ?? '');
    if (Number(ballType) === 90) return String(n);
    if (n <= 15) return `B${n}`;
    if (n <= 30) return `I${n}`;
    if (n <= 45) return `N${n}`;
    if (n <= 60) return `G${n}`;
    return `O${n}`;
};

const resolvePatternKindClient = (patternKey, ballType) => {
    const key = String(patternKey || '').toLowerCase().trim();
    const def = patternsCatalog.value[patternKey] || patternsCatalog.value[key] || {};
    const dynamic = String(def.dynamic || '').toLowerCase();

    if (key === 'full_house' || key === 'carton_lleno' || dynamic === 'full_house') return 'full_house';
    if (key === 'double_line' || dynamic === 'double_line') return 'double_line';
    if (Number(ballType) === 75 && Array.isArray(def.mask) && def.mask.length === 25) return 'mask';
    if (key === 'line' || dynamic === 'line') return 'line';
    if (Number(ballType) === 90) return 'line';
    return 'full_house';
};

const computeCardMissingDetails = (card) => {
    const drawnSet = new Set((drawnBalls.value || []).map((n) => Number(n)));
    const ballType = Number(maxBalls.value) === 90 ? 90 : 75;
    const patternKey = activePattern.value || 'full_house';
    const kind = resolvePatternKindClient(patternKey, ballType);
    const grid = Array.isArray(card?.grid) ? card.grid : null;

    if (!grid || !grid.length) {
        const fallbackCount = Number(card?.missing ?? 0);
        return {
            count: fallbackCount,
            balls: [],
            rows: [],
            hasGrid: false,
        };
    }

    if (ballType === 90) {
        const rows = grid.map((row, rIdx) => {
            const nums = (Array.isArray(row) ? row : [])
                .map((cell) => Number(cell))
                .filter((n) => Number.isFinite(n) && n > 0 && !drawnSet.has(n));
            return {
                rowIndex: rIdx + 1,
                label: `F${rIdx + 1}`,
                balls: Array.from(new Set(nums)).sort((a, b) => a - b),
            };
        });

        let selectedBalls = [];
        if (kind === 'full_house') {
            selectedBalls = rows.flatMap((r) => r.balls);
        } else if (kind === 'double_line') {
            const sortedRows = [...rows].sort((a, b) => a.balls.length - b.balls.length);
            selectedBalls = [...(sortedRows[0]?.balls || []), ...(sortedRows[1]?.balls || [])];
        } else {
            const bestRow = [...rows].sort((a, b) => a.balls.length - b.balls.length)[0];
            selectedBalls = bestRow?.balls || [];
        }

        const uniqueBalls = Array.from(new Set(selectedBalls)).sort((a, b) => a - b);
        return {
            count: uniqueBalls.length,
            balls: uniqueBalls.map((n) => ({ ball: n, label: formatBallLabel(n, 90) })),
            rows: kind === 'full_house' ? [] : rows,
            hasGrid: true,
        };
    }

    const isMarked = (val) => val === 'FREE' || val === null || val === '' || Number(val) === 0 || drawnSet.has(Number(val));
    const def = patternsCatalog.value[patternKey] || {};
    const mask = Array.isArray(def.mask) && def.mask.length === 25 ? def.mask : null;

    let coords = [];
    if (kind === 'mask' && mask) {
        mask.forEach((bit, idx) => {
            if (Number(bit) === 1) coords.push([Math.floor(idx / 5), idx % 5]);
        });
    } else if (kind === 'line') {
        if (mask) {
            mask.forEach((bit, idx) => {
                if (Number(bit) === 1) coords.push([Math.floor(idx / 5), idx % 5]);
            });
        } else {
            coords = [[0, 0], [0, 1], [0, 2], [0, 3], [0, 4]];
        }
    } else if (kind === 'double_line') {
        const rowLists = [];
        for (let r = 0; r < 5; r++) {
            const list = [];
            for (let c = 0; c < 5; c++) {
                const val = grid[r]?.[c];
                if (!isMarked(val)) list.push(Number(val));
            }
            rowLists.push(list);
        }
        rowLists.sort((a, b) => a.length - b.length);
        const merged = Array.from(new Set([...(rowLists[0] || []), ...(rowLists[1] || [])])).sort((a, b) => a - b);
        return {
            count: merged.length,
            balls: merged.map((n) => ({ ball: n, label: formatBallLabel(n, 75) })),
            rows: [],
            hasGrid: true,
        };
    } else {
        for (let r = 0; r < 5; r++) {
            for (let c = 0; c < 5; c++) coords.push([r, c]);
        }
    }

    const missingNums = [];
    for (const [r, c] of coords) {
        const val = grid[r]?.[c];
        if (!isMarked(val)) missingNums.push(Number(val));
    }
    const uniqueBalls = Array.from(new Set(missingNums)).sort((a, b) => a - b);

    return {
        count: uniqueBalls.length,
        balls: uniqueBalls.map((n) => ({ ball: n, label: formatBallLabel(n, 75) })),
        rows: [],
        hasGrid: true,
    };
};

const selectedPlayerCardsDetail = computed(() => {
    const p = selectedRadarPlayer.value;
    if (!p) return [];
    const cards = Array.isArray(p.cards_missing) ? p.cards_missing : [];
    return cards.map((card, idx) => {
        const detail = computeCardMissingDetails(card);
        return {
            label: card.label || `C${idx + 1}`,
            serial: card.serial || '—',
            count: detail.hasGrid ? detail.count : Number(card.missing ?? 0),
            balls: detail.balls,
            rows: detail.rows,
            hasGrid: detail.hasGrid,
        };
    });
});

const openPlayerMissingModal = (player) => {
    selectedRadarPlayer.value = player;
};

const closePlayerMissingModal = () => {
    selectedRadarPlayer.value = null;
};

const copyCardMissingBalls = async (cardDetail) => {
    if (!cardDetail?.balls?.length) return;
    const text = cardDetail.balls.map((b) => b.label).join(', ');
    try {
        await navigator.clipboard.writeText(text);
        Swal.fire({
            toast: true,
            position: 'top-end',
            icon: 'success',
            title: `Copiado (${cardDetail.label}): ${text}`,
            showConfirmButton: false,
            timer: 2000,
        });
    } catch {
        Swal.fire('Balotas faltantes', text, 'info');
    }
};

const effectiveRadarFilter = computed(() => {
    if (radarFilterMode.value !== 'auto') return radarFilterMode.value;
    return connectedPlayersList.value.length > 50 ? 'alert' : 'all';
});

const playersAlertCount = computed(() =>
    connectedPlayersList.value.filter((p) => {
        if (Number(p.cards_near_threshold || 0) > 0) return true;
        return p.min_missing !== null && p.min_missing !== undefined && Number(p.min_missing) <= radarThreshold.value;
    }).length
);

const playersAtZeroCount = computed(() =>
    connectedPlayersList.value.filter((p) => Number(p.min_missing) === 0).length
);

const compactCardBadges = computed(() => connectedPlayersList.value.length > 30);

const sortedConnectedPlayers = computed(() => {
    const q = radarSearch.value.trim().toLowerCase();
    const mode = effectiveRadarFilter.value;

    const filtered = connectedPlayersList.value.filter((p) => {
        if (q) {
            const name = String(p.player_name || '').toLowerCase();
            const phone = String(p.player_phone || '').toLowerCase();
            const serialMatch = Array.isArray(p.cards_missing)
                && p.cards_missing.some((c) => String(c.serial || '').toLowerCase().includes(q));
            if (!name.includes(q) && !phone.includes(q) && !serialMatch) {
                return false;
            }
        }

        const minM = p.min_missing === null || p.min_missing === undefined ? null : Number(p.min_missing);
        if (mode === 'zero') {
            return minM === 0;
        }
        if (mode === 'alert') {
            return Number(p.cards_near_threshold || 0) > 0 || (minM !== null && minM <= radarThreshold.value);
        }
        return true;
    });

    if (radarSortMode.value === 'name') {
        return filtered.sort((a, b) =>
            String(a.player_name || 'Jugador').localeCompare(String(b.player_name || 'Jugador'), 'es')
        );
    }

    const dir = radarSortMode.value === 'missing_desc' ? -1 : 1;

    return filtered.sort((a, b) => {
        const minA = a.min_missing === null || a.min_missing === undefined ? Number.POSITIVE_INFINITY : Number(a.min_missing);
        const minB = b.min_missing === null || b.min_missing === undefined ? Number.POSITIVE_INFINITY : Number(b.min_missing);

        if (minA !== minB) {
            return (minA - minB) * dir;
        }

        const nearA = Number(a.cards_near_threshold || 0);
        const nearB = Number(b.cards_near_threshold || 0);
        if (nearA !== nearB) {
            return (nearB - nearA) * dir;
        }

        return String(a.player_name || 'Jugador').localeCompare(String(b.player_name || 'Jugador'), 'es');
    });
});

const radarTotalPages = computed(() => Math.max(1, Math.ceil(sortedConnectedPlayers.value.length / RADAR_PAGE_SIZE)));

const paginatedConnectedPlayers = computed(() => {
    const pageSafe = Math.min(radarPage.value, radarTotalPages.value);
    const start = (pageSafe - 1) * RADAR_PAGE_SIZE;
    return sortedConnectedPlayers.value.slice(start, start + RADAR_PAGE_SIZE);
});

const togglePlayerExpanded = (player) => {
    const key = player.player_phone || player.player_name;
    expandedPhones.value = {
        ...expandedPhones.value,
        [key]: !expandedPhones.value[key],
    };
};

const isPlayerExpanded = (player) => {
    const key = player.player_phone || player.player_name;
    return Boolean(expandedPhones.value[key]);
};

const playersAtOneCount = computed(() =>
    connectedPlayersList.value.filter((p) => Number(p.cards_at_one || 0) > 0 || Number(p.min_missing) === 1).length
);

const highConvergenceAlert = computed(() => {
    const total = connectedPlayersList.value.length;
    if (total < 3 || playersAtOneCount.value < 3) return false;
    return playersAtOneCount.value / total >= 0.4;
});

const formatCardMissingSummary = (player) => {
    const cards = Array.isArray(player?.cards_missing) ? player.cards_missing : [];
    if (!cards.length) return 'Sin cartones';
    return cards.map((c) => `${c.label} ${c.missing}`).join(', ');
};

const PHRASE_POOLS = {
    inicio: [
        { file: 'inicio_01.mp3', text: '¡Arrancamos! Mucha suerte para todos en esta ronda.' },
        { file: 'inicio_02.mp3', text: '¡Empieza a rodar la suerte! Atentos a sus cartones.' },
        { file: 'inicio_03.mp3', text: '¡Primera etapa del juego! Vamos marcando con calma.' },
        { file: 'inicio_04.mp3', text: '¡La suerte ya está en juego! Ojo bien puesto en cada balota.' },
    ],
    ritmo: [
        { file: 'ritmo_01.mp3', text: '¡El juego se ha puesto interesante!' },
        { file: 'ritmo_02.mp3', text: '¡Se empieza a calentar la sala, nadie se duerma!' },
        { file: 'ritmo_03.mp3', text: '¡Van cayendo las balotas y ya se sienten los primeros suspiros!' },
        { file: 'ritmo_04.mp3', text: '¡Qué buena ronda estamos viviendo, revisen bien esos cartones!' },
    ],
    animo: [
        { file: 'animo_01.mp3', text: '¡Todavía tienen oportunidad, cualquier balota cambia la historia!' },
        { file: 'animo_02.mp3', text: '¡La suerte está de tu lado, no pierdas la fe en tu cartón!' },
        { file: 'animo_03.mp3', text: '¡Falta poco para que caiga la balota ganadora, sigue atento!' },
        { file: 'animo_04.mp3', text: '¡Aquí nadie ha ganado todavía, el premio sigue esperando dueño!' },
    ],
    tension: [
        { file: 'tension_01.mp3', text: '¡Atención en la sala! Ya hay jugadores a una sola balota.' },
        { file: 'tension_02.mp3', text: '¡Cuidado que esto se define en cualquier segundo!' },
        { file: 'tension_03.mp3', text: '¡Corazones a mil! Alguien está a un paso de gritar ¡BINGO!' },
        { file: 'tension_04.mp3', text: '¡Ojo que la próxima balota puede traer ganador!' },
    ],
    ganador: [
        { file: 'ganador_01.mp3', text: '¡Tenemos posible ganador! Verificando cartón en pantalla.' },
        { file: 'ganador_02.mp3', text: '¡BINGO confirmado! Felicitaciones al ganador de esta ronda.' },
        { file: 'ganador_03.mp3', text: '¡Qué jugada! Prepárense que ya viene la siguiente ronda.' },
    ],
};

const {
    isPlaying,
    getLetter,
    playFx,
    playPhrase,
    pickPhraseFromPool,
    announceBall,
    playWinnerCelebration,
    resetRoundAudio,
    stopAllAudio,
    bgmGenre,
    availableGenres,
    changeBgmGenre,
    ensureBgmStarted,
} = useBingoAudio({
    voiceGender,
    muted: voiceMuted,
    ballType: maxBalls,
});

watch(voiceGender, () => {
    stopAllAudio();
});

const formatGenreLabel = (key) => {
    if (key === 'mix') return '🎲 Mix Variado';
    return key
        .replace(/_/g, ' ')
        .replace(/\b\w/g, (l) => l.toUpperCase());
};

const toggleRoomMusic = async () => {
    if (togglingMusic.value) return;
    const nextState = !roomMusicEnabled.value;
    roomMusicEnabled.value = nextState;

    if (nextState) {
        ensureBgmStarted();
    }

    if (route().has('bingo-rooms.toggle-music')) {
        togglingMusic.value = true;
        try {
            await axios.post(route('bingo-rooms.toggle-music', props.room.id), {
                bgm_enabled: nextState,
            });
        } catch {
            // Si falla la red, mantiene el estado local
        } finally {
            togglingMusic.value = false;
        }
    }
};

const lastPhraseBallIndex = ref(-99);

const roomPatternsList = computed(() => {
    const allowedKeys = props.room.winning_patterns?.length
        ? props.room.winning_patterns
        : Object.keys(patternsCatalog.value);
    const q = patternFilter.value.trim().toLowerCase();

    return allowedKeys
        .map((key) => {
            const def = patternsCatalog.value[key];
            return def ? { key, ...def } : null;
        })
        .filter((item) => item && (!q || item.name.toLowerCase().includes(q)));
});

const leadingPollPattern = computed(() => {
    if (!livePoll.value || !livePoll.value.total_votes) return null;
    const entries = Object.entries(livePoll.value.counts || {});
    if (!entries.length) return null;
    entries.sort((a, b) => b[1] - a[1]);
    const [topKey, topVotes] = entries[0];
    if (topVotes <= 0) return null;
    return {
        key: topKey,
        label: patternsCatalog.value[topKey]?.name || topKey,
        votes: topVotes,
        percentage: livePoll.value.percentages?.[topKey] || 0,
    };
});

const resolveAutomaticPhrase = (totalDrawn) => {
    if (totalDrawn - lastPhraseBallIndex.value < 8) return null;

    let poolKey = null;
    if (totalDrawn >= 1 && totalDrawn <= 6) {
        poolKey = 'inicio';
    } else if (totalDrawn >= 15 && totalDrawn <= 32) {
        poolKey = 'ritmo';
    } else if (totalDrawn > 32) {
        poolKey = totalDrawn % 16 === 0 ? 'tension' : 'animo';
    }

    if (!poolKey) return null;
    const chosen = pickPhraseFromPool(PHRASE_POOLS[poolKey]);
    if (chosen) {
        lastPhraseBallIndex.value = totalDrawn;
    }
    return chosen;
};

const broadcastAudioCue = async ({ fx = null, phrase = null } = {}) => {
    if (!route().has('bingo-rooms.audio-cue')) return;
    try {
        await axios.post(route('bingo-rooms.audio-cue', props.room.id), {
            fx,
            phrase,
        });
    } catch {
        // Si falla la red, al menos sonó localmente
    }
};

const announceActivePattern = (patternKey = activePattern.value, { broadcast = true } = {}) => {
    const patternName = patternsCatalog.value[patternKey]?.name || patternKey;
    const phraseObj = {
        file: '',
        text: `Ronda ${currentRound.value}. Jugamos con la figura: ${patternName}.`,
    };

    if (!voiceMuted.value && typeof window !== 'undefined' && 'speechSynthesis' in window) {
        try {
            window.speechSynthesis.cancel();
            const utter = new SpeechSynthesisUtterance(phraseObj.text);
            utter.lang = 'es-CO';
            utter.rate = 1.02;
            window.speechSynthesis.speak(utter);
        } catch {
            // Ignorar si speechSynthesis no está disponible
        }
    }

    if (broadcast) {
        broadcastAudioCue({ fx: 'ding.mp3', phrase: phraseObj });
    }
};

const triggerManualPhrase = (category) => {
    const chosen = pickPhraseFromPool(PHRASE_POOLS[category]);
    if (chosen) {
        playPhrase(chosen.file, chosen.text);
        broadcastAudioCue({ phrase: chosen });
    }
};

const triggerManualFx = (fileName) => {
    playFx(fileName);
    broadcastAudioCue({ fx: fileName });
};

const toggleMute = () => {
    voiceMuted.value = !voiceMuted.value;
    if (voiceMuted.value) {
        stopAllAudio();
    } else if (roomMusicEnabled.value) {
        ensureBgmStarted();
    }
};

const changePattern = async (patternKey) => {
    activePattern.value = patternKey;
    try {
        await axios.post(route('bingo-rooms.set-pattern', props.room.id), { pattern: patternKey });
        announceActivePattern(patternKey, { broadcast: true });
        refreshRoomPresence();
    } catch {
        Swal.fire('Error', 'No se pudo sincronizar el patrón con la sala.', 'error');
    }
};

const startLiveRoom = () => {
    router.post(route('bingo-rooms.start-live', props.room.id), {}, {
        preserveScroll: true,
        onSuccess: () => {
            roomStatus.value = 'live';
            announceActivePattern(activePattern.value, { broadcast: true });
            Swal.fire({
                toast: true,
                position: 'top-end',
                icon: 'success',
                title: '¡Sala abierta en vivo! Notificación enviada a los jugadores.',
                showConfirmButton: false,
                timer: 3000,
            });
            if (drawMode.value === 'auto') {
                startAutoLoop();
            }
        },
    });
};

const drawNextBall = async () => {
    if (drawing.value || roomStatus.value === 'finished' || drawnBalls.value.length >= maxBalls.value) {
        stopAutoLoop();
        return;
    }

    drawing.value = true;
    try {
        const nextBallIndex = drawnBalls.value.length + 1;
        const autoPhrase = resolveAutomaticPhrase(nextBallIndex);

        const { data } = await axios.post(route('bingo-rooms.draw-ball', props.room.id), {
            phrase: autoPhrase,
        });

        drawnBalls.value = data.drawn_balls;
        roomStatus.value = 'live';

        const finalPhrase = data.phrase || autoPhrase;
        announceBall(data.ball, { withDrawFx: true, phrase: finalPhrase });

        autoCountdown.value = clampAutoSeconds(autoSeconds.value);
        refreshRoomPresence();
    } catch (err) {
        stopAutoLoop();
        Swal.fire('Atención', err.response?.data?.message || 'No se pudo sacar la balota.', 'warning');
    } finally {
        drawing.value = false;
    }
};

const startAutoLoop = () => {
    stopAutoLoop();
    if (roomStatus.value === 'finished') return;
    const intervalSec = clampAutoSeconds(autoSeconds.value);
    autoSeconds.value = intervalSec;
    autoRunning.value = true;
    autoCountdown.value = intervalSec;

    autoTimer = setInterval(() => {
        if (roomStatus.value === 'finished') {
            stopAutoLoop();
            return;
        }
        if (isPlaying.value) {
            return;
        }
        if (autoCountdown.value <= 1) {
            drawNextBall();
        } else {
            autoCountdown.value -= 1;
        }
    }, 1000);
};

const stopAutoLoop = () => {
    autoRunning.value = false;
    if (autoTimer) {
        clearInterval(autoTimer);
        autoTimer = null;
    }
};

const startNextRound = async () => {
    try {
        const { data } = await axios.post(route('bingo-rooms.next-round', props.room.id), {
            pattern: activePattern.value,
        });

        currentRound.value = data.current_round;
        roomStatus.value = 'live';
        drawnBalls.value = [];
        winnerSummary.value = null;
        lastPhraseBallIndex.value = -99;
        resetRoundAudio();
        announceActivePattern(activePattern.value, { broadcast: true });
        refreshRoomPresence();

        Swal.fire({
            toast: true,
            position: 'top-end',
            icon: 'success',
            title: `Inició la Ronda ${data.current_round} de ${maxRounds.value}`,
            showConfirmButton: false,
            timer: 2500,
        });

        if (drawMode.value === 'auto') {
            startAutoLoop();
        }
    } catch (err) {
        Swal.fire('Atención', err.response?.data?.message || 'No se pudo iniciar la siguiente ronda.', 'warning');
    }
};

const viewPaymentProof = (item) => {
    if (!item?.payment_proof_url) return;
    const isPdf = item.payment_proof_url.toLowerCase().endsWith('.pdf');

    Swal.fire({
        title: `Soporte de Pago - Ronda R${item.round}`,
        html: `
            <div class="text-left text-sm space-y-2">
                <p><strong>Ganador:</strong> ${item.player_name} (${item.card_serial})</p>
                ${item.payment_reference ? `<p><strong>Referencia:</strong> <span class="font-mono">${item.payment_reference}</span></p>` : ''}
                ${item.paid_at ? `<p><strong>Fecha:</strong> ${item.paid_at}</p>` : ''}
                <div class="mt-3 flex justify-center">
                    ${isPdf
                ? `<a href="${item.payment_proof_url}" target="_blank" class="px-4 py-2 bg-indigo-600 text-white rounded-lg font-bold">Abrir Comprobante PDF</a>`
                : `<img src="${item.payment_proof_url}" alt="Soporte de pago" class="max-h-80 rounded-lg border border-slate-300 object-contain" />`
            }
                </div>
            </div>
        `,
        confirmButtonText: 'Cerrar',
        confirmButtonColor: '#334155',
    });
};

const toggleWinnerPaid = async (roundNumber) => {
    const targetItem = roundsHistory.value.find((r) => Number(r.round) === Number(roundNumber));
    const currentlyPaid = Boolean(targetItem?.paid);

    if (currentlyPaid) {
        const confirmUndo = await Swal.fire({
            title: '¿Revertir pago de premio?',
            text: isPrivateRoom.value
                ? 'Se marcará como pendiente y se eliminará el soporte adjunto.'
                : 'Se marcará nuevamente como pendiente de pago.',
            icon: 'warning',
            showCancelButton: true,
            confirmButtonText: 'Sí, revertir',
            cancelButtonText: 'Cancelar',
            confirmButtonColor: '#d97706',
        });

        if (!confirmUndo.isConfirmed) return;

        try {
            const { data } = await axios.post(route('bingo-rooms.winners.mark-paid', {
                bingoRoom: props.room.id,
                roundNumber,
            }));
            roundsHistory.value = data.rounds_history;
        } catch (err) {
            Swal.fire('Error', err.response?.data?.message || 'No se pudo actualizar el estado de pago.', 'error');
        }
        return;
    }

    if (isPrivateRoom.value) {
        const { value: formValues } = await Swal.fire({
            title: `Soporte de Pago (Ronda R${roundNumber})`,
            html: `
                <div class="text-left space-y-3 text-sm">
                    <p class="text-slate-600">Adjunta la captura de transferencia (Nequi, Daviplata o banco) para registrar este premio como pagado.</p>
                    <div>
                        <label class="block font-bold text-slate-700 mb-1">Comprobante (JPG, PNG, WEBP o PDF) *</label>
                        <input id="swal-proof-file" type="file" accept="image/jpeg,image/png,image/webp,application/pdf"
                            class="block w-full text-xs text-slate-700 border border-slate-300 rounded-lg p-2" />
                    </div>
                    <div>
                        <label class="block font-bold text-slate-700 mb-1">Referencia o número de aprobación (opcional)</label>
                        <input id="swal-proof-ref" type="text" maxlength="100" placeholder="Ej: M12345678"
                            class="block w-full text-sm border border-slate-300 rounded-lg px-3 py-2" />
                    </div>
                </div>
            `,
            showCancelButton: true,
            confirmButtonText: 'Guardar y Marcar Pagado',
            cancelButtonText: 'Cancelar',
            confirmButtonColor: '#059669',
            preConfirm: () => {
                const fileInput = document.getElementById('swal-proof-file');
                const refInput = document.getElementById('swal-proof-ref');
                const file = fileInput?.files?.[0];

                if (!file) {
                    Swal.showValidationMessage('Debes seleccionar una imagen o PDF como soporte de pago.');
                    return false;
                }
                if (file.size > 5 * 1024 * 1024) {
                    Swal.showValidationMessage('El archivo no puede superar los 5 MB.');
                    return false;
                }

                return {
                    file,
                    reference: refInput?.value?.trim() || '',
                };
            },
        });

        if (!formValues) return;

        try {
            const formData = new FormData();
            formData.append('payment_proof', formValues.file);
            if (formValues.reference) {
                formData.append('payment_reference', formValues.reference);
            }

            const { data } = await axios.post(
                route('bingo-rooms.winners.mark-paid', {
                    bingoRoom: props.room.id,
                    roundNumber,
                }),
                formData,
                { headers: { 'Content-Type': 'multipart/form-data' } }
            );
            roundsHistory.value = data.rounds_history;
            Swal.fire('Pagado', 'El premio y su soporte de pago quedaron registrados.', 'success');
        } catch (err) {
            const msg = err.response?.data?.errors?.payment_proof?.[0]
                || err.response?.data?.message
                || 'No se pudo guardar el soporte de pago.';
            Swal.fire('Error', msg, 'error');
        }
        return;
    }

    try {
        const { data } = await axios.post(route('bingo-rooms.winners.mark-paid', {
            bingoRoom: props.room.id,
            roundNumber,
        }));
        roundsHistory.value = data.rounds_history;
    } catch (err) {
        Swal.fire('Error', err.response?.data?.message || 'No se pudo actualizar el estado de pago.', 'error');
    }
};

// Consulta ligera cada 12s del estado de la sala, conectados y faltantes por cartón
const refreshRoomPresence = async () => {
    if (!route().has('bingo.state')) return;
    try {
        const { data } = await axios.get(route('bingo.state', props.room.code));
        if (data) {
            if (data.connected_players !== undefined) {
                connectedPlayersCount.value = Number(data.connected_players);
            } else if (data.online_players !== undefined) {
                connectedPlayersCount.value = Number(data.online_players);
            }
            if (data.radar_threshold !== undefined) {
                radarThreshold.value = Number(data.radar_threshold);
            }
            if (Array.isArray(data.connected_list)) {
                connectedPlayersList.value = data.connected_list;
                if (selectedRadarPlayer.value) {
                    const updated = data.connected_list.find(
                        (item) => (item.player_phone && item.player_phone === selectedRadarPlayer.value.player_phone)
                            || item.player_name === selectedRadarPlayer.value.player_name
                    );
                    if (updated) selectedRadarPlayer.value = updated;
                }
            }
        }
    } catch {
        // Ignorar fallo temporal de red
    }
};

const showConnectedPlayersModal = () => {
    if (!sortedConnectedPlayers.value.length) {
        Swal.fire(
            'Jugadores Conectados en Vivo',
            `Actualmente hay ${connectedPlayersCount.value} jugador(es) activo(s) en la sala de juego.`,
            'info'
        );
        return;
    }

    const itemsHtml = sortedConnectedPlayers.value
        .slice(0, 200)
        .map((p) => {
            const minBadge = p.min_missing !== null && p.min_missing !== undefined
                ? `<span class="px-1.5 py-0.5 rounded bg-amber-100 text-amber-900 font-mono text-[10px] font-bold">min ${p.min_missing}</span>`
                : '';
            const cardsText = formatCardMissingSummary(p);
            return `
                <li class="py-1.5 border-b border-slate-200 flex flex-col gap-0.5">
                    <div class="flex justify-between items-center">
                        <span class="font-semibold text-slate-800">${p.player_name || 'Jugador'} ${minBadge}</span>
                        <span class="font-mono text-xs text-slate-500">${p.player_phone || ''}</span>
                    </div>
                    <span class="font-mono text-[11px] text-slate-600">${cardsText}</span>
                </li>
            `;
        })
        .join('');

    Swal.fire({
        title: `🟢 Conectados en Vivo (${connectedPlayersCount.value})`,
        html: `<ul class="text-left text-sm max-h-64 overflow-y-auto">${itemsHtml}</ul>`,
        confirmButtonText: 'Cerrar',
    });
};

onMounted(() => {
    if (typeof window !== 'undefined' && 'speechSynthesis' in window) {
        window.speechSynthesis.getVoices();
    }

    refreshRoomPresence();
    presenceTimer = setInterval(refreshRoomPresence, 12000);

    if (window.Echo) {
        window.Echo.channel(`bingo.room.${props.room.code}`)
            .listen('.ball.drawn', (e) => {
                if (e.drawnBalls) drawnBalls.value = e.drawnBalls;
                if (e.status) roomStatus.value = e.status;
                if (e.activePattern) activePattern.value = e.activePattern;
                if (e.connectedPlayers !== undefined) connectedPlayersCount.value = Number(e.connectedPlayers);
                refreshRoomPresence();
            })
            .listen('.room.updated', (e) => {
                if (e.connectedPlayers !== undefined) connectedPlayersCount.value = Number(e.connectedPlayers);
                if (e.bgm_enabled !== undefined || e.bgmEnabled !== undefined) {
                    roomMusicEnabled.value = Boolean(e.bgm_enabled ?? e.bgmEnabled);
                }
            })
            .listen('.poll.updated', (e) => {
                if (e.pollResults) livePoll.value = e.pollResults;
            })
            .listen('.winner.declared', (e) => {
                stopAutoLoop();
                roomStatus.value = 'finished';
                winnerSummary.value = e.winnerData;

                const exists = roundsHistory.value.some((h) => Number(h.round) === Number(e.winnerData.round));
                if (!exists) {
                    roundsHistory.value.push(e.winnerData);
                }

                const winPhrase = pickPhraseFromPool(PHRASE_POOLS.ganador);
                playWinnerCelebration(winPhrase);

                Swal.fire({
                    title: `🎉 ¡GANADOR RONDA ${e.winnerData.round || currentRound.value}!`,
                    html: `<strong>${e.winnerData.player_name}</strong> (${e.winnerData.player_phone})<br>Cartón: <b>${e.winnerData.card_serial}</b><br>Balotas jugadas: ${e.winnerData.total_balls_drawn}`,
                    icon: 'success',
                }).then(() => {
                    router.reload({ only: ['auditStats', 'room'] });
                });
            });
    }
});

onUnmounted(() => {
    stopAutoLoop();
    if (presenceTimer) clearInterval(presenceTimer);
    stopAllAudio();
    if (window.Echo) {
        window.Echo.leave(`bingo.room.${props.room.code}`);
    }
});

const handleGenreChange = (newGenre) => {
    changeBgmGenre(newGenre);
};
</script>

<template>

    <Head :title="roomStatus === 'finished' ? `Resultados - ${room.name}` : `Croupier en Vivo - ${room.name}`" />

    <div translate="no" class="notranslate relative min-h-screen text-slate-100 p-4 sm:p-6">
        <BingoVideoBackground src="/Imagenes/fondoBalotix.jpg" overlay-class="bg-[#070B14]/80 backdrop-blur-[1px]" />
        <div class="relative z-10 max-w-7xl mx-auto space-y-6">
            <!-- Encabezado de Sala e Indicador de Rondas + Conectados en Vivo -->
            <div
                class="flex flex-col lg:flex-row lg:items-center justify-between gap-4 rounded-2xl border border-white/30 bg-[#0B0F19]/85 backdrop-blur-md ring-1 ring-white/80 shadow-[0_0_25px_rgba(255,255,255,0.14)] p-4 sm:p-5">
                <div>
                    <div class="flex flex-wrap items-center gap-2">
                        <span v-if="roomStatus === 'finished'"
                            class="px-2.5 py-0.5 rounded-full text-xs font-black bg-sky-500 text-slate-950">
                            RESULTADOS DE SALA
                        </span>
                        <span v-else class="px-2.5 py-0.5 rounded-full text-xs font-black bg-amber-400 text-slate-950">
                            CONSOLA CROUPIER
                        </span>

                        <span
                            class="font-mono text-xs text-amber-300 bg-slate-900/90 px-2 py-0.5 rounded border border-white/20">
                            {{ room.code }}
                        </span>
                        <span
                            class="px-2.5 py-0.5 rounded-full text-xs font-black bg-indigo-500/20 text-indigo-300 border border-indigo-500/40">
                            RONDA {{ currentRound }} DE {{ maxRounds }} ({{ pendingRounds }} pendiente{{ pendingRounds
                                === 1 ? '' : 's' }})
                        </span>

                        <button type="button" @click="showConnectedPlayersModal"
                            title="Ver usuarios conectados en la sala"
                            class="inline-flex items-center gap-1.5 px-2.5 py-0.5 rounded-full text-xs font-black bg-emerald-500/20 text-emerald-300 border border-emerald-400/40 hover:bg-emerald-500/30 transition">
                            <span class="w-2 h-2 rounded-full bg-emerald-400 animate-ping"></span>
                            <span>{{ connectedPlayersCount }} conectado{{ connectedPlayersCount === 1 ? '' : 's'
                            }}</span>
                        </button>
                    </div>
                    <h1 class="text-xl font-black text-white mt-1">{{ room.name }}</h1>
                    <p class="text-xs text-slate-300">
                        Cartones aprobados en juego: <strong class="text-emerald-400">{{ stats.approved_cards
                            }}</strong> ({{ stats.approved_orders }} órdenes) • Jugadores conectados: <strong
                            class="text-emerald-300">{{ connectedPlayersCount }}</strong> • Balotas cantadas: <strong
                            class="text-amber-300">{{ drawnBalls.length }} / {{ maxBalls }}</strong>
                    </p>
                </div>

                <div class="flex flex-wrap items-center gap-2">
                    <template v-if="roomStatus !== 'finished'">
                        <button type="button" @click="toggleRoomMusic" :disabled="togglingMusic"
                            :title="roomMusicEnabled ? 'Desactivar música en consola' : 'Activar música en consola'"
                            :class="[
                                'px-3 py-2 rounded-xl text-xs font-black border transition flex items-center gap-1.5',
                                roomMusicEnabled
                                    ? 'bg-indigo-600/30 border-indigo-300/70 text-indigo-200 hover:bg-indigo-600/40 shadow-[0_0_14px_rgba(129,140,248,0.3)]'
                                    : 'bg-slate-900/90 border-white/20 text-slate-400 hover:text-slate-200'
                            ]">
                            <span>{{ roomMusicEnabled ? '🎵' : '🔇' }}</span>
                            <span>Música {{ roomMusicEnabled ? 'ON' : 'OFF' }}</span>
                        </button>

                        <div
                            class="flex items-center gap-1 bg-slate-900/90 border border-white/20 rounded-xl p-1 text-xs">
                            <button type="button" @click="voiceGender = 'female'"
                                :class="['px-2.5 py-1 rounded-lg font-bold', voiceGender === 'female' ? 'bg-pink-600 text-white' : 'text-slate-400']">
                                👩 Mujer
                            </button>
                            <button type="button" @click="voiceGender = 'male'"
                                :class="['px-2.5 py-1 rounded-lg font-bold', voiceGender === 'male' ? 'bg-sky-600 text-white' : 'text-slate-400']">
                                👨 Hombre
                            </button>
                            <button type="button" @click="toggleMute"
                                class="px-2.5 py-1 rounded-lg font-bold text-slate-300 hover:bg-slate-800">
                                {{ voiceMuted ? '🔇' : '🔊' }}
                            </button>
                        </div>

                        <a :href="route('bingo.public-entry', room.code)" target="_blank"
                            class="px-3.5 py-2 rounded-xl border border-white/25 bg-slate-900/90 hover:bg-slate-800 text-xs font-bold text-slate-200">
                            Lobby Público ↗
                        </a>

                        <button v-if="roomStatus !== 'live'" type="button" @click="startLiveRoom"
                            class="px-5 py-2.5 rounded-xl bg-emerald-600 hover:bg-emerald-500 text-white font-black text-xs shadow-lg">
                            ▶ Abrir Sala en Vivo
                        </button>
                    </template>

                    <template v-else>
                        <Link :href="route('bingo-rooms.collection.show', room.id)"
                            class="px-3.5 py-2 rounded-xl border border-amber-400/50 bg-amber-500/20 hover:bg-amber-500/30 text-xs font-bold text-amber-200">
                            Ver Caja y Órdenes
                        </Link>
                        <Link :href="route('superadmin.bingo-rooms.index')"
                            class="px-3.5 py-2 rounded-xl border border-white/25 bg-slate-900/90 hover:bg-slate-800 text-xs font-bold text-slate-200">
                            ← Volver a Salas
                        </Link>
                    </template>
                </div>
            </div>

            <!-- Alerta de Ganador Oficial de Ronda + Botón Siguiente Ronda -->
            <div v-if="winnerSummary"
                class="rounded-2xl border-2 border-emerald-300 bg-emerald-950/75 backdrop-blur-md ring-1 ring-white/20 shadow-[0_0_28px_rgba(52,211,153,0.3)] p-5 flex flex-col sm:flex-row items-center justify-between gap-4">
                <div>
                    <span class="text-xs font-black uppercase tracking-wider text-emerald-300">
                        🏆 Ganador Oficial — Ronda {{ winnerSummary.round || currentRound }}
                    </span>
                    <h2 class="text-2xl font-black text-white mt-0.5">
                        {{ winnerSummary.player_name }} ({{ winnerSummary.player_phone }})
                    </h2>
                    <p class="text-xs text-emerald-200 mt-1">
                        Serial Ganador: <strong>{{ winnerSummary.card_serial }}</strong> • Figura: <strong>{{
                            patternsCatalog[winnerSummary.pattern]?.name || winnerSummary.pattern }}</strong> • Balotas:
                        <strong>{{ winnerSummary.total_balls_drawn }}</strong> • Hora: <strong>{{
                            winnerSummary.claimed_at }}</strong>
                    </p>
                </div>

                <button v-if="currentRound < maxRounds" type="button" @click="startNextRound"
                    class="px-5 py-3 rounded-xl bg-amber-400 hover:bg-amber-300 text-slate-950 font-black text-xs shadow-xl shrink-0">
                    ▶ Iniciar Ronda {{ currentRound + 1 }} de {{ maxRounds }} →
                </button>
                <span v-else
                    class="px-4 py-2 rounded-xl bg-slate-900/90 border border-white/25 text-xs font-bold text-slate-200">
                    ✅ Todas las rondas completadas
                </span>
            </div>

            <!-- VISTA DE RESULTADOS POST-PARTIDA -->
            <template v-if="roomStatus === 'finished'">
                <div class="grid grid-cols-2 sm:grid-cols-5 gap-3">
                    <div
                        class="rounded-2xl border border-emerald-400/50 bg-emerald-950/60 backdrop-blur-md ring-1 ring-white/80 p-4">
                        <p class="text-[11px] font-bold uppercase text-emerald-300">Ganador Único</p>
                        <p class="text-2xl font-black text-white mt-1">{{ auditStats.summary.has_winner || 0 }}</p>
                        <p class="text-[11px] text-emerald-200/80">Primero en cantar ¡Bingo!</p>
                    </div>

                    <div
                        class="rounded-2xl border border-teal-400/50 bg-teal-950/60 backdrop-blur-md ring-1 ring-white/80 p-4">
                        <p class="text-[11px] font-bold uppercase text-teal-300">Sin Cantar a Tiempo</p>
                        <p class="text-2xl font-black text-white mt-1">{{ auditStats.summary.completed_unclaimed || 0 }}
                        </p>
                        <p class="text-[11px] text-teal-200/80">Llenaron pero llegaron tarde</p>
                    </div>

                    <div
                        class="rounded-2xl border border-amber-400/50 bg-amber-950/60 backdrop-blur-md ring-1 ring-white/80 p-4">
                        <p class="text-[11px] font-bold uppercase text-amber-300">A 1 Balota</p>
                        <p class="text-2xl font-black text-white mt-1">{{ auditStats.summary.missing_1 || 0 }}</p>
                        <p class="text-[11px] text-amber-200/80">Faltó 1 número</p>
                    </div>

                    <div
                        class="rounded-2xl border border-sky-400/50 bg-sky-950/60 backdrop-blur-md ring-1 ring-white/80 p-4">
                        <p class="text-[11px] font-bold uppercase text-sky-300">A 2 Balotas</p>
                        <p class="text-2xl font-black text-white mt-1">{{ auditStats.summary.missing_2 || 0 }}</p>
                        <p class="text-[11px] text-sky-200/80">Faltaron 2 números</p>
                    </div>

                    <div
                        class="rounded-2xl border border-white/30 bg-[#0B0F19]/85 backdrop-blur-md ring-1 ring-white/80 p-4 col-span-2 sm:col-span-1">
                        <p class="text-[11px] font-bold uppercase text-slate-300">A 3+ Balotas</p>
                        <p class="text-2xl font-black text-white mt-1">{{ auditStats.summary.missing_3_plus || 0 }}</p>
                        <p class="text-[11px] text-slate-400">
                            Resto de cartones ({{ auditStats.summary.total_cards || stats.approved_cards }} total)
                        </p>
                    </div>
                </div>

                <div class="grid grid-cols-1 lg:grid-cols-12 gap-6">
                    <div
                        class="lg:col-span-7 rounded-2xl border border-white/30 bg-[#0B0F19]/85 backdrop-blur-md ring-1 ring-white/80 p-4 sm:p-5 space-y-4">
                        <div class="flex items-center justify-between border-b border-white/15 pb-3">
                            <h3 class="text-xs font-black uppercase tracking-wider text-white">
                                Cartón Maestro Final ({{ maxBalls }} Balotas)
                            </h3>
                            <span class="text-xs font-mono text-emerald-400">
                                Salieron: {{ drawnBalls.length }} • Quedaron en tómbola: {{ maxBalls - drawnBalls.length
                                }}
                            </span>
                        </div>

                        <div v-if="maxBalls === 75" class="overflow-x-auto pb-1">
                            <div class="min-w-[680px] space-y-1.5">
                                <div v-for="row in bingo75Rows" :key="row.letter" class="grid items-center gap-1.5"
                                    style="grid-template-columns: 28px repeat(15, minmax(0, 1fr));">
                                    <span class="text-center text-xs font-black text-amber-400 select-none">
                                        {{ row.letter }}
                                    </span>

                                    <div v-for="n in Array.from({ length: 15 }, (_, idx) => row.start + idx)" :key="n"
                                        :class="[
                                            'h-8 rounded-lg flex items-center justify-center text-xs font-black transition',
                                            n === lastBall
                                                ? 'bg-amber-400 text-slate-950 ring-2 ring-white'
                                                : drawnBalls.includes(n)
                                                    ? 'bg-emerald-600 text-white'
                                                    : 'bg-slate-900/85 text-slate-500 border border-white/10'
                                        ]">
                                        {{ n }}
                                    </div>
                                </div>
                            </div>
                        </div>

                        <div v-else class="grid grid-cols-6 sm:grid-cols-10 gap-1.5">
                            <div v-for="n in allNumbers" :key="n" :class="[
                                'h-8 rounded-lg flex items-center justify-center text-xs font-black transition',
                                n === lastBall
                                    ? 'bg-amber-400 text-slate-950 ring-2 ring-white'
                                    : drawnBalls.includes(n)
                                        ? 'bg-emerald-600 text-white'
                                        : 'bg-slate-900/85 text-slate-500 border border-white/10'
                            ]">
                                {{ n }}
                            </div>
                        </div>
                    </div>

                    <div
                        class="lg:col-span-5 rounded-2xl border border-white/30 bg-[#0B0F19]/85 backdrop-blur-md ring-1 ring-white/80 overflow-hidden">
                        <div class="px-4 py-3 border-b border-white/15 flex items-center justify-between">
                            <h3 class="text-xs font-black uppercase tracking-wider text-amber-400">
                                🏆 Ganador Oficial por Ronda (Control de Pago)
                            </h3>
                            <span class="text-[11px] text-slate-300">{{ roundsHistory.length }} ronda(s)</span>
                        </div>

                        <div class="overflow-x-auto">
                            <table class="min-w-full divide-y divide-white/15 text-xs">
                                <thead class="bg-[#0E1525]/90 text-slate-300 text-[10px] uppercase">
                                    <tr>
                                        <th class="px-4 py-2.5 text-left">Ronda</th>
                                        <th class="px-4 py-2.5 text-left">Ganador / WhatsApp</th>
                                        <th class="px-4 py-2.5 text-right">Estado Premio</th>
                                    </tr>
                                </thead>
                                <tbody class="divide-y divide-white/10">
                                    <tr v-for="item in roundsHistory" :key="item.round" class="hover:bg-white/5">
                                        <td class="px-4 py-3 font-mono font-black text-indigo-300">R{{ item.round }}
                                        </td>
                                        <td class="px-4 py-3">
                                            <p class="font-bold text-white">{{ item.player_name }}</p>
                                            <p class="text-[11px] font-mono text-slate-300">{{ item.player_phone }} • {{
                                                item.card_serial }}</p>
                                        </td>
                                        <td class="px-4 py-3 text-right">
                                            <div class="inline-flex items-center justify-end gap-1.5">
                                                <button v-if="item.paid && item.payment_proof_url" type="button"
                                                    @click="viewPaymentProof(item)"
                                                    class="px-2.5 py-1.5 rounded-lg font-bold text-[11px] border border-sky-400/50 bg-sky-500/20 text-sky-200 hover:bg-sky-500/30 transition">
                                                    Ver soporte
                                                </button>
                                                <button type="button" @click="toggleWinnerPaid(item.round)" :class="[
                                                    'px-3 py-1.5 rounded-lg font-black text-[11px] border transition',
                                                    item.paid
                                                        ? 'bg-emerald-500/20 border-emerald-400/50 text-emerald-300'
                                                        : 'bg-amber-500/20 border-amber-400/50 text-amber-300'
                                                ]">
                                                    {{ item.paid ? '✓ Pagado' : 'Marcar Pagado' }}
                                                </button>
                                            </div>
                                        </td>
                                    </tr>
                                </tbody>
                            </table>
                        </div>
                    </div>
                </div>
            </template>

            <!-- VISTA EN VIVO -->
            <div v-else class="grid grid-cols-1 lg:grid-cols-12 gap-6">
                <div class="lg:col-span-5 space-y-5">
                    <div
                        class="rounded-2xl border border-white/30 bg-[#0B0F19]/85 backdrop-blur-md ring-1 ring-white/80 p-4 space-y-3">
                        <div class="flex items-center justify-between gap-2">
                            <h3 class="text-xs font-black uppercase tracking-wider text-amber-400">
                                1. Patrón Activo (Ronda {{ currentRound }})
                            </h3>
                            <div class="flex items-center gap-2">
                                <button type="button" @click="announceActivePattern(activePattern, { broadcast: true })"
                                    class="px-2 py-0.5 rounded-lg bg-amber-500/20 hover:bg-amber-500/30 border border-amber-400/40 text-[10px] font-black text-amber-300 transition">
                                    📢 Anunciar Figura
                                </button>
                                <span class="text-[11px] text-slate-300">{{ roomPatternsList.length }}</span>
                            </div>
                        </div>

                        <div v-if="leadingPollPattern"
                            class="p-3 rounded-xl border border-blue-400/50 bg-blue-950/45 flex items-center justify-between gap-2">
                            <div>
                                <p class="text-[10px] font-black uppercase text-blue-300">
                                    🗳️ Favorito Encuesta ({{ livePoll.total_votes }} votos)
                                </p>
                                <p class="text-xs font-bold text-white">
                                    {{ leadingPollPattern.label }} ({{ leadingPollPattern.percentage }}%)
                                </p>
                            </div>
                            <button type="button" @click="changePattern(leadingPollPattern.key)"
                                class="px-2.5 py-1.5 rounded-lg bg-blue-600 hover:bg-blue-500 text-white font-black text-[11px] shrink-0">
                                Aplicar
                            </button>
                        </div>

                        <input v-model="patternFilter" type="text" placeholder="Filtrar figura activa..."
                            class="w-full rounded-lg border-white/25 bg-[#0E1525]/90 text-white text-xs py-1.5" />

                        <div class="grid grid-cols-2 gap-2 max-h-56 overflow-y-auto pr-1">
                            <button v-for="pat in roomPatternsList" :key="pat.key" type="button"
                                @click="changePattern(pat.key)" :class="[
                                    'text-left p-2 rounded-xl border transition flex items-center gap-2',
                                    activePattern === pat.key
                                        ? 'border-amber-300 bg-amber-400/20 text-white shadow-[0_0_12px_rgba(251,191,36,0.25)]'
                                        : 'border-white/15 bg-[#0E1525]/85 text-slate-300 hover:text-white hover:border-white/35'
                                ]">
                                <BingoPatternMiniCard :mask="pat.mask" size="sm" />
                                <div class="min-w-0 flex-1">
                                    <p class="text-[11px] font-black truncate">{{ pat.name }}</p>
                                    <p class="text-[9px] opacity-75">{{ pat.category }}</p>
                                </div>
                            </button>
                        </div>
                    </div>

                    <div
                        class="rounded-2xl border border-white/30 bg-[#0B0F19]/85 backdrop-blur-md ring-1 ring-white/80 p-5 text-center space-y-4">
                        <div class="flex items-center justify-between">
                            <h3 class="text-xs font-black uppercase tracking-wider text-slate-300">
                                2. Tómbola ({{ drawnBalls.length }} / {{ maxBalls }})
                            </h3>
                            <div class="flex gap-1 bg-slate-900/90 p-1 rounded-lg border border-white/20 text-[11px]">
                                <button type="button" @click="drawMode = 'manual'; stopAutoLoop()"
                                    :class="['px-2 py-0.5 rounded font-bold', drawMode === 'manual' ? 'bg-blue-600 text-white' : 'text-slate-400']">
                                    Manual
                                </button>
                                <button type="button" @click="drawMode = 'auto'"
                                    :class="['px-2 py-0.5 rounded font-bold', drawMode === 'auto' ? 'bg-emerald-600 text-white' : 'text-slate-400']">
                                    Automática
                                </button>
                            </div>
                        </div>

                        <div v-if="drawMode === 'auto'"
                            class="p-3 rounded-xl bg-[#0E1525]/90 border border-white/15 space-y-2 text-left">
                            <div class="flex items-center justify-between text-xs">
                                <span class="text-slate-300">Velocidad entre balotas (10s - 30s):</span>
                                <strong class="text-emerald-400">{{ autoSeconds }} segundos</strong>
                            </div>
                            <input type="range" :min="MIN_AUTO_SECONDS" :max="MAX_AUTO_SECONDS" step="1"
                                v-model.number="autoSeconds" class="w-full" />
                            <div class="flex justify-between text-[10px] text-slate-400 font-mono">
                                <span>{{ MIN_AUTO_SECONDS }}s (ágil/audio completo)</span>
                                <span>{{ MAX_AUTO_SECONDS }}s (pausado)</span>
                            </div>
                        </div>

                        <div
                            class="mx-auto w-32 h-32 rounded-full bg-gradient-to-br from-amber-300 via-amber-500 to-rose-600 p-1 shadow-[0_0_28px_rgba(251,191,36,0.35)] flex items-center justify-center">
                            <div
                                class="w-full h-full rounded-full bg-[#090D16] flex flex-col items-center justify-center">
                                <span v-if="lastBall && maxBalls === 75"
                                    class="text-sm font-black text-amber-400 leading-none">
                                    {{ getLetter(lastBall) ? getLetter(lastBall).toUpperCase() : '' }}
                                </span>
                                <span class="text-4xl font-black text-white leading-tight">
                                    {{ lastBall || '--' }}
                                </span>
                            </div>
                        </div>

                        <div v-if="drawMode === 'manual'">
                            <button type="button" @click="drawNextBall"
                                :disabled="drawing || drawnBalls.length >= maxBalls"
                                class="w-full py-4 px-6 rounded-2xl bg-gradient-to-r from-amber-400 to-rose-500 hover:brightness-110 disabled:opacity-40 text-slate-950 font-black text-base shadow-xl transition">
                                {{ drawing ? 'Sacando balota...' : '🎱 SACAR SIGUIENTE BALOTA' }}
                            </button>
                        </div>

                        <div v-else class="space-y-2">
                            <button v-if="!autoRunning" type="button" @click="startAutoLoop"
                                :disabled="drawnBalls.length >= maxBalls"
                                class="w-full py-4 px-6 rounded-2xl bg-emerald-500 hover:bg-emerald-400 disabled:opacity-40 text-slate-950 font-black text-sm shadow-xl transition">
                                ▶ INICIAR TÓMBOLA AUTOMÁTICA ({{ autoSeconds }}s)
                            </button>
                            <button v-else type="button" @click="stopAutoLoop"
                                class="w-full py-4 px-6 rounded-2xl bg-rose-600 hover:bg-rose-500 text-white font-black text-sm shadow-xl transition">
                                ⏸ PAUSAR AUTO-TÓMBOLA (Siguiente en {{ autoCountdown }}s)
                            </button>
                        </div>
                    </div>

                    <div
                        class="rounded-2xl border border-white/30 bg-[#0B0F19]/85 backdrop-blur-md ring-1 ring-white/80 p-4 space-y-3">
                        <div class="flex items-center justify-between gap-2">
                            <h3 class="text-xs font-black uppercase tracking-wider text-amber-400">
                                🎙️ Ambiente, Música y Efectos
                            </h3>
                            <select v-if="roomMusicEnabled && availableGenres.length > 1" :value="bgmGenre"
                                @change="handleGenreChange($event.target.value)"
                                class="rounded-lg border-white/25 bg-[#0E1525]/90 text-[11px] font-bold text-indigo-300 py-1 px-2">
                                <option v-for="g in availableGenres" :key="g" :value="g">
                                    {{ formatGenreLabel(g) }}
                                </option>
                            </select>
                        </div>

                        <div class="grid grid-cols-2 sm:grid-cols-4 gap-2 text-[11px]">
                            <button type="button" @click="triggerManualPhrase('inicio')"
                                class="px-2.5 py-2 rounded-xl bg-slate-900/90 hover:bg-slate-800 border border-white/20 font-bold text-slate-200">
                                ▶ Inicio
                            </button>
                            <button type="button" @click="triggerManualPhrase('ritmo')"
                                class="px-2.5 py-2 rounded-xl bg-slate-900/90 hover:bg-slate-800 border border-white/20 font-bold text-slate-200">
                                🔥 Ritmo
                            </button>
                            <button type="button" @click="triggerManualPhrase('animo')"
                                class="px-2.5 py-2 rounded-xl bg-slate-900/90 hover:bg-slate-800 border border-white/20 font-bold text-slate-200">
                                💪 Ánimo
                            </button>
                            <button type="button" @click="triggerManualPhrase('tension')"
                                class="px-2.5 py-2 rounded-xl bg-slate-900/90 hover:bg-slate-800 border border-white/20 font-bold text-rose-300">
                                ⚡ Tensión
                            </button>
                        </div>
                        <div class="grid grid-cols-3 gap-2 text-[11px] pt-1">
                            <button type="button" @click="triggerManualFx('ding.mp3')"
                                class="px-2.5 py-1.5 rounded-lg bg-amber-500/20 hover:bg-amber-500/30 border border-amber-400/40 font-bold text-amber-300">
                                🔔 Aviso (Ding)
                            </button>
                            <button type="button" @click="triggerManualFx('drum_roll.mp3')"
                                class="px-2.5 py-1.5 rounded-lg bg-indigo-500/20 hover:bg-indigo-500/30 border border-indigo-400/40 font-bold text-indigo-300">
                                🥁 Redoble
                            </button>
                            <button type="button"
                                @click="playWinnerCelebration(pickPhraseFromPool(PHRASE_POOLS.ganador))"
                                class="px-2.5 py-1.5 rounded-lg bg-emerald-500/20 hover:bg-emerald-500/30 border border-emerald-400/40 font-bold text-emerald-300">
                                🎉 Celebrar
                            </button>
                        </div>
                    </div>
                </div>

                <div class="lg:col-span-7 space-y-6">
                    <div
                        class="rounded-2xl border border-white/30 bg-[#0B0F19]/85 backdrop-blur-md ring-1 ring-white/80 p-4 sm:p-5 space-y-4">
                        <div class="flex items-center justify-between border-b border-white/15 pb-3">
                            <h3 class="text-xs font-black uppercase tracking-wider text-white">
                                Cartón Maestro de Control ({{ maxBalls }} Balotas)
                            </h3>
                            <span class="text-xs font-mono text-emerald-400">
                                Salieron: {{ drawnBalls.length }} • Faltan: {{ maxBalls - drawnBalls.length }}
                            </span>
                        </div>

                        <div v-if="maxBalls === 75" class="overflow-x-auto pb-1">
                            <div class="min-w-[680px] space-y-1.5">
                                <div v-for="row in bingo75Rows" :key="row.letter" class="grid items-center gap-1.5"
                                    style="grid-template-columns: 28px repeat(15, minmax(0, 1fr));">
                                    <span class="text-center text-xs font-black text-amber-400 select-none">
                                        {{ row.letter }}
                                    </span>

                                    <div v-for="n in Array.from({ length: 15 }, (_, idx) => row.start + idx)" :key="n"
                                        :class="[
                                            'h-8 rounded-lg flex items-center justify-center text-xs font-black transition',
                                            n === lastBall
                                                ? 'bg-amber-400 text-slate-950 ring-2 ring-white scale-105'
                                                : drawnBalls.includes(n)
                                                    ? 'bg-emerald-600 text-white'
                                                    : 'bg-slate-900/85 text-slate-500 border border-white/10'
                                        ]">
                                        {{ n }}
                                    </div>
                                </div>
                            </div>
                        </div>

                        <div v-else class="grid grid-cols-6 sm:grid-cols-10 gap-1.5">
                            <div v-for="n in allNumbers" :key="n" :class="[
                                'h-8 rounded-lg flex items-center justify-center text-xs font-black transition',
                                n === lastBall
                                    ? 'bg-amber-400 text-slate-950 ring-2 ring-white scale-110'
                                    : drawnBalls.includes(n)
                                        ? 'bg-emerald-600 text-white'
                                        : 'bg-slate-900/85 text-slate-500 border border-white/10'
                            ]">
                                {{ n }}
                            </div>
                        </div>
                    </div>

                    <!-- Radar de Faltantes por Cartón (Umbral Dinámico + Escala) -->
                    <div
                        class="rounded-2xl border border-white/30 bg-[#0B0F19]/85 backdrop-blur-md ring-1 ring-white/80 overflow-hidden">
                        <div
                            class="px-4 py-3 border-b border-white/15 flex flex-wrap items-center justify-between gap-2">
                            <div class="flex flex-wrap items-center gap-2">
                                <h3 class="text-xs font-black uppercase tracking-wider text-amber-400">
                                    📡 Radar de Faltantes por Cartón
                                </h3>
                                <span
                                    class="px-2 py-0.5 rounded-full text-[10px] font-black bg-amber-500/20 text-amber-300 border border-amber-400/40">
                                    Alerta (&le; {{ radarThreshold }}): {{ playersAlertCount }}
                                </span>
                                <span v-if="playersAtZeroCount > 0"
                                    class="px-2 py-0.5 rounded-full text-[10px] font-black bg-emerald-500/20 text-emerald-300 border border-emerald-400/40">
                                    Listos (0): {{ playersAtZeroCount }}
                                </span>
                                <span v-if="highConvergenceAlert"
                                    class="px-2 py-0.5 rounded-full text-[10px] font-black bg-rose-500/20 text-rose-300 border border-rose-400/50">
                                    ⚠️ Alta convergencia
                                </span>
                            </div>

                            <div class="flex flex-wrap items-center gap-1.5">
                                <input v-model="radarSearch" type="text" placeholder="Buscar jugador / serial..."
                                    class="rounded-lg border-white/20 bg-[#0E1525]/90 text-[11px] text-white py-1 px-2 w-36" />
                                <select v-model="radarFilterMode"
                                    class="rounded-lg border-white/25 bg-[#0E1525]/90 text-[11px] font-bold text-slate-200 py-1 px-2">
                                    <option value="auto">Auto (&gt;50 alerta)</option>
                                    <option value="alert">Alerta (&le; {{ radarThreshold }})</option>
                                    <option value="zero">Listos (0)</option>
                                    <option value="all">Todos</option>
                                </select>
                                <select v-model="radarSortMode"
                                    class="rounded-lg border-white/25 bg-[#0E1525]/90 text-[11px] font-bold text-slate-200 py-1 px-2">
                                    <option value="missing_asc">Menor faltante ↑</option>
                                    <option value="missing_desc">Mayor faltante ↓</option>
                                    <option value="name">Nombre A–Z</option>
                                </select>
                            </div>
                        </div>

                        <div class="overflow-x-auto">
                            <table class="min-w-full divide-y divide-white/15 text-xs">
                                <thead class="bg-[#0E1525]/90 text-slate-300 text-[10px] uppercase">
                                    <tr>
                                        <th class="px-4 py-2 text-left">Jugador (clic para balotas)</th>
                                        <th class="px-4 py-2 text-left">Cartones (Faltantes)</th>
                                        <th class="px-4 py-2 text-right">Mín.</th>
                                    </tr>
                                </thead>
                                <tbody class="divide-y divide-white/10">
                                    <tr v-for="player in paginatedConnectedPlayers"
                                        :key="player.player_phone || player.player_name" class="hover:bg-white/5">
                                        <td class="px-4 py-2.5">
                                            <button type="button" @click="openPlayerMissingModal(player)"
                                                class="text-left group focus:outline-none">
                                                <p
                                                    class="font-bold text-white group-hover:text-amber-300 underline-offset-2 group-hover:underline">
                                                    {{ player.player_name || 'Jugador' }}
                                                </p>
                                                <p class="text-[10px] font-mono text-slate-400">{{ player.player_phone
                                                    || '' }}</p>
                                            </button>
                                        </td>
                                        <td class="px-4 py-2.5">
                                            <div v-if="player.cards_missing && player.cards_missing.length">
                                                <template v-if="compactCardBadges && !isPlayerExpanded(player)">
                                                    <div class="flex flex-wrap items-center gap-2">
                                                        <span class="text-[11px] font-mono text-slate-300">
                                                            {{ player.cards_missing.length }} cartones • en alerta:
                                                            <strong class="text-amber-300">{{
                                                                player.cards_near_threshold ?? 0 }}</strong>
                                                        </span>
                                                        <button type="button" @click="togglePlayerExpanded(player)"
                                                            class="px-2 py-0.5 rounded bg-slate-800 hover:bg-slate-700 border border-white/15 text-[10px] font-bold text-sky-300">
                                                            Ver cartones
                                                        </button>
                                                    </div>
                                                </template>
                                                <template v-else>
                                                    <div class="flex flex-wrap items-center gap-1.5">
                                                        <button v-for="card in player.cards_missing" :key="card.label"
                                                            type="button" @click="openPlayerMissingModal(player)"
                                                            :class="[
                                                                'px-2 py-0.5 rounded font-mono text-[11px] font-bold border transition hover:brightness-125',
                                                                card.missing === 0
                                                                    ? 'bg-emerald-500/20 border-emerald-400/50 text-emerald-300'
                                                                    : card.missing <= radarThreshold
                                                                        ? 'bg-amber-500/20 border-amber-400/40 text-amber-200'
                                                                        : 'bg-slate-900/90 border-white/15 text-slate-300'
                                                            ]">
                                                            {{ card.label }} {{ card.missing }}
                                                        </button>
                                                        <button v-if="compactCardBadges" type="button"
                                                            @click="togglePlayerExpanded(player)"
                                                            class="px-1.5 py-0.5 rounded text-[10px] text-slate-400 hover:text-white">
                                                            Ocultar
                                                        </button>
                                                    </div>
                                                </template>
                                            </div>
                                            <span v-else class="text-[11px] text-slate-400">Sin cartones
                                                aprobados</span>
                                        </td>
                                        <td class="px-4 py-2.5 text-right font-mono font-black">
                                            <span v-if="player.min_missing !== null && player.min_missing !== undefined"
                                                :class="player.min_missing === 0 ? 'text-emerald-300' : player.min_missing <= radarThreshold ? 'text-amber-300' : 'text-slate-300'">
                                                {{ player.min_missing }}
                                            </span>
                                            <span v-else class="text-slate-500">—</span>
                                        </td>
                                    </tr>
                                    <tr v-if="!paginatedConnectedPlayers.length">
                                        <td colspan="3" class="px-4 py-5 text-center text-slate-400">
                                            No hay jugadores que coincidan con el filtro actual.
                                        </td>
                                    </tr>
                                </tbody>
                            </table>
                        </div>

                        <div v-if="radarTotalPages > 1"
                            class="px-4 py-2.5 border-t border-white/15 flex items-center justify-between text-[11px] text-slate-300">
                            <span>
                                Mostrando {{ paginatedConnectedPlayers.length }} de {{ sortedConnectedPlayers.length }}
                                (pág. {{
                                    radarPage }}/{{ radarTotalPages }})
                            </span>
                            <div class="flex items-center gap-1.5">
                                <button type="button" :disabled="radarPage <= 1" @click="radarPage -= 1"
                                    class="px-2.5 py-1 rounded bg-slate-900 border border-white/20 disabled:opacity-40">
                                    ← Anterior
                                </button>
                                <button type="button" :disabled="radarPage >= radarTotalPages" @click="radarPage += 1"
                                    class="px-2.5 py-1 rounded bg-slate-900 border border-white/20 disabled:opacity-40">
                                    Siguiente →
                                </button>
                            </div>
                        </div>
                    </div>

                    <div
                        class="rounded-2xl border border-white/30 bg-[#0B0F19]/85 backdrop-blur-md ring-1 ring-white/80 overflow-hidden">
                        <div class="px-4 py-3 border-b border-white/15 flex items-center justify-between">
                            <h3 class="text-xs font-black uppercase tracking-wider text-amber-400">
                                🏆 Ganador Oficial por Ronda (Control de Pagos)
                            </h3>
                            <span class="text-[11px] text-slate-300">{{ roundsHistory.length }} ronda(s)</span>
                        </div>

                        <div class="overflow-x-auto">
                            <table class="min-w-full divide-y divide-white/15 text-xs">
                                <thead class="bg-[#0E1525]/90 text-slate-300 text-[10px] uppercase">
                                    <tr>
                                        <th class="px-4 py-2.5 text-left">Ronda</th>
                                        <th class="px-4 py-2.5 text-left">Ganador / WhatsApp</th>
                                        <th class="px-4 py-2.5 text-left">Cartón / Figura</th>
                                        <th class="px-4 py-2.5 text-right">Estado Premio</th>
                                    </tr>
                                </thead>
                                <tbody class="divide-y divide-white/10">
                                    <tr v-for="item in roundsHistory" :key="item.round" class="hover:bg-white/5">
                                        <td class="px-4 py-3 font-mono font-black text-indigo-300">R{{ item.round }}
                                        </td>
                                        <td class="px-4 py-3">
                                            <p class="font-bold text-white">{{ item.player_name }}</p>
                                            <p class="text-[11px] font-mono text-slate-300">{{ item.player_phone }}</p>
                                        </td>
                                        <td class="px-4 py-3">
                                            <p class="font-mono font-bold text-amber-300">{{ item.card_serial }}</p>
                                            <p class="text-[11px] text-slate-300">
                                                {{ patternsCatalog[item.pattern]?.name || item.pattern }} • {{
                                                    item.total_balls_drawn }} balotas
                                            </p>
                                        </td>
                                        <td class="px-4 py-3 text-right">
                                            <div class="inline-flex items-center justify-end gap-1.5">
                                                <button v-if="item.paid && item.payment_proof_url" type="button"
                                                    @click="viewPaymentProof(item)"
                                                    class="px-2.5 py-1.5 rounded-lg font-bold text-[11px] border border-sky-400/50 bg-sky-500/20 text-sky-200 hover:bg-sky-500/30 transition">
                                                    Ver soporte
                                                </button>
                                                <button type="button" @click="toggleWinnerPaid(item.round)" :class="[
                                                    'px-3 py-1.5 rounded-lg font-black text-[11px] border transition',
                                                    item.paid
                                                        ? 'bg-emerald-500/20 border-emerald-400/50 text-emerald-300'
                                                        : 'bg-amber-500/20 border-amber-400/50 text-amber-300'
                                                ]">
                                                    {{ item.paid ? '✓ Pagado' : 'Marcar Pagado' }}
                                                </button>
                                            </div>
                                        </td>
                                    </tr>
                                    <tr v-if="!roundsHistory || roundsHistory.length === 0">
                                        <td colspan="4" class="px-4 py-6 text-center text-slate-400">
                                            Aún no hay ganador registrado en este sorteo.
                                        </td>
                                    </tr>
                                </tbody>
                            </table>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <!-- Modal de Balotas Faltantes por Jugador (75 y 90 balotas) -->
        <div v-if="selectedRadarPlayer"
            class="fixed inset-0 z-50 bg-black/75 backdrop-blur-sm flex items-center justify-center p-4"
            @click.self="closePlayerMissingModal">
            <div
                class="w-full max-w-xl rounded-2xl border border-white/30 bg-[#0B0F19] ring-1 ring-white/40 shadow-2xl overflow-hidden">
                <div class="px-5 py-4 border-b border-white/15 flex items-center justify-between gap-3">
                    <div>
                        <p class="text-[10px] font-black uppercase tracking-wider text-amber-400">
                            Balotas Faltantes • Modo {{ maxBalls }} Balotas
                        </p>
                        <h3 class="text-base font-black text-white">
                            {{ selectedRadarPlayer.player_name || 'Jugador' }}
                            <span class="font-mono text-xs text-slate-400 ml-1">{{ selectedRadarPlayer.player_phone ||
                                ''
                                }}</span>
                        </h3>
                    </div>
                    <button type="button" @click="closePlayerMissingModal"
                        class="px-2.5 py-1 rounded-lg bg-slate-800 hover:bg-slate-700 text-xs font-bold text-slate-200">
                        ✕ Cerrar
                    </button>
                </div>

                <div class="p-5 max-h-[70vh] overflow-y-auto space-y-3">
                    <div v-for="cardDetail in selectedPlayerCardsDetail" :key="cardDetail.label + cardDetail.serial"
                        class="rounded-xl border border-white/15 bg-[#0E1525]/90 p-3.5 space-y-2.5">
                        <div class="flex items-center justify-between gap-2">
                            <div class="flex items-center gap-2">
                                <span
                                    class="px-2 py-0.5 rounded bg-indigo-500/20 text-indigo-300 font-mono text-xs font-black">
                                    {{ cardDetail.label }}
                                </span>
                                <span class="font-mono text-xs text-slate-300">{{ cardDetail.serial }}</span>
                            </div>
                            <div class="flex items-center gap-2">
                                <span :class="[
                                    'px-2 py-0.5 rounded font-mono text-xs font-black',
                                    cardDetail.count === 0
                                        ? 'bg-emerald-500/20 text-emerald-300'
                                        : cardDetail.count <= radarThreshold
                                            ? 'bg-amber-500/20 text-amber-300'
                                            : 'bg-slate-800 text-slate-300'
                                ]">
                                    Faltan: {{ cardDetail.count }}
                                </span>
                                <button v-if="cardDetail.balls.length" type="button"
                                    @click="copyCardMissingBalls(cardDetail)"
                                    class="px-2 py-0.5 rounded bg-slate-800 hover:bg-slate-700 border border-white/15 text-[10px] font-bold text-sky-300">
                                    Copiar
                                </button>
                            </div>
                        </div>

                        <div v-if="cardDetail.balls.length" class="flex flex-wrap gap-1.5">
                            <span v-for="b in cardDetail.balls" :key="b.ball"
                                class="px-2.5 py-1 rounded-lg bg-amber-400/15 border border-amber-400/40 text-amber-200 font-mono text-xs font-black">
                                {{ b.label }}
                            </span>
                        </div>
                        <p v-else-if="cardDetail.hasGrid" class="text-xs text-emerald-300 font-semibold">
                            ¡Sin balotas faltantes para este patrón!
                        </p>
                        <p v-else class="text-xs text-slate-400">
                            El payload actual no incluye la grilla del cartón; solo se muestra el conteo ({{
                            cardDetail.count
                            }}).
                        </p>

                        <div v-if="maxBalls === 90 && cardDetail.rows.length"
                            class="pt-2 border-t border-white/10 space-y-1">
                            <p class="text-[10px] font-black uppercase text-slate-400">Desglose por fila (90 balotas)
                            </p>
                            <div v-for="row in cardDetail.rows" :key="row.label"
                                class="flex flex-wrap items-center gap-1.5 text-[11px]">
                                <span class="font-mono font-bold text-indigo-300 w-6">{{ row.label }}:</span>
                                <span v-if="row.balls.length" class="font-mono text-slate-200">
                                    {{ row.balls.join(', ') }}
                                </span>
                                <span v-else class="text-emerald-300 font-semibold">Completa</span>
                            </div>
                        </div>
                    </div>

                    <p v-if="!selectedPlayerCardsDetail.length" class="text-xs text-slate-400 text-center py-4">
                        Este jugador no tiene cartones aprobados registrados en el radar.
                    </p>
                </div>
            </div>
        </div>
    </div>
</template>
