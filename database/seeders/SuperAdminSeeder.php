<?php

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

class SuperAdminSeeder extends Seeder
{
    public function run(): void
    {
        // Limpiar caché de Spatie Permissions antes de crear roles/permisos
        app()[PermissionRegistrar::class]->forgetCachedPermissions();

        // 1. Asegurar permisos base del panel administrativo y del motor de Bingo
        $permisos = [
            'gestionar roles y permisos',
            'gestionar usuarios',
            'gestionar configuracion',
            'gestionar documentos legales',
            'gestionar pqrs',
            'gestionar tarifas bingo',
            'ver auditoria salas',
        ];

        foreach ($permisos as $permiso) {
            Permission::firstOrCreate([
                'name' => $permiso,
                'guard_name' => 'web',
            ]);
        }

        // 2. Recuperar o crear el rol maestro 'Super Administrador' (evita duplicados)
        $rolSuperAdmin = Role::firstOrCreate([
            'name' => 'Super Administrador',
            'guard_name' => 'web',
        ]);

        $rolSuperAdmin->syncPermissions(Permission::all());

        // Crear también el rol 'organizador' para los clientes B2B que vayas habilitando
        Role::firstOrCreate([
            'name' => 'organizador',
            'guard_name' => 'web',
        ]);

        // 3. Crear o actualizar tu cuenta Super Admin
        $admin = User::updateOrCreate(
            ['email' => 'admin@balotix.com'],
            [
                'name' => 'Fernando Carrillo',
                'password' => Hash::make('Balotix2026*'),
                'email_verified_at' => now(),
            ]
        );

        // Asignar el rol de Super Administrador
        $admin->syncRoles([$rolSuperAdmin]);
    }
}
