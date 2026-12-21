<?php

namespace App\Http\Controllers;

use App\Events\BingoBallDrawn;
use App\Events\BingoPollUpdated;
use App\Events\BingoReactionSent;
use App\Events\BingoWinnerDeclared;
use App\Models\BingoCardOrder;
use App\Models\BingoRoom;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Storage;
use Inertia\Inertia;

class BingoLiveController extends Controller
{
    private function touchPlayerPresence(int $roomId, string $phone, ?string $playerName = null): array
    {
        $presenceKey = "bingo_room_online_{$roomId}";
        $now = now()->timestamp;
        $entries = Cache::get($presenceKey, []);
        if (! is_array($entries)) {
            $entries = [];
        }

        // Purgar jugadores cuyo heartbeat tenga más de 35 segundos sin actividad
        $entries = array_filter($entries, fn($item) => ($now - (int) ($item['last_seen'] ?? 0)) <= 35);

        if ($phone !== '') {
            $existingName = $entries[$phone]['player_name'] ?? null;
            $resolvedName = ($playerName && $playerName !== 'Jugador')
                ? $playerName
                : (($existingName && $existingName !== 'Jugador') ? $existingName : 'Jugador');

            $entries[$phone] = [
                'player_phone' => $phone,
                'player_name' => $resolvedName,
                'last_seen' => $now,
            ];
        }

        Cache::put($presenceKey, $entries, now()->addMinutes(10));

        return array_values($entries);
    }

    private function getOnlinePlayers(int $roomId): array
    {
        return $this->touchPlayerPresence($roomId, '', null);
    }

    private function canSwapBeforeRound(BingoRoom $room): bool
    {
        $status = (string) ($room->status ?? 'ready');
        $drawnCount = is_array($room->drawn_balls) ? count($room->drawn_balls) : 0;

        return $status !== 'live'
            && $status !== 'finished'
            && $drawnCount === 0;
    }

    private function normalizePhone(?string $phone): string
    {
        return preg_replace('/\D+/', '', (string) $phone) ?? '';
    }

    public function play(Request $request, string $code)
    {
        $room = BingoRoom::where('code', strtoupper($code))->firstOrFail();
        $phone = $this->normalizePhone($request->query('phone', ''));
        $tabToken = trim((string) $request->query('tab_token', ''));
        $forceTakeover = $request->boolean('force');

        $cards = [];
        $playerName = 'Jugador';
        $sessionBlocked = false;
        $swapCount = 0;

        if ($phone !== '') {
            $lockKey = "bingo_player_session_{$room->id}_{$phone}";
            $activeSession = Cache::get($lockKey);

            if (
                ! $forceTakeover &&
                $activeSession &&
                $tabToken !== '' &&
                ($activeSession['token'] ?? '') !== $tabToken
            ) {
                $sessionBlocked = true;
            } else {
                if ($tabToken !== '') {
                    Cache::put($lockKey, [
                        'token' => $tabToken,
                        'updated_at' => now()->timestamp,
                    ], now()->addSeconds(25));
                }

                $orders = BingoCardOrder::with('room')
                    ->where('bingo_room_id', $room->id)
                    ->where('player_phone', 'like', "%{$phone}%")
                    ->where('status', 'approved')
                    ->get();

                if ($orders->isNotEmpty()) {
                    $playerName = $orders->first()->player_name ?? 'Jugador';
                    foreach ($orders as $order) {
                        $order->setRelation('room', $room);
                        $swapCount += (int) ($order->getSwapState()['swap_count'] ?? 0);
                    }
                    $cards = $orders->flatMap->cards->values()->all();
                }

                $this->touchPlayerPresence($room->id, $phone, $playerName);
            }
        }

        $patterns = $room->winning_patterns ?? ['full_house'];
        $canSwap = ! $sessionBlocked && $this->canSwapBeforeRound($room);

        return Inertia::render('Bingo/LiveRoomPlay', [
            'room' => [
                'id' => $room->id,
                'code' => $room->code,
                'name' => $room->name,
                'status' => $room->status,
                'ball_type' => (string) $room->ball_type,
                'winning_patterns' => $patterns,
                'active_pattern' => $patterns[0] ?? 'full_house',
                'draw_mode' => $room->draw_mode ?? 'manual',
                'auto_draw_seconds' => (int) ($room->auto_draw_seconds ?? 5),
                'announcer_voice' => $room->announcer_voice ?? 'female',
                'current_round' => (int) ($room->current_round ?? 1),
                'max_rounds_allowed' => (int) ($room->max_rounds_allowed ?? 1),
                'prize_amount' => $room->prize_amount,
                'drawn_balls' => $room->drawn_balls ?? [],
                'winner_summary' => $room->winner_summary,
                'rounds_history' => $room->rounds_history ?? [],
                'bgm_enabled' => (bool) ($room->bgm_enabled ?? true),
            ],
            'playerPhone' => $phone,
            'playerName' => $playerName,
            'cards' => $cards,
            'sessionBlocked' => $sessionBlocked,
            'canSwapCard' => $canSwap,
            'swapUsed' => $swapCount > 0,
            'swapCount' => $swapCount,
        ]);
    }

