<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

class PermissionSeeder extends Seeder
{
    public function run(): void
    {
        // Limpiar caché de Spatie antes y después de sembrar
        app()[PermissionRegistrar::class]->forgetCachedPermissions();

        // 1. Permisos transversales del motor + permisos operativos de Balotix 2.0
        $permissions = [
            // Motor transversal
            'ver dashboard',
            'gestionar configuracion',
            'gestionar usuarios',
            'gestionar roles y permisos',
            'gestionar pqr',
            'gestionar pqrs',
            'gestionar documentos legales',

            // Operación Balotix 2.0
            'gestionar tarifas bingo',
            'ver auditoria salas',
            'gestionar publicidad lobby',
        ];

        foreach ($permissions as $permission) {
            Permission::firstOrCreate([
                'name' => $permission,
                'guard_name' => 'web',
            ]);
        }

        // 2. Rol Super Administrador con acceso total
        $superAdminRole = Role::firstOrCreate([
            'name' => 'Super Administrador',
            'guard_name' => 'web',
        ]);
        $superAdminRole->syncPermissions(Permission::all());

        // 3. Rol Usuario estándar
        $userRole = Role::firstOrCreate([
            'name' => 'Usuario',
            'guard_name' => 'web',
        ]);
        $userRole->syncPermissions([
            'ver dashboard',
            'gestionar pqr',
        ]);

        // 4. Rol Organizador de Salas (listo para asignar desde la matriz)
        Role::firstOrCreate([
            'name' => 'Organizador',
            'guard_name' => 'web',
        ]);

        app()[PermissionRegistrar::class]->forgetCachedPermissions();
    }
}
