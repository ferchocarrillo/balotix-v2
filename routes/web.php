<?php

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
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;
use Inertia\Inertia;

/*
|--------------------------------------------------------------------------
| Web Routes — Balotix 2.0
|--------------------------------------------------------------------------
*/

$obtenerTarifas = fn() => [
    'precio_base' => 10000,
    'salas_incluidas' => 1,
    'rondas_incluidas' => 1,
    'cartones_incluidos' => 10,
    'max_cartones_escala' => 5000,
    'precio_sala_extra' => 15000,
    'precio_ronda_extra' => 4000,
    'precio_bloque_cartones' => 10000,
    'precio_dia_extra' => 5000,
    'precio_plan_mensual' => 150000,
    'pesos_por_punto' => 100,
];

$obtenerCanalesRecaudo = fn() => [
    'titular' => config('services.recaudo_directo.titular')
        ?: env('RECAUDO_TITULAR', 'Fernando Alexander Carrillo Leon'),
    'davivienda' => [
        'tipo' => config('services.recaudo_directo.davivienda.tipo')
            ?: env('RECAUDO_DAVIVIENDA_TIPO', 'Cuenta de Ahorros'),
        'numero' => config('services.recaudo_directo.davivienda.numero')
            ?: env('RECAUDO_DAVIVIENDA_NUMERO', '4884 4140 9684'),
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

$normalizarConfiguracionPaquete = function (array $paquete, array $tarifas): array {
    $modalidad = ($paquete['modalidad'] ?? 'evento') === 'mensual' ? 'mensual' : 'evento';

    if ($modalidad === 'mensual') {
        return [
            'modalidad' => 'mensual',
            'salas' => 8,
            'rondas' => 5,
            'cartones' => 150,
            'dias' => 30,
        ];
    }

    $salasIncluidas = max(1, (int) $tarifas['salas_incluidas']);
    $rondasIncluidas = max(1, (int) $tarifas['rondas_incluidas']);
    $cartonesIncluidos = max(10, (int) $tarifas['cartones_incluidos']);
    $maxCartones = max($cartonesIncluidos, (int) ($tarifas['max_cartones_escala'] ?? 5000));

    $salas = min(20, max($salasIncluidas, (int) ($paquete['salas'] ?? $salasIncluidas)));
    $rondas = min(20, max($rondasIncluidas, (int) ($paquete['rondas'] ?? $rondasIncluidas)));
    $cartonesCrudos = min($maxCartones, max($cartonesIncluidos, (int) ($paquete['cartones'] ?? $cartonesIncluidos)));
    $cartones = min($maxCartones, max($cartonesIncluidos, (int) (round($cartonesCrudos / 10) * 10)));
    $dias = min(30, max(1, (int) ($paquete['dias'] ?? 1)));

    return [
        'modalidad' => 'evento',
        'salas' => $salas,
        'rondas' => $rondas,
        'cartones' => $cartones,
        'dias' => $dias,
    ];
};

$calcularPrecioPaquete = function (array $paquete) use ($obtenerTarifas, $normalizarConfiguracionPaquete): int {
    $tarifas = $obtenerTarifas();
    $cfg = $normalizarConfiguracionPaquete($paquete, $tarifas);

    if ($cfg['modalidad'] === 'mensual') {
        return (int) $tarifas['precio_plan_mensual'];
    }

    $extraSalas = max(0, $cfg['salas'] - (int) $tarifas['salas_incluidas']);
    $extraRondas = max(0, $cfg['rondas'] - (int) $tarifas['rondas_incluidas']);
    $bloquesCartones = intdiv(max(0, $cfg['cartones'] - (int) $tarifas['cartones_incluidos']), 10);
    $extraDias = max(0, $cfg['dias'] - 1);

    $total = (int) $tarifas['precio_base'];
    $total += $extraSalas * (int) $tarifas['precio_sala_extra'];
    $total += $extraRondas * (int) $tarifas['precio_ronda_extra'];
    $total += $bloquesCartones * (int) $tarifas['precio_bloque_cartones'];
    $total += $extraDias * (int) $tarifas['precio_dia_extra'];

    return max(0, $total);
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
        'puedeUsarDemo' => !$cookieUsada && ($user ? is_null($user->demo_used_at ?? null) : true),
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
Route::post('/sala/{code}/votar-patron', [BingoLiveController::class, 'votePattern'])->name('bingo.vote-pattern');

// Telemetría pública de comerciales en la sala de espera (impresiones y clics CTA)
Route::post('/lobby-ads/{lobbyAd}/impression', [BingoLobbyAdController::class, 'registerImpression'])->name('lobby-ads.impression');
Route::post('/lobby-ads/{lobbyAd}/click', [BingoLobbyAdController::class, 'registerClick'])->name('lobby-ads.click');

/*
==========================================
| 2. RUTAS DE USUARIO / ORGANIZADOR (Autenticadas)
==========================================
*/

Route::middleware(['auth', 'verified'])->group(function () use ($obtenerTarifas, $obtenerCanalesRecaudo, $normalizarConfiguracionPaquete, $calcularPrecioPaquete) {
    Route::get('/dashboard', function () use ($obtenerTarifas, $obtenerCanalesRecaudo) {
        $user = Auth::user();

        $salasOrganizador = BingoRoom::where(function ($q) use ($user) {
            $q->where('admin_id', $user->id)->orWhere('created_by', $user->id);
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
        ]);
    })->name('dashboard');

    Route::post('/dashboard/paquetes/solicitar-manual', function (Request $request) use (
        $obtenerTarifas,
        $normalizarConfiguracionPaquete,
        $calcularPrecioPaquete
    ) {
        $tarifas = $obtenerTarifas();
        $validated = $request->validate([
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
                    'referencia' => $salaPendienteDuplicada->payment_reference ?: ('ORD-' . $salaPendienteDuplicada->id),
                    'monto' => (int) round((float) $salaPendienteDuplicada->calculated_price),
                    'moneda' => 'COP',
                    'estado' => $salaPendienteDuplicada->status,
                ],
            ], 200);
        }

        $reference = 'ORD-' . now()->format('YmdHis') . '-' . strtoupper(Str::random(5));

        $room = BingoRoom::create([
            'name' => $validated['nombre_sala'] ?? ('Sala ' . ($cfg['modalidad'] === 'mensual' ? 'Plan Mensual' : 'Evento') . ' — ' . $user->name),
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
});

Route::middleware('auth')->group(function () {
    Route::get('/profile', [ProfileController::class, 'edit'])->name('profile.edit');
    Route::patch('/profile', [ProfileController::class, 'update'])->name('profile.update');
    Route::delete('/profile', [ProfileController::class, 'destroy'])->name('profile.destroy');

    // Módulo de PQRS
    Route::get('/pqr', [PqrController::class, 'index'])->name('pqr.index');
    Route::post('/pqr', [PqrController::class, 'store'])->name('pqr.store');
    Route::patch('/pqr/{pqr}', [PqrController::class, 'update'])->name('pqr.update');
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
        // Configuración general del sistema e interruptores de módulos
        Route::get('/settings', [SettingController::class, 'index'])->name('settings.index');
        Route::post('/settings', [SettingController::class, 'update'])->name('settings.update');

        // Usuarios, Roles y Permisos (Spatie)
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

        // Documentos legales
        Route::get('/legal', [LegalDocumentController::class, 'index'])->name('legal.index');
        Route::post('/legal', [LegalDocumentController::class, 'store'])->name('legal.store');
        Route::delete('/legal/{legalDocument}', [LegalDocumentController::class, 'destroy'])->name('legal.destroy');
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
        // Listado / gestión de salas ya creadas
        Route::get('/bingo-rooms', [BingoRoomController::class, 'index'])->name('bingo-rooms.index');

        // Vista dedicada: Configurador de Salas & Estudio de Flyers
        Route::get('/bingo-rooms/create', [BingoRoomController::class, 'create'])->name('bingo-rooms.create');

        Route::post('/bingo-rooms', [BingoRoomController::class, 'store'])->name('bingo-rooms.store');
        Route::delete('/bingo-rooms/{bingoRoom}', [BingoRoomController::class, 'destroy'])->name('bingo-rooms.destroy');
        Route::patch('/bingo-rooms/{bingoRoom}/reassign', [BingoRoomController::class, 'reassign'])->name('bingo-rooms.reassign');
        Route::post('/bingo-rooms/{bingoRoom}/approve-manual', [BingoRoomController::class, 'approveManualPayment'])->name('bingo-rooms.approve-manual');
        Route::post('/bingo-rooms/generate-flyer', [BingoRoomController::class, 'generateFlyerCopy'])->name('bingo-rooms.generate-flyer');

        // Parrilla de Comerciales en Video para Sala de Espera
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

/*
==========================================
| 5. RUTAS DE AUTENTICACIÓN (Breeze)
==========================================
*/
require __DIR__ . '/auth.php';