    public function swapCard(Request $request, string $code)
    {
        $room = BingoRoom::where('code', strtoupper($code))->firstOrFail();

        if (! $this->canSwapBeforeRound($room)) {
            $roundNumber = (int) ($room->current_round ?? 1);
            return response()->json([
                'message' => "El cambio de cartón solo está disponible antes de que inicie la Ronda {$roundNumber}.",
            ], 422);
        }

        $validated = $request->validate([
            'player_phone' => ['required', 'string', 'max:30'],
            'tab_token' => ['nullable', 'string', 'max:120'],
            'reason' => ['nullable', 'in:missing_lucky_number,dislike_number,repeated_numbers,other_combination,bulk_swap'],
            'card_id' => ['nullable', 'integer', 'min:1'],
            'all' => ['nullable', 'boolean'],
            'lucky_number' => ['nullable', 'integer', 'min:1', 'max:90'],
            'disliked_number' => ['nullable', 'integer', 'min:1', 'max:90'],
        ]);

        $phone = $this->normalizePhone($validated['player_phone']);
        $tabToken = trim((string) ($validated['tab_token'] ?? ''));

        if ($phone === '') {
            return response()->json([
                'message' => 'Debes indicar tu número de WhatsApp para cambiar tu cartón.',
            ], 422);
        }

        if ($tabToken !== '') {
            $lockKey = "bingo_player_session_{$room->id}_{$phone}";
            $activeSession = Cache::get($lockKey);

            if ($activeSession && ($activeSession['token'] ?? '') !== $tabToken) {
                return response()->json([
                    'message' => 'Este número fue abierto en otra pestaña o dispositivo.',
                ], 409);
            }

            Cache::put($lockKey, [
                'token' => $tabToken,
                'updated_at' => now()->timestamp,
            ], now()->addSeconds(25));
        }

        $maxBall = (int) ($room->ball_type ?? 75) === 90 ? 90 : 75;
        $swapAll = (bool) ($validated['all'] ?? false);
        $reason = (string) ($validated['reason'] ?? ($swapAll ? 'bulk_swap' : 'other_combination'));
        $targetCardId = (! $swapAll && isset($validated['card_id'])) ? (int) $validated['card_id'] : null;

        $includeNumber = null;
        $excludeNumber = null;

        if ($reason === 'missing_lucky_number') {
            $num = isset($validated['lucky_number']) ? (int) $validated['lucky_number'] : null;
            if ($num === null || $num < 1 || $num > $maxBall) {
                return response()->json([
                    'message' => "Ingresa un número de la suerte válido entre 1 y {$maxBall}.",
                ], 422);
            }
            $includeNumber = $num;
        } elseif ($reason === 'dislike_number') {
            $num = isset($validated['disliked_number']) ? (int) $validated['disliked_number'] : null;
            if ($num === null || $num < 1 || $num > $maxBall) {
                return response()->json([
                    'message' => "Ingresa el número que no deseas ver entre 1 y {$maxBall}.",
                ], 422);
            }
            $excludeNumber = $num;
        }

        $orders = BingoCardOrder::with('room')
            ->where('bingo_room_id', $room->id)
            ->where('player_phone', 'like', "%{$phone}%")
            ->where('status', 'approved')
            ->get()
            ->filter(fn(BingoCardOrder $o) => $this->normalizePhone($o->player_phone) === $phone);

        if ($orders->isEmpty()) {
            return response()->json([
                'message' => 'No se encontraron cartones aprobados para este jugador en la sala.',
            ], 404);
        }

        $totalSwaps = 0;

        if ($targetCardId !== null && $targetCardId > 0) {
            $targetOrder = null;
            foreach ($orders as $order) {
                $order->setRelation('room', $room);
                foreach ($order->cards as $c) {
                    if ((int) ($c['id'] ?? 0) === $targetCardId) {
                        $targetOrder = $order;
                        break 2;
                    }
                }
            }

            if (! $targetOrder) {
                $targetOrder = $orders->first();
                $targetOrder->setRelation('room', $room);
            }

            $updatedState = $targetOrder->applyTemporarySwap(
                reason: $reason,
                targetCardId: $targetCardId,
                includeNumber: $includeNumber,
                excludeNumber: $excludeNumber
            );

            foreach ($orders as $order) {
                $order->setRelation('room', $room);
                $totalSwaps += (int) ($order->getSwapState()['swap_count'] ?? 0);
            }
        } else {
            // Cambiar todos los cartones del jugador en la sala
            foreach ($orders as $order) {
                $order->setRelation('room', $room);
                $updatedState = $order->applyTemporarySwap(
                    reason: $reason,
                    targetCardId: null,
                    includeNumber: $includeNumber,
                    excludeNumber: $excludeNumber
                );
                $totalSwaps += (int) ($updatedState['swap_count'] ?? 0);
            }
        }

        $cards = [];
        foreach ($orders as $order) {
            $order->setRelation('room', $room);
            foreach ($order->cards as $card) {
                $cards[] = $card;
            }
        }

        return response()->json([
            'ok' => true,
            'message' => $targetCardId
                ? '¡Listo! Se generó una nueva combinación para tu cartón.'
                : '¡Listo! Se generaron nuevas combinaciones para todos tus cartones.',
            'cards' => $cards,
            'can_swap_card' => $this->canSwapBeforeRound($room),
            'swap_used' => true,
            'swap_count' => $totalSwaps,
        ]);
    }

    public function heartbeat(Request $request, string $code)
    {
        $room = BingoRoom::where('code', strtoupper($code))->firstOrFail();
        $phone = $this->normalizePhone($request->input('player_phone', ''));
        $tabToken = trim((string) $request->input('tab_token', ''));

        if ($phone === '') {
            return response()->json(['valid' => true]);
        }

        if ($tabToken !== '') {
            $lockKey = "bingo_player_session_{$room->id}_{$phone}";
            $activeSession = Cache::get($lockKey);

            if ($activeSession && ($activeSession['token'] ?? '') !== $tabToken) {
                return response()->json([
                    'valid' => false,
                    'message' => 'Este número fue abierto en otra pestaña o dispositivo.',
                ], 409);
            }

            Cache::put($lockKey, [
                'token' => $tabToken,
                'updated_at' => now()->timestamp,
            ], now()->addSeconds(25));
        }

        $playerName = null;
        $entries = Cache::get("bingo_room_online_{$room->id}", []);
        $cachedName = is_array($entries) ? ($entries[$phone]['player_name'] ?? null) : null;
        if (! $cachedName || $cachedName === 'Jugador') {
            $orderName = BingoCardOrder::where('bingo_room_id', $room->id)
                ->where('player_phone', 'like', "%{$phone}%")
                ->where('status', 'approved')
                ->value('player_name');
            if ($orderName) {
                $playerName = $orderName;
            }
        }

        $this->touchPlayerPresence($room->id, $phone, $playerName);

        return response()->json(['valid' => true]);
    }

