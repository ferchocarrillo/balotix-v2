<script setup>
import { ref, computed, watch, onMounted, onUnmounted } from 'vue';
import { Head, Link, useForm, usePage } from '@inertiajs/vue3';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue';
import BingoRoundPatternSelector from '@/Components/BingoRoundPatternSelector.vue';
import HostScriptEditor2D from '@/Components/HostScriptEditor2D.vue';
import QrcodeVue from 'qrcode.vue';
import { toPng } from 'html-to-image';
import axios from 'axios';
import Swal from 'sweetalert2';

const BOGOTA_TZ = 'America/Bogota';

const props = defineProps({
    admins: {
        type: Array,
        default: () => [],
    },
    initialRoom: {
        type: Object,
        default: null,
    },
    pricingRule: {
        type: Object,
        default: () => ({
            price_per_room: 20000,
            price_per_card: 400,
            price_per_round: 10000,
            min_cards: 50,
            min_rooms: 1,
            min_rounds: 1,
        }),
    },
    wompiPublicKey: {
        type: String,
        default: '',
    },
});

const defaultFlyerConfig = () => ({
    font: 'impact',
    layout: 'centered',
    bg_mode: 'preset',
    color_primary: '#450a0a',
    color_secondary: '#0a0a0a',
    color_accent: '#fbbf24',
    overlay_opacity: 0.55,
    qr_size: 80,
    custom_note: {
        text: '',
        font: 'modern',
        size: 12,
        color: '#fde047',
        bg_badge: true,
        bold: true,
        position: 'bottom',
    },
});

const defaultHostConfig = () => ({
    enabled: true,
    avatar_key: 'classic',
    include_auto_rules: true,
    include_patterns: true,
    voice_rate: 1.02,
    prizes_delivery_script: '',
    schedule_script: '',
    extra_rules: '',
});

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

const availableVoices = ref([]);

