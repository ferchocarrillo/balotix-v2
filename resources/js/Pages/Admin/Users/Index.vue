<script setup>
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue';
import { Head, useForm, router } from '@inertiajs/vue3';
import { ref } from 'vue';

defineProps({
    users: Array,
    roles: Array,
});

const showCreateModal = ref(false);
const editingUser = ref(null);

// Formulario para crear o editar usuario
const form = useForm({
    name: '',
    email: '',
    password: '',
    role: '',
});

const openCreateModal = () => {
    editingUser.value = null;
    form.reset();
    showCreateModal.value = true;
};

const openEditModal = (user) => {
    editingUser.value = user;
    form.name = user.name;
    form.email = user.email;
    form.password = '';
    form.role = user.roles[0]?.name || '';
    showCreateModal.value = true;
};

const submit = () => {
    if (editingUser.value) {
        form.put(route('admin.users.update', editingUser.value.id), {
            preserveScroll: true,
            onSuccess: () => {
                showCreateModal.value = false;
                form.reset();
            },
        });
    } else {
        form.post(route('admin.users.store'), {
            preserveScroll: true,
            onSuccess: () => {
                showCreateModal.value = false;
                form.reset();
            },
        });
    }
};

const deleteUser = (id) => {
    if (confirm('¿Estás seguro de eliminar este usuario?')) {
        router.delete(route('admin.users.destroy', id), {
            preserveScroll: true,
        });
    }
};
</script>

<template>

    <Head title="Gestión de Usuarios" />

    <AuthenticatedLayout>
        <template #header>
            <h2 class="font-semibold text-xl text-gray-800 leading-tight">
                👥 Gestión de Usuarios del Sistema
            </h2>
        </template>

        <div class="py-12 space-y-8 max-w-7xl mx-auto sm:px-6 lg:px-8">

            <!-- Botón para abrir el Modal de Creación -->
            <div class="flex justify-between items-center">
                <h3 class="text-lg font-medium text-gray-900">Listado de Usuarios Registrados</h3>
                <button @click="openCreateModal"
                    class="bg-slate-900 text-white px-4 py-2 rounded-md text-sm font-semibold hover:bg-slate-800">
                    + Nuevo Usuario
                </button>
            </div>

            <!-- Tabla de Usuarios -->
            <div class="bg-white p-6 shadow-sm sm:rounded-lg overflow-x-auto">
                <table class="min-w-full divide-y divide-gray-200">
                    <thead>
                        <tr class="bg-gray-50 text-left text-xs font-semibold text-gray-500 uppercase tracking-wider">
                            <th class="px-6 py-3">Nombre</th>
                            <th class="px-6 py-3">Correo Electrónico</th>
                            <th class="px-6 py-3">Rol Asignado</th>
                            <th class="px-6 py-3">Acciones</th>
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
                            <td class="px-6 py-4 space-x-3">
                                <button @click="openEditModal(user)"
                                    class="text-indigo-600 hover:underline text-xs font-semibold">Editar</button>
                                <button @click="deleteUser(user.id)"
                                    class="text-red-600 hover:underline text-xs font-semibold">Eliminar</button>
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>

            <!-- Modal para Crear / Editar Usuario -->
            <div v-if="showCreateModal" class="fixed inset-0 bg-black/50 flex items-center justify-center z-50 p-4">
                <div class="bg-white p-6 rounded-lg max-w-md w-full space-y-4">
                    <h3 class="font-bold text-lg">{{ editingUser ? 'Editar Usuario' : 'Crear Nuevo Usuario' }}</h3>

                    <form @submit.prevent="submit" class="space-y-4">
                        <div>
                            <label class="block text-sm font-medium text-gray-700">Nombre Completo</label>
                            <input type="text" v-model="form.name"
                                class="mt-1 block w-full border-gray-300 rounded-md shadow-sm text-sm" required />
                            <div v-if="form.errors.name" class="text-red-600 text-xs mt-1">{{ form.errors.name }}</div>
                        </div>

                        <div>
                            <label class="block text-sm font-medium text-gray-700">Correo Electrónico</label>
                            <input type="email" v-model="form.email"
                                class="mt-1 block w-full border-gray-300 rounded-md shadow-sm text-sm" required />
                            <div v-if="form.errors.email" class="text-red-600 text-xs mt-1">{{ form.errors.email }}
                            </div>
                        </div>

                        <div>
                            <label class="block text-sm font-medium text-gray-700">Contraseña {{ editingUser ? '(Déjalo en blanco para mantener la actual)' : '' }}</label>
                            <input type="password" v-model="form.password"
                                class="mt-1 block w-full border-gray-300 rounded-md shadow-sm text-sm"
                                :required="!editingUser" />
                            <div v-if="form.errors.password" class="text-red-600 text-xs mt-1">{{ form.errors.password
                                }}</div>
                        </div>

                        <div>
                            <label class="block text-sm font-medium text-gray-700">Rol del Sistema</label>
                            <select v-model="form.role"
                                class="mt-1 block w-full border-gray-300 rounded-md shadow-sm text-sm" required>
                                <option value="" disabled>Selecciona un rol</option>
                                <option v-for="role in roles" :key="role.id" :value="role.name">{{ role.name }}</option>
                            </select>
                            <div v-if="form.errors.role" class="text-red-600 text-xs mt-1">{{ form.errors.role }}</div>
                        </div>

                        <div class="flex justify-end gap-2 pt-2">
                            <button type="button" @click="showCreateModal = false"
                                class="px-4 py-2 bg-gray-200 text-gray-700 rounded text-sm">Cancelar</button>
                            <button type="submit"
                                class="px-4 py-2 bg-slate-900 text-white rounded text-sm font-semibold">Guardar</button>
                        </div>
                    </form>
                </div>
            </div>

        </div>
    </AuthenticatedLayout>
</template>