    public function croupier(BingoRoom $bingoRoom)
    {
        $approvedOrders = $bingoRoom->cardOrders()
            ->with('room')
            ->where('status', 'approved')
            ->get();

        $approvedOrdersCount = $approvedOrders->count();
        $approvedCardsCount = (int) $approvedOrders->sum('cards_quantity');
        $onlinePlayers = $this->enrichOnlinePlayersWithMissingCards(
            $bingoRoom,
            $this->getOnlinePlayers($bingoRoom->id),
            $approvedOrders
        );

        $history = collect($bingoRoom->rounds_history ?? [])->map(function ($item) {
            $item['paid'] = (bool) ($item['paid'] ?? (($item['payment_status'] ?? 'pending') === 'paid'));
            return $item;
        })->values()->all();

        $bingoRoom->rounds_history = $history;

        return Inertia::render('Bingo/CroupierPanel', [
            'room' => $bingoRoom,
            'stats' => [
                'approved_orders' => $approvedOrdersCount,
                'approved_cards' => $approvedCardsCount,
                'connected_players' => count($onlinePlayers),
                'connected_list' => $onlinePlayers,
            ],
            'auditStats' => $this->buildAuditStats($bingoRoom, $approvedOrders),
            'pollData' => self::getRoomPollData($bingoRoom),
        ]);
    }

    private function getPatternDefinition(string $patternKey): ?array
    {
        $catalog = config('bingo_patterns', []);
        $key = strtolower(trim($patternKey));

        return $catalog[$patternKey] ?? $catalog[$key] ?? null;
    }

    /**
     * Normaliza el tipo de objetivo para 90 balotas ('line' | 'double_line' | 'full_house')
     * sin importar si la clave se llama 'double_line', 'double_line_horizontal', etc.
     */
    private function resolve90BallMode(string $patternKey): string
    {
        $key = strtolower(trim($patternKey));
        $def = $this->getPatternDefinition($key);
        $dynamic = strtolower((string) ($def['dynamic'] ?? ''));

        if (
            $key === 'full_house' ||
            $key === 'carton_lleno' ||
            $dynamic === 'full_house' ||
            str_contains($key, 'full') ||
            str_contains($key, 'lleno')
        ) {
            return 'full_house';
        }

        if (
            $key === 'double_line' ||
            $dynamic === 'double_line' ||
            str_contains($key, 'double') ||
            str_contains($key, 'doble')
        ) {
            return 'double_line';
        }

        return 'line';
    }

    /**
     * Solo para 75 balotas: extrae las columnas (0..4 => B..O) activas en la máscara del patrón.
     * En 90 balotas o patrones dinámicos/full_house devuelve todas las balotas (1..maxBalls).
     */
    private function getAllowedBallsForPattern(string $patternKey, int $maxBalls): array
    {
        $all = range(1, $maxBalls);

        if ($maxBalls !== 75 || $patternKey === 'full_house') {
            return $all;
        }

        $def = $this->getPatternDefinition($patternKey);
        if (! $def || ! empty($def['dynamic'])) {
            return $all;
        }

        $mask = $def['mask'] ?? null;
        if (! is_array($mask) || count($mask) !== 25) {
            return $all;
        }

        $activeCols = [];
        foreach ($mask as $idx => $bit) {
            if ((int) $bit === 1) {
                $col = $idx % 5;
                $activeCols[$col] = true;
            }
        }

        if (empty($activeCols)) {
            return $all;
        }

        $allowed = [];
        foreach (array_keys($activeCols) as $col) {
            $start = ($col * 15) + 1;
            $end = ($col + 1) * 15;
            for ($n = $start; $n <= $end; $n++) {
                $allowed[] = $n;
            }
        }

        return $allowed;
    }

    private function buildAuditStats(BingoRoom $room, $approvedOrders): array
    {
        $drawnBalls = array_map('intval', $room->drawn_balls ?? []);
        $drawnSet = array_flip($drawnBalls);
        $activePattern = $room->winner_summary['pattern']
            ?? ($room->winning_patterns[0] ?? 'full_house');
        $officialWinnerSerial = $room->winner_summary['card_serial'] ?? null;
        $ballType = (string) ($room->ball_type ?: '75');

        $summary = [
            'total_cards' => 0,
            'has_winner' => $officialWinnerSerial !== null ? 1 : 0,
            'completed_unclaimed' => 0,
            'missing_1' => 0,
            'missing_2' => 0,
            'missing_3_plus' => 0,
        ];

        foreach ($approvedOrders as $order) {
            $order->setRelation('room', $room);

            foreach ($order->cards as $card) {
                $summary['total_cards']++;
                $serial = $card['serial'] ?? '';

                if ($officialWinnerSerial !== null && $serial === $officialWinnerSerial) {
                    continue;
                }

                $grid = is_array($card['grid'] ?? null) ? $card['grid'] : [];
                $missingCount = count(
                    $this->calculateMissingBallsForPattern($grid, $drawnSet, $ballType, $activePattern)
                );

                if ($missingCount === 0) {
                    $summary['completed_unclaimed']++;
                } elseif ($missingCount === 1) {
                    $summary['missing_1']++;
                } elseif ($missingCount === 2) {
                    $summary['missing_2']++;
                } else {
                    $summary['missing_3_plus']++;
                }
            }
        }

        return [
            'summary' => $summary,
        ];
    }

