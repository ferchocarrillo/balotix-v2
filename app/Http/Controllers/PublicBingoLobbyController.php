<?php

namespace App\Http\Controllers;

use App\Models\BingoCardOrder;
use App\Models\BingoLobbyAd;
use App\Models\BingoRoom;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Inertia\Inertia;

class PublicBingoLobbyController extends Controller
{
    /**
     * Calcula el precio del paquete de cartones según la escala progresiva:
     * 1 => $10.000 | 2 => $15.000 | 3 => $18.000 | 4 => $20.000
     * Si la sala usa otro card_price distinto a 10.000, mantiene la proporción o precio unitario.
     */
    private function calculatePackagePrice(BingoRoom $room, int $quantity): float
    {
        $basePrice = (float) ($room->card_price ?: 10000);

        if ((int) round($basePrice) === 10000) {
            return match ($quantity) {
                1 => 10000.0,
                2 => 15000.0,
                3 => 18000.0,
                4 => 20000.0,
                default => max(1, $quantity) * 5000.0,
            };
        }

        // Proporción equivalente para salas con tarifa distinta a $10.000
        $multipliers = [
            1 => 1.0,
            2 => 1.5,
            3 => 1.8,
            4 => 2.0,
        ];

        return isset($multipliers[$quantity])
            ? round($basePrice * $multipliers[$quantity], 2)
            : round($basePrice * $quantity, 2);
    }

    private function canSwapBeforeRoundOne(BingoRoom $room): bool
    {
        $currentRound = (int) ($room->current_round ?? 1);
        $status = (string) ($room->status ?? 'ready');
        $drawnCount = is_array($room->drawn_balls) ? count($room->drawn_balls) : 0;

        return $currentRound === 1
            && $status !== 'live'
            && $status !== 'finished'
            && $drawnCount === 0;
    }

