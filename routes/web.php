<?php

use App\Http\Controllers\Admin\CommercialApprovalController;
use App\Http\Controllers\Admin\LegalDocumentController;
use App\Http\Controllers\Admin\RolePermissionController;
use App\Http\Controllers\Admin\SettingController;
use App\Http\Controllers\Admin\UserController;
use App\Http\Controllers\BingoLiveController;
use App\Http\Controllers\BingoRoomCollectionController;
use App\Http\Controllers\PqrController;
use App\Http\Controllers\ProfileController;
use App\Http\Controllers\PublicBingoLobbyController;
use App\Http\Controllers\SuperAdmin\BingoLobbyAdController;
use App\Http\Controllers\SuperAdmin\BingoRoomController;
use App\Models\BingoRoom;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;
use Inertia\Inertia;

/*
|--------------------------------------------------------------------------
| Web Routes — Balotix 2.0
|--------------------------------------------------------------------------
*/

$obtenerTarifas = fn() => [
    'max_cartones_escala' => 5000,
    'pesos_por_punto' => 100,
    'paquete_default' => 'familiar',
    'paquetes' => [
        'familiar' => [
            'codigo' => 'familiar',
            'nombre' => 'Familiar y Amigos',
            'precio_base' => 10000,
            'salas_incluidas' => 1,
            'rondas_incluidas' => 1,
            'cartones_incluidos' => 15,
            'max_salas' => 1,
            'max_rondas' => 1,
            'max_cartones' => 15,
            'dias_incluidos' => 1,
            'max_dias' => 1,
            'precio_ronda_extra' => 0,
            'precio_bloque_cartones' => 0,
            'tamano_bloque_cartones' => 10,
            'precio_dia_extra' => 0,
            'requiere_aval' => false,
            'escala_puntos' => 1.0,
        ],
        'empresas' => [
            'codigo' => 'empresas',
            'nombre' => 'Empresas, Colegios y Oficinas',
            'precio_base' => 30000,
            'salas_incluidas' => 1,
            'rondas_incluidas' => 1,
            'cartones_incluidos' => 40,
            'max_salas' => 1,
            'max_rondas' => 3,
            'max_cartones' => 50,
            'dias_incluidos' => 1,
            'max_dias' => 1,
            'precio_ronda_extra' => 10000,
            'precio_bloque_cartones' => 5000,
            'tamano_bloque_cartones' => 10,
            'precio_dia_extra' => 0,
            'requiere_aval' => false,
            'escala_puntos' => 1.0,
        ],
        'eventos' => [
            'codigo' => 'eventos',
            'nombre' => 'Pequeños Eventos con Recaudo',
            'precio_base' => 80000,
            'salas_incluidas' => 1,
            'rondas_incluidas' => 1,
            'cartones_incluidos' => 100,
            'max_salas' => 1,
            'max_rondas' => 5,
            'max_cartones' => 5000,
            'dias_incluidos' => 1,
            'max_dias' => 1,
            'precio_ronda_extra' => 35000,
            'precio_bloque_cartones' => 5000,
            'tamano_bloque_cartones' => 10,
            'precio_dia_extra' => 0,
            'requiere_aval' => false,
            'escala_puntos' => 1.0,
        ],
    ],
    'bolsa' => [
        'codigo' => 'bolsa',
        'nombre' => 'Bolsa de Dinero Comercial',
        'recarga_minima' => 20000,
        'precio_apertura_sala' => 15000,
        'rondas_incluidas_sala' => 1,
        'precio_ronda_extra' => 12000,
        'precio_carton_fijo' => 450,
        'max_cartones_escala' => 5000,
        'requiere_aval' => true,
        'escala_puntos' => 0.25,
        'pesos_por_punto_comercial' => 4000,
    ],
];

$obtenerCanalesRecaudo = fn() => [
    'titular' => config('services.recaudo_directo.titular')
        ?: env('RECAUDO_TITULAR', 'Fernando Alexander Carrillo Leon'),
    'davivienda' => [
        'tipo' => config('services.recaudo_directo.davivienda.tipo')
            ?: env('RECAUDO_DAVIVIENDA_TIPO', 'Cuenta de Ahorros'),
        'numero' => config('services.recaudo_directo.davivienda.numero')
            ?: env('RECAUDO_DAVIPLATA_NUMERO', '4884 4140 9684'),
    ],
    'nequi' => [
        'numero' => config('services.recaudo_directo.nequi.numero')
            ?: env('RECAUDO_NEQUI_NUMERO', '3187200092'),
    ],
    'daviplata' => [
        'numero' => config('services.recaudo_directo.daviplata.numero')
            ?: env('RECAUDO_DAVIPLATA_NUMERO', '3112819811'),
    ],
    'bre_b' => [
        'llave' => config('services.recaudo_directo.bre_b.llave')
            ?: env('RECAUDO_BRE_B_LLAVE', '3112819811'),
    ],
];

/**
 * Vencimiento a 6 meses calendario por ciclo:
 * Enero (1) -> Junio (6), Marzo (3) -> Agosto (8), etc.
 */