    private function calculateMissingBallsForPattern(array $grid, array $drawnSet, string $ballType, string $pattern): array
    {
        if (empty($grid)) {
            return [];
        }

        $isMarked = fn($val) => $val === 'FREE' || $val === null || $val === '' || (int) $val === 0 || isset($drawnSet[(int) $val]);

        if ($ballType === '90') {
            $mode = $this->resolve90BallMode($pattern);

            if ($mode === 'full_house') {
                $missing = [];
                foreach ($grid as $row) {
                    foreach ($row as $cell) {
                        if ($cell !== null && $cell !== '' && (int) $cell > 0 && ! isset($drawnSet[(int) $cell])) {
                            $missing[] = (int) $cell;
                        }
                    }
                }
                return $missing;
            }

            if ($mode === 'double_line') {
                $rowMissingList = [];
                foreach ($grid as $row) {
                    $missing = [];
                    foreach ($row as $cell) {
                        if ($cell !== null && $cell !== '' && (int) $cell > 0 && ! isset($drawnSet[(int) $cell])) {
                            $missing[] = (int) $cell;
                        }
                    }
                    $rowMissingList[] = $missing;
                }
                usort($rowMissingList, fn($a, $b) => count($a) <=> count($b));
                return array_merge($rowMissingList[0] ?? [], $rowMissingList[1] ?? []);
            }

            // Por defecto en 90 balotas: línea (fila más cercana)
            $bestMissing = null;
            foreach ($grid as $row) {
                $missing = [];
                foreach ($row as $cell) {
                    if ($cell !== null && $cell !== '' && (int) $cell > 0 && ! isset($drawnSet[(int) $cell])) {
                        $missing[] = (int) $cell;
                    }
                }
                if ($bestMissing === null || count($missing) < count($bestMissing)) {
                    $bestMissing = $missing;
                }
            }
            return $bestMissing ?? [];
        }

        // Lógica para 75 balotas (grilla 5x5)
        $collectMissingFromCoords = function (array $coords) use ($grid, $isMarked): array {
            $missing = [];
            foreach ($coords as [$r, $c]) {
                $val = $grid[$r][$c] ?? null;
                if (! $isMarked($val)) {
                    $missing[] = (int) $val;
                }
            }
            return array_values(array_unique($missing));
        };

        $def = $this->getPatternDefinition($pattern);

        if (($def['dynamic'] ?? null) === 'line' || $pattern === 'line') {
            $candidateLines = [];

            for ($i = 0; $i < 5; $i++) {
                $rowCoords = [];
                $colCoords = [];
                for ($j = 0; $j < 5; $j++) {
                    $rowCoords[] = [$i, $j];
                    $colCoords[] = [$j, $i];
                }
                $candidateLines[] = $rowCoords;
                $candidateLines[] = $colCoords;
            }

            $diag1 = [];
            $diag2 = [];
            for ($i = 0; $i < 5; $i++) {
                $diag1[] = [$i, $i];
                $diag2[] = [$i, 4 - $i];
            }
            $candidateLines[] = $diag1;
            $candidateLines[] = $diag2;

            $bestMissing = null;
            foreach ($candidateLines as $lineCoords) {
                $missing = $collectMissingFromCoords($lineCoords);
                if ($bestMissing === null || count($missing) < count($bestMissing)) {
                    $bestMissing = $missing;
                }
            }

            return $bestMissing ?? [];
        }

        if (($def['dynamic'] ?? null) === 'double_line' || str_contains(strtolower($pattern), 'double')) {
            $rowMissingList = [];
            for ($r = 0; $r < 5; $r++) {
                $rowCoords = [];
                for ($c = 0; $c < 5; $c++) {
                    $rowCoords[] = [$r, $c];
                }
                $rowMissingList[] = $collectMissingFromCoords($rowCoords);
            }
            usort($rowMissingList, fn($a, $b) => count($a) <=> count($b));
            return array_merge($rowMissingList[0] ?? [], $rowMissingList[1] ?? []);
        }

        if ($def && is_array($def['mask'] ?? null) && count($def['mask']) === 25) {
            $coords = [];
            foreach ($def['mask'] as $idx => $bit) {
                if ((int) $bit === 1) {
                    $coords[] = [intdiv($idx, 5), $idx % 5];
                }
            }
            return $collectMissingFromCoords($coords);
        }

        if ($pattern === 'four_corners') {
            return $collectMissingFromCoords([[0, 0], [0, 4], [4, 0], [4, 4]]);
        }

        if ($pattern === 'letter_x') {
            $coords = [];
            for ($i = 0; $i < 5; $i++) {
                $coords[] = [$i, $i];
                $coords[] = [$i, 4 - $i];
            }
            return $collectMissingFromCoords($coords);
        }

        $allCoords = [];
        for ($r = 0; $r < 5; $r++) {
            for ($c = 0; $c < 5; $c++) {
                $allCoords[] = [$r, $c];
            }
        }

        return $collectMissingFromCoords($allCoords);
    }

    public function setPattern(Request $request, BingoRoom $bingoRoom)
    {
        $validated = $request->validate([
            'pattern' => ['required', 'string', 'max:100'],
        ]);

        $pattern = trim($validated['pattern']);
        $existing = $bingoRoom->winning_patterns ?? [];
        $reordered = array_values(array_unique(array_merge([$pattern], $existing)));

        $bingoRoom->update(['winning_patterns' => $reordered]);

        $drawn = $bingoRoom->drawn_balls ?? [];
        broadcast(new BingoBallDrawn(
            $bingoRoom->code,
            end($drawn) ?: '',
            $drawn,
            $bingoRoom->status,
            $pattern
        ));

        return response()->json([
            'active_pattern' => $pattern,
        ]);
    }

    public function startRoom(BingoRoom $bingoRoom)
    {
        $drawn = $bingoRoom->drawn_balls ?? [];
        $activePattern = $bingoRoom->winning_patterns[0] ?? 'full_house';
        $patternName = $this->getPatternDefinition($activePattern)['name'] ?? $activePattern;
        $roundNumber = (int) ($bingoRoom->current_round ?? 1);

        $bingoRoom->update(['status' => 'live']);

        $cueId = (string) round(microtime(true) * 1000);
        $phrase = [
            'file' => 'inicio_01.mp3',
            'text' => "¡Inicia la ronda {$roundNumber}! Jugamos con la figura: {$patternName}.",
        ];

        Cache::put("bingo_audio_cue_{$bingoRoom->id}", [
            'id' => $cueId,
            'fx' => 'ding.mp3',
            'phrase' => $phrase,
        ], now()->addSeconds(25));

        broadcast(new BingoBallDrawn(
            $bingoRoom->code,
            end($drawn) ?: '',
            $drawn,
            'live',
            $activePattern,
            'ding.mp3',
            $phrase,
            $cueId
        ));

        return redirect()->back();
    }