    public function show(Request $request, string $code)
    {
        $room = BingoRoom::with('admin:id,name')
            ->where('code', strtoupper($code))
            ->firstOrFail();

        $phone = preg_replace('/\D+/', '', (string) $request->input('phone', ''));
        $referralCode = trim((string) $request->input('ref', ''));
        $playerSummary = null;

        if ($phone !== '') {
            $orders = $room->cardOrders()
                ->where('player_phone', $phone)
                ->where('status', '!=', 'rejected')
                ->latest()
                ->get();

            if ($orders->isNotEmpty()) {
                $totalCards = (int) $orders->sum('cards_quantity');
                $totalAmount = (float) $orders->sum('amount');
                $totalPaid = (float) $orders->sum('paid_amount');
                $balanceDue = max(0, $totalAmount - $totalPaid);

                $hasPending = $orders->contains(fn($o) => in_array($o->status, ['pending', 'partial'], true));
                $overallStatus = $hasPending
                    ? ($totalPaid > 0 ? 'partial' : 'pending')
                    : 'approved';

                $swapUsed = false;
                $cards = collect();

                foreach ($orders as $order) {
                    $order->setRelation('room', $room);
                    if ($order->getSwapState()['used'] ?? false) {
                        $swapUsed = true;
                    }
                    foreach ($order->cards as $card) {
                        $cards->push($card);
                    }
                }

                $canSwapCard = $overallStatus === 'approved'
                    && $this->canSwapBeforeRoundOne($room)
                    && ! $swapUsed;

                $playerSummary = [
                    'player_name' => $orders->first()->player_name,
                    'player_phone' => $orders->first()->player_phone,
                    'total_cards' => $totalCards,
                    'total_amount' => $totalAmount,
                    'total_paid' => $totalPaid,
                    'balance_due' => $balanceDue,
                    'overall_status' => $overallStatus,
                    'orders' => $orders,
                    'cards' => $cards->values(),
                    'can_swap_card' => $canSwapCard,
                    'swap_used' => $swapUsed,
                ];
            } else {
                $playerSummary = [
                    'not_found' => true,
                    'searched_phone' => $phone,
                ];
            }
        }

        // Playlist de comerciales de 30s: primero patrocinadores de esta sala, luego globales
        $lobbyAds = BingoLobbyAd::where('is_active', true)
            ->where(function ($q) use ($room) {
                $q->where('bingo_room_id', $room->id)
                    ->orWhereNull('bingo_room_id');
            })
            ->orderByRaw('CASE WHEN bingo_room_id IS NULL THEN 1 ELSE 0 END')
            ->orderBy('sort_order')
            ->latest()
            ->get()
            ->filter(fn($ad) => ! empty($ad->resolved_video_url))
            ->values();

        // Resultados en vivo de la encuesta democrática de figuras
        $maxRounds = (int) ($room->max_rounds_allowed ?? 1);
        $pollEnabled = $maxRounds > 1 || (bool) ($room->poll_enabled ?? false);
        $counts = [];
        $percentages = [];
        $totalVotes = 0;
        $userVote = null;

        if (Schema::hasTable('bingo_pattern_votes')) {
            $votesQuery = DB::table('bingo_pattern_votes')
                ->where('bingo_room_id', $room->id);

            if (Schema::hasColumn('bingo_pattern_votes', 'round')) {
                $votesQuery->where('round', (int) ($room->current_round ?? 1));
            }

            $rows = (clone $votesQuery)
                ->select('pattern', DB::raw('COUNT(*) as total'))
                ->groupBy('pattern')
                ->get();

            foreach ($rows as $row) {
                $counts[$row->pattern] = (int) $row->total;
                $totalVotes += (int) $row->total;
            }

            if ($totalVotes > 0) {
                foreach ($counts as $pat => $cnt) {
                    $percentages[$pat] = round(($cnt / $totalVotes) * 100);
                }
            }

            if ($phone !== '') {
                $userVote = (clone $votesQuery)
                    ->where('player_phone', $phone)
                    ->value('pattern');
            }
        }

        $pricingTiers = [
            1 => $this->calculatePackagePrice($room, 1),
            2 => $this->calculatePackagePrice($room, 2),
            3 => $this->calculatePackagePrice($room, 3),
            4 => $this->calculatePackagePrice($room, 4),
        ];

        $appTimezone = config('app.timezone', 'America/Bogota');
        $scheduledAtIso = $room->scheduled_at
            ? $room->scheduled_at->copy()->timezone($appTimezone)->toIso8601String()
            : null;

        return Inertia::render('Bingo/PublicRoomEntry', [
            'room' => [
                'id' => $room->id,
                'code' => $room->code,
                'name' => $room->name,
                'billing_type' => $room->billing_type ?? 'paid',
                'status' => $room->status,
                'ball_type' => $room->ball_type,
                'max_rounds_allowed' => $maxRounds,
                'max_cards_allowed' => $room->max_cards_allowed,
                'current_round' => (int) ($room->current_round ?? 1),
                'winning_patterns' => $room->winning_patterns ?? [],
                'drawn_balls' => $room->drawn_balls ?? [],
                'scheduled_at' => $scheduledAtIso,
                'prize_amount' => $room->prize_amount,
                'prize_description' => $room->prize_description,
                'card_price' => $room->card_price,
                'pricing_tiers' => $pricingTiers,
                'promo_pack_text' => $room->promo_pack_text ?: '1×$10k • 2×$15k • 3×$18k • 4×$20k',
                'flyer_headline' => $room->flyer_headline,
                'lobby_video_url' => $room->lobby_video_url,
                'host_config' => $room->host_config,
                'auto_start_on_countdown' => (bool) $room->auto_start_on_countdown,
                'organizer_name' => $room->admin?->name ?? 'Organizador Oficial',
            ],
            'playerSummary' => $playerSummary,
            'lobbyAds' => $lobbyAds,
            'searchedPhone' => $phone,
            'referralCode' => $referralCode,
            'pollData' => [
                'enabled' => $pollEnabled,
                'total_votes' => $totalVotes,
                'counts' => $counts,
                'percentages' => $percentages,
                'user_vote' => $userVote,
            ],
        ]);
    }