$calcularVencimientoPuntos = fn(Carbon $fecha): Carbon => Carbon::create(
    $fecha->year + intdiv($fecha->month - 1 + 5, 12),
    (($fecha->month - 1 + 5) % 12) + 1,
    1
)->endOfMonth()->endOfDay();

$resolverCodigoPaquete = function (?string $codigo, array $tarifas): string {
    $map = [
        'familiar' => 'familiar',
        'familiar_amigos' => 'familiar',
        'empresas' => 'empresas',
        'empresas_colegios' => 'empresas',
        'oficinas' => 'empresas',
        'eventos' => 'eventos',
        'pequenos_eventos' => 'eventos',
        'evento' => 'eventos',
    ];

    $normalizado = Str::of((string) $codigo)->lower()->trim()->value();
    $resuelto = $map[$normalizado] ?? ($tarifas['paquete_default'] ?? 'familiar');

    return array_key_exists($resuelto, $tarifas['paquetes']) ? $resuelto : 'familiar';
};

$normalizarConfiguracionPaquete = function (array $paquete, array $tarifas) use ($resolverCodigoPaquete): array {
    $codigo = $resolverCodigoPaquete($paquete['paquete'] ?? ($paquete['modalidad'] ?? null), $tarifas);
    $tier = $tarifas['paquetes'][$codigo];

    $salasIncluidas = max(1, (int) $tier['salas_incluidas']);
    $rondasIncluidas = max(1, (int) $tier['rondas_incluidas']);
    $cartonesIncluidos = max(1, (int) $tier['cartones_incluidos']);
    $maxSalas = max($salasIncluidas, (int) $tier['max_salas']);
    $maxRondas = max($rondasIncluidas, (int) $tier['max_rondas']);
    $maxCartones = max($cartonesIncluidos, min((int) ($tarifas['max_cartones_escala'] ?? 5000), (int) $tier['max_cartones']));
    $tamanoBloque = max(1, (int) ($tier['tamano_bloque_cartones'] ?? 10));
    $diasIncluidos = max(1, (int) ($tier['dias_incluidos'] ?? 1));
    $maxDias = max($diasIncluidos, (int) ($tier['max_dias'] ?? 1));

    $salas = min($maxSalas, max($salasIncluidas, (int) ($paquete['salas'] ?? $salasIncluidas)));
    $rondas = min($maxRondas, max($rondasIncluidas, (int) ($paquete['rondas'] ?? $rondasIncluidas)));
    $cartonesCrudos = min($maxCartones, max($cartonesIncluidos, (int) ($paquete['cartones'] ?? $cartonesIncluidos)));

    if ($cartonesCrudos <= $cartonesIncluidos) {
        $cartones = $cartonesIncluidos;
    } else {
        $bloques = (int) ceil(($cartonesCrudos - $cartonesIncluidos) / $tamanoBloque);
        $cartones = min($maxCartones, $cartonesIncluidos + ($bloques * $tamanoBloque));
    }

    $dias = min($maxDias, max($diasIncluidos, (int) ($paquete['dias'] ?? $diasIncluidos)));

    return [
        'modalidad' => 'evento',
        'paquete' => $codigo,
        'paquete_nombre' => $tier['nombre'],
        'salas' => $salas,
        'rondas' => $rondas,
        'cartones' => $cartones,
        'dias' => $dias,
    ];
};

$calcularPrecioPaquete = function (array $paquete) use ($obtenerTarifas, $normalizarConfiguracionPaquete): int {
    $tarifas = $obtenerTarifas();
    $cfg = $normalizarConfiguracionPaquete($paquete, $tarifas);
    $tier = $tarifas['paquetes'][$cfg['paquete']];

    $extraRondas = max(0, $cfg['rondas'] - (int) $tier['rondas_incluidas']);
    $tamanoBloque = max(1, (int) ($tier['tamano_bloque_cartones'] ?? 10));
    $bloquesCartones = intdiv(max(0, $cfg['cartones'] - (int) $tier['cartones_incluidos']), $tamanoBloque);
    $extraDias = max(0, $cfg['dias'] - (int) ($tier['dias_incluidos'] ?? 1));

    $total = (int) $tier['precio_base'];
    $total += $extraRondas * (int) $tier['precio_ronda_extra'];
    $total += $bloquesCartones * (int) $tier['precio_bloque_cartones'];
    $total += $extraDias * (int) $tier['precio_dia_extra'];

    return max(0, $total);
};

$calcularConsumoBolsa = function (int $rondasExtra, int $cartonesAsignados, array $tarifas): int {
    $bolsa = $tarifas['bolsa'];
    $rondas = max(0, $rondasExtra);
    $cartones = max(0, min((int) ($bolsa['max_cartones_escala'] ?? 5000), $cartonesAsignados));

    $total = (int) $bolsa['precio_apertura_sala'];
    $total += $rondas * (int) $bolsa['precio_ronda_extra'];
    $total += $cartones * (int) $bolsa['precio_carton_fijo'];

    return $total;
};

