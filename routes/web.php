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
    'rondas_incluidas' => 2,
    'cartones_incluidos' => 10,
    'max_cartones_escala' => 50,
    'precio_sala_extra' => 15000,
    'precio_ronda_extra' => 4000,
    'precio_bloque_cartones' => 10000, // Bloques de 10 cartones (10 a 50)
    'precio_dia_extra' => 5000,        // Desde el día 2 en adelante (día 1 incluido)
    'precio_plan_mensual' => 150000,
    'pesos_por_punto' => 100,          // Equivalencia base: 1 punto = $100 COP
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
    $maxCartones = max($cartonesIncluidos, (int) ($tarifas['max_cartones_escala'] ?? 50));

    $salas = min(20, max($salasIncluidas, (int) ($paquete['salas'] ?? $salasIncluidas)));
    $rondas = min(20, max($rondasIncluidas, (int) ($paquete['rondas'] ?? $rondasIncluidas)));
    $cartonesCrudos = min($maxCartones, max($cartonesIncluidos, (int) ($paquete['cartones'] ?? $cartonesIncluidos)));
    // Fuerza múltiplos de 10 dentro del rango configurado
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
    $extraDias = max(0, $cfg['dias'] - 1); // Día 1 incluido en precio_base

    $total = (int) $tarifas['precio_base'];
    $total += $extraSalas * (int) $tarifas['precio_sala_extra'];
    $total += $extraRondas * (int) $tarifas['precio_ronda_extra'];
    $total += $bloquesCartones * (int) $tarifas['precio_bloque_cartones'];
    $total += $extraDias * (int) $tarifas['precio_dia_extra'];

    return max(0, $total);
};
