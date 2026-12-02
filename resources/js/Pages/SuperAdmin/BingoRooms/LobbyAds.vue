<script setup>
import { ref } from 'vue';
import { Head, Link, useForm, router } from '@inertiajs/vue3';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue';
import Swal from 'sweetalert2';

const props = defineProps({
    ads: Array,
    rooms: Array,
});

const fileInputRef = ref(null);
const uploadProgress = ref(0);

const form = useForm({
    bingo_room_id: '',
    title: '',
    sponsor_name: 'Balotix Oficial',
    category: 'platform',
    video_file: null,
    video_url: '',
    cta_label: '',
    cta_url: '',
    duration_seconds: 45,
    sort_order: 0,
});

const handleFileSelect = (e) => {
    const file = e.target.files[0] || null;
    if (file && file.size > 200 * 1024 * 1024) {
        Swal.fire('Archivo muy pesado', 'El video supera el límite máximo permitido de 200 MB.', 'warning');
        e.target.value = '';
        form.video_file = null;
        return;
    }
    form.video_file = file;
};

const submitAd = () => {
    uploadProgress.value = 0;

    form.post(route('superadmin.lobby-ads.store'), {
        preserveScroll: true,
        forceFormData: true,
        onProgress: (progress) => {
            uploadProgress.value = progress?.percentage || 0;
        },
        onSuccess: () => {
            uploadProgress.value = 0;
            form.reset('title', 'video_file', 'video_url', 'cta_label', 'cta_url');
            if (fileInputRef.value) {
                fileInputRef.value.value = '';
            }
            Swal.fire({
                toast: true,
                position: 'top-end',
                icon: 'success',
                title: 'Comercial publicado en la parrilla',
                showConfirmButton: false,
                timer: 2500,
            });
        },
        onError: (errors) => {
            uploadProgress.value = 0;
            const first = Object.values(errors)[0] || 'No se pudo subir el video. Verifica los límites de PHP/Nginx.';
            Swal.fire('No se pudo subir', first, 'warning');
        },
    });
};

const toggleAd = (ad) => {
    router.patch(route('superadmin.lobby-ads.toggle', ad.id), {}, { preserveScroll: true });
};

const deleteAd = async (ad) => {
    const res = await Swal.fire({
        title: '¿Eliminar comercial?',
        text: `Se borrará "${ad.title}" de la parrilla publicitaria.`,
        icon: 'warning',
        showCancelButton: true,
        confirmButtonText: 'Sí, eliminar',
        cancelButtonText: 'Cancelar',
    });

    if (res.isConfirmed) {
        router.delete(route('superadmin.lobby-ads.destroy', ad.id), { preserveScroll: true });
    }
};

const categoryLabels = {
    platform: { text: 'Plataforma Balotix', cls: 'bg-amber-500/15 text-amber-300 border-amber-500/30' },
    service: { text: 'Servicio Propio', cls: 'bg-blue-500/15 text-blue-300 border-blue-500/30' },
    sponsor: { text: 'Patrocinador', cls: 'bg-emerald-500/15 text-emerald-300 border-emerald-500/30' },
};
</script>

