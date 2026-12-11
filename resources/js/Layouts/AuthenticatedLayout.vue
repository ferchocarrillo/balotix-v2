<script setup>
import { ref, computed } from 'vue';
import { Link, usePage } from '@inertiajs/vue3';

const sidebarAbiertoMovil = ref(false);
const menuUsuarioAbierto = ref(false);

const page = usePage();
const user = computed(() => page.props.auth?.user || {});

const esSuperAdmin = computed(() => {
    const roles = user.value?.roles || page.props.auth?.roles || [];
    const tieneRol = Array.isArray(roles) && roles.some((r) => {
        const nombre = typeof r === 'string' ? r : r?.name;
        return nombre === 'Super Administrador' || nombre === 'super-admin';
    });

    return tieneRol || Boolean(user.value?.is_super_admin);
});

const esRutaActiva = (patron) => {
    return route().current(patron);
};
</script>

<template>
    <div class="relative min-h-screen text-slate-100 selection:bg-blue-600 selection:text-white flex">
        <!-- Capa de Fondo Fija con Imagen y Velo de Contraste -->
        <div class="fixed inset-0 -z-20 bg-[#070B14]">
            <img src="/Imagenes/fondoBalotix.jpg" alt="Fondo Balotix 2.0"
                class="h-full w-full object-cover object-center" />
            <div class="absolute inset-0 bg-gradient-to-b from-[#070B14]/80 via-[#070B14]/75 to-[#070B14]/90" />
        </div>

        <!-- Overlay oscuro para Sidebar en móvil -->
        <div v-if="sidebarAbiertoMovil" @click="sidebarAbiertoMovil = false"
            class="fixed inset-0 z-40 bg-black/70 backdrop-blur-xs lg:hidden" />

        <!-- ================================================================= -->
        <!-- SIDEBAR LATERAL (Fijo en Desktop / Desplegable en Móvil)          -->
        <!-- ================================================================= -->
        <aside :class="sidebarAbiertoMovil ? 'translate-x-0' : '-translate-x-full lg:translate-x-0'"
            class="fixed inset-y-0 left-0 z-50 flex w-64 flex-col border-r border-slate-800/80 bg-[#0B0F19]/85 backdrop-blur-md transition-transform duration-200 ease-in-out">
            <!-- Cabecera del Sidebar con Logo Balotix 2.0 -->
            <div class="flex h-16 items-center justify-between border-b border-slate-800/80 px-5">
                <Link :href="route('dashboard')" class="flex items-center gap-2">
                    <div class="h-9 w-28 overflow-hidden rounded-lg">
                        <img src="/Imagenes/logoBalotix.png" alt="Balotix 2.0"
                            class="h-full w-full object-cover object-center" />
                    </div>
                    <span
                        class="rounded-md bg-blue-500/15 px-2 py-0.5 text-[11px] font-semibold text-blue-300 border border-blue-500/30">
                        2.0
                    </span>
                </Link>

                <button type="button" @click="sidebarAbiertoMovil = false"
                    class="rounded-lg p-1.5 text-slate-400 hover:bg-slate-800 hover:text-white lg:hidden">
                    ✕
                </button>
            </div>

            <!-- Navegación Principal del Sidebar -->
            <div class="flex-1 overflow-y-auto px-3 py-5 space-y-6">
                <!-- Sección 1: Operación Principal -->
                <div>
                    <p class="px-3 mb-2 text-[11px] font-bold uppercase tracking-wider text-slate-400">
                        Principal
                    </p>
                    <nav class="space-y-1">
                        <Link :href="route('dashboard')" :class="esRutaActiva('dashboard')
                            ? 'bg-gradient-to-r from-blue-600/25 to-indigo-600/15 text-blue-300 border-blue-500/40'
                            : 'text-slate-300 border-transparent hover:bg-slate-800/60 hover:text-white'"
                            class="flex items-center gap-3 rounded-xl border px-3 py-2.5 text-xs font-semibold transition">
                            <svg class="h-4 w-4 shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor"
                                stroke-width="2">
                                <path stroke-linecap="round" stroke-linejoin="round"
                                    d="M3 12l2-2m0 0l7-7 7 7M5 10v10a1 1 0 001 1h3m10-11l2 2m-2-2v10a1 1 0 01-1 1h-3m-6 0a1 1 0 001-1v-4a1 1 0 011-1h2a1 1 0 011 1v4a1 1 0 001 1m-6 0h6" />
                            </svg>
                            <span>{{ esSuperAdmin ? 'Consola Administrativa' : 'Mis Eventos y Salas' }}</span>
                        </Link>
                    </nav>
                </div>

                <!-- Sección 2: Administración Transversal (Solo Super Admin) -->
                <div v-if="esSuperAdmin">
                    <p class="px-3 mb-2 text-[11px] font-bold uppercase tracking-wider text-slate-400">
                        Administración SaaS
                    </p>
                    <nav class="space-y-1">
                        <Link :href="route('superadmin.bingo-rooms.index')" :class="esRutaActiva('superadmin.bingo-rooms.*')
                            ? 'bg-blue-600/25 text-blue-300 border-blue-500/40'
                            : 'text-slate-300 border-transparent hover:bg-slate-800/60 hover:text-white'"
                            class="flex items-center gap-3 rounded-xl border px-3 py-2.5 text-xs font-semibold transition">
                            <svg class="h-4 w-4 shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor"
                                stroke-width="2">
                                <path stroke-linecap="round" stroke-linejoin="round"
                                    d="M14.752 11.168l-3.197-2.132A1 1 0 0010 9.87v4.263a1 1 0 001.555.832l3.197-2.132a1 1 0 000-1.664z" />
                                <path stroke-linecap="round" stroke-linejoin="round"
                                    d="M21 12a9 9 0 11-18 0 9 9 0 0118 0z" />
                            </svg>
                            <span>Salas, Tarifas & Flyers</span>
                        </Link>

                        <Link :href="route('superadmin.lobby-ads.index')" :class="esRutaActiva('superadmin.lobby-ads.*')
                            ? 'bg-blue-600/25 text-blue-300 border-blue-500/40'
                            : 'text-slate-300 border-transparent hover:bg-slate-800/60 hover:text-white'"
                            class="flex items-center gap-3 rounded-xl border px-3 py-2.5 text-xs font-semibold transition">
                            <svg class="h-4 w-4 shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor"
                                stroke-width="2">
                                <path stroke-linecap="round" stroke-linejoin="round"
                                    d="M15 10l4.553-2.276A1 1 0 0121 8.618v6.764a1 1 0 01-1.447.894L15 14M5 18h8a2 2 0 002-2V8a2 2 0 00-2-2H5a2 2 0 00-2 2v8a2 2 0 002 2z" />
                            </svg>
                            <span>Comerciales Lobby (30s)</span>
                        </Link>

                        <Link :href="route('admin.users.index')" :class="esRutaActiva('admin.users.*')
                            ? 'bg-blue-600/25 text-blue-300 border-blue-500/40'
                            : 'text-slate-300 border-transparent hover:bg-slate-800/60 hover:text-white'"
                            class="flex items-center gap-3 rounded-xl border px-3 py-2.5 text-xs font-semibold transition">
                            <svg class="h-4 w-4 shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor"
                                stroke-width="2">
                                <path stroke-linecap="round" stroke-linejoin="round"
                                    d="M17 20h5v-2a3 3 0 00-5.356-1.857M17 20H7m10 0v-2c0-.656-.126-1.283-.356-1.857M7 20H2v-2a3 3 0 015.356-1.857M7 20v-2c0-.656.126-1.283.356-1.857m0 0a5.002 5.002 0 019.288 0M15 7a3 3 0 11-6 0 3 3 0 016 0z" />
                            </svg>
                            <span>Organizadores</span>
                        </Link>

                        <Link :href="route('admin.roles.index')" :class="esRutaActiva('admin.roles.*')
                            ? 'bg-blue-600/25 text-blue-300 border-blue-500/40'
                            : 'text-slate-300 border-transparent hover:bg-slate-800/60 hover:text-white'"
                            class="flex items-center gap-3 rounded-xl border px-3 py-2.5 text-xs font-semibold transition">
                            <svg class="h-4 w-4 shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor"
                                stroke-width="2">
                                <path stroke-linecap="round" stroke-linejoin="round"
                                    d="M9 12l2 2 4-4m5.618-4.016A11.955 11.955 0 0112 2.944a11.955 11.955 0 01-8.618 3.04A12.02 12.02 0 003 9c0 5.591 3.824 10.29 9 11.622 5.176-1.332 9-6.03 9-11.622 0-1.042-.133-2.052-.382-3.016z" />
                            </svg>
                            <span>Roles y Permisos</span>
                        </Link>

                        <Link :href="route('admin.settings.index')" :class="esRutaActiva('admin.settings.*')
                            ? 'bg-blue-600/25 text-blue-300 border-blue-500/40'
                            : 'text-slate-300 border-transparent hover:bg-slate-800/60 hover:text-white'"
                            class="flex items-center gap-3 rounded-xl border px-3 py-2.5 text-xs font-semibold transition">
                            <svg class="h-4 w-4 shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor"
                                stroke-width="2">
                                <path stroke-linecap="round" stroke-linejoin="round"
                                    d="M10.325 4.317c.426-1.756 2.924-1.756 3.35 0a1.724 1.724 0 002.573 1.066c1.543-.94 3.31.826 2.37 2.37a1.724 1.724 0 001.065 2.572c1.756.426 1.756 2.924 0 3.35a1.724 1.724 0 00-1.066 2.573c.94 1.543-.826 3.31-2.37 2.37a1.724 1.724 0 00-2.572 1.065c-.426 1.756-2.924 1.756-3.35 0a1.724 1.724 0 00-2.573-1.066c-1.543.94-3.31-.826-2.37-2.37a1.724 1.724 0 00-1.065-2.572c-1.756-.426-1.756-2.924 0-3.35a1.724 1.724 0 001.066-2.573c-.94-1.543.826-3.31 2.37-2.37.996.608 2.296.07 2.572-1.065z" />
                                <path stroke-linecap="round" stroke-linejoin="round"
                                    d="M15 12a3 3 0 11-6 0 3 3 0 016 0z" />
                            </svg>
                            <span>Configuración</span>
                        </Link>

                        <Link :href="route('admin.legal.index')" :class="esRutaActiva('admin.legal.*')
                            ? 'bg-blue-600/25 text-blue-300 border-blue-500/40'
                            : 'text-slate-300 border-transparent hover:bg-slate-800/60 hover:text-white'"
                            class="flex items-center gap-3 rounded-xl border px-3 py-2.5 text-xs font-semibold transition">
                            <svg class="h-4 w-4 shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor"
                                stroke-width="2">
                                <path stroke-linecap="round" stroke-linejoin="round"
                                    d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z" />
                            </svg>
                            <span>Documentos Legales</span>
                        </Link>
                        <Link v-if="route().has('admin.avales.index')" :href="route('admin.avales.index')" :class="esRutaActiva('admin.avales.*')
                            ? 'bg-blue-600/25 text-blue-300 border-blue-500/40'
                            : 'text-slate-300 border-transparent hover:bg-slate-800/60 hover:text-white'"
                            class="flex items-center gap-3 rounded-xl border px-3 py-2.5 text-xs font-semibold transition">
                            <svg class="h-4 w-4 shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor"
                                stroke-width="2">
                                <path stroke-linecap="round" stroke-linejoin="round"
                                    d="M9 12l2 2 4-4m5.618-4.016A11.955 11.955 0 0112 2.944a11.955 11.955 0 01-8.618 3.04A12.02 12.02 0 003 9c0 5.591 3.824 10.29 9 11.622 5.176-1.332 9-6.03 9-11.622 0-1.042-.133-2.052-.382-3.016z" />
                            </svg>
                            <span>Avales</span>
                        </Link>

                    </nav>
                </div>

                <!-- Sección 3: Soporte y Ayuda (Ambos Perfiles) -->
                <div>
                    <p class="px-3 mb-2 text-[11px] font-bold uppercase tracking-wider text-slate-400">
                        Atención y Cuenta
                    </p>
                    <nav class="space-y-1">
                        <Link :href="route('pqr.index')" :class="esRutaActiva('pqr.*')
                            ? 'bg-blue-600/25 text-blue-300 border-blue-500/40'
                            : 'text-slate-300 border-transparent hover:bg-slate-800/60 hover:text-white'"
                            class="flex items-center gap-3 rounded-xl border px-3 py-2.5 text-xs font-semibold transition">
                            <svg class="h-4 w-4 shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor"
                                stroke-width="2">
                                <path stroke-linecap="round" stroke-linejoin="round"
                                    d="M8 10h.01M12 10h.01M16 10h.01M9 16H5a2 2 0 01-2-2V6a2 2 0 012-2h14a2 2 0 012 2v8a2 2 0 01-2 2h-5l-5 5v-5z" />
                            </svg>
                            <span>Soporte / PQRS</span>
                        </Link>

                        <Link :href="route('profile.edit')" :class="esRutaActiva('profile.*')
                            ? 'bg-blue-600/25 text-blue-300 border-blue-500/40'
                            : 'text-slate-300 border-transparent hover:bg-slate-800/60 hover:text-white'"
                            class="flex items-center gap-3 rounded-xl border px-3 py-2.5 text-xs font-semibold transition">
                            <svg class="h-4 w-4 shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor"
                                stroke-width="2">
                                <path stroke-linecap="round" stroke-linejoin="round"
                                    d="M16 7a4 4 0 11-8 0 4 4 0 018 0zM12 14a7 7 0 00-7 7h14a7 7 0 00-7-7z" />
                            </svg>
                            <span>Mi Perfil</span>
                        </Link>
                    </nav>
                </div>
            </div>

            <!-- Pie del Sidebar con Usuario y Cerrar Sesión -->
            <div class="border-t border-slate-800/80 p-3.5">
                <div
                    class="flex items-center justify-between gap-2 rounded-xl border border-slate-800 bg-[#0E1525]/90 p-2.5">
                    <div class="flex items-center gap-2.5 min-w-0">
                        <div
                            class="flex h-8 w-8 shrink-0 items-center justify-center rounded-lg bg-blue-600/20 text-xs font-bold text-blue-400">
                            {{ user.name?.charAt(0)?.toUpperCase() || 'U' }}
                        </div>
                        <div class="truncate">
                            <div class="truncate text-xs font-bold text-white">{{ user.name }}</div>
                            <div class="truncate text-[10px] text-slate-400">
                                {{ esSuperAdmin ? 'Super Admin' : 'Organizador' }}
                            </div>
                        </div>
                    </div>

                    <Link :href="route('logout')" method="post" as="button" title="Cerrar Sesión"
                        class="rounded-lg p-1.5 text-slate-400 hover:bg-rose-500/15 hover:text-rose-400 transition">
                        <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                            <path stroke-linecap="round" stroke-linejoin="round"
                                d="M17 16l4-4m0 0l-4-4m4 4H7m6 4v1a3 3 0 01-3 3H6a3 3 0 01-3-3V7a3 3 0 013-3h4a3 3 0 013 3v1" />
                        </svg>
                    </Link>
                </div>
            </div>
        </aside>

        <!-- ================================================================= -->
        <!-- COLUMNA DERECHA (Topbar + Header de Vista + Contenido)            -->
        <!-- ================================================================= -->
        <div class="flex flex-1 flex-col lg:pl-64 min-w-0">
            <!-- Barra Superior (Móvil + Acciones Rápidas) -->
            <header
                class="sticky top-0 z-30 flex h-16 items-center justify-between border-b border-slate-800/80 bg-[#070B14]/75 px-4 sm:px-6 lg:px-8 backdrop-blur-md">
                <div class="flex items-center gap-3">
                    <!-- Botón Hamburguesa Móvil -->
                    <button type="button" @click="sidebarAbiertoMovil = true"
                        class="rounded-xl border border-slate-800 bg-[#0B0F19]/90 p-2 text-slate-300 hover:text-white lg:hidden">
                        <svg class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M4 6h16M4 12h16M4 18h16" />
                        </svg>
                    </button>

                    <!-- Logo visible solo en móvil cuando el sidebar está cerrado -->
                    <Link :href="route('dashboard')" class="flex items-center gap-2 lg:hidden">
                        <div class="h-8 w-24 overflow-hidden rounded-lg">
                            <img src="/Imagenes/logoBalotix.png" alt="Balotix 2.0"
                                class="h-full w-full object-cover object-center" />
                        </div>
                    </Link>
                </div>

                <!-- Derecha del Topbar -->
                <div class="flex items-center gap-3">
                    <Link href="/"
                        class="rounded-xl border border-slate-700/80 bg-[#0B0F19]/85 px-3 py-1.5 text-xs font-medium text-slate-200 hover:border-blue-400 hover:text-white backdrop-blur-sm transition">
                        Ver Landing ↗
                    </Link>

                    <div class="relative">
                        <button type="button" @click="menuUsuarioAbierto = !menuUsuarioAbierto"
                            class="inline-flex items-center gap-2 rounded-xl border border-slate-700/80 bg-[#0B0F19]/85 px-3 py-1.5 text-xs font-semibold text-slate-200 hover:border-slate-600 hover:text-white backdrop-blur-sm transition">
                            <span class="hidden sm:inline">{{ user.name }}</span>
                            <span class="sm:hidden">{{ user.name?.charAt(0)?.toUpperCase() || 'U' }}</span>
                            <svg class="h-3.5 w-3.5 text-slate-400" viewBox="0 0 20 20" fill="currentColor">
                                <path fill-rule="evenodd"
                                    d="M5.23 7.21a.75.75 0 011.06.02L10 11.168l3.71-3.938a.75.75 0 111.08 1.04l-4.25 4.5a.75.75 0 01-1.08 0l-4.25-4.5a.75.75 0 01.02-1.06z"
                                    clip-rule="evenodd" />
                            </svg>
                        </button>

                        <div v-if="menuUsuarioAbierto" @click.away="menuUsuarioAbierto = false"
                            class="absolute right-0 mt-2 w-44 origin-top-right rounded-xl border border-slate-800 bg-[#0E1525] py-1.5 shadow-2xl backdrop-blur-md z-50">
                            <Link :href="route('profile.edit')"
                                class="block px-4 py-2 text-xs font-medium text-slate-300 hover:bg-slate-800/70 hover:text-white transition">
                                Mi Perfil
                            </Link>
                            <div class="my-1 border-t border-slate-800" />
                            <Link :href="route('logout')" method="post" as="button"
                                class="block w-full text-left px-4 py-2 text-xs font-semibold text-rose-400 hover:bg-rose-500/10 transition">
                                Cerrar Sesión
                            </Link>
                        </div>
                    </div>
                </div>
            </header>

            <!-- Encabezado de Vista (Slot #header) -->
            <div v-if="$slots.header" class="border-b border-slate-800/70 bg-[#0B0F19]/65 backdrop-blur-md">
                <div class="mx-auto max-w-7xl px-4 py-5 sm:px-6 lg:px-8">
                    <slot name="header" />
                </div>
            </div>

            <!-- Contenido Principal -->
            <main class="flex-1">
                <slot />
            </main>
        </div>
    </div>
</template>