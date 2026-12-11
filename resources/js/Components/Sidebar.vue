<script setup>
import { Link, usePage } from '@inertiajs/vue3';
import { computed } from 'vue';

// Obtenemos los props globales compartidos (settings y auth del usuario)
const page = usePage();
const settings = computed(() => page.props.settings || {});
const auth = computed(() => page.props.auth || {});

// Validamos si el usuario tiene el rol maestro (soporta ambos nombres en BD)
const isSuperAdmin = computed(() => {
    const roles = auth.value.user?.roles || [];
    return roles.includes('super-admin') || roles.includes('Super Administrador');
});

const hasRole = (role) => {
    return auth.value.user?.roles?.includes(role) || isSuperAdmin.value;
};

const hasPermission = (permission) => {
    return auth.value.user?.permissions?.includes(permission) || isSuperAdmin.value;
};
</script>

<template>
    <aside class="w-64 bg-slate-900 text-slate-300 flex flex-col min-h-screen border-r border-slate-800">
        <!-- Logo / Título dinámico heredado del motor -->
        <div class="p-6 border-b border-slate-800 flex items-center gap-3">
            <div class="h-8 w-8 rounded-lg flex items-center justify-center font-bold text-white"
                :style="{ backgroundColor: settings.colors?.primary || '#D99A24' }">
                ⚡
            </div>
            <span class="font-bold text-lg text-white truncate">{{ settings.site_name || 'Balotix 2.0' }}</span>
        </div>

        <!-- Enlaces de Navegación -->
        <nav class="flex-1 p-4 space-y-1 text-sm font-medium">
            <!-- Dashboard General -->
            <Link :href="route('dashboard')" class="flex items-center gap-3 px-4 py-2.5 rounded-lg transition-colors"
                :class="route().current('dashboard') ? 'bg-slate-800 text-white font-semibold' : 'hover:bg-slate-800/50 text-slate-400 hover:text-white'">
                📊 Dashboard
            </Link>

            <!-- SECCIÓN OPERACIÓN DE BINGOS -->
            <div class="pt-4 pb-2 text-xs font-semibold text-slate-500 uppercase tracking-wider">
                Operación Balotix
            </div>

            <!-- Panel Super Admin: Salas, Tarifas, Flyers y Comerciales Lobby -->
            <template v-if="isSuperAdmin">
                <Link :href="route('superadmin.bingo-rooms.index')"
                    class="flex items-center gap-3 px-4 py-2.5 rounded-lg transition-colors"
                    :class="route().current('superadmin.bingo-rooms.*') ? 'bg-slate-800 text-white font-semibold' : 'hover:bg-slate-800/50 text-slate-400 hover:text-white'">
                    🎱 Salas & Flyers (SuperAdmin)
                </Link>

                <Link v-if="route().has('superadmin.lobby-ads.index')" :href="route('superadmin.lobby-ads.index')"
                    class="flex items-center gap-3 px-4 py-2.5 rounded-lg transition-colors"
                    :class="route().current('superadmin.lobby-ads.*') ? 'bg-slate-800 text-white font-semibold' : 'hover:bg-slate-800/50 text-slate-400 hover:text-white'">
                    🎬 Comerciales Lobby (30s)
                </Link>
            </template>

            <!-- Panel de Administración del Motor -->
            <template v-if="isSuperAdmin || hasPermission('configurar motor')">
                <div class="pt-4 pb-2 text-xs font-semibold text-slate-500 uppercase tracking-wider">
                    Administración
                </div>

                <Link :href="route('admin.settings.index')"
                    class="flex items-center gap-3 px-4 py-2.5 rounded-lg transition-colors"
                    :class="route().current('admin.settings.*') ? 'bg-slate-800 text-white font-semibold' : 'hover:bg-slate-800/50 text-slate-400 hover:text-white'">
                    ⚙️ Configuración del Motor
                </Link>
            </template>

            <!-- Enlace Panel de Roles y Permisos -->
            <template v-if="hasPermission('gestionar roles y permisos')">
                <Link :href="route('admin.roles.index')"
                    class="flex items-center gap-3 px-4 py-2.5 rounded-lg transition-colors"
                    :class="route().current('admin.roles.*') ? 'bg-slate-800 text-white font-semibold' : 'hover:bg-slate-800/50 text-slate-400 hover:text-white'">
                    🛡️ Roles y Permisos
                </Link>
            </template>

            <!-- Enlace Gestión de Usuarios (si existe la ruta en tu boilerplate) -->
            <template v-if="hasPermission('gestionar usuarios') && route().has('admin.users.index')">
                <Link :href="route('admin.users.index')"
                    class="flex items-center gap-3 px-4 py-2.5 rounded-lg transition-colors"
                    :class="route().current('admin.users.*') ? 'bg-slate-800 text-white font-semibold' : 'hover:bg-slate-800/50 text-slate-400 hover:text-white'">
                    👥 Usuarios
                </Link>
            </template>

            <!-- Módulos Transversales Dinámicos -->
            <div class="pt-4 pb-2 text-xs font-semibold text-slate-500 uppercase tracking-wider">
                Módulos del Sistema
            </div>

            <!-- Módulo PQRS -->
            <template v-if="settings.modules_status?.pqr || isSuperAdmin">
                <Link v-if="route().has('admin.pqrs.index')" :href="route('admin.pqrs.index')"
                    class="flex items-center gap-3 px-4 py-2.5 rounded-lg transition-colors"
                    :class="route().current('admin.pqrs.*') ? 'bg-slate-800 text-white font-semibold' : 'hover:bg-slate-800/50 text-slate-400 hover:text-white'">
                    💬 Soporte y PQRS
                </Link>
            </template>

            <!-- Módulo Legal -->
            <template v-if="settings.modules_status?.legal || isSuperAdmin">
                <Link v-if="route().has('admin.legal.index')" :href="route('admin.legal.index')"
                    class="flex items-center gap-3 px-4 py-2.5 rounded-lg transition-colors"
                    :class="route().current('admin.legal.*') ? 'bg-slate-800 text-white font-semibold' : 'hover:bg-slate-800/50 text-slate-400 hover:text-white'">
                    ⚖️ Documentación Legal
                </Link>
                <Link v-if="route().has('admin.avales.index')" :href="route('admin.avales.index')"
                    :class="route().current('admin.avales.*') ? 'bg-slate-800 text-white font-semibold' : 'hover:bg-slate-800/50 text-slate-400 hover:text-white'"
                    class="flex items-center gap-2.5 px-3 py-2 rounded-lg text-xs transition">
                    <span>Avales</span>
                </Link>
            </template>
        </nav>

        <!-- Pie del Sidebar con info de usuario -->
        <div class="p-4 border-t border-slate-800 text-xs text-slate-500 flex items-center justify-between">
            <span class="truncate">{{ auth.user?.name || 'Invitado' }}</span>
            <span class="px-2 py-0.5 rounded bg-slate-800 text-slate-300 font-mono">v2.0</span>
        </div>
    </aside>
</template>