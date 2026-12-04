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
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;
use Inertia\Inertia;

/*
|--------------------------------------------------------------------------
| Web Routes — Balotix 2.0
|--------------------------------------------------------------------------
*/

$obtenerTarifas = fn() => [
    'precio_base' => 29900,
    'salas_incluidas' => 1,
    'rondas_incluidas' => 2,
    'cartones_incluidos' => 30,
    'precio_sala_extra' => 15000,
    'precio_ronda_extra' => 4000,
    'precio_carton_extra' => 350,
    'precio_dia_extra' => 5000,
    'precio_plan_mensual' => 149900,
];

$calcularPrecioPaquete = function (array $paquete) use ($obtenerTarifas): int {
    $tarifas = $obtenerTarifas();

    if (($paquete['modalidad'] ?? '') === 'mensual') {
        return (int) $tarifas['precio_plan_mensual'];
    }

    $salas = max((int) $tarifas['salas_incluidas'], (int) ($paquete['salas'] ?? $tarifas['salas_incluidas']));
    $rondas = max((int) $tarifas['rondas_incluidas'], (int) ($paquete['rondas'] ?? $tarifas['rondas_incluidas']));
    $cartones = max((int) $tarifas['cartones_incluidos'], (int) ($paquete['cartones'] ?? $tarifas['cartones_incluidos']));
    $dias = max(0, (int) ($paquete['dias'] ?? 0));

    $total = (int) $tarifas['precio_base'];
    $total += ($salas - (int) $tarifas['salas_incluidas']) * (int) $tarifas['precio_sala_extra'];
    $total += ($rondas - (int) $tarifas['rondas_incluidas']) * (int) $tarifas['precio_ronda_extra'];
    $total += ($cartones - (int) $tarifas['cartones_incluidos']) * (int) $tarifas['precio_carton_extra'];
    $total += $dias * (int) $tarifas['precio_dia_extra'];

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

// Nota: se habilita /register (vía auth.php) para permitir el flujo de registro -> pago Wompi.
// Si quieres cerrar el registro público en el futuro, vuelve a activar Route::redirect('/register', '/login');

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

Route::middleware(['auth', 'verified'])->group(function () use ($obtenerTarifas, $calcularPrecioPaquete) {
    Route::get('/dashboard', function () use ($obtenerTarifas) {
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
            'wompiPublicKey' => config('services.wompi.public_key', ''),
        ]);
    })->name('dashboard');

    Route::post('/dashboard/wompi/iniciar-paquete', function (Request $request) use ($obtenerTarifas, $calcularPrecioPaquete) {
        $tarifas = $obtenerTarifas();
        $validated = $request->validate([
            'modalidad' => ['nullable', 'string', 'max:40'],
            'salas' => ['nullable', 'integer', 'min:1', 'max:20'],
            'rondas' => ['nullable', 'integer', 'min:1', 'max:99'],
            'cartones' => ['nullable', 'integer', 'min:1', 'max:2000'],
            'dias' => ['nullable', 'integer', 'min:0', 'max:30'],
            'nombre_sala' => ['nullable', 'string', 'max:150'],
        ]);

        $monto = $calcularPrecioPaquete($validated);
        $amountInCents = $monto * 100;
        $currency = 'COP';
        $publicKey = config('services.wompi.public_key');
        $integritySecret = config('services.wompi.integrity_secret');

        if ($amountInCents <= 0 || empty($publicKey) || empty($integritySecret)) {
            return response()->json([
                'message' => 'No hay credenciales de Wompi configuradas o el monto del paquete no es válido.',
            ], 422);
        }

        $user = $request->user();
        $reference = 'BLX-' . now()->format('YmdHis') . '-' . strtoupper(Str::random(5));

        $room = BingoRoom::create([
            'name' => $validated['nombre_sala'] ?? ('Sala ' . ($validated['modalidad'] === 'mensual' ? 'Plan Mensual' : 'Evento') . ' — ' . $user->name),
            'created_by' => $user->id,
            'admin_id' => $user->id,
            'billing_type' => 'paid',
            'purchased_rooms' => $validated['salas'] ?? $tarifas['salas_incluidas'],
            'max_cards_allowed' => $validated['cartones'] ?? $tarifas['cartones_incluidos'],
            'max_rounds_allowed' => $validated['rondas'] ?? $tarifas['rondas_incluidas'],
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

        $signatureIntegrity = hash('sha256', "{$reference}{$amountInCents}{$currency}{$integritySecret}");

        return response()->json([
            'room_id' => $room->id,
            'currency' => $currency,
            'amount_in_cents' => $amountInCents,
            'reference' => $reference,
            'public_key' => $publicKey,
            'signature_integrity' => $signatureIntegrity,
            'redirect_url' => route('dashboard'),
        ]);
    })->name('dashboard.wompi.init');

    Route::get('/dashboard/wompi/sala/{bingoRoom}', function (Request $request, BingoRoom $bingoRoom) {
        $user = $request->user();
        if ((int) $bingoRoom->admin_id !== (int) $user->id && (int) $bingoRoom->created_by !== (int) $user->id) {
            abort(403);
        }

        $reference = $bingoRoom->payment_reference ?: $bingoRoom->wompi_reference;
        $amountInCents = (int) round((float) $bingoRoom->calculated_price * 100);
        $currency = 'COP';
        $publicKey = config('services.wompi.public_key');
        $integritySecret = config('services.wompi.integrity_secret');

        if (empty($reference) || $amountInCents <= 0 || empty($publicKey) || empty($integritySecret)) {
            return response()->json([
                'message' => 'Faltan datos de pago o credenciales de Wompi para esta sala.',
            ], 422);
        }

        $signatureIntegrity = hash('sha256', "{$reference}{$amountInCents}{$currency}{$integritySecret}");

        return response()->json([
            'room_id' => $bingoRoom->id,
            'currency' => $currency,
            'amount_in_cents' => $amountInCents,
            'reference' => $reference,
            'public_key' => $publicKey,
            'signature_integrity' => $signatureIntegrity,
            'redirect_url' => route('dashboard'),
        ]);
    })->name('dashboard.wompi.room');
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
        Route::get('/bingo-rooms/{bingoRoom}/wompi', [BingoRoomController::class, 'wompiCheckoutData'])->name('bingo-rooms.wompi');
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
