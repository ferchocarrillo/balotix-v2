<script setup>
import { ref, onMounted } from 'vue';
import GuestLayout from '@/Layouts/GuestLayout.vue';
import InputError from '@/Components/InputError.vue';
import { Head, Link, useForm } from '@inertiajs/vue3';

defineProps({
    canResetPassword: {
        type: Boolean,
    },
    status: {
        type: String,
    },
});

const tienePendiente = ref(false);
const tipoPendiente = ref('');

onMounted(() => {
    if (sessionStorage.getItem('balotix_demo_pendiente')) {
        tienePendiente.value = true;
        tipoPendiente.value = 'Demo Técnica Gratuita (4 cartones)';
    } else if (sessionStorage.getItem('balotix_paquete_pendiente')) {
        tienePendiente.value = true;
        tipoPendiente.value = 'Paquete de Bingo configurado';
    }
});

const form = useForm({
    email: '',
    password: '',
    remember: false,
});

const submit = () => {
    form.post(route('login'), {
        onFinish: () => form.reset('password'),
    });
};
</script>

<template>
    <GuestLayout>
        <Head title="Iniciar Sesión — Balotix 2.0" />

        <div class="mb-6 text-center">
            <h1 class="text-2xl font-extrabold tracking-tight text-white">
                Panel de Organizadores
            </h1>
            <p class="mt-1.5 text-xs text-slate-400">
                Ingresa para administrar tus salas, rondas y cartones en vivo
            </p>
        </div>

        <!-- Aviso si trae una configuración o demo desde la Landing -->
        <div
            v-if="tienePendiente"
            class="mb-5 rounded-xl border border-blue-500/30 bg-blue-500/10 px-4 py-3 text-xs text-blue-200"
        >
            Inicia sesión para continuar con tu <strong>{{ tipoPendiente }}</strong>.
        </div>

        <div
            v-if="status"
            class="mb-4 rounded-xl border border-emerald-500/30 bg-emerald-500/10 px-4 py-3 text-xs font-medium text-emerald-300"
        >
            {{ status }}
        </div>

        <form @submit.prevent="submit" class="space-y-4">
            <div>
                <label for="email" class="block text-xs font-medium text-slate-300 mb-1.5">
                    Correo electrónico
                </label>
                <input
                    id="email"
                    type="email"
                    v-model="form.email"
                    placeholder="organizador@ejemplo.com"
                    class="w-full rounded-xl border border-slate-700 !bg-[#111827] px-4 py-2.5 text-sm !text-white placeholder-slate-500 focus:border-blue-500 focus:ring-blue-500 focus:outline-none"
                    required
                    autofocus
                    autocomplete="username"
                />
                <InputError class="mt-1.5 text-xs text-rose-400" :message="form.errors.email" />
            </div>

            <div>
                <div class="flex items-center justify-between mb-1.5">
                    <label for="password" class="block text-xs font-medium text-slate-300">
                        Contraseña
                    </label>
                    <Link
                        v-if="canResetPassword"
                        :href="route('password.request')"
                        class="text-xs text-blue-400 hover:text-blue-300 transition"
                    >
                        ¿Olvidaste tu contraseña?
                    </Link>
                </div>
                <input
                    id="password"
                    type="password"
                    v-model="form.password"
                    placeholder="••••••••"
                    class="w-full rounded-xl border border-slate-700 !bg-[#111827] px-4 py-2.5 text-sm !text-white placeholder-slate-500 focus:border-blue-500 focus:ring-blue-500 focus:outline-none"
                    required
                    autocomplete="current-password"
                />
                <InputError class="mt-1.5 text-xs text-rose-400" :message="form.errors.password" />
            </div>

            <div class="flex items-center justify-between pt-1">
                <label class="inline-flex items-center cursor-pointer">
                    <input
                        type="checkbox"
                        name="remember"
                        v-model="form.remember"
                        class="rounded border-slate-700 !bg-[#111827] text-blue-600 focus:ring-blue-500"
                    />
                    <span class="ms-2 text-xs text-slate-300">Mantener sesión iniciada</span>
                </label>
            </div>

            <button
                type="submit"
                :disabled="form.processing"
                :class="{ 'opacity-50 cursor-not-allowed': form.processing }"
                class="mt-2 w-full rounded-xl bg-gradient-to-r from-blue-600 to-indigo-600 py-3 text-sm font-bold text-white shadow-lg shadow-indigo-600/25 hover:from-blue-500 hover:to-indigo-500 transition"
            >
                {{ form.processing ? 'Ingresando...' : 'Ingresar a mi Panel' }}
            </button>
        </form>

        <div class="mt-6 border-t border-slate-800/80 pt-5 text-center text-xs text-slate-400">
            ¿Aún no tienes cuenta de organizador?
            <Link :href="route('register')" class="font-semibold text-blue-400 hover:text-blue-300 transition">
                Regístrate aquí
            </Link>
        </div>
    </GuestLayout>
</template>