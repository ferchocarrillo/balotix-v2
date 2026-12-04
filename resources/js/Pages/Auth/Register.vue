<script setup>
import { ref, onMounted } from 'vue';
import GuestLayout from '@/Layouts/GuestLayout.vue';
import InputError from '@/Components/InputError.vue';
import InputLabel from '@/Components/InputLabel.vue';
import PrimaryButton from '@/Components/PrimaryButton.vue';
import TextInput from '@/Components/TextInput.vue';
import { Head, Link, useForm } from '@inertiajs/vue3';

const paquetePendiente = ref(null);

const form = useForm({
    name: '',
    email: '',
    password: '',
    password_confirmation: '',
});

const formatoCOP = (valor) => {
    return new Intl.NumberFormat('es-CO', {
        style: 'currency',
        currency: 'COP',
        maximumFractionDigits: 0,
    }).format(valor || 0);
};

onMounted(() => {
    try {
        const raw = sessionStorage.getItem('balotix_paquete_pendiente');
        if (raw) {
            paquetePendiente.value = JSON.parse(raw);
        }
    } catch {
        paquetePendiente.value = null;
    }
});

const submit = () => {
    form.post(route('register'), {
        onFinish: () => form.reset('password', 'password_confirmation'),
    });
};
</script>

<template>
    <GuestLayout>

        <Head title="Crear Cuenta — Balotix 2.0" />

        <div class="mb-5 text-center">
            <h1 class="text-xl font-bold text-white">Crea tu cuenta de Organizador</h1>
            <p class="mt-1 text-xs text-slate-300">
                Regístrate en segundos para gestionar tus salas y pagos en línea
            </p>
        </div>

        <div v-if="paquetePendiente"
            class="mb-5 rounded-xl border border-blue-500/40 bg-blue-950/40 p-3.5 text-xs text-blue-100">
            <div class="flex items-center justify-between font-bold text-blue-300">
                <span>Paquete seleccionado listo para activar</span>
                <span>{{ formatoCOP(paquetePendiente.total) }}</span>
            </div>
            <p class="mt-1 text-[11px] text-slate-300">
                {{ paquetePendiente.salas || 1 }} sala(s) • {{ paquetePendiente.rondas || 2 }} ronda(s) •
                {{ paquetePendiente.cartones || 30 }} cartones. Al crear tu cuenta pasarás directo al pago seguro con
                Wompi.
            </p>
        </div>

        <form @submit.prevent="submit" class="space-y-4">
            <div>
                <InputLabel for="name" value="Nombre completo o empresa" class="!text-slate-200 font-semibold" />

                <TextInput id="name" type="text"
                    class="mt-1 block w-full !bg-[#0E1525] !border-slate-700 !text-white placeholder-slate-500 focus:!border-blue-500 focus:!ring-blue-500"
                    v-model="form.name" placeholder="Ej: Eventos La Fortuna" required autofocus autocomplete="name" />

                <InputError class="mt-1.5" :message="form.errors.name" />
            </div>

            <div>
                <InputLabel for="email" value="Correo electrónico" class="!text-slate-200 font-semibold" />

                <TextInput id="email" type="email"
                    class="mt-1 block w-full !bg-[#0E1525] !border-slate-700 !text-white placeholder-slate-500 focus:!border-blue-500 focus:!ring-blue-500"
                    v-model="form.email" placeholder="tu@correo.com" required autocomplete="username" />

                <InputError class="mt-1.5" :message="form.errors.email" />
            </div>

            <div>
                <InputLabel for="password" value="Contraseña" class="!text-slate-200 font-semibold" />

                <TextInput id="password" type="password"
                    class="mt-1 block w-full !bg-[#0E1525] !border-slate-700 !text-white placeholder-slate-500 focus:!border-blue-500 focus:!ring-blue-500"
                    v-model="form.password" placeholder="Mínimo 8 caracteres" required autocomplete="new-password" />

                <InputError class="mt-1.5" :message="form.errors.password" />
            </div>

            <div>
                <InputLabel for="password_confirmation" value="Confirmar contraseña"
                    class="!text-slate-200 font-semibold" />

                <TextInput id="password_confirmation" type="password"
                    class="mt-1 block w-full !bg-[#0E1525] !border-slate-700 !text-white placeholder-slate-500 focus:!border-blue-500 focus:!ring-blue-500"
                    v-model="form.password_confirmation" placeholder="Repite tu contraseña" required
                    autocomplete="new-password" />

                <InputError class="mt-1.5" :message="form.errors.password_confirmation" />
            </div>

            <div class="pt-2 flex items-center justify-between gap-3">
                <Link :href="route('login')"
                    class="text-xs font-medium text-slate-300 underline hover:text-white focus:outline-none focus:ring-2 focus:ring-blue-500 rounded">
                    ¿Ya tienes cuenta? Inicia sesión
                </Link>

                <PrimaryButton
                    class="!bg-gradient-to-r !from-blue-600 !to-indigo-600 hover:!from-blue-500 hover:!to-indigo-500 !text-white !font-bold !px-5 !py-2.5 !rounded-xl shadow-lg shadow-blue-600/25"
                    :class="{ 'opacity-25': form.processing }" :disabled="form.processing">
                    {{ paquetePendiente ? 'Crear cuenta e ir a pagar' : 'Registrarme' }}
                </PrimaryButton>
            </div>
        </form>
    </GuestLayout>
</template>

<style scoped>
:deep(input:-webkit-autofill),
:deep(input:-webkit-autofill:hover),
:deep(input:-webkit-autofill:focus) {
    -webkit-text-fill-color: #ffffff !important;
    -webkit-box-shadow: 0 0 0px 1000px #0e1525 inset !important;
    transition: background-color 5000s ease-in-out 0s;
}
</style>