/*
==========================================
| 1. RUTAS PÚBLICAS
==========================================
*/

Route::get('/', function () use ($obtenerTarifas) {
    $user = Auth::user();
    $cookieUsada = request()->cookie('balotix_landing_demo_used') === '1';

    return Inertia::render('Welcome', [
        'canLogin' => Route::has('login'),
        'canRegister' => Route::has('register'),
        'tarifas' => $obtenerTarifas(),
        'puedeUsarDemo' => ! $cookieUsada && ($user ? is_null($user->demo_used_at ?? null) : true),
    ]);
})->name('home');

Route::post('/demo/consumir', function (Request $request) {
    $cookieName = 'balotix_landing_demo_used';

    if ($user = $request->user()) {
        if (is_null($user->demo_used_at ?? null)) {
            $user->forceFill(['demo_used_at' => now()])->save();
        }
    }

    return response()
        ->json(['ok' => true, 'puedeUsarDemo' => false])
        ->cookie($cookieName, '1', 60 * 24 * 365);
})->middleware('throttle:20,1')->name('demo.consume');

// Documentación legal pública (Términos, Condiciones y Política de Tratamiento de Datos)
Route::get('/terminos-y-condiciones', function () {
    $document = \App\Models\LegalDocument::where('is_active', true)->latest()->first();

    return Inertia::render('Legal/View', [
        'document' => $document,
    ]);
})->name('legal.public');

// Puerta de entrada pública por QR (Sala de Espera, Comerciales en Video, Cuenta Regresiva y Consulta de Cartones)
Route::get('/sala/{code}', [PublicBingoLobbyController::class, 'show'])->name('bingo.public-entry');
Route::post('/sala/{code}/reservar', [PublicBingoLobbyController::class, 'reserveCards'])->name('bingo.public-reserve');

// Mesa de Juego en Vivo Pública y Canto de ¡BINGO! con desempate al microsegundo
Route::get('/sala/{code}/jugar', [BingoLiveController::class, 'play'])->name('bingo.live-play');
Route::get('/sala/{code}/estado', [BingoLiveController::class, 'state'])->name('bingo.state');
Route::post('/sala/{code}/heartbeat', [BingoLiveController::class, 'heartbeat'])->name('bingo.heartbeat');
Route::post('/sala/{code}/claim-bingo', [BingoLiveController::class, 'claimBingo'])->name('bingo.claim');
Route::post('/sala/{code}/cambiar-carton', [BingoLiveController::class, 'swapCard'])->middleware('throttle:15,1')->name('bingo.swap-card');
Route::post('/sala/{code}/votar-patron', [BingoLiveController::class, 'votePattern'])->name('bingo.vote-pattern');

// Telemetría pública de comerciales en la sala de espera (impresiones y clics CTA)
Route::post('/lobby-ads/{lobbyAd}/impression', [BingoLobbyAdController::class, 'registerImpression'])->name('lobby-ads.impression');
Route::post('/lobby-ads/{lobbyAd}/click', [BingoLobbyAdController::class, 'registerClick'])->name('lobby-ads.click');

/*
==========================================
| 2. RUTAS DE USUARIO / ORGANIZADOR (Autenticadas)
==========================================
*/

