<script setup>
import { ref, computed } from 'vue';
import axios from 'axios';
import HostAvatar2D from '@/Components/HostAvatar2D.vue';

const props = defineProps({
    roomCode: { type: String, default: '' },
    modelValue: { type: Object, required: true },
    roomContext: { type: Object, default: () => ({}) },
});

const emit = defineEmits(['update:modelValue', 'preview-voice']);

const AVATARS = [
    { key: 'classic', label: 'Clásico' },
    { key: 'energetic', label: 'Animador' },
    { key: 'hostess', label: 'Anfitriona' },
    { key: 'vip', label: 'Maestro VIP' },
];

const FIELDS = [
    { key: 'prizes_delivery_script', label: 'Entrega de premios', color: 'text-amber-300' },
    { key: 'schedule_script', label: 'Horarios de rondas', color: 'text-emerald-300' },
    { key: 'extra_rules', label: 'Reglas / Aviso extra', color: 'text-sky-300' },
];

const activeField = ref('prizes_delivery_script');
const polishingField = ref(null);
const aiTone = ref('animado');

const updateField = (key, value) => {
    emit('update:modelValue', { ...props.modelValue, [key]: value });
};

const fillDraftScripts = () => {
    const roomName = props.roomContext?.name || 'nuestra sala';
    const ballType = props.roomContext?.ball_type || '75';
    const rounds = props.roomContext?.max_rounds_allowed || 1;

    emit('update:modelValue', {
        ...props.modelValue,
        prizes_delivery_script:
            props.modelValue?.prizes_delivery_script ||
            `Bienvenidos a *${roomName}*. Los premios de las ${rounds} ronda(s) se entregarán al validar cada cartón ganador.`,
        schedule_script:
            props.modelValue?.schedule_script ||
            `Jugamos con balotera de ${ballType} balotas. ¡Atentos al inicio en !8:00 p. m.!`,
        extra_rules:
            props.modelValue?.extra_rules ||
            `Mantén tu cartón activo y reporta tu ¡BINGO! de inmediato en mesa.`,
    });
};

const cleanBasicTypos = (text = '') =>
    String(text)
        .replace(/!{2,}/g, '!')
        .replace(/\?{2,}/g, '?')
        .replace(/([a-záéíóúñ])\1{2,}/gi, '$1$1')
        .replace(/\s{2,}/g, ' ')
        .trim();

const insertEmphasis = (marker) => {
    const field = activeField.value;
    const current = String(props.modelValue?.[field] || '');
    const sample = marker === '*' ? '*premio mayor*' : '!8:00 p. m.!';
    updateField(field, `${current}${current && !current.endsWith(' ') ? ' ' : ''}${sample}`);
};

const polishWithAI = async (fieldKey) => {
    const currentText = String(props.modelValue?.[fieldKey] || '').trim();
    if (!currentText || polishingField.value) return;

    polishingField.value = fieldKey;
    try {
        const url = props.roomCode && props.roomCode !== 'NUEVA'
            ? route('bingo.host-script.polish', props.roomCode)
            : '/bingo/host-script/polish';

        const { data } = await axios.post(url, {
            field: fieldKey,
            text: currentText,
            tone: aiTone.value,
            context: {
                name: props.roomContext?.name,
                ball_type: props.roomContext?.ball_type,
                rounds: props.roomContext?.max_rounds_allowed,
            },
        });
        updateField(fieldKey, data?.text || cleanBasicTypos(currentText));
    } catch {
        updateField(fieldKey, cleanBasicTypos(currentText));
    } finally {
        polishingField.value = null;
    }
};

const previewSegments = computed(() => {
    const raw = props.modelValue?.[activeField.value] || '';
    return String(raw)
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
});
</script>