    public function nextRound(Request $request, BingoRoom $bingoRoom)
    {
        $maxRounds = (int) ($bingoRoom->max_rounds_allowed ?? 1);
        $currentRound = (int) ($bingoRoom->current_round ?? 1);

        if ($currentRound >= $maxRounds) {
            return response()->json([
                'message' => "Ya se jugaron las {$maxRounds} rondas configuradas para esta sala.",
            ], 422);
        }

        $nextRoundNumber = $currentRound + 1;
        $activePattern = $request->input('pattern') ?: ($bingoRoom->winning_patterns[0] ?? 'full_house');

        $existing = $bingoRoom->winning_patterns ?? [];
        $reordered = array_values(array_unique(array_merge([$activePattern], $existing)));

        $bingoRoom->update([
            'current_round' => $nextRoundNumber,
            'status' => 'live',
            'drawn_balls' => [],
            'winner_summary' => null,
            'winning_patterns' => $reordered,
        ]);

        Cache::forget("bingo_poll_{$bingoRoom->id}");
        broadcast(new BingoPollUpdated($bingoRoom->code, self::getRoomPollData($bingoRoom)));
        broadcast(new BingoBallDrawn($bingoRoom->code, '', [], 'live', $activePattern));

        return response()->json([
            'current_round' => $nextRoundNumber,
            'status' => 'live',
            'drawn_balls' => [],
            'active_pattern' => $activePattern,
        ]);
    }

    public function markWinnerPaid(Request $request, BingoRoom $bingoRoom, int $roundNumber)
    {
        $history = $bingoRoom->rounds_history ?? [];
        $targetIndex = null;

        foreach ($history as $idx => $item) {
            if ((int) ($item['round'] ?? ($idx + 1)) === $roundNumber) {
                $targetIndex = $idx;
                break;
            }
        }

        if ($targetIndex === null) {
            return response()->json(['message' => 'Ronda no encontrada en el historial.'], 404);
        }

        $currentItem = $history[$targetIndex];
        $currentlyPaid = (bool) ($currentItem['paid'] ?? (($currentItem['payment_status'] ?? 'pending') === 'paid'));
        $nextPaidState = ! $currentlyPaid;
        $isPrivateRoom = $bingoRoom->billing_type !== 'internal' || (float) ($bingoRoom->prize_amount ?? 0) > 0;

        // Si se marca como PAGADO en sala privada o con premio, exigir soporte de pago
        if ($nextPaidState && $isPrivateRoom) {
            $validated = $request->validate([
                'payment_proof' => ['required', 'file', 'mimes:jpg,jpeg,png,webp,pdf', 'max:5120'],
                'payment_reference' => ['nullable', 'string', 'max:100'],
            ], [
                'payment_proof.required' => 'Debes adjuntar el soporte de pago para bingos privados.',
                'payment_proof.mimes' => 'El soporte debe ser una imagen (JPG, PNG, WEBP) o PDF.',
                'payment_proof.max' => 'El archivo no debe superar los 5 MB.',
            ]);

            if (! empty($currentItem['payment_proof_path'])) {
                Storage::disk('public')->delete($currentItem['payment_proof_path']);
            }

            $proofPath = $request->file('payment_proof')->store(
                "prize-proofs/room_{$bingoRoom->id}",
                'public'
            );

            $currentItem['paid'] = true;
            $currentItem['payment_status'] = 'paid';
            $currentItem['paid_at'] = now()->format('Y-m-d H:i:s');
            $currentItem['payment_proof_path'] = $proofPath;
            $currentItem['payment_proof_url'] = Storage::disk('public')->url($proofPath);
            $currentItem['payment_reference'] = $validated['payment_reference'] ?? null;
        } elseif ($nextPaidState) {
            $currentItem['paid'] = true;
            $currentItem['payment_status'] = 'paid';
            $currentItem['paid_at'] = now()->format('Y-m-d H:i:s');
        } else {
            if (! empty($currentItem['payment_proof_path'])) {
                Storage::disk('public')->delete($currentItem['payment_proof_path']);
            }
            $currentItem['paid'] = false;
            $currentItem['payment_status'] = 'pending';
            $currentItem['paid_at'] = null;
            $currentItem['payment_proof_path'] = null;
            $currentItem['payment_proof_url'] = null;
            $currentItem['payment_reference'] = null;
        }

        $history[$targetIndex] = $currentItem;
        $bingoRoom->rounds_history = array_values($history);
        $bingoRoom->save();

        return response()->json([
            'rounds_history' => $bingoRoom->fresh()->rounds_history,
        ]);
    }

    public function drawBall(Request $request, BingoRoom $bingoRoom)
    {
        if ($bingoRoom->status === 'finished') {
            return response()->json(['message' => 'Esta ronda ya tiene un ganador oficial.'], 422);
        }

        $maxBalls = (int) ($bingoRoom->ball_type ?: 75);
        $drawn = array_map('intval', $bingoRoom->drawn_balls ?? []);
        $activePattern = $bingoRoom->winning_patterns[0] ?? 'full_house';

        $allowedPool = $this->getAllowedBallsForPattern($activePattern, $maxBalls);
        $available = array_values(array_diff($allowedPool, $drawn));

        if (empty($available)) {
            $available = array_values(array_diff(range(1, $maxBalls), $drawn));
        }

        if (empty($available)) {
            return response()->json(['message' => 'Ya salieron todas las balotas.'], 422);
        }

        $nextBall = (int) $available[random_int(0, count($available) - 1)];
        $drawn[] = $nextBall;

        $phrase = is_array($request->input('phrase')) ? $request->input('phrase') : null;
        $cueId = $phrase ? (string) round(microtime(true) * 1000) : null;

        if ($phrase && $cueId) {
            Cache::put("bingo_audio_cue_{$bingoRoom->id}", [
                'id' => $cueId,
                'fx' => null,
                'phrase' => $phrase,
            ], now()->addSeconds(25));
        }

        $bingoRoom->update([
            'status' => 'live',
            'drawn_balls' => $drawn,
        ]);

        broadcast(new BingoBallDrawn(
            $bingoRoom->code,
            $nextBall,
            $drawn,
            'live',
            $activePattern,
            null,
            $phrase,
            $cueId
        ));

        return response()->json([
            'ball' => $nextBall,
            'drawn_balls' => $drawn,
            'phrase' => $phrase,
        ]);
    }