Route::middleware(['auth', 'verified'])->group(function () use (
    $obtenerTarifas,
    $obtenerCanalesRecaudo,
    $normalizarConfiguracionPaquete,
    $calcularPrecioPaquete,
    $calcularConsumoBolsa
) {
    Route::get('/dashboard', function () use ($obtenerTarifas, $obtenerCanalesRecaudo) {
        $user = Auth::user();

        $salasOrganizador = BingoRoom::where(function ($q) use ($user) {
            $q->where('admin_id', $user->id)->orWhere('created_by', $user->id);
        })
            ->where('name', 'not like', 'Recarga Bolsa Comercial — %')
            ->where(function ($q) {
                $q->whereNull('payment_reference')->orWhere('payment_reference', 'not like', 'REC-%');
            })
            ->latest()
            ->get()
            ->map(fn(BingoRoom $room) => [
                'id' => $room->id,
                'codigo' => $room->code,
                'nombre' => $room->name,
                'estado' => $room->status,
                'cartones_aprobados' => 0,
                'capacidad_cartones' => $room->max_cards_allowed ?? 0,
                'ronda_actual' => $room->current_round ?? 1,
            ]);

        return Inertia::render('Dashboard', [
            'tarifas' => $obtenerTarifas(),
            'puedeUsarDemo' => is_null($user->demo_used_at ?? null),
            'salasOrganizador' => $salasOrganizador,
            'canalesRecaudo' => $obtenerCanalesRecaudo(),
            'avalComercial' => [
                'estado' => $user->commercial_approval_status ?? 'no_solicitado',
                'saldo_bolsa' => (int) ($user->wallet_balance ?? 0),
                'email_verificado_otp' => ! is_null($user->commercial_email_verified_at ?? null),
                'whatsapp_verificado_otp' => ! is_null($user->commercial_whatsapp_verified_at ?? null),
            ],
        ]);
    })->name('dashboard');

    // Aval Comercial (Persona Natural / Promotor): Paso 1 identidad + CC, Paso 2 OTP correo/WhatsApp, Paso 3 canal/términos
    Route::post('/dashboard/aval-comercial/solicitar', function (Request $request) {
        $validated = $request->validate([
            'nombre_responsable' => ['required', 'string', 'max:150'],
            'numero_cedula' => ['required', 'string', 'max:30'],
            'ciudad_departamento' => ['required', 'string', 'max:120'],
            'correo_contacto' => ['required', 'email', 'max:150'],
            'whatsapp_contacto' => ['required', 'string', 'max:30'],
            'canal_convocatoria' => ['nullable', 'string', 'max:255'],
            'frecuencia_estimada' => ['required', 'string', 'max:100'],
            'acepta_reglas_bolsa' => ['accepted'],
            'soporte_cedula' => ['required', 'file', 'mimes:pdf,jpg,jpeg,png', 'max:5120'],
        ]);

        $user = $request->user();
        $rutaCedula = $request->file('soporte_cedula')->store('aval-comercial/cedulas', 'local');

        $user->forceFill([
            'commercial_full_name' => $validated['nombre_responsable'],
            'commercial_document_number' => $validated['numero_cedula'],
            'commercial_location' => $validated['ciudad_departamento'],
            'commercial_contact_email' => $validated['correo_contacto'],
            'commercial_contact_whatsapp' => $validated['whatsapp_contacto'],
            'commercial_channel' => $validated['canal_convocatoria'] ?? null,
            'commercial_frequency' => $validated['frecuencia_estimada'],
            'commercial_id_document_path' => $rutaCedula,
            'commercial_terms_accepted_at' => now(),
            'commercial_approval_status' => 'verificando_contacto',
        ])->save();

        return response()->json([
            'ok' => true,
            'estado' => 'verificando_contacto',
            'message' => 'Solicitud registrada. Confirma tu correo y número de WhatsApp con los códigos OTP.',
        ]);
    })->middleware('throttle:10,1')->name('dashboard.commercial.request');

    Route::post('/dashboard/aval-comercial/otp/enviar', function (Request $request) {
        $validated = $request->validate([
            'canal' => ['required', 'in:email,whatsapp'],
            'destino' => ['nullable', 'string', 'max:150'],
        ]);

        $user = $request->user();
        $canal = $validated['canal'];
        $destino = $validated['destino'] ?: ($canal === 'email'
            ? ($user->commercial_contact_email ?? $user->email)
            : ($user->commercial_contact_whatsapp ?? ''));

        if (blank($destino)) {
            return response()->json(['message' => 'Destino de contacto no disponible.'], 422);
        }

        $codigo = (string) random_int(100000, 999999);
        $cacheKey = "balotix:otp:{$canal}:user:{$user->id}";

        Cache::put($cacheKey, [
            'hash' => Hash::make($codigo),
            'destino' => $destino,
            'intentos' => 0,
        ], now()->addMinutes(15));

        if ($canal === 'email') {
            Mail::raw(
                "Tu código de verificación comercial para Balotix 2.0 es: {$codigo}. Vence en 15 minutos.",
                fn($message) => $message->to($destino)->subject('Código OTP de verificación — Balotix 2.0')
            );
        }

        return response()->json([
            'ok' => true,
            'canal' => $canal,
            'destino' => $destino,
            'expira_en_minutos' => 15,
            'message' => $canal === 'email'
                ? 'Código OTP enviado al correo electrónico.'
                : 'Código OTP generado para confirmación por WhatsApp.',
        ]);
    })->middleware('throttle:6,1')->name('dashboard.commercial.otp.send');

    Route::post('/dashboard/aval-comercial/otp/verificar', function (Request $request) {
        $validated = $request->validate([
            'canal' => ['required', 'in:email,whatsapp'],
            'codigo' => ['required', 'digits:6'],
        ]);

        $user = $request->user();
        $canal = $validated['canal'];
        $cacheKey = "balotix:otp:{$canal}:user:{$user->id}";
        $payload = Cache::get($cacheKey);

        if (! $payload) {
            return response()->json(['message' => 'El código OTP expiró o no existe. Solicita uno nuevo.'], 422);
        }

        if ((int) ($payload['intentos'] ?? 0) >= 5) {
            Cache::forget($cacheKey);

            return response()->json(['message' => 'Superaste el límite de intentos. Solicita un nuevo código.'], 429);
        }

        if (! Hash::check($validated['codigo'], (string) $payload['hash'])) {
            $payload['intentos'] = (int) ($payload['intentos'] ?? 0) + 1;
            Cache::put($cacheKey, $payload, now()->addMinutes(15));

            return response()->json(['message' => 'Código OTP incorrecto.'], 422);
        }

        Cache::forget($cacheKey);

        if ($canal === 'email') {
            $user->forceFill(['commercial_email_verified_at' => now()])->save();
        } else {
            $user->forceFill(['commercial_whatsapp_verified_at' => now()])->save();
        }

        $ambosVerificados = ! is_null($user->commercial_email_verified_at)
            && ! is_null($user->commercial_whatsapp_verified_at);

        if ($ambosVerificados && ($user->commercial_approval_status ?? null) === 'verificando_contacto') {
            $user->forceFill(['commercial_approval_status' => 'pendiente_revision'])->save();
        }

        return response()->json([
            'ok' => true,
            'canal' => $canal,
            'email_verificado_otp' => ! is_null($user->commercial_email_verified_at),
            'whatsapp_verificado_otp' => ! is_null($user->commercial_whatsapp_verified_at),
            'estado' => $user->commercial_approval_status ?? 'verificando_contacto',
        ]);
    })->middleware('throttle:15,1')->name('dashboard.commercial.otp.verify');

    Route::post('/dashboard/bolsa/recargar', function (Request $request) use ($obtenerTarifas) {
        $tarifas = $obtenerTarifas();
        $minima = (int) ($tarifas['bolsa']['recarga_minima'] ?? 20000);

        $validated = $request->validate([
            'monto' => ['required', 'integer', "min:{$minima}", 'max:50000000'],
        ]);

        $user = $request->user();

        if (($user->commercial_approval_status ?? 'no_solicitado') !== 'aprobado_comercial') {
            return response()->json([
                'message' => 'Tu cuenta aún no tiene el aval comercial aprobado para recargar la Bolsa de Dinero.',
            ], 403);
        }

        $monto = (int) $validated['monto'];

        $recargaPendienteDuplicada = BingoRoom::where(function ($q) use ($user) {
            $q->where('admin_id', $user->id)->orWhere('created_by', $user->id);
        })
            ->where('name', 'like', 'Recarga Bolsa Comercial — %')
            ->where('status', 'pending_payment')
            ->where('payment_status', 'pending')
            ->where('calculated_price', $monto)
            ->latest('id')
            ->first();

        if ($recargaPendienteDuplicada) {
            return response()->json([
                'duplicada' => true,
                'message' => 'Ya tienes una orden de recarga pendiente con este mismo monto.',
                'orden' => [
                    'room_id' => $recargaPendienteDuplicada->id,
                    'sala_nombre' => $recargaPendienteDuplicada->name,
                    'sala_codigo' => $recargaPendienteDuplicada->code,
                    'paquete' => 'bolsa',
                    'referencia' => $recargaPendienteDuplicada->payment_reference ?: ('REC-' . $recargaPendienteDuplicada->id),
                    'monto' => (int) round((float) $recargaPendienteDuplicada->calculated_price),
                    'moneda' => 'COP',
                    'estado' => $recargaPendienteDuplicada->status,
                ],
            ], 200);
        }

        $reference = 'REC-' . now()->format('YmdHis') . '-' . strtoupper(Str::random(5));

        $room = BingoRoom::create([
            'name' => 'Recarga Bolsa Comercial — ' . $user->name,
            'created_by' => $user->id,
            'admin_id' => $user->id,
            'billing_type' => 'paid',
            'purchased_rooms' => 0,
            'max_cards_allowed' => 0,
            'max_rounds_allowed' => 0,
            'calculated_price' => $monto,
            'payment_status' => 'pending',
            'payment_reference' => $reference,
            'amount_paid' => 0,
            'ball_type' => '75',
            'winning_patterns' => ['line'],
            'draw_mode' => 'manual',
            'auto_draw_seconds' => 5,
            'announcer_voice' => 'female',
            'current_round' => 1,
            'status' => 'pending_payment',
        ]);

        return response()->json([
            'duplicada' => false,
            'orden' => [
                'room_id' => $room->id,
                'sala_nombre' => $room->name,
                'sala_codigo' => $room->code,
                'paquete' => 'bolsa',
                'referencia' => $reference,
                'monto' => $monto,
                'moneda' => 'COP',
                'estado' => $room->status,
            ],
        ], 201);
    })->name('dashboard.wallet.recharge.store');

    Route::post('/dashboard/paquetes/solicitar-manual', function (Request $request) use (
        $obtenerTarifas,
        $normalizarConfiguracionPaquete,
        $calcularPrecioPaquete
    ) {
        $tarifas = $obtenerTarifas();
        $validated = $request->validate([
            'paquete' => ['nullable', 'string', 'max:40'],
            'modalidad' => ['nullable', 'string', 'max:40'],
            'salas' => ['nullable', 'integer', 'min:1', 'max:20'],
            'rondas' => ['nullable', 'integer', 'min:1', 'max:99'],
            'cartones' => ['nullable', 'integer', 'min:1', 'max:5000'],
            'dias' => ['nullable', 'integer', 'min:0', 'max:30'],
            'nombre_sala' => ['nullable', 'string', 'max:150'],
        ]);

        $cfg = $normalizarConfiguracionPaquete($validated, $tarifas);
        $monto = $calcularPrecioPaquete($cfg);

        if ($monto <= 0) {
            return response()->json([
                'message' => 'El monto calculado para el paquete no es válido.',
            ], 422);
        }

        $user = $request->user();

        $salaPendienteDuplicada = BingoRoom::where(function ($q) use ($user) {
            $q->where('admin_id', $user->id)->orWhere('created_by', $user->id);
        })
            ->where('status', 'pending_payment')
            ->where('payment_status', 'pending')
            ->where('purchased_rooms', $cfg['salas'])
            ->where('max_rounds_allowed', $cfg['rondas'])
            ->where('max_cards_allowed', $cfg['cartones'])
            ->where('calculated_price', $monto)
            ->latest('id')
            ->first();

        if ($salaPendienteDuplicada) {
            return response()->json([
                'duplicada' => true,
                'message' => 'Ya tienes una orden pendiente con estos mismos datos.',
                'orden' => [
                    'room_id' => $salaPendienteDuplicada->id,
                    'sala_nombre' => $salaPendienteDuplicada->name,
                    'sala_codigo' => $salaPendienteDuplicada->code,
                    'paquete' => $cfg['paquete'],
                    'referencia' => $salaPendienteDuplicada->payment_reference ?: ('ORD-' . $salaPendienteDuplicada->id),
                    'monto' => (int) round((float) $salaPendienteDuplicada->calculated_price),
                    'moneda' => 'COP',
                    'estado' => $salaPendienteDuplicada->status,
                ],
            ], 200);
        }

        $reference = 'ORD-' . now()->format('YmdHis') . '-' . strtoupper(Str::random(5));

        $room = BingoRoom::create([
            'name' => $validated['nombre_sala'] ?? ('Sala ' . $cfg['paquete_nombre'] . ' — ' . $user->name),
            'created_by' => $user->id,
            'admin_id' => $user->id,
            'billing_type' => 'paid',
            'purchased_rooms' => $cfg['salas'],
            'max_cards_allowed' => $cfg['cartones'],
            'max_rounds_allowed' => $cfg['rondas'],
            'calculated_price' => $monto,
            'payment_status' => 'pending',
            'payment_reference' => $reference,
            'amount_paid' => 0,
            'ball_type' => '75',
            'winning_patterns' => ['line'],
            'draw_mode' => 'manual',
            'auto_draw_seconds' => 5,
            'announcer_voice' => 'female',
            'current_round' => 1,
            'status' => 'pending_payment',
        ]);

        return response()->json([
            'duplicada' => false,
            'orden' => [
                'room_id' => $room->id,
                'sala_nombre' => $room->name,
                'sala_codigo' => $room->code,
                'paquete' => $cfg['paquete'],
                'referencia' => $reference,
                'monto' => (int) $monto,
                'moneda' => 'COP',
                'estado' => $room->status,
            ],
        ], 201);
    })->name('dashboard.orders.manual.store');

    Route::get('/dashboard/ordenes/sala/{bingoRoom}', function (Request $request, BingoRoom $bingoRoom) {
        $user = $request->user();
        if ((int) $bingoRoom->admin_id !== (int) $user->id && (int) $bingoRoom->created_by !== (int) $user->id) {
            abort(403);
        }

        $reference = $bingoRoom->payment_reference ?: ('ORD-' . $bingoRoom->id);
        $monto = (int) round((float) $bingoRoom->calculated_price);

        return response()->json([
            'orden' => [
                'room_id' => $bingoRoom->id,
                'sala_nombre' => $bingoRoom->name,
                'sala_codigo' => $bingoRoom->code,
                'referencia' => $reference,
                'monto' => $monto,
                'moneda' => 'COP',
                'estado' => $bingoRoom->status,
            ],
        ]);
    })->name('dashboard.orders.room.show');

    Route::delete('/dashboard/ordenes/sala/{bingoRoom}', function (Request $request, BingoRoom $bingoRoom) {
        $user = $request->user();
        if ((int) $bingoRoom->admin_id !== (int) $user->id && (int) $bingoRoom->created_by !== (int) $user->id) {
            abort(403);
        }

        if ($bingoRoom->status !== 'pending_payment' || $bingoRoom->payment_status === 'paid') {
            return response()->json([
                'message' => 'Solo se pueden eliminar salas que estén pendientes de pago.',
            ], 422);
        }

        DB::transaction(function () use ($bingoRoom) {
            $bingoRoom->delete();
        });

        return response()->json([
            'deleted' => true,
            'room_id' => $bingoRoom->id,
        ]);
    })->name('dashboard.orders.room.destroy');
    Route::post('/dashboard/bolsa/crear-sala', function (\Illuminate\Http\Request $request) use ($obtenerTarifas, $calcularConsumoBolsa) {
        $user = $request->user();

        if (($user->commercial_approval_status ?? 'no_solicitado') !== 'aprobado_comercial') {
            return response()->json([
                'message' => 'Tu cuenta no tiene el aval comercial aprobado para crear salas por bolsa.',
            ], 403);
        }

        $tarifas = $obtenerTarifas();
        $maxCartones = (int) ($tarifas['bolsa']['max_cartones_escala'] ?? 5000);

        $validated = $request->validate([
            'nombre_sala' => ['nullable', 'string', 'max:150'],
            'rondas' => ['required', 'integer', 'min:1', 'max:50'],
            'cartones' => ['required', 'integer', 'min:1', "max:{$maxCartones}"],
            'ball_type' => ['nullable', 'in:75,90'],
            'scheduled_at' => ['nullable', 'date'],
        ]);

        $rondas = (int) $validated['rondas'];
        $rondasExtra = max(0, $rondas - 1);
        $cartones = (int) $validated['cartones'];
        $costoTotal = $calcularConsumoBolsa($rondasExtra, $cartones, $tarifas);

        $sala = \Illuminate\Support\Facades\DB::transaction(function () use ($user, $validated, $rondas, $cartones, $costoTotal) {
            $lockedUser = \App\Models\User::whereKey($user->id)->lockForUpdate()->first();
            $saldoActual = (int) ($lockedUser->wallet_balance ?? 0);

            if ($saldoActual < $costoTotal) {
                abort(response()->json([
                    'message' => 'Saldo insuficiente en la bolsa comercial para cubrir esta sala.',
                ], 422));
            }

            $lockedUser->decrement('wallet_balance', $costoTotal);

            return \App\Models\BingoRoom::create([
                'name' => $validated['nombre_sala'] ?: ('Sala Bolsa — ' . $lockedUser->name),
                'created_by' => $lockedUser->id,
                'admin_id' => $lockedUser->id,
                'billing_type' => 'paid',
                'enable_collection_control' => true,
                'purchased_rooms' => 1,
                'max_cards_allowed' => $cartones,
                'max_rounds_allowed' => $rondas,
                'calculated_price' => $costoTotal,
                'amount_paid' => $costoTotal,
                'payment_status' => 'approved',
                'payment_reference' => 'BLS-' . now()->format('YmdHis') . '-' . strtoupper(\Illuminate\Support\Str::random(4)),
                'paid_at' => now(),
                'ball_type' => $validated['ball_type'] ?? '75',
                'winning_patterns' => ['line'],
                'draw_mode' => 'manual',
                'auto_draw_seconds' => 5,
                'announcer_voice' => 'female',
                'current_round' => 1,
                'status' => 'ready',
                'scheduled_at' => ! empty($validated['scheduled_at']) ? \Carbon\Carbon::parse($validated['scheduled_at']) : null,
            ]);
        });

        return response()->json([
            'ok' => true,
            'sala_id' => $sala->id,
            'codigo' => $sala->code,
            'costo' => $costoTotal,
        ], 201);
    })->name('dashboard.wallet.room.store');

});