<template>

    <Head title="Parrilla Publicitaria — Sala de Espera" />

    <AuthenticatedLayout>
        <template #header>
            <div class="flex items-center justify-between">
                <div>
                    <Link :href="route('superadmin.bingo-rooms.index')"
                        class="text-xs text-slate-400 hover:text-white transition">
                        ← Volver a Salas de Bingo
                    </Link>
                    <h2 class="font-bold text-xl text-white leading-tight mt-1">
                        🎬 Comerciales en Video — Sala de Espera
                    </h2>
                </div>
            </div>
        </template>

        <!-- MÁSCARA DE CARGA GLOBAL MIENTRAS SE SUBE / PROCESA EL VIDEO -->
        <div v-if="form.processing"
            class="fixed inset-0 z-50 flex items-center justify-center bg-slate-950/80 backdrop-blur-md px-4">
            <div
                class="w-full max-w-md rounded-2xl border border-slate-700/80 bg-[#0B0F19] p-6 text-center shadow-2xl space-y-4">
                <div class="mx-auto h-12 w-12 rounded-full border-4 border-slate-700 border-t-emerald-400 animate-spin">
                </div>

                <div>
                    <h3 class="text-base font-bold text-white">
                        {{ uploadProgress < 100 ? 'Subiendo comercial en video...'
                            : 'Procesando y guardando en servidor...' }} </h3>
                            <p class="text-xs text-slate-400 mt-1">
                                Por favor no cierres ni recargues esta ventana hasta que finalice la carga.
                            </p>
                </div>

                <div class="space-y-1.5">
                    <div class="flex justify-between text-xs font-mono font-bold text-emerald-300">
                        <span>Progreso</span>
                        <span>{{ uploadProgress }}%</span>
                    </div>
                    <div class="w-full h-2.5 bg-slate-800 rounded-full overflow-hidden">
                        <div class="h-full bg-gradient-to-r from-blue-500 to-emerald-400 transition-all duration-150"
                            :style="{ width: `${uploadProgress}%` }"></div>
                    </div>
                </div>
            </div>
        </div>

        <div class="py-8 max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 grid grid-cols-1 lg:grid-cols-12 gap-6">
            <!-- Formulario Subir Comercial (5 cols) -->
            <div class="lg:col-span-5 rounded-2xl border border-slate-800 bg-[#0B0F19]/90 p-5 h-fit">
                <h3 class="text-sm font-bold text-white mb-1">+ Agregar Comercial en Video</h3>
                <p class="text-xs text-slate-400 mb-4">
                    Sube clips MP4/WebM (sin límite estricto de duración, hasta 200 MB) para rotar en bucle mientras los
                    jugadores esperan el inicio del sorteo.
                </p>

                <form @submit.prevent="submitAd" class="space-y-3.5">
                    <div>
                        <label class="block text-[11px] font-semibold text-slate-300">Alcance de la Pauta</label>
                        <select v-model="form.bingo_room_id"
                            class="mt-1 block w-full rounded-xl border-slate-700 bg-[#0E1525] text-white text-xs">
                            <option value="">🌐 Global (Se muestra en TODAS las salas)</option>
                            <option v-for="room in rooms" :key="room.id" :value="room.id">
                                🎯 Exclusivo sala: {{ room.code }} — {{ room.name }}
                            </option>
                        </select>
                    </div>

                    <div class="grid grid-cols-2 gap-3">
                        <div>
                            <label class="block text-[11px] font-semibold text-slate-300">Categoría</label>
                            <select v-model="form.category"
                                class="mt-1 block w-full rounded-xl border-slate-700 bg-[#0E1525] text-white text-xs">
                                <option value="platform">Plataforma Balotix</option>
                                <option value="service">Servicio Propio</option>
                                <option value="sponsor">Patrocinador</option>
                            </select>
                        </div>

                        <div>
                            <label class="block text-[11px] font-semibold text-slate-300">Marca / Patrocinador *</label>
                            <input v-model="form.sponsor_name" type="text" required
                                placeholder="Ej: Balotix / Orso Bruno"
                                class="mt-1 block w-full rounded-xl border-slate-700 bg-[#0E1525] text-white text-xs" />
                        </div>
                    </div>

                    <div>
                        <label class="block text-[11px] font-semibold text-slate-300">Título del Comercial *</label>
                        <input v-model="form.title" type="text" required
                            placeholder="Ej: ¡Crea tu propio Bingo en línea hoy!"
                            class="mt-1 block w-full rounded-xl border-slate-700 bg-[#0E1525] text-white text-xs" />
                    </div>

                    <div>
                        <label class="block text-[11px] font-semibold text-slate-300">Subir Video MP4 / WebM (Máx. 200
                            MB)</label>
                        <input ref="fileInputRef" type="file" accept="video/mp4,video/webm,video/quicktime"
                            @change="handleFileSelect"
                            class="mt-1 block w-full text-xs text-slate-300 file:mr-3 file:py-1.5 file:px-3 file:rounded-lg file:border-0 file:text-xs file:font-semibold file:bg-blue-600 file:text-white hover:file:bg-blue-500" />
                    </div>

                    <div>
                        <label class="block text-[11px] font-semibold text-slate-300">O URL directa de Video MP4
                            (opcional)</label>
                        <input v-model="form.video_url" type="url" placeholder="https://..."
                            class="mt-1 block w-full rounded-xl border-slate-700 bg-[#0E1525] text-white text-xs" />
                    </div>

                    <div class="grid grid-cols-2 gap-3">
                        <div>
                            <label class="block text-[11px] font-semibold text-slate-300">Texto Botón (CTA)</label>
                            <input v-model="form.cta_label" type="text" placeholder="Ej: Cotizar ahora"
                                class="mt-1 block w-full rounded-xl border-slate-700 bg-[#0E1525] text-white text-xs" />
                        </div>

                        <div>
                            <label class="block text-[11px] font-semibold text-slate-300">Enlace Botón (URL)</label>
                            <input v-model="form.cta_url" type="url" placeholder="https://..."
                                class="mt-1 block w-full rounded-xl border-slate-700 bg-[#0E1525] text-white text-xs" />
                        </div>
                    </div>

                    <button type="submit" :disabled="form.processing"
                        class="w-full py-2.5 rounded-xl bg-emerald-600 hover:bg-emerald-500 disabled:opacity-60 text-white font-bold text-xs transition">
                        {{ form.processing ? `Subiendo (${uploadProgress}%)...` : 'Publicar Comercial en Parrilla' }}
                    </button>
                </form>
            </div>

            <!-- Listado de Comerciales Activos (7 cols) -->
            <div class="lg:col-span-7 space-y-4">
                <div v-for="ad in ads" :key="ad.id"
                    class="rounded-2xl border border-slate-800 bg-[#0B0F19]/90 p-4 flex flex-col sm:flex-row gap-4 items-start sm:items-center">
                    <video :src="ad.resolved_video_url" muted playsinline preload="metadata"
                        class="w-full sm:w-44 h-28 object-cover rounded-xl bg-black border border-slate-800 shrink-0"></video>

                    <div class="flex-1 min-w-0 space-y-1.5">
                        <div class="flex flex-wrap items-center gap-2">
                            <span
                                :class="['text-[10px] font-bold px-2 py-0.5 rounded-full border', categoryLabels[ad.category]?.cls]">
                                {{ categoryLabels[ad.category]?.text }}
                            </span>
                            <span class="text-[11px] text-slate-400">
                                {{ ad.room ? `Sala ${ad.room.code}` : '🌐 Todas las salas' }}
                            </span>
                        </div>

                        <h4 class="font-bold text-white text-sm truncate">{{ ad.title }}</h4>
                        <p class="text-xs text-slate-400">Patrocinador: <strong class="text-slate-200">{{
                                ad.sponsor_name
                                }}</strong></p>

                        <div class="pt-1 flex items-center gap-2">
                            <button type="button" @click="toggleAd(ad)"
                                :class="['px-2.5 py-1 rounded-lg text-xs font-semibold border transition', ad.is_active ? 'bg-emerald-500/15 text-emerald-300 border-emerald-500/30' : 'bg-slate-800 text-slate-400 border-slate-700']">
                                {{ ad.is_active ? '● Activo en bucle' : '○ Pausado' }}
                            </button>
                            <button type="button" @click="deleteAd(ad)"
                                class="px-2.5 py-1 rounded-lg bg-rose-600/20 hover:bg-rose-600/40 text-rose-300 text-xs font-semibold">
                                Eliminar
                            </button>
                        </div>
                    </div>
                </div>

                <div v-if="ads.length === 0"
                    class="rounded-2xl border border-slate-800 bg-[#0B0F19]/90 p-8 text-center text-xs text-slate-400">
                    Aún no has subido comerciales en video. Agrega el primero desde el formulario de la izquierda.
                </div>
            </div>
        </div>
    </AuthenticatedLayout>
</template>