    public function claimBingo(Request $request, string $code)
    {
        $claimMicrotime = microtime(true);
        $room = BingoRoom::where('code', strtoupper($code))->firstOrFail();

        if ($room->status === 'finished' && $room->winner_summary) {
            $diffMs = round(($claimMicrotime - ($room->winner_summary['microtime'] ?? $claimMicrotime)) * 1000, 2);
            return response()->json([
                'won' => false,
                'message' => "¡Otro jugador cantó BINGO {$diffMs} ms antes que tú!",
                'winner' => $room->winner_summary,
            ], 409);
        }

        $validated = $request->validate([
            'player_phone' => ['required', 'string'],
            'card_id' => ['required', 'integer'],
        ]);

        return Cache::lock("bingo_claim_{$room->id}", 5)->block(3, function () use ($room, $validated, $claimMicrotime) {
            $room->refresh();

            if ($room->status === 'finished' && $room->winner_summary) {
                $diffMs = round(($claimMicrotime - ($room->winner_summary['microtime'] ?? $claimMicrotime)) * 1000, 2);
                return response()->json([
                    'won' => false,
                    'message' => "¡Otro jugador cantó BINGO {$diffMs} ms antes que tú!",
                    'winner' => $room->winner_summary,
                ], 409);
            }

            $phone = $this->normalizePhone($validated['player_phone']);
            $orders = BingoCardOrder::with('room')
                ->where('bingo_room_id', $room->id)
                ->where('player_phone', 'like', "%{$phone}%")
                ->where('status', 'approved')
                ->get();

            $matchedOrder = null;
            $matchedCard = null;

            foreach ($orders as $order) {
                $order->setRelation('room', $room);
                foreach ($order->cards as $card) {
                    if ((int) $card['id'] === (int) $validated['card_id']) {
                        $matchedOrder = $order;
                        $matchedCard = $card;
                        break 2;
                    }
                }
            }

            if (! $matchedCard || ! $matchedOrder) {
                return response()->json(['won' => false, 'message' => 'Cartón no válido o pago pendiente.'], 403);
            }

            $activePattern = $room->winning_patterns[0] ?? 'full_house';
            $drawnSet = array_flip(array_map('intval', $room->drawn_balls ?? []));

            if (! $this->validateCardWin($matchedCard['grid'], $drawnSet, (string) $room->ball_type, [$activePattern])) {
                return response()->json([
                    'won' => false,
                    'message' => '¡Falso Bingo! A este cartón aún le faltan balotas por salir.',
                ], 422);
            }

            $roundNumber = (int) ($room->current_round ?? 1);
            $winnerData = [
                'round' => $roundNumber,
                'pattern' => $activePattern,
                'player_name' => $matchedOrder->player_name,
                'player_phone' => $matchedOrder->player_phone,
                'player_phone_masked' => substr($phone, 0, 3) . '****' . substr($phone, -3),
                'card_serial' => $matchedCard['serial'],
                'total_balls_drawn' => count($room->drawn_balls ?? []),
                'microtime' => $claimMicrotime,
                'claimed_at' => now()->format('H:i:s.u'),
                'paid' => false,
                'payment_status' => 'pending',
                'paid_at' => null,
                'payment_proof_path' => null,
                'payment_proof_url' => null,
                'payment_reference' => null,
            ];

            $history = $room->rounds_history ?? [];
            $history[] = $winnerData;

            $room->update([
                'status' => 'finished',
                'winner_summary' => $winnerData,
                'rounds_history' => $history,
            ]);

            broadcast(new BingoWinnerDeclared($room->code, $winnerData));

            return response()->json([
                'won' => true,
                'message' => '¡BINGO VÁLIDO! Eres el ganador oficial de la ronda.',
                'winner' => $winnerData,
                'rounds_history' => $history,
            ]);
        });
    }

