<script setup>
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue';
import { Head, useForm, router } from '@inertiajs/vue3';

defineProps({
    documents: Array,
});

const form = useForm({
    title: '',
    type: 'Términos y Condiciones',
    pdf: null,
});

const submit = () => {
    form.post(route('admin.legal.store'), {
        preserveScroll: true,
        onSuccess: () => form.reset(),
    });
};

const deleteDoc = (id) => {
    if (confirm('¿Estás seguro de eliminar este documento legal?')) {
        router.delete(route('admin.legal.destroy', id), {
            preserveScroll: true,
        });
    }
};
</script>

<template>

    <Head title="Gestión de Documentos Legales" />

    <AuthenticatedLayout>
        <template #header>
            <h2 class="font-semibold text-xl text-white leading-tight">
                ⚖️ Gestión de Documentos Legales (PDF)
            </h2>
        </template>

        <div class="py-12 space-y-8 max-w-7xl mx-auto sm:px-6 lg:px-8">

            <!-- Formulario de Carga -->
            <div class="bg-white p-6 shadow-sm sm:rounded-lg">
                <h3 class="text-lg font-medium text-gray-900 mb-4">Cargar Nuevo Documento PDF</h3>

                <form @submit.prevent="submit" class="space-y-4 max-w-xl">
                    <div>
                        <label class="block font-medium text-sm text-gray-700">Título del Documento</label>
                        <input type="text" v-model="form.title" placeholder="Ej. Términos y Condiciones v2.0"
                            class="mt-1 block w-full border-gray-300 rounded-md shadow-sm" required />
                    </div>

                    <div>
                        <label class="block font-medium text-sm text-gray-700">Tipo</label>
                        <select v-model="form.type" class="mt-1 block w-full border-gray-300 rounded-md shadow-sm">
                            <option value="Términos y Condiciones">Términos y Condiciones</option>
                            <option value="Política de Privacidad">Política de Privacidad</option>
                            <option value="Aviso Legal">Aviso Legal</option>
                        </select>
                    </div>

                    <div>
                        <label class="block font-medium text-sm text-gray-700">Archivo PDF</label>
                        <input type="file" @input="form.pdf = $event.target.files[0]" accept="application/pdf"
                            class="mt-1 block w-full text-sm text-gray-500 file:mr-4 file:py-2 file:px-4 file:rounded-md file:border-0 file:text-sm file:font-semibold file:bg-slate-900 file:text-white hover:file:bg-slate-800"
                            required />
                        <div v-if="form.errors.pdf" class="text-red-600 text-xs mt-1">{{ form.errors.pdf }}</div>
                    </div>

                    <button type="submit"
                        class="bg-slate-900 text-white px-4 py-2 rounded-md text-sm font-semibold hover:bg-slate-800">
                        Subir y Registrar PDF
                    </button>
                </form>
            </div>

            <!-- Listado de Documentos Registrados -->
            <div class="bg-white p-6 shadow-sm sm:rounded-lg">
                <h3 class="text-lg font-medium text-gray-900 mb-4">Documentos Registrados en el Sistema</h3>

                <div class="overflow-x-auto">
                    <table class="min-w-full divide-y divide-gray-200">
                        <thead>
                            <tr
                                class="bg-gray-50 text-left text-xs font-semibold text-gray-500 uppercase tracking-wider">
                                <th class="px-6 py-3">Título</th>
                                <th class="px-6 py-3">Tipo</th>
                                <th class="px-6 py-3">Estado</th>
                                <th class="px-6 py-3">Acciones</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-gray-200 text-sm">
                            <tr v-for="doc in documents" :key="doc.id">
                                <td class="px-6 py-4 font-medium text-gray-900">{{ doc.title }}</td>
                                <td class="px-6 py-4 text-gray-500">{{ doc.type }}</td>
                                <td class="px-6 py-4">
                                    <span
                                        class="px-2.5 py-1 rounded-full text-xs font-semibold bg-green-100 text-green-800">Activo</span>
                                </td>
                                <td class="px-6 py-4 space-x-3">
                                    <a :href="`/storage/${doc.file_path}`" target="_blank"
                                        class="text-indigo-600 hover:underline text-xs font-semibold">Ver PDF</a>
                                    <button @click="deleteDoc(doc.id)"
                                        class="text-red-600 hover:underline text-xs font-semibold">Eliminar</button>
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </div>

        </div>
    </AuthenticatedLayout>
</template>