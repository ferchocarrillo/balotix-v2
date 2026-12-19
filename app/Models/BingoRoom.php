<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Str;

class BingoRoom extends Model
{
    protected $fillable = [
        'uuid',
        'code',
        'name',
        'created_by',
        'admin_id',
        'billing_type',
        'purchased_rooms',
        'max_cards_allowed',
        'max_rounds_allowed',
        'max_players_allowed',
        'calculated_price',
        'payment_status',
        'payment_reference',
        'wompi_reference',
        'wompi_transaction_id',
        'amount_paid',
        'manual_payment_note',
        'paid_at',
        'enable_collection_control',
        'prize_amount',
        'prize_description',
        'card_price',
        'promo_pack_text',
        'flyer_headline',
        'flyer_whatsapp_copy',
        'flyer_theme',
        'flyer_bg_path',
        'flyer_config',
        'host_config',
        'ball_type',
        'winning_patterns',
        'status',
        'scheduled_at',
        'drawn_balls',
        'winner_summary',
        'draw_mode',
        'auto_draw_seconds',
        'announcer_voice',
        'current_round',
        'rounds_history',
        'bgm_enabled',
    ];

    protected $casts = [
        'purchased_rooms' => 'integer',
        'max_cards_allowed' => 'integer',
        'max_rounds_allowed' => 'integer',
        'max_players_allowed' => 'integer',
        'calculated_price' => 'decimal:2',
        'amount_paid' => 'decimal:2',
        'enable_collection_control' => 'boolean',
        'prize_amount' => 'decimal:2',
        'card_price' => 'decimal:2',
        'flyer_config' => 'array',
        'host_config' => 'array',
        'winning_patterns' => 'array',
        'paid_at' => 'datetime',
        'scheduled_at' => 'datetime',
        'drawn_balls' => 'array',
        'winner_summary' => 'array',
        'auto_draw_seconds' => 'integer',
        'current_round' => 'integer',
        'rounds_history' => 'array',
        'bgm_enabled' => 'boolean',
    ];

    protected $appends = ['public_join_url', 'financial_stats'];

    protected static function booted(): void
    {
        static::creating(function (BingoRoom $room) {
            if (empty($room->uuid)) {
                $room->uuid = (string) Str::uuid();
            }
            if (empty($room->code)) {
                $room->code = 'BLX-' . strtoupper(Str::random(5));
            }
            if ($room->billing_type === 'paid' && empty($room->payment_reference)) {
                $room->payment_reference = 'BLX-' . time() . '-' . strtoupper(Str::random(4));
            }
            // Activar automáticamente el control de recaudo si es sala interna o tiene premio configurado
            if ($room->billing_type === 'internal' || ($room->prize_amount ?? 0) > 0) {
                $room->enable_collection_control = true;
            }
        });
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function admin(): BelongsTo
    {
        return $this->belongsTo(User::class, 'admin_id');
    }

    public function cardOrders(): HasMany
    {
        return $this->hasMany(BingoCardOrder::class);
    }

    // URL exacta que codificará el QR del flyer
    public function getPublicJoinUrlAttribute(): string
    {
        return url("/sala/{$this->code}");
    }

    // Estadísticas de recaudo, punto de equilibrio y días restantes para esta sala
    public function getFinancialStatsAttribute(): ?array
    {
        if (! $this->enable_collection_control) {
            return null;
        }

        $prize = (float) ($this->prize_amount ?? 0);
        $cardPrice = (float) ($this->card_price ?? 0);

        // Dinero real ingresado en caja (pagos completos + abonos parciales)
        $collected = (float) $this->cardOrders()
            ->whereIn('status', ['approved', 'partial'])
            ->where('payment_method', '!=', 'cortesia')
            ->sum('paid_amount');

        // Dinero pendiente por cobrar (órdenes fiadas/pendientes + saldo restante de abonos parciales)
        $pendingVerification = (float) $this->cardOrders()
            ->whereIn('status', ['pending', 'partial'])
            ->where('payment_method', '!=', 'cortesia')
            ->get()
            ->sum(fn($order) => max(0, (float) $order->amount - (float) $order->paid_amount));

        $approvedCards = (int) $this->cardOrders()
            ->where('status', 'approved')
            ->sum('cards_quantity');

        $missingForPrize = max(0, $prize - $collected);
        $netProfit = max(0, $collected - $prize);
        $coveragePct = $prize > 0 ? min(100, round(($collected / $prize) * 100, 1)) : 100;

        $now = now();
        $scheduled = $this->scheduled_at;
        $hoursRemaining = $scheduled && $scheduled->isFuture() ? $now->diffInHours($scheduled) : 0;
        $daysRemaining = $scheduled && $scheduled->isFuture() ? max(1, (int) ceil($hoursRemaining / 24)) : 0;

        $dailyMoneyNeeded = $daysRemaining > 0 ? round($missingForPrize / $daysRemaining, 0) : $missingForPrize;
        $cardsNeeded = $cardPrice > 0 ? (int) ceil($missingForPrize / $cardPrice) : 0;

        if ($missingForPrize <= 0) {
            $riskLevel = 'safe'; // Premio 100% cubierto
        } elseif (! $scheduled || $scheduled->isPast()) {
            $riskLevel = 'critical'; // Sin fecha o vencida y falta dinero
        } elseif ($hoursRemaining <= 48 && $coveragePct < 80) {
            $riskLevel = 'critical'; // Menos de 48h y falta más del 20%
        } elseif ($daysRemaining <= 4 && $coveragePct < 50) {
            $riskLevel = 'warning'; // Pocos días y menos de la mitad recaudada
        } else {
            $riskLevel = 'on_track';
        }

        return [
            'prize_target' => $prize,
            'collected_amount' => $collected,
            'pending_verification_amount' => $pendingVerification,
            'missing_for_prize' => $missingForPrize,
            'net_profit' => $netProfit,
            'coverage_percentage' => $coveragePct,
            'approved_cards' => $approvedCards,
            'cards_needed' => $cardsNeeded,
            'days_remaining' => $daysRemaining,
            'hours_remaining' => $hoursRemaining,
            'daily_money_needed' => $dailyMoneyNeeded,
            'risk_level' => $riskLevel,
        ];
    }

    public function isUnlimited(): bool
    {
        return $this->billing_type === 'internal' || is_null($this->max_cards_allowed);
    }

    public function isOperational(): bool
    {
        return in_array($this->payment_status, ['approved', 'exempt'])
            && in_array($this->status, ['ready', 'live']);
    }
}