    private function validateCardWin(array $grid, array $drawnSet, string $ballType, array $patterns): bool
    {
        $isMarked = fn($val) => $val === 'FREE' || $val === null || $val === '' || isset($drawnSet[(int) $val]);

        if ($ballType === '90') {
            $completedRows = 0;
            foreach ($grid as $row) {
                $numbersInRow = array_values(array_filter($row, fn($c) => $c !== null && $c !== '' && (int) $c > 0));
                if (empty($numbersInRow)) {
                    continue;
                }
                $rowOk = true;
                foreach ($numbersInRow as $cell) {
                    if (! isset($drawnSet[(int) $cell])) {
                        $rowOk = false;
                        break;
                    }
                }
                if ($rowOk) {
                    $completedRows++;
                }
            }

            foreach ($patterns as $patternKey) {
                $mode = $this->resolve90BallMode($patternKey);
                if ($mode === 'line' && $completedRows >= 1) {
                    return true;
                }
                if ($mode === 'double_line' && $completedRows >= 2) {
                    return true;
                }
                if ($mode === 'full_house' && $completedRows >= 3) {
                    return true;
                }
            }

            return false;
        }

        // Validación 75 balotas (5x5)
        foreach ($patterns as $patternKey) {
            $def = $this->getPatternDefinition($patternKey);

            if ($patternKey === 'full_house') {
                $allMarked = true;
                for ($r = 0; $r < 5; $r++) {
                    for ($c = 0; $c < 5; $c++) {
                        if (! $isMarked($grid[$r][$c] ?? null)) {
                            $allMarked = false;
                            break 2;
                        }
                    }
                }
                if ($allMarked) {
                    return true;
                }
                continue;
            }

            if (($def['dynamic'] ?? null) === 'line' || $patternKey === 'line') {
                for ($i = 0; $i < 5; $i++) {
                    $rowWin = true;
                    $colWin = true;
                    for ($j = 0; $j < 5; $j++) {
                        if (! $isMarked($grid[$i][$j] ?? null)) {
                            $rowWin = false;
                        }
                        if (! $isMarked($grid[$j][$i] ?? null)) {
                            $colWin = false;
                        }
                    }
                    if ($rowWin || $colWin) {
                        return true;
                    }
                }
                if ($isMarked($grid[0][0] ?? null) && $isMarked($grid[1][1] ?? null) && $isMarked($grid[2][2] ?? null) && $isMarked($grid[3][3] ?? null) && $isMarked($grid[4][4] ?? null)) {
                    return true;
                }
                if ($isMarked($grid[0][4] ?? null) && $isMarked($grid[1][3] ?? null) && $isMarked($grid[2][2] ?? null) && $isMarked($grid[3][1] ?? null) && $isMarked($grid[4][0] ?? null)) {
                    return true;
                }
                continue;
            }

            if (($def['dynamic'] ?? null) === 'double_line' || str_contains(strtolower($patternKey), 'double')) {
                $completedRows = 0;
                for ($r = 0; $r < 5; $r++) {
                    $rowOk = true;
                    for ($c = 0; $c < 5; $c++) {
                        if (! $isMarked($grid[$r][$c] ?? null)) {
                            $rowOk = false;
                            break;
                        }
                    }
                    if ($rowOk) {
                        $completedRows++;
                    }
                }
                if ($completedRows >= 2) {
                    return true;
                }
                continue;
            }

            if ($def && is_array($def['mask'] ?? null) && count($def['mask']) === 25) {
                $maskOk = true;
                foreach ($def['mask'] as $idx => $bit) {
                    if ((int) $bit === 1) {
                        $r = intdiv($idx, 5);
                        $c = $idx % 5;
                        if (! $isMarked($grid[$r][$c] ?? null)) {
                            $maskOk = false;
                            break;
                        }
                    }
                }
                if ($maskOk) {
                    return true;
                }
                continue;
            }

            if ($patternKey === 'four_corners') {
                if ($isMarked($grid[0][0] ?? null) && $isMarked($grid[0][4] ?? null) && $isMarked($grid[4][0] ?? null) && $isMarked($grid[4][4] ?? null)) {
                    return true;
                }
            }

            if ($patternKey === 'letter_x') {
                $diag1 = true;
                $diag2 = true;
                for ($i = 0; $i < 5; $i++) {
                    if (! $isMarked($grid[$i][$i] ?? null)) {
                        $diag1 = false;
                    }
                    if (! $isMarked($grid[$i][4 - $i] ?? null)) {
                        $diag2 = false;
                    }
                }
                if ($diag1 && $diag2) {
                    return true;
                }
            }
        }

        return false;
    }

    public static function getRoomPollData(BingoRoom $room): array
    {
        $votes = Cache::get("bingo_poll_{$room->id}", []);
        $counts = [
            'line' => 0,
            'four_corners' => 0,
            'letter_x' => 0,
            'full_house' => 0,
        ];

        foreach ($votes as $pattern) {
            if (isset($counts[$pattern])) {
                $counts[$pattern]++;
            }
        }

        $total = array_sum($counts);
        $percentages = [];
        foreach ($counts as $k => $v) {
            $percentages[$k] = $total > 0 ? round(($v / $total) * 100) : 0;
        }

        return [
            'enabled' => ($room->max_rounds_allowed ?? 1) > 1,
            'total_votes' => $total,
            'counts' => $counts,
            'percentages' => $percentages,
        ];
    }

    public function votePattern(Request $request, string $code)
    {
        $room = BingoRoom::where('code', strtoupper($code))->firstOrFail();

        if (($room->max_rounds_allowed ?? 1) <= 1) {
            return response()->json(['message' => 'Esta sala es de ronda única.'], 422);
        }

        $validated = $request->validate([
            'player_phone' => ['required', 'string'],
            'pattern' => ['required', 'string', 'max:100'],
        ]);

        $phone = $this->normalizePhone($validated['player_phone']);

        $hasApprovedCards = BingoCardOrder::where('bingo_room_id', $room->id)
            ->where('player_phone', 'like', "%{$phone}%")
            ->where('status', 'approved')
            ->exists();

        if (! $hasApprovedCards) {
            return response()->json([
                'message' => 'Solo los jugadores con cartón pagado/aprobado pueden votar en esta sala.',
            ], 403);
        }

        $cacheKey = "bingo_poll_{$room->id}";
        $votes = Cache::get($cacheKey, []);
        $votes[$phone] = trim($validated['pattern']);
        Cache::put($cacheKey, $votes, now()->addHours(24));

        $pollData = self::getRoomPollData($room);
        broadcast(new BingoPollUpdated($room->code, $pollData));

        return response()->json([
            'message' => '¡Tu voto fue registrado!',
            'poll' => $pollData,
        ]);
    }

    public function state(string $code)
    {
        $room = BingoRoom::where('code', strtoupper($code))->firstOrFail();
        $patterns = $room->winning_patterns ?? ['full_house'];
        $approvedOrders = $room->cardOrders()
            ->with('room')
            ->where('status', 'approved')
            ->get();

        $onlinePlayers = $this->enrichOnlinePlayersWithMissingCards(
            $room,
            $this->getOnlinePlayers($room->id),
            $approvedOrders
        );

        return response()->json([
            'status' => $room->status,
            'drawn_balls' => $room->drawn_balls ?? [],
            'active_pattern' => $patterns[0] ?? 'full_house',
            'current_round' => (int) ($room->current_round ?? 1),
            'winner_summary' => $room->winner_summary,
            'bgm_enabled' => (bool) ($room->bgm_enabled ?? true),
            'bgm_genre' => Cache::get("bingo_bgm_genre_{$room->id}", 'mix'),
            'audio_cue' => Cache::get("bingo_audio_cue_{$room->id}"),
            'connected_players' => count($onlinePlayers),
            'connected_list' => $onlinePlayers,
        ]);
    }

