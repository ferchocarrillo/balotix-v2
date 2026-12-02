<script setup>
import { ref, watch } from 'vue';
import QRCode from 'qrcode';
import Swal from 'sweetalert2';

const props = defineProps({
    show: Boolean,
    room: Object,
});

const emit = defineEmits(['close']);

const qrDataUrl = ref('');

watch(
    () => [props.show, props.room],
    async ([isOpen, currentRoom]) => {
        if (isOpen && currentRoom?.public_join_url) {
            qrDataUrl.value = await QRCode.toDataURL(currentRoom.public_join_url, {
                width: 1000,
                margin: 2,
                color: {
                    dark: '#0f172a',
                    light: '#ffffff',
                },
                errorCorrectionLevel: 'H', // Alta corrección por si luego pones logo en el centro
            });
        }
    },
    { immediate: true }
);

const copyLink = async () => {
    if (!props.room?.public_join_url) return;
    await navigator.clipboard.writeText(props.room.public_join_url);
    Swal.fire({
        toast: true,
        position: 'top-end',
        icon: 'success',
        title: 'Enlace copiado al portapapeles',
        showConfirmButton: false,
        timer: 2000,
    });
};

const downloadQr = () => {
    if (!qrDataUrl.value || !props.room) return;
    const link = document.createElement('a');
    link.href = qrDataUrl.value;
    link.download = `QR-${props.room.code}-${props.room.name.replace(/\s+/g, '_')}.png`;
    link.click();
};
</script>

<template>
    <div v-if="show && room"
        class="fixed inset-0 z-50 flex items-center justify-center bg-slate-900/70 backdrop-blur-sm p-4"
        @click.self="emit('close')">
        <div class="bg-white rounded-2xl shadow-2xl max-w-md w-full overflow-hidden border border-slate-200">
            <!-- Header -->
            <div class="bg-slate-900 text-white px-6 py-4 flex items-center justify-between">
                <div>
                    <span class="text-xs uppercase tracking-wider text-amber-400 font-semibold">
                        Acceso a Sala
                    </span>
                    <h3 class="text-lg font-bold truncate">{{ room.name }}</h3>
                </div>
                <button @click="emit('close')" class="text-slate-400 hover:text-white text-xl leading-none px-2">
                    ✕
                </button>
            </div>

            <!-- Body -->
            <div class="p-6 flex flex-col items-center text-center">
                <div class="bg-white p-3 rounded-xl border-2 border-slate-200 shadow-inner mb-4">
                    <img v-if="qrDataUrl" :src="qrDataUrl" :alt="`QR ${room.code}`" class="w-60 h-60 object-contain" />
                </div>

                <div class="mb-2">
                    <span
                        class="inline-block px-3 py-1 rounded-full bg-amber-100 text-amber-900 font-mono font-bold text-base tracking-widest">
                        {{ room.code }}
                    </span>
                </div>

                <p class="text-xs text-slate-500 break-all mb-5 px-2">
                    {{ room.public_join_url }}
                </p>

                <!-- Botones de acción -->
                <div class="grid grid-cols-2 gap-3 w-full">
                    <button type="button" @click="copyLink"
                        class="px-4 py-2.5 rounded-xl border border-slate-300 text-slate-700 font-semibold text-sm hover:bg-slate-50 transition">
                        Copiar Enlace
                    </button>
                    <button type="button" @click="downloadQr"
                        class="px-4 py-2.5 rounded-xl bg-emerald-600 text-white font-semibold text-sm hover:bg-emerald-700 shadow-sm transition">
                        Descargar PNG
                    </button>
                </div>
            </div>
        </div>
    </div>
</template>