Route::middleware('auth')->group(function () {
    Route::get('/profile', [ProfileController::class, 'edit'])->name('profile.edit');
    Route::patch('/profile', [ProfileController::class, 'update'])->name('profile.update');
    Route::delete('/profile', [ProfileController::class, 'destroy'])->name('profile.destroy');

    // Módulo de PQRS
    Route::get('/pqr', [PqrController::class, 'index'])->name('pqr.index');
    Route::post('/pqr', [PqrController::class, 'store'])->name('pqr.store');
    Route::patch('/pqr/{pqr}', [PqrController::class, 'update'])->name('pqr.update');

    Route::post('/bingo-rooms/{bingoRoom}/collection/import', [BingoRoomCollectionController::class, 'importOrders'])
        ->name('bingo-rooms.collection.import');
});

/*
==========================================
| 3. MÓDULO TRANSVERSAL: Panel de Administración SaaS
==========================================
*/

Route::middleware(['auth', 'verified', 'role:Super Administrador'])
    ->prefix('admin')
    ->name('admin.')
    ->group(function () {
        Route::get('/settings', [SettingController::class, 'index'])->name('settings.index');
        Route::post('/settings', [SettingController::class, 'update'])->name('settings.update');

        Route::middleware([\Spatie\Permission\Middleware\PermissionMiddleware::using('gestionar roles y permisos')])->group(function () {
            Route::get('/users', [UserController::class, 'index'])->name('users.index');
            Route::post('/users', [UserController::class, 'store'])->name('users.store');
            Route::put('/users/{user}', [UserController::class, 'update'])->name('users.update');
            Route::delete('/users/{user}', [UserController::class, 'destroy'])->name('users.destroy');

            Route::get('/roles', [RolePermissionController::class, 'index'])->name('roles.index');
            Route::post('/roles', [RolePermissionController::class, 'storeRole'])->name('roles.store');
            Route::post('/roles/{role}/permissions', [RolePermissionController::class, 'updateRolePermissions'])->name('roles.permissions.update');
            Route::post('/users/{user}/role', [RolePermissionController::class, 'assignRoleToUser'])->name('users.role.assign');
        });

        Route::get('/legal', [LegalDocumentController::class, 'index'])->name('legal.index');
        Route::post('/legal', [LegalDocumentController::class, 'store'])->name('legal.store');
        Route::delete('/legal/{legalDocument}', [LegalDocumentController::class, 'destroy'])->name('legal.destroy');

        Route::get('/avales', [CommercialApprovalController::class, 'index'])->name('avales.index');
        Route::get('/avales/{user}/documento', [CommercialApprovalController::class, 'document'])->name('avales.documento');
        Route::post('/avales/{user}/aprobar', [CommercialApprovalController::class, 'approve'])->name('avales.approve');
        Route::post('/avales/{user}/rechazar', [CommercialApprovalController::class, 'reject'])->name('avales.reject');
    });

