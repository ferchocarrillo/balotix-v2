<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Schema;

class BingoPricingRule extends Model
{
    public const CACHE_KEY = 'balotix_dynamic_tarifas_v2';

    protected $table = 'bingo_pricing_rules';

    protected $fillable = [
        'name',
        'price_per_room',
        'price_per_card',
        'price_per_round',
        'min_rooms',
        'min_cards',
        'min_rounds',
        'is_active',
    ];

    protected $casts = [
        'price_per_room' => 'decimal:2',
        'price_per_card' => 'decimal:2',
        'price_per_round' => 'decimal:2',
        'min_rooms' => 'integer',
        'min_cards' => 'integer',
        'min_rounds' => 'integer',
        'is_active' => 'boolean',
    ];

    public static function defaults(): array
    {
        return [
            'precio_base' => 29900,
            'salas_incluidas' => 1,
            'rondas_incluidas' => 2,
            'cartones_incluidos' => 30,
            'precio_sala_extra' => 22900,
            'precio_ronda_extra' => 8500,
            'precio_carton_extra' => 250,
            'precio_dia_extra' => 10000,
            'precio_plan_mensual' => 149900,
            'max_rondas_por_sala' => 5,
            'max_dias_vigencia' => 3,
            'max_addon_renewals' => 1,
            'live_addon_surcharge_percent' => 45,
            'live_round_per_card_fee' => 150,
        ];
    }

    public static function getTarifas(): array
    {
        return Cache::rememberForever(self::CACHE_KEY, function () {
            $tarifas = self::defaults();

            if (Schema::hasTable('bingo_pricing_rules')) {
                $rule = self::where('is_active', true)->latest('id')->first()
                    ?? self::latest('id')->first();

                if ($rule) {
                    $tarifas['salas_incluidas'] = max(1, (int) ($rule->min_rooms ?: $tarifas['salas_incluidas']));
                    $tarifas['rondas_incluidas'] = max(1, (int) ($rule->min_rounds ?: $tarifas['rondas_incluidas']));
                    $tarifas['cartones_incluidos'] = max(1, (int) ($rule->min_cards ?: $tarifas['cartones_incluidos']));
                    $tarifas['precio_sala_extra'] = (int) round((float) $rule->price_per_room);
                    $tarifas['precio_ronda_extra'] = (int) round((float) $rule->price_per_round);
                    $tarifas['precio_carton_extra'] = (int) round((float) $rule->price_per_card);
                }
            }

            if (Schema::hasTable('bingo_plans')) {
                $monthlyPlan = BingoPlan::where('is_active', true)->orderByDesc('price_cop')->first();
                if ($monthlyPlan && (float) $monthlyPlan->price_cop > 0) {
                    $tarifas['precio_plan_mensual'] = (int) round((float) $monthlyPlan->price_cop);
                }
            }

            if (Schema::hasTable('settings')) {
                $settingKeys = [
                    'bingo_precio_base' => 'precio_base',
                    'bingo_precio_dia_extra' => 'precio_dia_extra',
                    'bingo_max_rondas_por_sala' => 'max_rondas_por_sala',
                    'bingo_max_dias_vigencia' => 'max_dias_vigencia',
                    'bingo_max_addon_renewals' => 'max_addon_renewals',
                    'bingo_live_addon_surcharge_percent' => 'live_addon_surcharge_percent',
                    'bingo_live_round_per_card_fee' => 'live_round_per_card_fee',
                ];

                $saved = Setting::whereIn('key', array_keys($settingKeys))->pluck('value', 'key');

                foreach ($settingKeys as $dbKey => $tarifaKey) {
                    if (isset($saved[$dbKey]) && $saved[$dbKey] !== '') {
                        $tarifas[$tarifaKey] = (int) round((float) $saved[$dbKey]);
                    }
                }
            }

            return $tarifas;
        });
    }

    /**
     * Calcula el costo de una ampliación posterior en sala activa (con recargo de emergencia).
     */
    public static function calculateLiveAddonCost(int $extraRounds, int $extraCards, int $extraDays, int $activeCardsInRoom): int
    {
        $t = self::getTarifas();
        $multiplier = 1 + (max(0, $t['live_addon_surcharge_percent']) / 100);

        $roundUnit = (int) round($t['precio_ronda_extra'] * $multiplier);
        $cardUnit = (int) round($t['precio_carton_extra'] * $multiplier);
        $dayUnit = (int) round($t['precio_dia_extra'] * $multiplier);

        $total = 0;
        if ($extraRounds > 0) {
            $total += ($extraRounds * $roundUnit) + ($extraRounds * max(0, $activeCardsInRoom) * $t['live_round_per_card_fee']);
        }
        if ($extraCards > 0) {
            $total += $extraCards * $cardUnit;
        }
        if ($extraDays > 0) {
            $total += $extraDays * $dayUnit;
        }

        return $total;
    }

    public static function clearTarifasCache(): void
    {
        Cache::forget(self::CACHE_KEY);
    }
}