    public function triggerAudioCue(Request $request, BingoRoom $bingoRoom)
    {
        $validated = $request->validate([
            'fx' => ['nullable', 'string', 'max:100'],
            'phrase' => ['nullable', 'array'],
            'phrase.file' => ['nullable', 'string', 'max:120'],
            'phrase.text' => ['nullable', 'string', 'max:300'],
        ]);

        $cueId = (string) round(microtime(true) * 1000);
        $fx = $validated['fx'] ?? null;
        $phrase = $validated['phrase'] ?? null;

        Cache::put("bingo_audio_cue_{$bingoRoom->id}", [
            'id' => $cueId,
            'fx' => $fx,
            'phrase' => $phrase,
        ], now()->addSeconds(25));

        $drawn = $bingoRoom->drawn_balls ?? [];
        $activePattern = $bingoRoom->winning_patterns[0] ?? 'full_house';

        broadcast(new BingoBallDrawn(
            $bingoRoom->code,
            '',
            $drawn,
            $bingoRoom->status,
            $activePattern,
            $fx,
            $phrase,
            $cueId
        ));

        return response()->json(['ok' => true, 'cue_id' => $cueId]);
    }

    public function sendReaction(Request $request, string $code)
    {
        $allowed = [
            // Reacciones base del frontend
            'por_fin_una',
            'apura',
            'caliente',
            'suerte',
            'uff',
            'rabia',
            'llanto',
            'risa',
            'ojo',
            'corazon',
            'dia_de_suerte',
            'celebracion',
            'duda',
            'nervios',
            'salud',
            'casi_corono',
            'aplausos',
            'susto',
            'desilusion',
            'en_serio',
            'por_ti',
            'suerte_a_todos',
            'sospechoso',
            'felicitaciones',
            'dieta',
            'estoy_a_esto',
            'lo_tuyo',
            'pio',
            'aguacate',
            'lechon',
            'mamando',
            'travieso',

            // Claves anteriores por compatibilidad
            'a_una',
            'casi',
            'fuego_azul',
            'hielo',
            'corona',
            'abrazo',
            'confianza',
            'misterio',
            'es_mio',

            // Avisos rápidos de faltantes
            'faltan_5',
            'faltan_4',
            'faltan_3',
            'faltan_2',
            'faltan_1',
        ];

        $validated = $request->validate([
            'reaction' => ['required', 'string', 'in:' . implode(',', $allowed)],
            'sender' => ['nullable', 'string', 'max:24'],
        ]);

        $sender = trim((string) ($validated['sender'] ?? 'Jugador'));
        if ($sender === '') {
            $sender = 'Jugador';
        }

        $payload = [
            'id' => uniqid('rx_', true),
            'reaction' => $validated['reaction'],
            'sender' => $sender,
        ];

        broadcast(new BingoReactionSent($code, $payload))->toOthers();

        return response()->json(['ok' => true, 'reaction' => $payload], 202);
    }

    private function enrichOnlinePlayersWithMissingCards(BingoRoom $room, array $onlinePlayers, $approvedOrders = null): array
    {
        if (empty($onlinePlayers)) {
            return [];
        }

        $drawnBalls = array_map('intval', $room->drawn_balls ?? []);
        $drawnSet = array_flip($drawnBalls);
        $ballType = (string) ($room->ball_type ?: '75');
        $activePattern = (string) (($room->winning_patterns[0] ?? null) ?: 'full_house');

        $orders = $approvedOrders ?? $room->cardOrders()
            ->with('room')
            ->where('status', 'approved')
            ->get();

        // Agrupar órdenes aprobadas por teléfono normalizado
        $ordersByPhone = [];
        foreach ($orders as $order) {
            $order->setRelation('room', $room);
            $normPhone = $this->normalizePhone($order->player_phone);
            if ($normPhone !== '') {
                $ordersByPhone[$normPhone][] = $order;
            }
        }

        return collect($onlinePlayers)->map(function (array $player) use ($ordersByPhone, $drawnSet, $ballType, $activePattern) {
            $phone = $this->normalizePhone($player['player_phone'] ?? '');
            $playerOrders = $ordersByPhone[$phone] ?? [];

            $resolvedName = $player['player_name'] ?? 'Jugador';
            if ((! $resolvedName || $resolvedName === 'Jugador') && ! empty($playerOrders)) {
                $orderName = $playerOrders[0]->player_name ?? null;
                if ($orderName) {
                    $resolvedName = $orderName;
                }
            }

            $cardsMissing = [];
            $cardIndex = 1;

            foreach ($playerOrders as $order) {
                foreach ($order->cards as $card) {
                    $grid = is_array($card['grid'] ?? null) ? $card['grid'] : [];
                    $missingBalls = $this->calculateMissingBallsForPattern($grid, $drawnSet, $ballType, $activePattern);
                    $missingCount = count($missingBalls);

                    $cardsMissing[] = [
                        'label' => 'C' . $cardIndex,
                        'serial' => $card['serial'] ?? null,
                        'missing' => $missingCount,
                    ];
                    $cardIndex++;
                }
            }

            $counts = array_column($cardsMissing, 'missing');
            $minMissing = ! empty($counts) ? min($counts) : null;
            $cardsAtOne = count(array_filter($counts, fn($n) => $n === 1));

            $player['player_name'] = $resolvedName;
            $player['cards_missing'] = $cardsMissing;
            $player['min_missing'] = $minMissing;
            $player['cards_at_one'] = $cardsAtOne;

            return $player;
        })->values()->all();
    }
}