/*
==========================================
| 4. OPERACIÓN BINGOS: Panel Super Administrador
==========================================
*/

Route::middleware(['auth', 'verified'])
    ->prefix('superadmin')
    ->name('superadmin.')
    ->group(function () {
        Route::get('/bingo-rooms', [BingoRoomController::class, 'index'])->name('bingo-rooms.index');
        Route::get('/bingo-rooms/create', [BingoRoomController::class, 'create'])->name('bingo-rooms.create');
        Route::post('/bingo-rooms', [BingoRoomController::class, 'store'])->name('bingo-rooms.store');
        Route::put('/bingo-rooms/{bingoRoom}', [BingoRoomController::class, 'update'])->name('bingo-rooms.update');
        Route::delete('/bingo-rooms/{bingoRoom}', [BingoRoomController::class, 'destroy'])->name('bingo-rooms.destroy');
        Route::patch('/bingo-rooms/{bingoRoom}/reassign', [BingoRoomController::class, 'reassign'])->name('bingo-rooms.reassign');
        Route::post('/bingo-rooms/{bingoRoom}/approve-manual', [BingoRoomController::class, 'approveManualPayment'])->name('bingo-rooms.approve-manual');
        Route::post('/bingo-rooms/generate-flyer', [BingoRoomController::class, 'generateFlyerCopy'])->name('bingo-rooms.generate-flyer');

        Route::get('/lobby-ads', [BingoLobbyAdController::class, 'index'])->name('lobby-ads.index');
        Route::post('/lobby-ads', [BingoLobbyAdController::class, 'store'])->name('lobby-ads.store');
        Route::patch('/lobby-ads/{lobbyAd}/toggle', [BingoLobbyAdController::class, 'toggleActive'])->name('lobby-ads.toggle');
        Route::delete('/lobby-ads/{lobbyAd}', [BingoLobbyAdController::class, 'destroy'])->name('lobby-ads.destroy');
    });


