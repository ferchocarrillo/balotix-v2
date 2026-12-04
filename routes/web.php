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
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Route;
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

Route::post('/demo/consumir', function (\Illuminate\Http\Request $request) {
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

// Bloqueo de registro público directo
Route::redirect('/register', '/login');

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

Route::middleware(['auth', 'verified'])->group(function () use ($obtenerTarifas) {
    Route::get('/dashboard', function () use ($obtenerTarifas) {
        $user = Auth::user();

        return Inertia::render('Dashboard', [
            'tarifas' => $obtenerTarifas(),
            'puedeUsarDemo' => is_null($user->demo_used_at ?? null),
        ]);
    })->name('dashboard');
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
