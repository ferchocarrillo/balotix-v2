<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Inertia\Inertia;
use Spatie\Permission\Models\Role;

class CommercialApprovalController extends Controller
{
    private const VALID_STATUSES = [
        'verificando_contacto',
        'pendiente_revision',
        'aprobado_comercial',
        'rechazado',
    ];

    public function index(Request $request)
    {
        $status = (string) $request->query('status', 'todos');
        $search = trim((string) $request->query('search', ''));

        $baseQuery = User::query()
            ->whereIn('commercial_approval_status', self::VALID_STATUSES);

        $query = clone $baseQuery;

        if ($status !== '' && $status !== 'todos') {
            $query->where('commercial_approval_status', $status);
        }

        if ($search !== '') {
            $query->where(function ($q) use ($search) {
                $like = "%{$search}%";
                $q->where('name', 'like', $like)
                    ->orWhere('email', 'like', $like)
                    ->orWhere('commercial_full_name', 'like', $like)
                    ->orWhere('commercial_document_number', 'like', $like)
                    ->orWhere('commercial_location', 'like', $like)
                    ->orWhere('commercial_contact_email', 'like', $like)
                    ->orWhere('commercial_contact_whatsapp', 'like', $like);
            });
        }

        $solicitudes = $query
            ->orderByRaw("CASE commercial_approval_status
                WHEN 'pendiente_revision' THEN 1
                WHEN 'verificando_contacto' THEN 2
                WHEN 'rechazado' THEN 3
                WHEN 'aprobado_comercial' THEN 4
                ELSE 5 END")
            ->orderByDesc('updated_at')
            ->get()
            ->map(function (User $u) {
                return [
                    'id' => $u->id,
                    'name' => $u->name,
                    'email' => $u->email,
                    'roles' => $u->getRoleNames()->values(),
                    'commercial_approval_status' => $u->commercial_approval_status,
                    'commercial_full_name' => $u->commercial_full_name,
                    'commercial_document_number' => $u->commercial_document_number,
                    'commercial_location' => $u->commercial_location,
                    'commercial_contact_email' => $u->commercial_contact_email,
                    'commercial_contact_whatsapp' => $u->commercial_contact_whatsapp,
                    'commercial_channel' => $u->commercial_channel,
                    'commercial_frequency' => $u->commercial_frequency,
                    'has_document' => !empty($u->commercial_id_document_path) && Storage::disk('local')->exists($u->commercial_id_document_path),
                    'commercial_terms_accepted_at' => optional($u->commercial_terms_accepted_at)->format('Y-m-d H:i'),
                    'commercial_email_verified_at' => optional($u->commercial_email_verified_at)->format('Y-m-d H:i'),
                    'commercial_whatsapp_verified_at' => optional($u->commercial_whatsapp_verified_at)->format('Y-m-d H:i'),
                    'updated_at' => optional($u->updated_at)->format('Y-m-d H:i'),
                ];
            });

        $counts = [
            'todos' => (clone $baseQuery)->count(),
            'pendiente_revision' => (clone $baseQuery)->where('commercial_approval_status', 'pendiente_revision')->count(),
            'verificando_contacto' => (clone $baseQuery)->where('commercial_approval_status', 'verificando_contacto')->count(),
            'aprobado_comercial' => (clone $baseQuery)->where('commercial_approval_status', 'aprobado_comercial')->count(),
            'rechazado' => (clone $baseQuery)->where('commercial_approval_status', 'rechazado')->count(),
        ];

        return Inertia::render('Admin/Avales/Index', [
            'solicitudes' => $solicitudes,
            'counts' => $counts,
            'filters' => [
                'status' => $status,
                'search' => $search,
            ],
        ]);
    }

    public function document(User $user)
    {
        $path = $user->commercial_id_document_path;

        if (!$path || !Storage::disk('local')->exists($path)) {
            abort(404, 'Documento de soporte no encontrado.');
        }

        return Storage::disk('local')->response($path);
    }

    public function approve(User $user)
    {
        $user->forceFill([
            'commercial_approval_status' => 'aprobado_comercial',
        ])->save();

        if (Role::where('name', 'Organizador')->exists() && !$user->hasRole('Organizador')) {
            $user->assignRole('Organizador');
        }

        $this->notifyDecision($user, true);

        return back()->with('success', "Aval comercial aprobado para {$user->name}.");
    }

    public function reject(User $user)
    {
        $user->forceFill([
            'commercial_approval_status' => 'rechazado',
        ])->save();

        $this->notifyDecision($user, false);

        return back()->with('success', "Solicitud de aval rechazada para {$user->name}.");
    }

    private function notifyDecision(User $user, bool $approved): void
    {
        $destino = $user->commercial_contact_email ?: $user->email;

        if (blank($destino)) {
            return;
        }

        $nombre = $user->commercial_full_name ?: $user->name;
        $asunto = $approved
            ? 'Tu Aval Comercial en Balotix 2.0 fue APROBADO'
            : 'Actualización sobre tu solicitud de Aval Comercial en Balotix 2.0';

        $cuerpo = $approved
            ? "Hola {$nombre},\n\nTu solicitud de Aval Comercial en Balotix 2.0 ha sido APROBADA. Ya tienes habilitado el rol de Organizador para gestionar tus salas comerciales desde tu panel.\n\nEquipo Balotix 2.0"
            : "Hola {$nombre},\n\nTu solicitud de Aval Comercial en Balotix 2.0 fue RECHAZADA tras la revisión de datos y soportes. Si necesitas actualizar tu información o volver a postularte, ingresa a tu panel.\n\nEquipo Balotix 2.0";

        try {
            Mail::raw($cuerpo, fn($message) => $message->to($destino)->subject($asunto));
        } catch (\Throwable $e) {
            Log::warning("No se pudo enviar correo de decisión de aval al usuario #{$user->id}: " . $e->getMessage());
        }
    }
}
