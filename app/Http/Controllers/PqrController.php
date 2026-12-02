<?php

namespace App\Http\Controllers;

use App\Models\Pqr;
use Illuminate\Http\Request;
use Inertia\Inertia;

class PqrController extends Controller
{
    // Vista para los usuarios (crear y ver sus propios tickets)
    public function index(Request $request)
    {
        $user = $request->user();

        // Si es admin, puede ver todo; si es usuario normal, solo lo suyo
        $pqrs = $user->hasRole('Super Administrador')
            ? Pqr::with('user')->latest()->get()
            : Pqr::where('user_id', $user->id)->latest()->get();

        return Inertia::render('Pqr/Index', [
            'pqrs' => $pqrs,
            'isAdmin' => $user->hasRole('Super Administrador'),
        ]);
    }

    // Guardar una nueva PQR enviada por el usuario
    public function store(Request $request)
    {
        $request->validate([
            'subject' => 'required|string|max:255',
            'type' => 'required|string|in:Petición,Queja,Reclamo,Sugerencia,Bug',
            'description' => 'required|string',
        ]);

        Pqr::create([
            'user_id' => $request->user()->id,
            'subject' => $request->subject,
            'type' => $request->type,
            'description' => $request->description,
            'status' => 'pendiente',
        ]);

        return redirect()->back()->with('success', 'Solicitud enviada con éxito.');
    }

    // Actualizar estado y respuesta (Exclusivo Administrador)
    public function update(Request $request, Pqr $pqr)
    {
        $request->validate([
            'status' => 'required|string|in:pendiente,en_revision,resuelto,cerrado',
            'admin_response' => 'nullable|string',
        ]);

        $pqr->update([
            'status' => $request->status,
            'admin_response' => $request->admin_response,
        ]);

        return redirect()->back()->with('success', 'PQRS actualizada correctamente.');
    }
}