const refreshVoices = () => {
    if (typeof window === 'undefined' || !('speechSynthesis' in window)) return;
    try {
        availableVoices.value = window.speechSynthesis.getVoices() || [];
    } catch {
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

const makeEmptyRoundPrize = (roundIndex = 1) => ({
    round: roundIndex,
    type: 'item',
    amount: 0,
    item_text: '',
});

const parseRoundsFromRoom = (room, roundsCount) => {
    let raw = room?.round_prizes;
    if (typeof raw === 'string') {
        try {
            raw = JSON.parse(raw);
        } catch {
            raw = [];
        }
    }

    if (Array.isArray(raw) && raw.length > 0) {
        return raw.map((rp, idx) => ({
            round: idx + 1,
            type: rp.type === 'money' ? 'money' : 'item',
            amount: Number(rp.amount || 0),
            item_text: String(rp.item_text || ''),
        }));
    }

    const fallbackList = [];
    const desc = String(room?.prize_description || '');
    const parts = desc ? desc.split('|').map((s) => s.trim()) : [];

    for (let r = 1; r <= roundsCount; r++) {
        const matchPart = parts.find((p) => new RegExp(`^R?${r}\\s*:`, 'i').test(p));
        const cleanVal = matchPart ? matchPart.replace(/^R?\d+\s*:\s*/i, '').trim() : '';
        fallbackList.push({
            round: r,
            type: 'item',
            amount: 0,
            item_text: cleanVal && cleanVal.toLowerCase() !== 'por definir' ? cleanVal : '',
        });
    }

    return fallbackList;
};

const page = usePage();
const activeConfigTab = ref('general');
const activeFlyerTab = ref('style');
const flyerRef = ref(null);
const isGeneratingAi = ref(false);
const isDownloading = ref(false);
const selectedRoomForFlyer = ref(null);
const createdRoom = ref(null);
const bgImagePreviewUrl = ref(null);
const isHydratingRoom = ref(false);

const activeRoom = computed(
    () => createdRoom.value || selectedRoomForFlyer.value || props.initialRoom || null
);
const canGenerateWhatsappAi = computed(() => Boolean(activeRoom.value?.code));

const safePricingRule = computed(() => ({
    price_per_room: Number(props.pricingRule?.price_per_room ?? 20000),
    price_per_card: Number(props.pricingRule?.price_per_card ?? 400),
    price_per_round: Number(props.pricingRule?.price_per_round ?? 10000),
    min_cards: Number(props.pricingRule?.min_cards ?? 50),
    min_rooms: Number(props.pricingRule?.min_rooms ?? 1),
    min_rounds: Number(props.pricingRule?.min_rounds ?? 1),
}));

const form = useForm({
    _method: '',
    name: '',
    billing_type: 'internal',
    admin_id: '',
    enable_collection_control: true,
    purchased_rooms: 1,
    max_cards_allowed: 200,
    max_rounds_allowed: 3,
    round_prizes: [
        makeEmptyRoundPrize(1),
        makeEmptyRoundPrize(2),
        makeEmptyRoundPrize(3),
    ],
    ball_type: '75',
    winning_patterns: ['line', 'four_corners', 'full_house'],
    draw_mode: 'manual',
    auto_draw_seconds: 5,
    announcer_voice: 'female',
    scheduled_at: '',
    prize_amount: 0,
    prize_description: '',
    card_price: 6000,
    promo_pack_text: '4 CARTONES x $20.000',
    flyer_headline: 'GRAN BINGO DE PREMIOS',
    flyer_whatsapp_copy: '',
    flyer_theme: 'gold_red',
    flyer_bg_image: null,
    flyer_config: defaultFlyerConfig(),
    host_config: defaultHostConfig(),
});

const formatCOP = (val) => new Intl.NumberFormat('es-CO', {
    style: 'currency',
    currency: 'COP',
    maximumFractionDigits: 0,
}).format(val || 0);

const normalizeRoundNumbers = (list) => {
    return list.map((item, idx) => ({
        round: idx + 1,
        type: item.type === 'money' ? 'money' : 'item',
        amount: Number(item.amount || 0),
        item_text: String(item.item_text || ''),
    }));
};

const syncRoundPrizesWithRoundsCount = (roundsCount) => {
    const totalRounds = Math.max(1, Math.min(30, Number(roundsCount) || 1));
    const current = Array.isArray(form.round_prizes) ? [...form.round_prizes] : [];
    const next = [];

    for (let r = 1; r <= totalRounds; r++) {
        const existing = current[r - 1];
        if (existing) {
            next.push({
                round: r,
                type: existing.type === 'money' ? 'money' : 'item',
                amount: Number(existing.amount || 0),
                item_text: String(existing.item_text || ''),
            });
        } else {
            next.push(makeEmptyRoundPrize(r));
        }
    }

    form.round_prizes = next;
};

const addRoundPrize = () => {
    const nextCount = (Number(form.max_rounds_allowed) || form.round_prizes.length || 0) + 1;
    form.max_rounds_allowed = Math.min(30, nextCount);
    syncRoundPrizesWithRoundsCount(form.max_rounds_allowed);
};

const removeRoundPrize = (index) => {
    const current = Array.isArray(form.round_prizes) ? [...form.round_prizes] : [];
    if (current.length <= 1) {
        Swal.fire('Mínimo 1 ronda', 'La sala debe tener al menos una ronda configurada.', 'info');
        return;
    }
    current.splice(index, 1);
    form.round_prizes = normalizeRoundNumbers(current);
    form.max_rounds_allowed = form.round_prizes.length;
};

const totalMoneyFromRounds = computed(() => {
    if (!Array.isArray(form.round_prizes)) return 0;
    return form.round_prizes.reduce((sum, rp) => {
        if (rp.type === 'money') {
            return sum + (Number(rp.amount) || 0);
        }
        return sum;
    }, 0);
});

const formattedRoundPrizes = computed(() => {
    const list = Array.isArray(form.round_prizes) ? form.round_prizes : [];
    return list.map((rp, idx) => {
        const roundNum = idx + 1;
        const isMoney = rp.type === 'money';
        const display = isMoney
            ? ((Number(rp.amount) || 0) > 0 ? formatCOP(Number(rp.amount)) : 'Por definir')
            : (String(rp.item_text || '').trim() || 'Por definir');

        return {
            round: roundNum,
            type: isMoney ? 'money' : 'item',
            display,
        };
    });
});

const hasOnlyItemPrizes = computed(() => {
    const list = formattedRoundPrizes.value;
    return list.length > 0 && list.every((item) => item.type === 'item');
});

const hasOnlyMoneyPrizes = computed(() => {
    const list = formattedRoundPrizes.value;
    return list.length > 0 && list.every((item) => item.type === 'money');
});

const stopHostTestVoice = () => {
    if (typeof window !== 'undefined' && 'speechSynthesis' in window) {
        try {
            window.speechSynthesis.cancel();
        } catch {
            // Ignorar restricciones del navegador
        }
    }
};

const testHostVoice = (customText = '') => {
    if (typeof window === 'undefined' || !('speechSynthesis' in window)) {
        Swal.fire('Sin soporte', 'Este navegador no soporta síntesis de voz.', 'info');
        return;
    }
    const cfg = form.host_config || {};
    const blocks = (typeof customText === 'string' && customText.trim())
        ? [customText.trim()]
        : [
            cfg.prizes_delivery_script?.trim(),
            cfg.schedule_script?.trim(),
            (cfg.extra_rules || cfg.extra_rules_script || '').trim(),
            `Bienvenidos a ${form.name || 'la sala'}, jugamos con ${form.ball_type} balotas.`,
        ].filter(Boolean);

    stopHostTestVoice();
    refreshVoices();
    const profile = pickHostVoiceProfile(cfg.avatar_key || 'classic');

    let idx = 0;
    const speakNext = () => {
        if (idx >= blocks.length) return;
        const utterance = new SpeechSynthesisUtterance(stripHostMarkupForSpeech(blocks[idx]));
        utterance.lang = 'es-CO';
        if (profile.voice) {
            utterance.voice = profile.voice;
        }
        utterance.pitch = profile.pitch;
        utterance.rate = Math.min(1.4, Math.max(0.75, Number(cfg.voice_rate || 1.02) + profile.rateBoost));
        utterance.onend = () => {
            idx += 1;
            speakNext();
        };
        utterance.onerror = () => {
            idx += 1;
            speakNext();
        };
        window.speechSynthesis.speak(utterance);
    };

    speakNext();
};

watch(
    () => form.max_rounds_allowed,
    (newCount) => {
        if (isHydratingRoom.value) return;
        if (newCount === '' || newCount === null || newCount === undefined) return;
        syncRoundPrizesWithRoundsCount(newCount);
    }
);

watch(
    () => form.round_prizes,
    () => {
        if (isHydratingRoom.value) return;
        const moneySum = totalMoneyFromRounds.value;
        form.prize_amount = moneySum;

        const summaryParts = formattedRoundPrizes.value.map((p) => `R${p.round}: ${p.display}`);
        form.prize_description = summaryParts.join(' | ');
    },
    { deep: true }
);

watch(
    () => form.billing_type,
    (newType) => {
        if (isHydratingRoom.value) return;
        if (newType === 'courtesy') {
            form.card_price = 0;
            form.enable_collection_control = true;
            if (!form.promo_pack_text || form.promo_pack_text.includes('$')) {
                form.promo_pack_text = 'CORTESÍA · SIN COSTO';
            }
        } else if (newType === 'paid' && Number(form.card_price) === 0) {
            form.card_price = 6000;
        }
    }
);

const parseScheduledDate = (dateStr) => {
    if (!dateStr) return null;
    const raw = String(dateStr).trim();
    const hasExplicitTz = /(?:Z|[+-]\d{2}:?\d{2})$/i.test(raw);
    const normalized = /^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}$/.test(raw) && !hasExplicitTz
        ? `${raw}:00-05:00`
        : raw;
    const d = new Date(normalized);
    return Number.isNaN(d.getTime()) ? null : d;
};

const toBogotaDatetimeLocal = (dateStr) => {
    const d = parseScheduledDate(dateStr);
    if (!d) return '';
    const parts = new Intl.DateTimeFormat('en-CA', {
        timeZone: BOGOTA_TZ,
        year: 'numeric',
        month: '2-digit',
        day: '2-digit',
        hour: '2-digit',
        minute: '2-digit',
        hour12: false,
    }).formatToParts(d);

    const map = Object.fromEntries(parts.map((p) => [p.type, p.value]));
    return `${map.year}-${map.month}-${map.day}T${map.hour}:${map.minute}`;
};

const hydrateFromRoom = (room) => {
    if (!room) return;
    isHydratingRoom.value = true;

    try {
        createdRoom.value = room;
        selectedRoomForFlyer.value = room;

        if (room.name) form.name = room.name;
        if (room.billing_type) form.billing_type = room.billing_type;
        if (room.admin_id) form.admin_id = room.admin_id;
        if (room.enable_collection_control !== undefined) {
            form.enable_collection_control = Boolean(room.enable_collection_control);
        }
        if (room.purchased_rooms) form.purchased_rooms = Number(room.purchased_rooms);
        if (room.max_cards_allowed) form.max_cards_allowed = Number(room.max_cards_allowed);
        if (room.ball_type) form.ball_type = String(room.ball_type);
        if (room.draw_mode) form.draw_mode = room.draw_mode;
        if (room.auto_draw_seconds !== undefined && room.auto_draw_seconds !== null) {
            form.auto_draw_seconds = Number(room.auto_draw_seconds);
        }
        if (room.announcer_voice) form.announcer_voice = room.announcer_voice;
        if (Array.isArray(room.winning_patterns) && room.winning_patterns.length > 0) {
            form.winning_patterns = [...room.winning_patterns];
        }

        if (room.scheduled_at !== undefined && room.scheduled_at !== null) {
            form.scheduled_at = toBogotaDatetimeLocal(room.scheduled_at);
        }

        const parsedRounds = parseRoundsFromRoom(
            room,
            Number(
                room.max_rounds_allowed ||
                (Array.isArray(room.round_prizes) && room.round_prizes.length) ||
                form.max_rounds_allowed ||
                1
            )
        );
        form.max_rounds_allowed = parsedRounds.length;
        form.round_prizes = parsedRounds;

        if (room.prize_description) {
            form.prize_description = room.prize_description;
        }
        if (room.prize_amount !== undefined && room.prize_amount !== null) {
            form.prize_amount = Number(room.prize_amount);
        }
        if (room.card_price !== undefined && room.card_price !== null) {
            form.card_price = Number(room.card_price);
        }
        if (room.promo_pack_text) form.promo_pack_text = room.promo_pack_text;
        if (room.flyer_headline) form.flyer_headline = room.flyer_headline;
        if (room.flyer_whatsapp_copy) form.flyer_whatsapp_copy = room.flyer_whatsapp_copy;
        form.flyer_theme = room.flyer_theme || 'gold_red';

        const defaults = defaultFlyerConfig();
        form.flyer_config = {
            ...defaults,
            ...(room.flyer_config || {}),
            bg_mode: room.flyer_bg_path
                ? 'image'
                : (room.flyer_config?.bg_mode || defaults.bg_mode),
            custom_note: {
                ...defaults.custom_note,
                ...(room.flyer_config?.custom_note || {}),
            },
        };

        const hostDefaults = defaultHostConfig();
        let rawHost = room.host_config;
        if (typeof rawHost === 'string') {
            try {
                rawHost = JSON.parse(rawHost);
            } catch {
                rawHost = {};
            }
        }
        const mergedHost = {
            ...hostDefaults,
            ...(rawHost && typeof rawHost === 'object' ? rawHost : {}),
        };
        mergedHost.extra_rules = mergedHost.extra_rules || mergedHost.extra_rules_script || '';
        form.host_config = mergedHost;

        if (room.flyer_bg_path) {
            bgImagePreviewUrl.value = `/storage/${room.flyer_bg_path}`;
        }

        activeConfigTab.value = 'flyer';
    } finally {
        setTimeout(() => {
            isHydratingRoom.value = false;
        }, 0);
    }
};

watch(
    () => page.props.createdRoom || page.props.room || null,
    (room) => {
        if (room && room.code) {
            hydrateFromRoom(room);
        }
    },
    { immediate: false }
);

onMounted(() => {
    refreshVoices();
    if (
        typeof window !== 'undefined' &&
        'speechSynthesis' in window &&
        typeof window.speechSynthesis.addEventListener === 'function'
    ) {
        window.speechSynthesis.addEventListener('voiceschanged', refreshVoices);
    }

    if (!document.getElementById('balotix-flyer-fonts')) {
        const link = document.createElement('link');
        link.id = 'balotix-flyer-fonts';
        link.rel = 'stylesheet';
        link.href = 'https://fonts.googleapis.com/css2?family=Bebas+Neue&family=Cinzel:wght@700;900&family=Limelight&family=Montserrat:wght@600;800;900&family=Mountains+of+Christmas:wght@700&family=Outfit:wght@500;700;900&family=Righteous&display=swap';
        document.head.appendChild(link);
    }

    syncRoundPrizesWithRoundsCount(form.max_rounds_allowed);

    const incomingRoom = props.initialRoom || page.props.createdRoom || page.props.room || null;
    if (incomingRoom) {
        hydrateFromRoom(incomingRoom);
    }
});

onUnmounted(() => {
    stopHostTestVoice();
    if (
        typeof window !== 'undefined' &&
        'speechSynthesis' in window &&
        typeof window.speechSynthesis.removeEventListener === 'function'
    ) {
        window.speechSynthesis.removeEventListener('voiceschanged', refreshVoices);
    }
});

const calculatedOrderTotal = computed(() => {
    if (form.billing_type !== 'paid') return 0;
    const roomsCost = (Number(form.purchased_rooms) || 1) * safePricingRule.value.price_per_room;
    const cardsCost = (Number(form.max_cards_allowed) || 0) * safePricingRule.value.price_per_card;
    const roundsCost = (Number(form.max_rounds_allowed) || 1) * safePricingRule.value.price_per_round;
    return roomsCost + cardsCost + roundsCost;
});

const billingSummaryLabel = computed(() => {
    if (form.billing_type === 'courtesy') return 'Bingo Cortesía · Sin cobro por cartón';
    if (form.billing_type === 'internal') return 'Autoconsumo ilimitado';
    return 'Orden comercial a la medida';
});

const submitButtonLabel = computed(() => {
    if (form.processing) return 'Guardando Sala...';
    if (activeRoom.value?.id) return 'Guardar Cambios de Sala';
    if (form.billing_type === 'courtesy') return 'Crear Sala Cortesía';
    if (form.billing_type === 'internal') return 'Crear Sala Ilimitada';
    return `Crear Orden (${formatCOP(calculatedOrderTotal.value)})`;
});

const flyerFonts = {
    impact: {
        label: 'Impacto Casino (Bebas + Montserrat)',
        titleFamily: "'Bebas Neue', sans-serif",
        bodyFamily: "'Montserrat', sans-serif",
        titleTracking: '0.05em',
        titleShadow: '0 4px 12px rgba(0,0,0,0.75)',
    },
    broadway: {
        label: 'Marquesina Broadway (Limelight)',
        titleFamily: "'Limelight', cursive",
        bodyFamily: "'Montserrat', sans-serif",
        titleTracking: '0.06em',
        titleShadow: '0 0 12px rgba(251, 191, 36, 0.85), 0 4px 10px rgba(0,0,0,0.9)',
    },
    christmas: {
        label: 'Anuncio Navideño (Mountains of Christmas)',
        titleFamily: "'Mountains of Christmas', cursive",
        bodyFamily: "'Outfit', sans-serif",
        titleTracking: '0.03em',
        titleShadow: '0 0 14px rgba(239, 68, 68, 0.7), 0 4px 10px rgba(0,0,0,0.9)',
    },
    gala: {
        label: 'Gala VIP (Cinzel Serif)',
        titleFamily: "'Cinzel', serif",
        bodyFamily: "'Outfit', sans-serif",
        titleTracking: '0.02em',
        titleShadow: '0 4px 12px rgba(0,0,0,0.75)',
    },
    modern: {
        label: 'Moderno Limpio (Outfit)',
        titleFamily: "'Outfit', sans-serif",
        bodyFamily: "'Outfit', sans-serif",
        titleTracking: '-0.02em',
        titleShadow: '0 4px 12px rgba(0,0,0,0.75)',
    },
    arcade: {
        label: 'Festivo / Popular (Righteous)',
        titleFamily: "'Righteous', cursive",
        bodyFamily: "'Montserrat', sans-serif",
        titleTracking: '0.01em',
        titleShadow: '0 4px 12px rgba(0,0,0,0.75)',
    },
};

const flyerLayouts = {
    centered: 'Clásico Centrado',
    split_bottom: 'Premio Protagonista + Pie Dividido',
    poster_top_qr: 'QR Superior + Premio Gigante Abajo',
};

const flyerThemes = {
    gold_red: {
        label: 'Gala Dorado & Rojo',
        bgStyle: 'background: linear-gradient(135deg, #450a0a 0%, #7f1d1d 50%, #0a0a0a 100%); border-color: #fbbf24;',
        badgeStyle: 'background-color: #fbbf24; color: #450a0a;',
        accentStyle: 'color: #fcd34d;',
    },
    neon_casino: {
        label: 'Neón Casino Nocturno',
        bgStyle: 'background: linear-gradient(135deg, #1e1b4b 0%, #581c87 50%, #020617 100%); border-color: #e879f9;',
        badgeStyle: 'background-color: #e879f9; color: #1e1b4b;',
        accentStyle: 'color: #67e8f9;',
    },
    emerald_vip: {
        label: 'Esmeralda Millonario',
        bgStyle: 'background: linear-gradient(135deg, #022c22 0%, #115e59 50%, #0a0a0a 100%); border-color: #6ee7b7;',
        badgeStyle: 'background-color: #6ee7b7; color: #022c22;',
        accentStyle: 'color: #fcd34d;',
    },
    royal_blue: {
        label: 'Azul Real & Oro',
        bgStyle: 'background: linear-gradient(135deg, #0f172a 0%, #1d4ed8 55%, #090d16 100%); border-color: #facc15;',
        badgeStyle: 'background-color: #facc15; color: #0f172a;',
        accentStyle: 'color: #fde047;',
    },
};

const activeFont = computed(() => flyerFonts[form.flyer_config.font] || flyerFonts.impact);
const activeTheme = computed(() => flyerThemes[form.flyer_theme] || flyerThemes.gold_red);

const handleBgImageUpload = (e) => {
    const file = e.target.files[0];
    if (!file) return;
    form.flyer_bg_image = file;
    form.flyer_config.bg_mode = 'image';
    bgImagePreviewUrl.value = URL.createObjectURL(file);
};

const computedFlyerCanvasStyle = computed(() => {
    const cfg = form.flyer_config;
    const fontStyle = `font-family: ${activeFont.value.bodyFamily};`;

    if (cfg.bg_mode === 'image') {
        const imgUrl = bgImagePreviewUrl.value
            || (activeRoom.value?.flyer_bg_path ? `/storage/${activeRoom.value.flyer_bg_path}` : null);

        if (imgUrl) {
            return `background-image: linear-gradient(rgba(0,0,0,${cfg.overlay_opacity}), rgba(0,0,0,${cfg.overlay_opacity})), url('${imgUrl}'); background-size: cover; background-position: center; border-color: ${cfg.color_accent}; ${fontStyle}`;
        }
    }

    if (cfg.bg_mode === 'custom_gradient') {
        return `background: linear-gradient(135deg, ${cfg.color_primary} 0%, ${cfg.color_secondary} 100%); border-color: ${cfg.color_accent}; ${fontStyle}`;
    }

    return `${activeTheme.value.bgStyle} ${fontStyle}`;
});

const computedBadgeStyle = computed(() => {
    if (form.flyer_config.bg_mode !== 'preset') {
        return `background-color: ${form.flyer_config.color_accent}; color: #090d16;`;
    }
    return activeTheme.value.badgeStyle;
});

const computedAccentStyle = computed(() => {
    if (form.flyer_config.bg_mode !== 'preset') {
        return `color: ${form.flyer_config.color_accent};`;
    }
    return activeTheme.value.accentStyle;
});

const customNoteStyle = computed(() => {
    const note = form.flyer_config.custom_note || {};
    const fontObj = flyerFonts[note.font] || flyerFonts.modern;
    return {
        fontFamily: fontObj.bodyFamily,
        fontSize: `${note.size || 12}px`,
        color: note.color || '#fde047',
        fontWeight: note.bold ? '800' : '500',
        backgroundColor: note.bg_badge ? 'rgba(0, 0, 0, 0.68)' : 'transparent',
        border: note.bg_badge ? '1px solid rgba(255, 255, 255, 0.22)' : 'none',
    };
});

const formatDateShort = (dateStr) => {
    const d = parseScheduledDate(dateStr);
    if (!d) return '';
    return d.toLocaleDateString('es-CO', {
        timeZone: BOGOTA_TZ,
        day: 'numeric',
        month: 'long',
        hour: '2-digit',
        minute: '2-digit',
    }).toUpperCase();
};

const previewData = computed(() => {
    const r = activeRoom.value;
    const isCourtesy = form.billing_type === 'courtesy' || r?.billing_type === 'courtesy';
    const effectiveCardPrice = isCourtesy ? 0 : (form.card_price ?? r?.card_price ?? 0);
    const defaultPromo = isCourtesy
        ? 'CORTESÍA · SIN COSTO'
        : `CARTÓN A ${formatCOP(effectiveCardPrice)}`;

    const roundItems = formattedRoundPrizes.value;
    const isSingleRound = roundItems.length === 1;
    const singlePrize = isSingleRound ? roundItems[0].display : '';

    let prizeBoxTitle = `Premios (${roundItems.length} ${roundItems.length === 1 ? 'Ronda' : 'Rondas'})`;
    if (isSingleRound) {
        prizeBoxTitle = 'Premio de la Ronda';
    } else if (hasOnlyItemPrizes.value) {
        prizeBoxTitle = `Premios por Ronda en Especie (${roundItems.length} Rondas)`;
    } else if (hasOnlyMoneyPrizes.value) {
        prizeBoxTitle = `Plan de Premios por Ronda (${roundItems.length} Rondas)`;
    }

    const code = r?.code || 'POR-CREAR';
    const joinUrl = r?.public_join_url || `${window.location.origin}/sala/${code}`;

    return {
        headline: form.flyer_headline || r?.flyer_headline || (form.name || r?.name ? (form.name || r.name).toUpperCase() : 'GRAN BINGO DE PREMIOS'),
        dateLabel: (form.scheduled_at || r?.scheduled_at)
            ? formatDateShort(form.scheduled_at || r.scheduled_at)
            : 'FECHA POR CONFIRMAR',
        prizeBoxTitle,
        isSingleRound,
        singlePrize,
        roundItems,
        promo: form.promo_pack_text || r?.promo_pack_text || defaultPromo,
        code,
        joinUrl,
        whatsappCopy: form.flyer_whatsapp_copy || r?.flyer_whatsapp_copy || '',
    };
});

const tabOrder = ['general', 'prizes', 'rules', 'host', 'flyer'];
const goPrevTab = () => {
    const idx = tabOrder.indexOf(activeConfigTab.value);
    if (idx > 0) activeConfigTab.value = tabOrder[idx - 1];
};
const goNextTab = () => {
    const idx = tabOrder.indexOf(activeConfigTab.value);
    if (idx < tabOrder.length - 1) activeConfigTab.value = tabOrder[idx + 1];
};

const generateWithAi = async () => {
    const room = activeRoom.value;
    if (!room?.code) {
        Swal.fire(
            'Crea la sala primero',
            'Genera el mensaje de WhatsApp con IA después de crear la sala para incluir su código real.',
            'info'
        );
        return;
    }

    isGeneratingAi.value = true;
    try {
        const { data } = await axios.post(route('superadmin.bingo-rooms.generate-flyer'), {
            room_id: room.id || null,
            code: room.code,
            join_url: room.public_join_url || `${window.location.origin}/sala/${room.code}`,
            name: form.name || room.name,
            scheduled_at: form.scheduled_at || room.scheduled_at,
            prize_amount: form.prize_amount ?? room.prize_amount,
            round_prizes: form.round_prizes,
            prize_description: form.prize_description,
            promo_pack_text: form.promo_pack_text || room.promo_pack_text,
        });

        if (data.headline) {
            form.flyer_headline = data.headline;
        }
        form.flyer_whatsapp_copy = data.whatsapp_copy || '';
        if (createdRoom.value) {
            createdRoom.value = {
                ...createdRoom.value,
                flyer_whatsapp_copy: form.flyer_whatsapp_copy,
            };
        }

        Swal.fire({
            toast: true,
            position: 'top-end',
            icon: 'success',
            title: `Mensaje generado para sala ${room.code}`,
            showConfirmButton: false,
            timer: 2500,
        });
    } catch {
        Swal.fire('Error', 'No se pudo conectar con Gemini en este momento.', 'error');
    } finally {
        isGeneratingAi.value = false;
    }
};

const downloadFlyerPng = async () => {
    if (!flyerRef.value) return;
    isDownloading.value = true;
    try {
        const dataUrl = await toPng(flyerRef.value, { pixelRatio: 2, cacheBust: true });
        const link = document.createElement('a');
        link.download = `flyer-${previewData.value.code}.png`;
        link.href = dataUrl;
        link.click();
    } catch {
        Swal.fire('Error', 'No se pudo exportar la imagen del flyer.', 'error');
    } finally {
        isDownloading.value = false;
    }
};

const copyWhatsappText = () => {
    const textToCopy = form.flyer_whatsapp_copy || previewData.value.whatsappCopy;
    if (!textToCopy) {
        Swal.fire({
            toast: true,
            position: 'top-end',
            icon: 'info',
            title: canGenerateWhatsappAi.value
                ? 'Usa "Generar WhatsApp con IA" para crear el mensaje'
                : 'Primero crea la sala para habilitar el generador de WhatsApp con IA',
            showConfirmButton: false,
            timer: 2800,
        });
        return;
    }
    navigator.clipboard.writeText(textToCopy);
    Swal.fire({
        toast: true,
        position: 'top-end',
        icon: 'success',
        title: 'Texto copiado para WhatsApp',
        showConfirmButton: false,
        timer: 2000,
    });
};

const fieldTabMap = {
    name: { tab: 'general', label: 'Nombre del Evento / Sala (1. General)' },
    admin_id: { tab: 'general', label: 'Administrador / Crupier Asignado (1. General)' },
    purchased_rooms: { tab: 'general', label: 'Cantidad de Salas (1. General)' },
    max_cards_allowed: { tab: 'general', label: 'Tope de Cartones (1. General)' },
    max_rounds_allowed: { tab: 'general', label: 'Cantidad de Rondas (1. General / 3. Rondas y Voz)' },
    scheduled_at: { tab: 'general', label: 'Fecha y Hora del Sorteo (1. General)' },
    prize_amount: { tab: 'prizes', label: 'Premios por Ronda (2. Premios)' },
    round_prizes: { tab: 'prizes', label: 'Premios por Ronda (2. Premios)' },
    card_price: { tab: 'prizes', label: 'Valor Cartón Individual (2. Premios)' },
    promo_pack_text: { tab: 'prizes', label: 'Texto Oferta / Combo (2. Premios)' },
    flyer_headline: { tab: 'prizes', label: 'Titular Principal del Flyer (2. Premios)' },
    prize_description: { tab: 'prizes', label: 'Descripción de Premios (2. Premios)' },
    ball_type: { tab: 'rules', label: 'Balotera (3. Rondas y Voz)' },
    winning_patterns: { tab: 'rules', label: 'Figuras de las Rondas (3. Rondas y Voz)' },
    draw_mode: { tab: 'rules', label: 'Modo de Extracción (3. Rondas y Voz)' },
    auto_draw_seconds: { tab: 'rules', label: 'Segundos Auto-Tómbola (3. Rondas y Voz)' },
    host_config: { tab: 'host', label: 'Libretos del Anfitrión 2D (4. Anfitrión 2D)' },
    flyer_bg_image: { tab: 'flyer', label: 'Imagen de Fondo del Flyer (5. Flyer & QR)' },
};

const hasGeneralErrors = computed(() =>
    Boolean(form.errors.name || form.errors.admin_id || form.errors.purchased_rooms || form.errors.max_cards_allowed || form.errors.scheduled_at)
);
const hasPrizesErrors = computed(() =>
    Boolean(form.errors.prize_amount || form.errors.round_prizes || form.errors.card_price || form.errors.promo_pack_text || form.errors.flyer_headline || form.errors.prize_description)
);
const hasRulesErrors = computed(() =>
    Boolean(form.errors.max_rounds_allowed || form.errors.ball_type || form.errors.winning_patterns || form.errors.draw_mode || form.errors.auto_draw_seconds)
);
const hasHostErrors = computed(() =>
    Boolean(form.errors.host_config)
);
const hasFlyerErrors = computed(() =>
    Boolean(form.errors.flyer_bg_image || form.errors.flyer_theme)
);

const validateClientFields = () => {
    const missing = [];

    if (!String(form.name || '').trim()) {
        missing.push({ tab: 'general', text: 'Nombre del Evento / Sala (Pestaña 1. General)' });
    }

    if (form.billing_type === 'paid' || form.billing_type === 'courtesy') {
        if (!form.admin_id) {
            missing.push({ tab: 'general', text: 'Administrador / Crupier Asignado (Pestaña 1. General)' });
        }
    }

    if (form.billing_type === 'paid') {
        if ((Number(form.purchased_rooms) || 0) < safePricingRule.value.min_rooms) {
            missing.push({ tab: 'general', text: `Cantidad de Salas (mínimo ${safePricingRule.value.min_rooms} en Pestaña 1. General)` });
        }
        if ((Number(form.max_cards_allowed) || 0) < safePricingRule.value.min_cards) {
            missing.push({ tab: 'general', text: `Tope de Cartones (mínimo ${safePricingRule.value.min_cards} en Pestaña 1. General)` });
        }
    }

    if ((Number(form.max_rounds_allowed) || 0) < 1) {
        missing.push({ tab: 'rules', text: 'Cantidad de Rondas del Evento (mínimo 1 en Pestaña 3. Rondas y Voz)' });
    }

    const roundsList = Array.isArray(form.round_prizes) ? form.round_prizes : [];
    const hasInvalidRoundPrize = roundsList.some((rp) => {
        if (rp.type === 'money') {
            return (Number(rp.amount) || 0) <= 0;
        }
        return !String(rp.item_text || '').trim();
    });

    if (hasInvalidRoundPrize) {
        missing.push({
            tab: 'prizes',
            text: 'Completa el premio (en especie o dinero) de cada ronda activa (Pestaña 2. Premios)',
        });
    }

    if (!Array.isArray(form.winning_patterns) || form.winning_patterns.length === 0) {
        missing.push({ tab: 'rules', text: 'Al menos 1 figura ganadora (Pestaña 3. Rondas y Voz)' });
    }

    return missing;
};

const submitRoom = () => {
    stopHostTestVoice();

    if (form.billing_type === 'courtesy') {
        form.card_price = 0;
    }
    form.max_rounds_allowed = form.round_prizes.length;
    form.prize_amount = totalMoneyFromRounds.value;

    const missing = validateClientFields();
    if (missing.length > 0) {
        activeConfigTab.value = missing[0].tab;
        const listHtml = missing
            .map((m) => `<li class="mb-1">• ${m.text}</li>`)
            .join('');

        Swal.fire({
            title: 'Faltan datos obligatorios',
            html: `<div class="text-left text-sm text-slate-700"><p class="mb-2">Completa los siguientes campos antes de guardar la sala:</p><ul class="font-semibold text-rose-700">${listHtml}</ul></div>`,
            icon: 'warning',
            confirmButtonText: 'Ir a completar',
            confirmButtonColor: '#2563eb',
        });
        return;
    }

    const existingId = activeRoom.value?.id;
    let targetUrl = route('superadmin.bingo-rooms.store');
    form._method = '';

    if (existingId) {
        try {
            targetUrl = route('superadmin.bingo-rooms.update', existingId);
            form._method = 'PUT';
        } catch {
            Swal.fire(
                'Ruta de actualización pendiente',
                'Registra la ruta PUT superadmin.bingo-rooms.update en routes/web.php para guardar cambios sobre una sala existente.',
                'warning'
            );
            return;
        }
    }

    form.post(targetUrl, {
        preserveScroll: true,
        forceFormData: true,
        onSuccess: (visitPage) => {
            const room =
                visitPage?.props?.createdRoom ||
                visitPage?.props?.room ||
                page.props?.createdRoom ||
                page.props?.room ||
                null;
            if (room && room.code) {
                hydrateFromRoom(room);
            }
            Swal.fire({
                toast: true,
                position: 'top-end',
                icon: 'success',
                title: existingId ? 'Sala y flyer guardados' : 'Sala creada correctamente',
                showConfirmButton: false,
                timer: 2200,
            });
        },
        onError: (errors) => {
            const errorKeys = Object.keys(errors || {});
            if (errorKeys.length > 0) {
                const firstKey = errorKeys[0];
                if (fieldTabMap[firstKey]?.tab) {
                    activeConfigTab.value = fieldTabMap[firstKey].tab;
                }
                const detailHtml = errorKeys
                    .map((k) => `<li class="mb-1">• <strong>${fieldTabMap[k]?.label || k}:</strong> ${errors[k]}</li>`)
                    .join('');

                Swal.fire({
                    title: 'Revisa los datos de la sala',
                    html: `<div class="text-left text-sm text-slate-700"><ul class="text-rose-700">${detailHtml}</ul></div>`,
                    icon: 'warning',
                    confirmButtonText: 'Corregir',
                    confirmButtonColor: '#2563eb',
                });
            } else {
                Swal.fire('Error', 'No se pudo guardar la sala. Verifica los campos del formulario.', 'error');
            }
        },
    });
};
</script>

<template>

    <Head title="Configurar Sala & Flyer - Super Admin" />

    <AuthenticatedLayout>
        <template #header>
            <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-2">
                <div>
                    <h2 class="font-bold text-xl text-white leading-tight">
                        Configurador de Salas & Estudio de Flyers
                    </h2>
                    <p class="text-xs text-slate-400 mt-0.5">
                        Crea salas y diseña flyers promocionales sin mezclar el listado de salas
                    </p>
                </div>
                <div class="flex items-center gap-2 self-start sm:self-auto">
                    <Link :href="route('superadmin.bingo-rooms.index')"
                        class="text-xs font-semibold px-3.5 py-1.5 rounded-full bg-slate-800 hover:bg-slate-700 text-slate-200 border border-white/85 shadow-[0_0_14px_rgba(255,255,255,0.45)] transition">
                        📋 Ver Salas Creadas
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
                class="rounded-2xl border-2 border-white/95 bg-[#0B0F19]/90 backdrop-blur-md p-5 shadow-[0_0_28px_rgba(255,255,255,0.65),inset_0_0_14px_rgba(255,255,255,0.22)] lg:h-[750px] flex flex-col justify-between">
                <div class="flex-1 flex flex-col min-h-0">
                    <div
                        class="flex flex-col lg:flex-row lg:items-center lg:justify-between gap-3 pb-3.5 border-b border-white/25 shrink-0">
                        <div>
                            <h3 class="text-base font-bold text-white">
                                {{ activeRoom?.id ? 'Editar Sala & Flyer' : 'Configurar Nueva Sala & Flyer' }}
                            </h3>
                            <p class="text-[11px] text-slate-400">
                                {{ billingSummaryLabel }} • {{ form.ball_type }} balotas • {{ form.round_prizes.length
                                }}
                                ronda(s) • Voz: {{
                                    form.announcer_voice === 'male' ? 'Hombre' : 'Mujer' }}
                                <span v-if="activeRoom?.code" class="text-emerald-300 font-mono font-bold"> • Sala: {{
                                    activeRoom.code }}</span>
                            </p>
                        </div>

                        <div
                            class="inline-flex flex-wrap rounded-xl bg-[#0E1525] p-1 border border-white/75 shadow-[0_0_14px_rgba(255,255,255,0.35)] self-start">
                            <button type="button" @click="activeConfigTab = 'general'"
                                :class="activeConfigTab === 'general' ? 'bg-blue-600 text-white shadow' : 'text-slate-400 hover:text-white'"
                                class="px-3 py-1.5 rounded-lg text-xs font-semibold transition flex items-center gap-1.5">
                                <span>1. General</span>
                                <span v-if="hasGeneralErrors" class="w-1.5 h-1.5 rounded-full bg-rose-400"></span>
                            </button>
                            <button type="button" @click="activeConfigTab = 'prizes'"
                                :class="activeConfigTab === 'prizes' ? 'bg-blue-600 text-white shadow' : 'text-slate-400 hover:text-white'"
                                class="px-3 py-1.5 rounded-lg text-xs font-semibold transition flex items-center gap-1.5">
                                <span>2. Premios ({{ form.round_prizes.length }})</span>
                                <span v-if="hasPrizesErrors" class="w-1.5 h-1.5 rounded-full bg-rose-400"></span>
                            </button>
                            <button type="button" @click="activeConfigTab = 'rules'"
                                :class="activeConfigTab === 'rules' ? 'bg-blue-600 text-white shadow' : 'text-slate-400 hover:text-white'"
                                class="px-3 py-1.5 rounded-lg text-xs font-semibold transition flex items-center gap-1.5">
                                <span>3. Rondas y Voz</span>
                                <span v-if="hasRulesErrors" class="w-1.5 h-1.5 rounded-full bg-rose-400"></span>
                            </button>
                            <button type="button" @click="activeConfigTab = 'host'"
                                :class="activeConfigTab === 'host' ? 'bg-sky-600 text-white shadow' : 'text-slate-400 hover:text-white'"
                                class="px-3 py-1.5 rounded-lg text-xs font-semibold transition flex items-center gap-1.5">
                                <span>4. Anfitrión 2D</span>
                                <span v-if="hasHostErrors" class="w-1.5 h-1.5 rounded-full bg-rose-400"></span>
                            </button>
                            <button type="button" @click="activeConfigTab = 'flyer'"
                                :class="activeConfigTab === 'flyer' ? 'bg-indigo-600 text-white shadow' : 'text-slate-400 hover:text-white'"
                                class="px-3 py-1.5 rounded-lg text-xs font-semibold transition flex items-center gap-1.5">
                                <span>5. Flyer & QR</span>
                                <span v-if="hasFlyerErrors" class="w-1.5 h-1.5 rounded-full bg-rose-400"></span>
                            </button>
                        </div>
                    </div>

                    <form id="create-room-form" novalidate @submit.prevent="submitRoom"
                        class="mt-1 flex-1 lg:h-[470px] overflow-y-auto pr-4">
                        <!-- PESTAÑA 1: GENERAL -->
                        <!-- PESTAÑA 1: GENERAL -->
                        <div v-show="activeConfigTab === 'general'" class="space-y-3.5 pt-1">
                            <div class="grid grid-cols-1 md:grid-cols-3 gap-3">
                                <label :class="[
                                    'cursor-pointer rounded-xl border-2 p-3 h-[108px] transition flex flex-col justify-between',
                                    form.billing_type === 'internal'
                                        ? 'border-white bg-emerald-500/15 shadow-[0_0_22px_rgba(255,255,255,0.55),inset_0_0_10px_rgba(255,255,255,0.18)]'
                                        : 'border-white/80 bg-[#0E1525]/80 hover:border-white shadow-[0_0_16px_rgba(255,255,255,0.4)]'
                                ]">
                                    <input type="radio" v-model="form.billing_type" value="internal" class="sr-only" />
                                    <div class="flex items-center justify-between gap-1">
                                        <span class="font-bold text-xs sm:text-sm text-white">Autoconsumo
                                            (Propia)</span>
                                        <span
                                            class="text-[10px] font-bold px-2 py-0.5 rounded bg-emerald-500/20 text-emerald-300 border border-emerald-500/30 shrink-0">
                                            SIN LÍMITE
                                        </span>
                                    </div>
                                    <p class="text-[11px] text-slate-400 mt-1.5 leading-snug line-clamp-2">
                                        Sin cobro por pasarela. Cartones, rondas y jugadores ilimitados para eventos
                                        propios.
                                    </p>
                                </label>

                                <label :class="[
                                    'cursor-pointer rounded-xl border-2 p-3 h-[108px] transition flex flex-col justify-between',
                                    form.billing_type === 'paid'
                                        ? 'border-white bg-blue-500/15 shadow-[0_0_22px_rgba(255,255,255,0.55),inset_0_0_10px_rgba(255,255,255,0.18)]'
                                        : 'border-white/80 bg-[#0E1525]/80 hover:border-white shadow-[0_0_16px_rgba(255,255,255,0.4)]'
                                ]">
                                    <input type="radio" v-model="form.billing_type" value="paid" class="sr-only" />
                                    <div class="flex items-center justify-between gap-1">
                                        <span class="font-bold text-xs sm:text-sm text-white">Comercial
                                            (Organizador)</span>
                                        <span
                                            class="text-[10px] font-bold px-2 py-0.5 rounded bg-blue-500/20 text-blue-300 border border-blue-500/30 shrink-0">
                                            A LA MEDIDA
                                        </span>
                                    </div>
                                    <p class="text-[11px] text-slate-400 mt-1.5 leading-snug line-clamp-2">
                                        Asignada a un Organizador según cantidad de salas, cartones y rondas requeridas.
                                    </p>
                                </label>

                                <label :class="[
                                    'cursor-pointer rounded-xl border-2 p-3 h-[108px] transition flex flex-col justify-between',
                                    form.billing_type === 'courtesy'
                                        ? 'border-white bg-amber-500/15 shadow-[0_0_22px_rgba(255,255,255,0.55),inset_0_0_10px_rgba(255,255,255,0.18)]'
                                        : 'border-white/80 bg-[#0E1525]/80 hover:border-white shadow-[0_0_16px_rgba(255,255,255,0.4)]'
                                ]">
                                    <input type="radio" v-model="form.billing_type" value="courtesy" class="sr-only" />
                                    <div class="flex items-center justify-between gap-1">
                                        <span class="font-bold text-xs sm:text-sm text-white">Bingo Cortesía</span>
                                        <span
                                            class="text-[10px] font-bold px-2 py-0.5 rounded bg-amber-500/20 text-amber-300 border border-amber-500/30 shrink-0">
                                            SIN COBRO
                                        </span>
                                    </div>
                                    <p class="text-[11px] text-slate-400 mt-1.5 leading-snug line-clamp-2">
                                        Cartones sin costo. Registro rápido vía QR y operado por un Admin crupier
                                        asignado.
                                    </p>
                                </label>
                            </div>

                            <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                                <div>
                                    <label class="block text-xs font-semibold text-slate-300">Nombre del Evento / Sala
                                        *</label>
                                    <input v-model="form.name" type="text" placeholder="Nombre de tu evento o sala"
                                        class="mt-1 block w-full rounded-xl border border-white/75 shadow-[0_0_12px_rgba(255,255,255,0.3)] bg-[#0E1525] text-white placeholder-slate-500 focus:border-white focus:ring-white/40 text-sm" />
                                    <p v-if="form.errors.name" class="text-xs text-rose-400 mt-1">{{ form.errors.name }}
                                    </p>
                                </div>

                                <div>
                                    <label class="block text-xs font-semibold text-slate-300">Fecha y Hora del
                                        Sorteo</label>
                                    <input v-model="form.scheduled_at" type="datetime-local"
                                        class="mt-1 block w-full rounded-xl border border-white/75 shadow-[0_0_12px_rgba(255,255,255,0.3)] bg-[#0E1525] text-white focus:border-white focus:ring-white/40 text-sm" />
                                    <p v-if="form.errors.scheduled_at" class="text-xs text-rose-400 mt-1">{{
                                        form.errors.scheduled_at }}</p>
                                </div>
                            </div>

                            <div v-if="form.billing_type === 'paid'"
                                class="space-y-3 p-3.5 rounded-xl border-2 border-white/85 shadow-[0_0_20px_rgba(255,255,255,0.45)] bg-blue-950/20">
                                <div class="grid grid-cols-1 md:grid-cols-4 gap-3 items-end">
                                    <div class="md:col-span-2">
                                        <label class="block text-xs font-semibold text-slate-300">Organizador Cliente
                                            *</label>
                                        <select v-model="form.admin_id"
                                            class="mt-1 block w-full rounded-xl border border-white/75 shadow-[0_0_12px_rgba(255,255,255,0.3)] bg-[#0E1525] text-white focus:border-white focus:ring-white/40 text-sm">
                                            <option value="">Selecciona un organizador...</option>
                                            <option v-for="admin in admins" :key="admin.id" :value="admin.id">
                                                {{ admin.name }} ({{ admin.email }})
                                            </option>
                                        </select>
                                        <p v-if="form.errors.admin_id" class="text-xs text-rose-400 mt-1">{{
                                            form.errors.admin_id }}</p>
                                    </div>

                                    <div>
                                        <label class="block text-[11px] font-semibold text-slate-300">Cantidad de
                                            Salas</label>
                                        <input v-model.number="form.purchased_rooms" type="number"
                                            :min="safePricingRule.min_rooms"
                                            class="mt-1 block w-full rounded-xl border border-white/75 shadow-[0_0_12px_rgba(255,255,255,0.3)] bg-[#0E1525] text-white text-sm" />
                                        <span class="text-[10px] text-slate-400">{{
                                            formatCOP(safePricingRule.price_per_room) }}
                                            / sala</span>
                                    </div>

                                    <div>
                                        <label class="block text-[11px] font-semibold text-slate-300">Tope de
                                            Cartones</label>
                                        <input v-model.number="form.max_cards_allowed" type="number"
                                            :min="safePricingRule.min_cards" step="10"
                                            class="mt-1 block w-full rounded-xl border border-white/75 shadow-[0_0_12px_rgba(255,255,255,0.3)] bg-[#0E1525] text-white text-sm" />
                                        <span class="text-[10px] text-slate-400">{{
                                            formatCOP(safePricingRule.price_per_card) }}
                                            / cartón</span>
                                    </div>
                                </div>

                                <div
                                    class="grid grid-cols-1 md:grid-cols-3 gap-3 items-center pt-2 border-t border-white/25">
                                    <div>
                                        <label class="block text-[11px] font-semibold text-slate-300">Cantidad de
                                            Rondas</label>
                                        <input v-model.number="form.max_rounds_allowed" type="number"
                                            :min="safePricingRule.min_rounds" max="30"
                                            class="mt-1 block w-full rounded-xl border border-white/75 shadow-[0_0_12px_rgba(255,255,255,0.3)] bg-[#0E1525] text-white text-sm" />
                                        <span class="text-[10px] text-slate-400">{{
                                            formatCOP(safePricingRule.price_per_round)
                                            }} / ronda</span>
                                    </div>

                                    <label class="flex items-center gap-2 cursor-pointer text-xs text-slate-200">
                                        <input type="checkbox" v-model="form.enable_collection_control"
                                            class="rounded border-slate-700 bg-[#0E1525] text-amber-500 focus:ring-amber-500" />
                                        <span><strong>Control de Recaudo y Punto de Equilibrio</strong></span>
                                    </label>

                                    <div class="text-right">
                                        <span class="text-[11px] text-slate-400 mr-2">Total Orden:</span>
                                        <span class="text-base font-black text-blue-300">{{
                                            formatCOP(calculatedOrderTotal)
                                            }}</span>
                                    </div>
                                </div>
                            </div>

                            <div v-else-if="form.billing_type === 'courtesy'"
                                class="space-y-3 p-3.5 rounded-xl border-2 border-white/85 shadow-[0_0_20px_rgba(255,255,255,0.45)] bg-amber-950/20">
                                <div class="grid grid-cols-1 md:grid-cols-3 gap-3 items-end">
                                    <div class="md:col-span-2">
                                        <label class="block text-xs font-semibold text-slate-300">Administrador /
                                            Crupier
                                            Asignado *</label>
                                        <select v-model="form.admin_id"
                                            class="mt-1 block w-full rounded-xl border border-white/75 shadow-[0_0_12px_rgba(255,255,255,0.3)] bg-[#0E1525] text-white focus:border-white focus:ring-white/40 text-sm">
                                            <option value="">Selecciona el Admin que operará como crupier...</option>
                                            <option v-for="admin in admins" :key="admin.id" :value="admin.id">
                                                {{ admin.name }} ({{ admin.email }})
                                            </option>
                                        </select>
                                        <p v-if="form.errors.admin_id" class="text-xs text-rose-400 mt-1">{{
                                            form.errors.admin_id }}</p>
                                    </div>

                                    <div>
                                        <label class="block text-[11px] font-semibold text-slate-300">Tope de
                                            Cartones</label>
                                        <input v-model.number="form.max_cards_allowed" type="number" min="1"
                                            class="mt-1 block w-full rounded-xl border border-white/75 shadow-[0_0_12px_rgba(255,255,255,0.3)] bg-[#0E1525] text-white text-sm" />
                                        <span class="text-[10px] text-amber-300 font-semibold">Sin cobro por cartón
                                            ($0)</span>
                                    </div>
                                </div>

                                <div
                                    class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-2 pt-2 border-t border-white/25 text-[11px] text-slate-300">
                                    <span>
                                        El Admin asignado llevará el seguimiento y hará de crupier con la dinámica
                                        estándar. Los jugadores entran vía QR y pasan a sala de espera tras registrar
                                        nombre y celular.
                                    </span>
                                    <span class="font-bold text-amber-300 shrink-0">Cobro: $0 COP</span>
                                </div>
                            </div>
                        </div>

                        <!-- PESTAÑA 2: PREMIOS DINÁMICOS POR RONDA -->
                        <div v-show="activeConfigTab === 'prizes'" class="space-y-3.5">
                            <div class="flex flex-wrap items-center justify-between gap-2">
                                <div>
                                    <span class="text-xs font-bold text-slate-200 uppercase tracking-wider">
                                        Premios por Ronda ({{ form.round_prizes.length }} rondas)
                                    </span>
                                    <p class="text-[11px] text-slate-400">
                                        Cada ronda puede tener premio en especie o en dinero. Agrega o quita rondas
                                        según tu
                                        evento.
                                    </p>
                                </div>
                                <div class="flex flex-wrap items-center gap-2">
                                    <span class="text-[11px] text-emerald-300 font-semibold mr-1">
                                        Total dinero: {{ formatCOP(totalMoneyFromRounds) }}
                                    </span>
                                    <button type="button" @click="addRoundPrize"
                                        class="px-2.5 py-1 rounded-lg text-[11px] font-bold bg-emerald-600 hover:bg-emerald-500 text-white border border-white/60 transition">
                                        + Agregar Ronda
                                    </button>
                                </div>
                            </div>

                            <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-2.5">
                                <div v-for="(rp, idx) in form.round_prizes" :key="`round-prize-${idx}`"
                                    class="p-3 rounded-xl bg-[#0E1525] border border-white/75 shadow-[0_0_12px_rgba(255,255,255,0.25)] space-y-2">
                                    <div class="flex items-center justify-between gap-2">
                                        <span class="text-xs font-extrabold text-amber-300">
                                            Ronda {{ idx + 1 }}
                                        </span>
                                        <div class="flex items-center gap-1.5">
                                            <div
                                                class="inline-flex rounded-lg bg-[#0B0F19] p-0.5 border border-white/30">
                                                <button type="button" @click="rp.type = 'item'"
                                                    :class="rp.type === 'item' ? 'bg-amber-500 text-slate-950 font-bold' : 'text-slate-400 hover:text-white'"
                                                    class="px-2 py-0.5 rounded-md text-[10px] transition">
                                                    🎁 Especie
                                                </button>
                                                <button type="button" @click="rp.type = 'money'"
                                                    :class="rp.type === 'money' ? 'bg-emerald-500 text-slate-950 font-bold' : 'text-slate-400 hover:text-white'"
                                                    class="px-2 py-0.5 rounded-md text-[10px] transition">
                                                    💵 Dinero
                                                </button>
                                            </div>
                                            <button v-if="form.round_prizes.length > 1" type="button"
                                                @click="removeRoundPrize(idx)" title="Quitar ronda"
                                                class="px-1.5 py-0.5 rounded-md text-[10px] font-bold bg-rose-500/20 hover:bg-rose-500/35 text-rose-300 border border-rose-400/30 transition">
                                                ✕
                                            </button>
                                        </div>
                                    </div>

                                    <div v-if="rp.type === 'item'">
                                        <input v-model="rp.item_text" type="text"
                                            :placeholder="`Premio de la Ronda ${idx + 1}`"
                                            class="block w-full rounded-lg border border-white/65 bg-[#0B0F19] text-white placeholder-slate-500 text-xs py-1.5 px-2.5" />
                                    </div>

                                    <div v-else>
                                        <input v-model.number="rp.amount" type="number" min="0" step="1000"
                                            :placeholder="`Monto COP Ronda ${idx + 1}`"
                                            class="block w-full rounded-lg border border-white/65 bg-[#0B0F19] text-white placeholder-slate-500 text-xs py-1.5 px-2.5" />
                                    </div>
                                </div>
                            </div>

                            <div class="grid grid-cols-1 md:grid-cols-3 gap-3.5">
                                <div>
                                    <label class="block text-[11px] font-semibold text-slate-400">Valor Cartón
                                        Individual</label>
                                    <input v-model.number="form.card_price" type="number" min="0"
                                        :disabled="form.billing_type === 'courtesy'"
                                        class="mt-1 block w-full rounded-xl border border-white/75 shadow-[0_0_12px_rgba(255,255,255,0.3)] bg-[#0E1525] text-white disabled:opacity-50 text-sm" />
                                    <span v-if="form.billing_type === 'courtesy'"
                                        class="text-[10px] text-amber-300">Cortesía:
                                        sin cobro por cartón</span>
                                </div>

                                <div>
                                    <label class="block text-[11px] font-semibold text-slate-400">Texto Oferta /
                                        Combo</label>
                                    <input v-model="form.promo_pack_text" type="text"
                                        placeholder="Texto de oferta o participación"
                                        class="mt-1 block w-full rounded-xl border border-white/75 shadow-[0_0_12px_rgba(255,255,255,0.3)] bg-[#0E1525] text-white placeholder-slate-500 text-sm" />
                                </div>

                                <div>
                                    <label class="block text-[11px] font-semibold text-slate-400">Titular Principal del
                                        Flyer</label>
                                    <input v-model="form.flyer_headline" type="text"
                                        class="mt-1 block w-full rounded-xl border border-white/75 shadow-[0_0_12px_rgba(255,255,255,0.3)] bg-[#0E1525] text-white text-sm" />
                                </div>
                            </div>

                            <div>
                                <div class="flex items-center justify-between gap-2">
                                    <label class="block text-[11px] font-semibold text-slate-400">Copy Promocional para
                                        WhatsApp</label>
                                    <button type="button" @click="generateWithAi"
                                        :disabled="isGeneratingAi || !canGenerateWhatsappAi"
                                        class="inline-flex items-center gap-1.5 px-3 py-1 rounded-lg text-[11px] font-semibold bg-indigo-600 text-white hover:bg-indigo-500 disabled:opacity-45 disabled:cursor-not-allowed border border-white/70 transition">
                                        <span>{{ isGeneratingAi ? 'Redactando...' : '✨ Generar WhatsApp con IA'
                                        }}</span>
                                    </button>
                                </div>
                                <textarea v-model="form.flyer_whatsapp_copy" rows="2"
                                    :placeholder="canGenerateWhatsappAi ? `Genera el mensaje con IA para la sala ${activeRoom.code} o escríbelo aquí...` : 'Primero crea la sala para generar el mensaje con IA con su código real...'"
                                    class="mt-1 block w-full rounded-xl border border-white/75 shadow-[0_0_12px_rgba(255,255,255,0.3)] bg-[#0E1525] text-white placeholder-slate-500 text-xs"></textarea>
                            </div>
                        </div>

                        <!-- PESTAÑA 3: RONDAS Y VOZ -->
                        <div v-show="activeConfigTab === 'rules'"
                            class="space-y-3 h-full flex flex-col justify-between">
                            <div class="grid grid-cols-1 sm:grid-cols-2 xl:grid-cols-4 gap-3 shrink-0">
                                <div
                                    class="p-3 rounded-xl bg-[#0E1525] border-2 border-white/85 shadow-[0_0_18px_rgba(255,255,255,0.45)] h-[84px] flex flex-col justify-between">
                                    <span class="block text-[11px] font-semibold text-slate-400">Balotera</span>
                                    <div class="flex items-center gap-4 text-xs text-slate-200">
                                        <label class="inline-flex items-center gap-1.5 cursor-pointer">
                                            <input type="radio" v-model="form.ball_type" value="75"
                                                class="text-blue-600 bg-slate-900 border-slate-700" />
                                            75 Balotas
                                        </label>
                                        <label class="inline-flex items-center gap-1.5 cursor-pointer">
                                            <input type="radio" v-model="form.ball_type" value="90"
                                                class="text-blue-600 bg-slate-900 border-slate-700" />
                                            90 Balotas
                                        </label>
                                    </div>
                                </div>

                                <div
                                    class="p-3 rounded-xl bg-[#0E1525] border-2 border-white/85 shadow-[0_0_18px_rgba(255,255,255,0.45)] h-[84px] flex flex-col justify-between">
                                    <label class="block text-[11px] font-semibold text-slate-400">Rondas del
                                        Evento</label>
                                    <input v-model.number="form.max_rounds_allowed" type="number" min="1" max="30"
                                        class="block w-full rounded-lg border border-white/70 bg-[#0B0F19] text-white text-xs py-1.5" />
                                </div>

                                <div
                                    class="p-3 rounded-xl bg-[#0E1525] border-2 border-white/85 shadow-[0_0_18px_rgba(255,255,255,0.45)] h-[84px] flex flex-col justify-between">
                                    <span class="block text-[11px] font-semibold text-slate-400">Extracción de
                                        Balotas</span>
                                    <div class="flex items-center gap-2">
                                        <button type="button" @click="form.draw_mode = 'manual'"
                                            :class="form.draw_mode === 'manual' ? 'border-white bg-blue-500/20 text-white shadow-[0_0_12px_rgba(255,255,255,0.45)]' : 'border-white/50 bg-[#0B0F19] text-slate-400'"
                                            class="flex-1 py-1.5 px-2 rounded-lg border text-xs font-semibold transition">
                                            👆 Manual
                                        </button>
                                        <button type="button" @click="form.draw_mode = 'auto'"
                                            :class="form.draw_mode === 'auto' ? 'border-white bg-amber-500/20 text-white shadow-[0_0_12px_rgba(255,255,255,0.45)]' : 'border-white/50 bg-[#0B0F19] text-slate-400'"
                                            class="flex-1 py-1.5 px-2 rounded-lg border text-xs font-semibold transition">
                                            ⚡ Auto
                                        </button>
                                        <input v-if="form.draw_mode === 'auto'" v-model.number="form.auto_draw_seconds"
                                            type="number" min="2" max="30"
                                            class="w-14 rounded-lg border border-white/70 bg-[#0B0F19] text-white text-xs py-1.5 px-2" />
                                    </div>
                                </div>

                                <div
                                    class="p-3 rounded-xl bg-[#0E1525] border-2 border-white/85 shadow-[0_0_18px_rgba(255,255,255,0.45)] h-[84px] flex flex-col justify-between">
                                    <span class="block text-[11px] font-semibold text-slate-400">Voz del Locutor</span>
                                    <div class="flex items-center gap-2">
                                        <button type="button" @click="form.announcer_voice = 'female'"
                                            :class="form.announcer_voice === 'female' ? 'border-white bg-pink-500/20 text-white shadow-[0_0_12px_rgba(255,255,255,0.45)]' : 'border-white/50 bg-[#0B0F19] text-slate-400'"
                                            class="flex-1 py-1.5 px-2 rounded-lg border text-xs font-semibold transition">
                                            👩 Mujer
                                        </button>
                                        <button type="button" @click="form.announcer_voice = 'male'"
                                            :class="form.announcer_voice === 'male' ? 'border-white bg-cyan-500/20 text-white shadow-[0_0_12px_rgba(255,255,255,0.45)]' : 'border-white/50 bg-[#0B0F19] text-slate-400'"
                                            class="flex-1 py-1.5 px-2 rounded-lg border text-xs font-semibold transition">
                                            👨 Hombre
                                        </button>
                                    </div>
                                </div>
                            </div>

                            <div class="flex-1 min-h-0">
                                <BingoRoundPatternSelector v-model="form.winning_patterns"
                                    :max-rounds="form.round_prizes.length" :ball-type="form.ball_type" />
                            </div>
                        </div>

                        <!-- PESTAÑA 4: ANFITRIÓN 2D -->
                        <div v-show="activeConfigTab === 'host'" class="space-y-4 pt-1">
                            <div
                                class="flex flex-wrap items-center justify-between gap-3 rounded-2xl bg-[#0E1525] border border-sky-400/50 px-4 py-3">
                                <div class="flex items-center gap-2.5">
                                    <span
                                        class="px-2.5 py-1 rounded-full text-[10px] font-black bg-sky-400 text-slate-950 uppercase tracking-wider">
                                        ANFITRIÓN 2D
                                    </span>
                                    <p class="text-xs text-slate-300">
                                        Elige el avatar, pule los libretos con IA y prueba la locución antes de guardar.
                                    </p>
                                </div>

                                <label
                                    class="inline-flex items-center gap-2 text-xs font-bold text-sky-300 cursor-pointer bg-[#0B0F19] px-3 py-1.5 rounded-xl border border-sky-400/35">
                                    <input type="checkbox" v-model="form.host_config.enabled"
                                        class="rounded border-slate-700 bg-slate-900 text-sky-400" />
                                    <span>Activo en sala de espera</span>
                                </label>
                            </div>

                            <HostScriptEditor2D v-model="form.host_config" :room-code="activeRoom?.code || 'NUEVA'"
                                :room-context="{
                                    name: form.name,
                                    ball_type: form.ball_type,
                                    max_rounds_allowed: form.round_prizes.length,
                                }" @preview-voice="testHostVoice" />
                        </div>

                        <!-- PESTAÑA 5: FLYER & QR -->
                        <div v-show="activeConfigTab === 'flyer'" class="space-y-4 pt-1">
                            <div class="flex flex-wrap items-center justify-between gap-2">
                                <div>
                                    <h4 class="text-sm font-bold text-white">Estudio de Flyer & QR</h4>
                                    <p class="text-[11px] text-slate-400">
                                        <template v-if="canGenerateWhatsappAi">
                                            Sala activa <strong class="font-mono text-emerald-300">{{ activeRoom.code
                                                }}</strong> — {{ form.round_prizes.length }} ronda(s) configuradas
                                        </template>
                                        <template v-else>
                                            Crea la sala primero para habilitar la generación de mensaje WhatsApp con IA
                                            y su código real
                                        </template>
                                    </p>
                                </div>
                                <div class="flex flex-wrap items-center gap-2">
                                    <button type="button" @click="activeConfigTab = 'prizes'"
                                        class="py-1.5 px-3 rounded-xl text-xs font-bold bg-amber-500/20 hover:bg-amber-500/30 text-amber-200 border border-amber-400/50 transition">
                                        ✏️ Editar Premios ({{ form.round_prizes.length }})
                                    </button>
                                    <button type="button" @click="generateWithAi"
                                        :disabled="isGeneratingAi || !canGenerateWhatsappAi"
                                        class="py-1.5 px-3 rounded-xl text-xs font-bold bg-indigo-600 hover:bg-indigo-500 disabled:opacity-45 disabled:cursor-not-allowed text-white border border-white/80 shadow-[0_0_14px_rgba(255,255,255,0.45)] transition">
                                        {{ isGeneratingAi ? 'Redactando...' : '✨ WhatsApp IA' }}
                                    </button>
                                    <button type="button" @click="downloadFlyerPng" :disabled="isDownloading"
                                        class="py-1.5 px-3.5 rounded-xl text-xs font-bold bg-emerald-600 hover:bg-emerald-500 text-white border border-white/80 shadow-[0_0_14px_rgba(255,255,255,0.45)] transition">
                                        {{ isDownloading ? 'Exportando...' : '⬇️ Descargar PNG' }}
                                    </button>
                                    <button type="button" @click="copyWhatsappText"
                                        class="py-1.5 px-3.5 rounded-xl text-xs font-bold bg-slate-800 hover:bg-slate-700 text-slate-200 border border-white/80 shadow-[0_0_14px_rgba(255,255,255,0.4)] transition">
                                        📋 Copiar WhatsApp
                                    </button>
                                </div>
                            </div>

                            <div class="grid grid-cols-1 lg:grid-cols-12 gap-5 items-start">
                                <div class="lg:col-span-5">
                                    <div ref="flyerRef" :style="computedFlyerCanvasStyle"
                                        class="relative rounded-2xl border-2 p-4 text-center overflow-hidden shadow-2xl transition-all duration-300">
                                        <div v-if="form.flyer_config.custom_note?.text && form.flyer_config.custom_note.position === 'top'"
                                            :style="customNoteStyle" class="mb-2 px-3 py-1 rounded-lg inline-block">
                                            {{ form.flyer_config.custom_note.text }}
                                        </div>

                                        <div v-if="form.flyer_config.layout === 'poster_top_qr'"
                                            class="flex justify-center mb-2.5">
                                            <div
                                                class="bg-white p-1.5 rounded-xl shadow-lg inline-flex flex-col items-center">
                                                <QrcodeVue :value="previewData.joinUrl"
                                                    :size="Number(form.flyer_config.qr_size)" level="M" />
                                                <span
                                                    class="text-[8px] font-black text-slate-900 mt-1 tracking-wider">ESCANEA
                                                    Y JUEGA</span>
                                            </div>
                                        </div>

                                        <div class="mb-1.5">
                                            <span :style="computedBadgeStyle"
                                                class="inline-block px-3 py-0.5 rounded-full text-[10px] font-black tracking-wider uppercase">
                                                {{ previewData.dateLabel }}
                                            </span>
                                        </div>

                                        <h4 :style="{
                                            fontFamily: activeFont.titleFamily,
                                            letterSpacing: activeFont.titleTracking,
                                            textShadow: activeFont.titleShadow
                                        }" class="text-2xl font-black text-white uppercase leading-tight mb-2.5">
                                            {{ previewData.headline }}
                                        </h4>

                                        <div
                                            class="my-2.5 py-2 px-3 rounded-xl bg-black/45 backdrop-blur-xs border border-white/15 text-left">
                                            <p
                                                class="text-[9px] font-bold tracking-widest text-slate-200 uppercase text-center mb-1.5">
                                                {{ previewData.prizeBoxTitle }}
                                            </p>

                                            <div v-if="previewData.isSingleRound" class="text-center py-0.5">
                                                <p :style="computedAccentStyle"
                                                    class="text-2xl sm:text-3xl font-black tracking-tight leading-tight">
                                                    {{ previewData.singlePrize }}
                                                </p>
                                            </div>

                                            <ul v-else class="space-y-1 max-h-32 overflow-y-auto pr-0.5">
                                                <li v-for="rp in previewData.roundItems" :key="rp.round"
                                                    class="flex items-baseline justify-between gap-2 text-xs leading-snug">
                                                    <span class="font-extrabold text-white/90 shrink-0">
                                                        Ronda {{ rp.round }}:
                                                    </span>
                                                    <span :style="computedAccentStyle"
                                                        class="font-black text-right break-words">
                                                        {{ rp.display }}
                                                    </span>
                                                </li>
                                            </ul>
                                        </div>

                                        <div class="mt-2.5 flex items-end justify-between gap-3 text-left">
                                            <div class="flex-1 min-w-0">
                                                <p :style="computedAccentStyle"
                                                    class="text-[9px] font-extrabold uppercase tracking-wider">
                                                    Participación
                                                </p>
                                                <p class="text-sm font-black text-white truncate">
                                                    {{ previewData.promo }}
                                                </p>
                                                <p class="text-[10px] text-slate-300 mt-0.5 font-mono">
                                                    Sala: <strong class="text-white">{{ previewData.code }}</strong>
                                                </p>
                                            </div>

                                            <div v-if="form.flyer_config.layout !== 'poster_top_qr'"
                                                class="bg-white p-1.5 rounded-xl shadow-lg shrink-0 flex flex-col items-center">
                                                <QrcodeVue :value="previewData.joinUrl"
                                                    :size="Number(form.flyer_config.qr_size)" level="M" />
                                                <span
                                                    class="text-[7px] font-black text-slate-900 mt-1 tracking-tight">ESCANEA
                                                    Y JUEGA</span>
                                            </div>
                                        </div>

                                        <div v-if="form.flyer_config.custom_note?.text && form.flyer_config.custom_note.position !== 'top'"
                                            :style="customNoteStyle" class="mt-2.5 px-3 py-1 rounded-lg inline-block">
                                            {{ form.flyer_config.custom_note.text }}
                                        </div>
                                    </div>
                                </div>

                                <div class="lg:col-span-7 space-y-3">
                                    <div
                                        class="grid grid-cols-3 gap-1 rounded-xl bg-[#0E1525] p-1 border border-white/75 shadow-[0_0_14px_rgba(255,255,255,0.35)]">
                                        <button type="button" @click="activeFlyerTab = 'style'"
                                            :class="activeFlyerTab === 'style' ? 'bg-slate-800 text-white' : 'text-slate-400 hover:text-white'"
                                            class="py-1.5 rounded-lg text-xs font-semibold transition">
                                            Tipografía y Diseño
                                        </button>
                                        <button type="button" @click="activeFlyerTab = 'background'"
                                            :class="activeFlyerTab === 'background' ? 'bg-slate-800 text-white' : 'text-slate-400 hover:text-white'"
                                            class="py-1.5 rounded-lg text-xs font-semibold transition">
                                            Fondo y Tema
                                        </button>
                                        <button type="button" @click="activeFlyerTab = 'note'"
                                            :class="activeFlyerTab === 'note' ? 'bg-slate-800 text-white' : 'text-slate-400 hover:text-white'"
                                            class="py-1.5 rounded-lg text-xs font-semibold transition">
                                            QR y Aviso
                                        </button>
                                    </div>

                                    <div v-show="activeFlyerTab === 'style'"
                                        class="grid grid-cols-1 sm:grid-cols-2 gap-3 p-3.5 h-[112px] items-center rounded-xl bg-[#0E1525] border-2 border-white/85 shadow-[0_0_18px_rgba(255,255,255,0.45)]">
                                        <div>
                                            <label
                                                class="block text-[11px] font-semibold text-slate-400">Tipografía</label>
                                            <select v-model="form.flyer_config.font"
                                                class="mt-1 block w-full rounded-xl border border-white/70 bg-[#0B0F19] text-white text-xs py-2">
                                                <option v-for="(fontObj, key) in flyerFonts" :key="key" :value="key">{{
                                                    fontObj.label }}</option>
                                            </select>
                                        </div>
                                        <div>
                                            <label
                                                class="block text-[11px] font-semibold text-slate-400">Disposición</label>
                                            <select v-model="form.flyer_config.layout"
                                                class="mt-1 block w-full rounded-xl border border-white/70 bg-[#0B0F19] text-white text-xs py-2">
                                                <option v-for="(label, key) in flyerLayouts" :key="key" :value="key">{{
                                                    label }}
                                                </option>
                                            </select>
                                        </div>
                                    </div>

                                    <div v-show="activeFlyerTab === 'background'"
                                        class="space-y-3 p-3.5 h-[112px] flex flex-col justify-center rounded-xl bg-[#0E1525] border-2 border-white/85 shadow-[0_0_18px_rgba(255,255,255,0.45)]">
                                        <div class="grid grid-cols-3 gap-2">
                                            <button type="button" @click="form.flyer_config.bg_mode = 'preset'"
                                                :class="form.flyer_config.bg_mode === 'preset' ? 'border-white bg-blue-500/20 text-white shadow-[0_0_12px_rgba(255,255,255,0.4)]' : 'border-white/50 bg-[#0B0F19] text-slate-400'"
                                                class="py-1.5 px-2 rounded-lg border text-xs font-semibold">
                                                Tema Rápido
                                            </button>
                                            <button type="button" @click="form.flyer_config.bg_mode = 'custom_gradient'"
                                                :class="form.flyer_config.bg_mode === 'custom_gradient' ? 'border-white bg-blue-500/20 text-white shadow-[0_0_12px_rgba(255,255,255,0.4)]' : 'border-white/50 bg-[#0B0F19] text-slate-400'"
                                                class="py-1.5 px-2 rounded-lg border text-xs font-semibold">
                                                Colores Propios
                                            </button>
                                            <label
                                                :class="form.flyer_config.bg_mode === 'image' ? 'border-white bg-blue-500/20 text-white shadow-[0_0_12px_rgba(255,255,255,0.4)]' : 'border-white/50 bg-[#0B0F19] text-slate-400'"
                                                class="py-1.5 px-2 rounded-lg border text-xs font-semibold text-center cursor-pointer">
                                                Subir Imagen
                                                <input type="file" accept="image/*" @change="handleBgImageUpload"
                                                    class="sr-only" />
                                            </label>
                                        </div>

                                        <div v-if="form.flyer_config.bg_mode === 'preset'">
                                            <select v-model="form.flyer_theme"
                                                class="block w-full rounded-xl border border-white/70 bg-[#0B0F19] text-white text-xs py-1.5">
                                                <option v-for="(t, key) in flyerThemes" :key="key" :value="key">{{
                                                    t.label }}
                                                </option>
                                            </select>
                                        </div>

                                        <div v-else-if="form.flyer_config.bg_mode === 'custom_gradient'"
                                            class="grid grid-cols-3 gap-2.5">
                                            <label
                                                class="flex items-center justify-between px-3 py-1 rounded-lg bg-[#0B0F19] border border-white/70 text-xs text-slate-300">
                                                Fondo 1 <input type="color" v-model="form.flyer_config.color_primary"
                                                    class="w-5 h-5 bg-transparent border-0" />
                                            </label>
                                            <label
                                                class="flex items-center justify-between px-3 py-1 rounded-lg bg-[#0B0F19] border border-white/70 text-xs text-slate-300">
                                                Fondo 2 <input type="color" v-model="form.flyer_config.color_secondary"
                                                    class="w-5 h-5 bg-transparent border-0" />
                                            </label>
                                            <label
                                                class="flex items-center justify-between px-3 py-1 rounded-lg bg-[#0B0F19] border border-white/70 text-xs text-slate-300">
                                                Acento <input type="color" v-model="form.flyer_config.color_accent"
                                                    class="w-5 h-5 bg-transparent border-0" />
                                            </label>
                                        </div>

                                        <div v-else-if="form.flyer_config.bg_mode === 'image'"
                                            class="flex items-center gap-3 text-xs text-slate-300">
                                            <span>Oscuridad del fondo:</span>
                                            <input type="range" min="0.1" max="0.85" step="0.05"
                                                v-model.number="form.flyer_config.overlay_opacity" class="flex-1" />
                                        </div>
                                    </div>

                                    <div v-show="activeFlyerTab === 'note'"
                                        class="space-y-2.5 p-3.5 h-[112px] flex flex-col justify-center rounded-xl bg-[#0E1525] border-2 border-white/85 shadow-[0_0_18px_rgba(255,255,255,0.45)]">
                                        <div class="flex items-center gap-3">
                                            <span class="text-xs text-slate-400 whitespace-nowrap">Tamaño QR ({{
                                                form.flyer_config.qr_size }}px):</span>
                                            <input type="range" min="55" max="115"
                                                v-model.number="form.flyer_config.qr_size" class="flex-1" />
                                        </div>
                                        <input v-model="form.flyer_config.custom_note.text" type="text"
                                            placeholder="Nota adicional para el flyer"
                                            class="block w-full rounded-xl border border-white/70 bg-[#0B0F19] text-white placeholder-slate-500 text-xs py-1.5" />
                                    </div>
                                </div>
                            </div>
                        </div>
                    </form>
                </div>

                <div class="pt-4 mt-4 border-t border-white/25 flex items-center justify-between gap-3 shrink-0">
                    <div class="flex items-center gap-2">
                        <button v-if="activeConfigTab !== 'general'" type="button" @click="goPrevTab"
                            class="px-3 py-2 rounded-xl text-xs font-semibold bg-slate-800 hover:bg-slate-700 text-slate-200 border border-white/80 shadow-[0_0_14px_rgba(255,255,255,0.4)] transition">
                            ← Anterior
                        </button>
                        <button v-if="activeConfigTab !== 'flyer'" type="button" @click="goNextTab"
                            class="px-3 py-2 rounded-xl text-xs font-semibold bg-slate-800 hover:bg-slate-700 text-slate-200 border border-white/80 shadow-[0_0_14px_rgba(255,255,255,0.4)] transition">
                            Siguiente →
                        </button>
                    </div>

                    <button type="submit" form="create-room-form" :disabled="form.processing"
                        class="px-5 py-2.5 rounded-xl text-xs font-bold bg-blue-600 hover:bg-blue-500 text-white border border-white/90 shadow-[0_0_20px_rgba(255,255,255,0.55)] disabled:opacity-50 transition">
                        {{ submitButtonLabel }}
                    </button>
                </div>
            </div>
        </div>
    </AuthenticatedLayout>
</template>

