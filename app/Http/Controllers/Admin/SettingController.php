<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Setting;
use Illuminate\Http\Request;
use Inertia\Inertia;

class SettingController extends Controller
{
    // Mostrar la vista de configuración en el panel de administración
    public function index()
    {
        $settings = Setting::first() ?? Setting::create([
            'site_name' => 'SaaS Boilerplate',
            'colors' => ['primary' => '#D99A24', 'secondary' => '#172A3D'],
            'modules_status' => ['pqr' => true, 'legal' => true],
        ]);

        return Inertia::render('Admin/Settings/Index', [
            'settings' => $settings
        ]);
    }

    // Actualizar los ajustes globales y los interruptores de módulos
    public function update(Request $request)
    {
        $settings = Setting::first();

        $validated = $request->validate([
            'site_name' => 'required|string|max:255',
            'colors' => 'required|array',
            'modules_status' => 'required|array',
        ]);

        $settings->update($validated);

        return redirect()->back()->with('success', 'Configuración actualizada con éxito.');
    }
}
