<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\LegalDocument;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Inertia\Inertia;

class LegalDocumentController extends Controller
{
    // Mostrar lista de documentos legales y formulario de subida
    public function index()
    {
        return Inertia::render('Admin/Legal/Index', [
            'documents' => LegalDocument::latest()->get(),
        ]);
    }

    // Registrar y subir el PDF
    public function store(Request $request)
    {
        $request->validate([
            'title' => 'required|string|max:255',
            'type' => 'required|string',
            'pdf' => 'required|mimes:pdf|max:10240', // Máximo 10MB
        ]);

        // Guardar el archivo PDF en la carpeta 'public/legal'
        $path = $request->file('pdf')->store('legal', 'public');

        LegalDocument::create([
            'title' => $request->title,
            'type' => $request->type,
            'file_path' => $path,
            'is_active' => true,
        ]);

        return redirect()->back()->with('success', 'Documento PDF cargado y registrado con éxito.');
    }

    // Eliminar documento
    public function destroy(LegalDocument $legalDocument)
    {
        // Borrar el archivo físico del storage
        if (Storage::disk('public')->exists($legalDocument->file_path)) {
            Storage::disk('public')->delete($legalDocument->file_path);
        }

        $legalDocument->delete();

        return redirect()->back()->with('success', 'Documento eliminado correctamente.');
    }
}