<template>
    <div class="space-y-4 rounded-2xl border border-slate-800 bg-[#0B0F19] p-4">
        <div class="flex flex-wrap items-center justify-between gap-3">
            <div>
                <p class="text-[11px] font-black uppercase tracking-wider text-sky-400">
                    Avatar 2D y Redacción con IA
                </p>
                <div class="mt-2 flex flex-wrap gap-2">
                    <button v-for="av in AVATARS" :key="av.key" type="button" @click="updateField('avatar_key', av.key)"
                        :class="[
                            'flex items-center gap-2 rounded-xl border px-3 py-1.5 text-xs font-bold transition',
                            (modelValue.avatar_key || 'classic') === av.key
                                ? 'border-sky-400 bg-sky-500/20 text-white'
                                : 'border-slate-800 bg-[#0E1525] text-slate-400 hover:text-white'
                        ]">
                        <span class="h-6 w-6 overflow-hidden rounded-full bg-slate-900">
                            <HostAvatar2D :avatar-key="av.key" :speaking="false" />
                        </span>
                        <span>{{ av.label }}</span>
                    </button>
                </div>
            </div>

            <div class="flex flex-wrap items-center gap-2">
                <label class="flex items-center gap-1.5 text-[11px] text-slate-400">
                    <span>Velocidad:</span>
                    <input type="number" step="0.05" min="0.8" max="1.3" :value="modelValue.voice_rate ?? 1.02"
                        @input="updateField('voice_rate', Number($event.target.value))"
                        class="w-16 rounded-lg border border-slate-700 bg-[#0E1525] px-2 py-1 text-center font-mono text-xs text-white" />
                </label>
                <select v-model="aiTone"
                    class="rounded-xl border border-slate-700 bg-[#0E1525] px-2.5 py-1.5 text-xs text-white">
                    <option value="animado">Tono: Animado</option>
                    <option value="locucion">Tono: Locución limpia</option>
                    <option value="formal">Tono: Evento formal</option>
                </select>
                <button type="button" @click="emit('preview-voice', modelValue[activeField])"
                    class="rounded-xl border border-sky-400/40 bg-sky-500/20 px-3 py-1.5 text-xs font-bold text-sky-200 hover:bg-sky-500/30">
                    🔊 Probar voz
                </button>
            </div>
        </div>

        <div class="flex flex-wrap items-center gap-2 text-xs">
            <label
                class="inline-flex cursor-pointer items-center gap-1.5 rounded-xl border border-slate-800 bg-[#0E1525] px-3 py-1.5 text-slate-200">
                <input type="checkbox" :checked="Boolean(modelValue.include_auto_rules)"
                    @change="updateField('include_auto_rules', $event.target.checked)"
                    class="rounded border-slate-700 bg-slate-900 text-blue-500" />
                <span>Incluir datos base</span>
            </label>
            <label
                class="inline-flex cursor-pointer items-center gap-1.5 rounded-xl border border-slate-800 bg-[#0E1525] px-3 py-1.5 text-slate-200">
                <input type="checkbox" :checked="Boolean(modelValue.include_patterns)"
                    @change="updateField('include_patterns', $event.target.checked)"
                    class="rounded border-slate-700 bg-slate-900 text-blue-500" />
                <span>Incluir patrones</span>
            </label>
            <button type="button" @click="fillDraftScripts"
                class="rounded-lg border border-sky-400/40 bg-sky-500/15 px-2.5 py-1 text-[11px] font-bold text-sky-200 hover:bg-sky-500/25">
                ✍️ Autocompletar borrador
            </button>
            <div class="ml-auto flex items-center gap-1.5">
                <button type="button" @click="insertEmphasis('*')"
                    class="rounded-lg border border-amber-400/40 bg-amber-400/15 px-2.5 py-1 text-[11px] font-black text-amber-300">
                    *Premio*
                </button>
                <button type="button" @click="insertEmphasis('!')"
                    class="rounded-lg border border-emerald-400/40 bg-emerald-400/15 px-2.5 py-1 text-[11px] font-black text-emerald-300">
                    !Hora / Regla!
                </button>
            </div>
        </div>

        <div class="grid grid-cols-1 gap-3 md:grid-cols-3">
            <div v-for="cfg in FIELDS" :key="cfg.key" class="space-y-1.5">
                <div class="flex items-center justify-between gap-2">
                    <label :class="['text-xs font-bold', cfg.color]">{{ cfg.label }}</label>
                    <button type="button" :disabled="polishingField === cfg.key" @click="polishWithAI(cfg.key)"
                        class="rounded-lg border border-violet-400/40 bg-violet-500/20 px-2 py-0.5 text-[11px] font-bold text-violet-200 hover:bg-violet-500/30 disabled:opacity-50">
                        {{ polishingField === cfg.key ? 'Redactando...' : '✨ Mejorar con IA' }}
                    </button>
                </div>
                <textarea :value="modelValue[cfg.key]" rows="4" maxlength="500" @focus="activeField = cfg.key"
                    @input="updateField(cfg.key, $event.target.value)"
                    class="w-full rounded-xl border border-slate-700 bg-[#0E1525] p-2.5 text-xs text-white" />
            </div>
        </div>

        <div class="flex items-center gap-3 rounded-xl border border-slate-800 bg-[#0E1525] p-3">
            <div class="h-16 w-16 shrink-0">
                <HostAvatar2D :avatar-key="modelValue.avatar_key || 'classic'"
                    :speaking="Boolean(modelValue.enabled)" />
            </div>
            <p v-if="previewSegments.length" class="text-xs leading-relaxed text-slate-200">
                <span v-for="(seg, idx) in previewSegments" :key="idx"
                    :class="seg.tone === 'amber' ? 'font-black text-amber-300' : seg.tone === 'emerald' ? 'font-black text-emerald-300' : ''">
                    {{ seg.text }}
                </span>
            </p>
            <p v-else class="text-xs italic text-slate-400">
                Sin libreto en este campo todavía. Escribe arriba, inserta *Premio* / !Hora! o pulsa <strong
                    class="text-sky-300 not-italic">Autocompletar borrador</strong>.
            </p>
        </div>
    </div>
</template>

