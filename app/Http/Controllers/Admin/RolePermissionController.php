<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Spatie\Permission\Models\Role;
use Spatie\Permission\Models\Permission;
use App\Models\User;

class RolePermissionController extends Controller
{
    // Mostrar la vista de gestión de roles, permisos y asignación a usuarios
    public function index()
    {
        return Inertia::render('Admin/Roles/Index', [
            'roles' => Role::with('permissions')->get(),
            'permissions' => \Spatie\Permission\Models\Permission::all(), // <-- ¡Esto faltaba para listar los checkboxes!
            'users' => \App\Models\User::with('roles')->get(),           // <-- Esto para la tabla de usuarios
        ]);
    }

    // Crear un nuevo rol
    public function storeRole(Request $request)
    {
        $request->validate([
            'name' => 'required|string|unique:roles,name',
        ]);

        Role::create(['name' => $request->name]);

        return redirect()->back()->with('success', 'Rol creado con éxito.');
    }

    // Sincronizar permisos a un rol específico
    public function updateRolePermissions(Request $request, Role $role)
    {
        $request->validate([
            'permissions' => 'array',
            'permissions.*' => 'exists:permissions,name',
        ]);

        // Sincroniza los permisos que vienen del formulario
        $role->syncPermissions($request->permissions ?? []);

        return redirect()->back()->with('success', 'Permisos actualizados para el rol.');
    }

    // Asignar rol a un usuario
    public function assignRoleToUser(Request $request, User $user)
    {
        $request->validate([
            'role' => 'required|exists:roles,name',
        ]);

        $user->syncRoles([$request->role]);

        return redirect()->back()->with('success', 'Rol asignado al usuario correctamente.');
    }
}