/*
==========================================
| 4B. CONTROL DE RECAUDO Y CAJA (Super Admin y Organizador)
==========================================
*/

Route::middleware(['auth', 'verified'])
    ->prefix('bingo-rooms/{bingoRoom}/collection')
    ->name('bingo-rooms.collection.')
    ->group(function () {
        Route::get('/', [BingoRoomCollectionController::class, 'show'])->name('show');
        Route::post('/manual', [BingoRoomCollectionController::class, 'storeManualOrder'])->name('manual');
        Route::post('/{order}/abono', [BingoRoomCollectionController::class, 'registerAbono'])->name('abono');
        Route::post('/{order}/approve', [BingoRoomCollectionController::class, 'approveOrder'])->name('approve');
        Route::post('/{order}/reject', [BingoRoomCollectionController::class, 'rejectOrder'])->name('reject');
        Route::patch('/{order}/cards', [BingoRoomCollectionController::class, 'updateCards'])->name('update-cards');
        Route::patch('/reschedule', [BingoRoomCollectionController::class, 'reschedule'])->name('reschedule');
    });

/*
==========================================
| 4C. CONSOLA EN VIVO DEL CROUPIER / LOCUTOR
==========================================
*/

Route::middleware(['auth', 'verified'])
    ->prefix('bingo-rooms/{bingoRoom}')
    ->name('bingo-rooms.')
    ->group(function () {
        Route::get('/croupier', [BingoLiveController::class, 'croupier'])->name('croupier');
        Route::post('/start-live', [BingoLiveController::class, 'startRoom'])->name('start-live');
        Route::post('/draw-ball', [BingoLiveController::class, 'drawBall'])->name('draw-ball');
        Route::post('/set-pattern', [BingoLiveController::class, 'setPattern'])->name('set-pattern');
        Route::post('/next-round', [BingoLiveController::class, 'nextRound'])->name('next-round');
        Route::post('/winners/{roundNumber}/mark-paid', [BingoLiveController::class, 'markWinnerPaid'])->name('winners.mark-paid');
        Route::post('/toggle-music', [BingoRoomController::class, 'toggleMusic'])->name('toggle-music');
        Route::post('/audio-cue', [BingoLiveController::class, 'triggerAudioCue'])->name('audio-cue');
    });

Route::post('/bingo/rooms/{code}/reaction', [BingoLiveController::class, 'sendReaction'])
    ->middleware('throttle:30,1')
    ->name('bingo.reaction');


Route::post('/bingo/host-script/polish', [\App\Http\Controllers\BingoHostScriptController::class, 'polish'])
    ->middleware('throttle:30,1')
    ->name('bingo.host-script.polish');


/*

==========================================
| 5. RUTAS DE AUTENTICACIÓN (Breeze)
==========================================
*/
require __DIR__ . '/auth.php';