    public function reserveCards(Request $request, string $code)
    {
        $room = BingoRoom::where('code', strtoupper($code))->firstOrFail();
        $isCourtesy = ($room->billing_type ?? 'paid') === 'courtesy';

        $validated = $request->validate([
            'player_name' => ['required', 'string', 'max:120'],
            'player_phone' => ['required', 'string', 'max:30'],
            'cards_quantity' => [$isCourtesy ? 'nullable' : 'required', 'integer', 'min:1', 'max:4'],
            'payment_method' => [$isCourtesy ? 'nullable' : 'required', 'in:por_definir,nequi,daviplata,transferencia,efectivo,cortesia'],
            'transaction_reference' => ['nullable', 'string', 'max:150'],
            'seller_code' => ['nullable', 'string', 'max:60'],
        ]);

        $cleanPhone = preg_replace('/\D+/', '', $validated['player_phone']);

        if (strlen($cleanPhone) < 7) {
            return redirect()->back()->withErrors([
                'player_phone' => 'Ingresa un número de teléfono/WhatsApp válido.',
            ]);
        }

        $sellerCode = strtoupper(trim((string) ($validated['seller_code'] ?? '')));

        // En salas de cortesía, si el jugador ya está registrado en la sala, entra directo con su número
        $existingOrders = $room->cardOrders()
            ->where('player_phone', $cleanPhone)
            ->whereIn('status', ['approved', 'partial', 'pending'])
            ->get();

        if ($isCourtesy && $existingOrders->isNotEmpty()) {
            $redirectParams = [
                'code' => $room->code,
                'phone' => $cleanPhone,
            ];
            if ($sellerCode !== '') {
                $redirectParams['ref'] = $sellerCode;
            }

            return redirect()->route('bingo.public-entry', $redirectParams);
        }

        $existingCards = (int) $existingOrders->sum('cards_quantity');
        $existingBilled = (float) $existingOrders->sum('amount');
        $requestedQty = (int) ($validated['cards_quantity'] ?? 1);

        if (($existingCards + $requestedQty) > 4) {
            $available = max(0, 4 - $existingCards);
            $msg = $available > 0
                ? "El número {$cleanPhone} ya tiene {$existingCards} cartón(es) en esta sala. Solo puedes apartar {$available} más (máx. 4 por jugador)."
                : "El número {$cleanPhone} ya alcanzó el límite máximo de 4 cartones en esta sala.";

            return redirect()->back()->withErrors([
                'cards_quantity' => $msg,
            ]);
        }

        if ($room->max_cards_allowed !== null) {
            $roomAssignedCards = (int) $room->cardOrders()
                ->where('status', '!=', 'rejected')
                ->sum('cards_quantity');

            if (($roomAssignedCards + $requestedQty) > (int) $room->max_cards_allowed) {
                return redirect()->back()->withErrors([
                    'cards_quantity' => 'Se alcanzó el cupo máximo de cartones habilitados para esta sala.',
                ]);
            }
        }

        $reference = trim((string) ($validated['transaction_reference'] ?? ''));

        if ($sellerCode !== '' && ! Schema::hasColumn('bingo_card_orders', 'seller_code')) {
            $tag = "[Vendedor: {$sellerCode}]";
            $reference = $reference !== '' ? "{$tag} {$reference}" : $tag;
        }

        if ($isCourtesy) {
            $orderData = [
                'bingo_room_id' => $room->id,
                'player_name' => $validated['player_name'],
                'player_phone' => $cleanPhone,
                'cards_quantity' => $requestedQty,
                'amount' => 0,
                'paid_amount' => 0,
                'payment_method' => 'cortesia',
                'transaction_reference' => $reference !== '' ? $reference : null,
                'status' => 'approved',
                'verified_at' => now(),
            ];
        } else {
            // Si el jugador ya tenía cartones previos, cobra solo el diferencial hacia el nuevo paquete acumulado
            $newCumulativeCards = $existingCards + $requestedQty;
            $newCumulativePrice = $this->calculatePackagePrice($room, $newCumulativeCards);
            $totalAmount = max(0, $newCumulativePrice - $existingBilled);

            $orderData = [
                'bingo_room_id' => $room->id,
                'player_name' => $validated['player_name'],
                'player_phone' => $cleanPhone,
                'cards_quantity' => $requestedQty,
                'amount' => $totalAmount,
                'paid_amount' => 0,
                'payment_method' => $validated['payment_method'] ?? 'por_definir',
                'transaction_reference' => $reference !== '' ? $reference : null,
                'status' => 'pending',
            ];
        }

        if (Schema::hasColumn('bingo_card_orders', 'seller_code') && $sellerCode !== '') {
            $orderData['seller_code'] = $sellerCode;
        }

        BingoCardOrder::create($orderData);

        $redirectParams = [
            'code' => $room->code,
            'phone' => $cleanPhone,
        ];

        if ($sellerCode !== '') {
            $redirectParams['ref'] = $sellerCode;
        }

        return redirect()->route('bingo.public-entry', $redirectParams);
    }
}
