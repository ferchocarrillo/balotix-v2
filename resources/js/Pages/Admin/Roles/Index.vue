<script setup>
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue';
import { Head, useForm, router } from '@inertiajs/vue3';

const props = defineProps({
    roles: Array,
    permissions: Array,
    users: Array,
});

// Formulario para crear un rol
const roleForm = useForm({
    name: '',
});

const createRole = () => {
    roleForm.post(route('admin.roles.store'), {
        preserveScroll: true,
        onSuccess: () => roleForm.reset(),
    });
};

// Formulario para asignar rol a usuario
const assignForm = useForm({
    role: '',
});

const assignRole = (userId, roleName) => {
    assignForm.role = roleName;
    assignForm.post(route('admin.users.role.assign', userId), {
        preserveScroll: true,
    });
};

// Función para sincronizar los permisos de un rol al cambiar un checkbox
const togglePermission = (roleId, permissionName) => {
    const role = props.roles.find(r => r.id === roleId);
    if (!role) return;

    // Clonamos los nombres de permisos actuales del rol
    let currentPermissions = role.permissions.map(p => p.name);

    // Si ya lo tiene, lo removemos; si no lo tiene, lo agregamos
    if (currentPermissions.includes(permissionName)) {
        currentPermissions = currentPermissions.filter(p => p !== permissionName);
    } else {
        currentPermissions.push(permissionName);
    }

    // Enviamos la petición POST con Inertia al backend
    router.post(route('admin.roles.permissions.update', roleId), {
        permissions: currentPermissions
    }, {
        preserveScroll: true,
    });
};
</script>

<template>

    <Head title="Gestión de Roles y Permisos" />

    <AuthenticatedLayout>
        <template #header>
            <h2 class="font-semibold text-xl text-gray-800 leading-tight">
                🛡️ Control de Acceso: Roles y Permisos (RBAC)
            </h2>
        </template>

        <div class="py-12 space-y-8">
            <div class="max-w-7xl mx-auto sm:px-6 lg:px-8 space-y-6">

                <!-- Sección 1: Crear Rol -->
                <div class="bg-white p-6 shadow-sm sm:rounded-lg">
                    <h3 class="text-lg font-medium text-gray-900">Crear Nuevo Rol</h3>
                    <form @submit.prevent="createRole" class="mt-4 flex gap-4 max-w-xl">
                        <input type="text" v-model="roleForm.name" placeholder="Ej. Administrador, Moderador, Cajero"
                            class="border-gray-300 rounded-md shadow-sm flex-1" required />
                        <button type="submit"
                            class="bg-slate-900 text-white px-4 py-2 rounded-md text-sm font-semibold hover:bg-slate-800">
                            Crear Rol
                        </button>
                    </form>
                    <div v-if="roleForm.errors.name" class="text-red-600 text-sm mt-1">{{ roleForm.errors.name }}</div>
                </div>

                <!-- Sección 2: Matriz de Permisos por Rol -->
                <div class="bg-white p-6 shadow-sm sm:rounded-lg">
                    <h3 class="text-lg font-medium text-gray-900 mb-4">Matriz de Permisos por Rol</h3>

                    <div class="space-y-6">
                        <div v-for="role in roles" :key="role.id" class="border p-4 rounded-lg bg-gray-50">
                            <div class="flex justify-between items-center mb-3">
                                <span class="font-bold text-slate-800 text-base uppercase">{{ role.name }}</span>
                                <span class="text-xs text-gray-500 bg-white px-2.5 py-1 rounded border">
                                    {{ role.permissions.length }} permisos asignados
                                </span>
                            </div>

                            <!-- Listado de casillas (checkboxes) de permisos -->
                            <div class="grid grid-cols-1 sm:grid-cols-2 md:grid-cols-3 gap-3">
                                <label v-for="permission in permissions" :key="permission.id"
                                    class="flex items-center gap-2 text-sm bg-white p-2.5 rounded border shadow-sm cursor-pointer hover:border-indigo-300 transition-colors">
                                    <input type="checkbox" :checked="role.permissions.some(p => p.id === permission.id)"
                                        @change="togglePermission(role.id, permission.name)"
                                        class="rounded border-gray-300 text-indigo-600 shadow-sm focus:ring-indigo-500 h-4 w-4" />
                                    <span class="text-gray-700 font-medium">{{ permission.name }}</span>
                                </label>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- Sección 3: Listado de Usuarios y Asignación de Roles -->
                <div class="bg-white p-6 shadow-sm sm:rounded-lg">
                    <h3 class="text-lg font-medium text-gray-900 mb-4">Asignación de Roles a Usuarios</h3>

                    <div class="overflow-x-auto">
                        <table class="min-w-full divide-y divide-gray-200">
                            <thead>
                                <tr
                                    class="bg-gray-50 text-left text-xs font-semibold text-gray-500 uppercase tracking-wider">
                                    <th class="px-6 py-3">Usuario</th>
                                    <th class="px-6 py-3">Correo</th>
                                    <th class="px-6 py-3">Rol Actual</th>
                                    <th class="px-6 py-3">Acciones / Cambiar Rol</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-gray-200 text-sm">
                                <tr v-for="user in users" :key="user.id">
                                    <td class="px-6 py-4 font-medium text-gray-900">{{ user.name }}</td>
                                    <td class="px-6 py-4 text-gray-500">{{ user.email }}</td>
                                    <td class="px-6 py-4">
                                        <span
                                            class="px-2.5 py-1 rounded-full text-xs font-semibold bg-indigo-50 text-indigo-700">
                                            {{user.roles.map(r => r.name).join(', ') || 'Sin Rol'}}
                                        </span>
                                    </td>
                                    <td class="px-6 py-4 space-x-2">
                                        <button v-for="role in roles" :key="role.id"
                                            @click="assignRole(user.id, role.name)"
                                            class="text-xs bg-gray-100 hover:bg-slate-900 hover:text-white px-2.5 py-1 rounded border transition-colors">
                                            Asignar {{ role.name }}
                                        </button>
                                    </td>
                                </tr>
                            </tbody>
                        </table>
                    </div>
                </div>

            </div>
        </div>
    </AuthenticatedLayout>
</template>