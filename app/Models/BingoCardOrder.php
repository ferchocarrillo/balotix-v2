<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\Cache;

class BingoCardOrder extends Model
{
    use HasFactory;

    protected $fillable = [
        'bingo_room_id',
        'user_id',
        'player_name',
        'player_phone',
        'card_count',
        'cards_quantity',
        'ball_type',
        'amount',
        'paid_amount',
        'payment_method',
        'transaction_reference',
        'receipt_path',
        'status',
        'verified_by',
        'verified_at',
        'rejection_reason',
        'approved_by',
        'approved_at',
    ];

    protected $casts = [
        'card_count' => 'integer',
        'cards_quantity' => 'integer',
        'amount' => 'decimal:2',
        'paid_amount' => 'decimal:2',
        'approved_at' => 'datetime',
        'verified_at' => 'datetime',
    ];

    public function room(): BelongsTo
    {
        return $this->belongsTo(BingoRoom::class, 'bingo_room_id');
    }

    public function approver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'approved_by')->withDefault();
    }

    public function verifier(): BelongsTo
    {
        $foreignKey = array_key_exists('verified_by', $this->attributes)
            ? 'verified_by'
            : 'approved_by';

        return $this->belongsTo(User::class, $foreignKey)->withDefault();
    }

    public function getCardsQuantityAttribute($value): int
    {
        if ($value !== null) {
            return (int) $value;
        }

        return (int) ($this->attributes['card_count'] ?? 1);
    }

    public function getCardCountAttribute($value): int
    {
        if ($value !== null) {
            return (int) $value;
        }

        return (int) ($this->attributes['cards_quantity'] ?? 1);
    }

    public function getSwapCacheKey(): string
    {
        $round = max(1, (int) ($this->room?->current_round ?? 1));
        return "balotix_card_swap_{$this->bingo_room_id}_{$this->id}_r{$round}";
    }

    public function getSwapState(): array
    {
        $raw = Cache::get($this->getSwapCacheKey());
        if (! is_array($raw)) {
            return [
                'used' => false,
                'swap_count' => 0,
                'reason' => null,
                'include_number' => null,
                'exclude_number' => null,
                'global_salt' => 0,
                'cards' => [],
            ];
        }

        $swapCount = (int) ($raw['swap_count'] ?? (! empty($raw['used']) ? 1 : 0));

        return [
            'used' => $swapCount > 0,
            'swap_count' => $swapCount,
            'reason' => $raw['reason'] ?? null,
            'include_number' => isset($raw['include_number']) ? (int) $raw['include_number'] : null,
            'exclude_number' => isset($raw['exclude_number']) ? (int) $raw['exclude_number'] : null,
            'global_salt' => (int) ($raw['global_salt'] ?? 0),
            'cards' => is_array($raw['cards'] ?? null) ? $raw['cards'] : [],
        ];
    }

    public function applyTemporarySwap(
        string $reason,
        ?int $targetCardId = null,
        ?int $includeNumber = null,
        ?int $excludeNumber = null
    ): array {
        $ballType = (int) ($this->ball_type ?: ($this->room?->ball_type ?? 75));
        $maxBall = $ballType === 90 ? 90 : 75;
        $state = $this->getSwapState();

        $cleanInclude = ($includeNumber !== null && $includeNumber >= 1 && $includeNumber <= $maxBall)
            ? $includeNumber
            : null;

        $cleanExclude = ($excludeNumber !== null && $excludeNumber >= 1 && $excludeNumber <= $maxBall)
            ? $excludeNumber
            : null;

        if ($cleanInclude !== null && $cleanExclude !== null && $cleanInclude === $cleanExclude) {
            $cleanExclude = null;
        }

        $cardsMap = $state['cards'];
        $nextGlobalSalt = (int) ($state['global_salt'] ?? 0) + 1;
        $nextSwapCount = (int) ($state['swap_count'] ?? 0) + 1;

        if ($targetCardId !== null && $targetCardId > 0) {
            $cardSalt = (int) ($cardsMap[$targetCardId]['salt'] ?? 0) + $nextGlobalSalt + random_int(1, 9999);
            $cardsMap[$targetCardId] = [
                'salt' => $cardSalt,
                'include_number' => $cleanInclude,
                'exclude_number' => $cleanExclude,
            ];
        } else {
            $count = max(1, (int) $this->card_count);
            for ($i = 1; $i <= $count; $i++) {
                $cardId = ($this->id * 1000) + $i;
                $cardSalt = (int) ($cardsMap[$cardId]['salt'] ?? 0) + $nextGlobalSalt + ($i * 137) + random_int(1, 9999);
                $cardsMap[$cardId] = [
                    'salt' => $cardSalt,
                    'include_number' => $cleanInclude,
                    'exclude_number' => $cleanExclude,
                ];
            }
        }

        $updatedState = [
            'used' => true,
            'swap_count' => $nextSwapCount,
            'reason' => $reason,
            'include_number' => $cleanInclude,
            'exclude_number' => $cleanExclude,
            'global_salt' => $nextGlobalSalt,
            'cards' => $cardsMap,
        ];

        Cache::put($this->getSwapCacheKey(), $updatedState, now()->addHours(12));

        return $updatedState;
    }

    private function extractNumbersFromGrid(array $grid): array
    {
        $nums = [];
        foreach ($grid as $row) {
            if (! is_array($row)) {
                continue;
            }
            foreach ($row as $cell) {
                if (is_int($cell) || (is_numeric($cell) && (int) $cell > 0)) {
                    $nums[] = (int) $cell;
                }
            }
        }
        $nums = array_values(array_unique($nums));
        sort($nums);
        return $nums;
    }

    private function isCardDistinctEnough(array $candidateNums, array $existingNumberSets, int $maxShared): bool
    {
        if (empty($existingNumberSets)) {
            return true;
        }

        $candidateSig = implode('-', $candidateNums);

        foreach ($existingNumberSets as $otherNums) {
            if (implode('-', $otherNums) === $candidateSig) {
                return false;
            }
            $shared = count(array_intersect($candidateNums, $otherNums));
            if ($shared > $maxShared) {
                return false;
            }
        }

        return true;
    }

    public function getCardsAttribute(): array
    {
        $count = max(1, (int) $this->card_count);
        $ballType = (int) ($this->ball_type ?: ($this->room?->ball_type ?? 75));
        $swapState = $this->getSwapState();
        $cardsOverride = $swapState['cards'] ?? [];
        $maxShared = $ballType === 90 ? 9 : 13;

        $existingSets = [];
        $cacheSetsKey = "balotix_room_card_sets_{$this->bingo_room_id}";
        $cachedRoomSets = Cache::get($cacheSetsKey, []);
        if (is_array($cachedRoomSets)) {
            foreach ($cachedRoomSets as $key => $numSet) {
                if (! str_starts_with((string) $key, "{$this->id}_") && is_array($numSet)) {
                    $existingSets[] = $numSet;
                }
            }
        }

        $cards = [];
        $updatedRoomSets = is_array($cachedRoomSets) ? $cachedRoomSets : [];

        for ($i = 1; $i <= $count; $i++) {
            $cardId = ($this->id * 1000) + $i;
            $override = $cardsOverride[$cardId] ?? null;

            $baseSalt = (int) ($override['salt'] ?? 0);
            $includeNum = isset($override['include_number']) ? (int) $override['include_number'] : null;
            $excludeNum = isset($override['exclude_number']) ? (int) $override['exclude_number'] : null;

            $chosenGrid = null;
            $chosenNums = [];

            for ($attempt = 0; $attempt < 35; $attempt++) {
                $attemptSalt = $baseSalt + ($attempt * 7919);
                $grid = $ballType === 90
                    ? $this->build90BallGrid($i, $attemptSalt, $includeNum, $excludeNum)
                    : $this->build75BallGrid($i, $attemptSalt, $includeNum, $excludeNum);

                $nums = $this->extractNumbersFromGrid($grid);
                if ($this->isCardDistinctEnough($nums, $existingSets, $maxShared)) {
                    $chosenGrid = $grid;
                    $chosenNums = $nums;
                    break;
                }
            }

            if ($chosenGrid === null) {
                $chosenGrid = $ballType === 90
                    ? $this->build90BallGrid($i, $baseSalt + 99991, $includeNum, $excludeNum)
                    : $this->build75BallGrid($i, $baseSalt + 99991, $includeNum, $excludeNum);
                $chosenNums = $this->extractNumbersFromGrid($chosenGrid);
            }

            $existingSets[] = $chosenNums;
            $updatedRoomSets["{$this->id}_{$i}"] = $chosenNums;

            $cards[] = [
                'id' => $cardId,
                'order_id' => $this->id,
                'index' => $i,
                'serial' => sprintf('BLX-%04d-%02d', $this->id, $i),
                'ball_type' => $ballType,
                'grid' => $chosenGrid,
            ];
        }

        Cache::put($cacheSetsKey, $updatedRoomSets, now()->addHours(12));

        return $cards;
    }

    private function build75BallGrid(int $index, int $salt = 0, ?int $includeNum = null, ?int $excludeNum = null): array
    {
        $ranges = [
            [1, 15],
            [16, 30],
            [31, 45],
            [46, 60],
            [61, 75],
        ];

        $columns = [];

        foreach ($ranges as $colIdx => [$min, $max]) {
            $pool = range($min, $max);
            if ($excludeNum !== null) {
                $pool = array_values(array_filter($pool, fn(int $n) => $n !== $excludeNum));
            }

            $seed = crc32("balotix_{$this->bingo_room_id}_{$this->id}_{$index}_75_{$colIdx}_{$salt}");
            mt_srand($seed);
            shuffle($pool);

            $needed = $colIdx === 2 ? 4 : 5;
            $selected = array_slice($pool, 0, min($needed, count($pool)));

            if ($includeNum !== null && $includeNum >= $min && $includeNum <= $max && $includeNum !== $excludeNum) {
                if (! in_array($includeNum, $selected, true) && count($selected) > 0) {
                    $selected[0] = $includeNum;
                }
            }

            mt_srand($seed + 99);
            shuffle($selected);

            if ($colIdx === 2) {
                array_splice($selected, 2, 0, ['FREE']);
            }

            $columns[$colIdx] = $selected;
        }

        $grid = [];
        for ($row = 0; $row < 5; $row++) {
            $r = [];
            for ($col = 0; $col < 5; $col++) {
                $r[] = $columns[$col][$row] ?? null;
            }
            $grid[] = $r;
        }

        return $grid;
    }

    private function build90BallGrid(int $index, int $salt = 0, ?int $includeNum = null, ?int $excludeNum = null): array
    {
        $colRanges = [
            [1, 9],
            [10, 19],
            [20, 29],
            [30, 39],
            [40, 49],
            [50, 59],
            [60, 69],
            [70, 79],
            [80, 90],
        ];

        $seed = crc32("balotix_{$this->bingo_room_id}_{$this->id}_{$index}_90_{$salt}");
        mt_srand($seed);

        // 1. Cada una de las 9 columnas tiene al menos 1 número (9 total) y repartimos 6 más (máx 3 por columna)
        $colCounts = array_fill(0, 9, 1);
        $remaining = 6;

        $candidateCols = range(0, 8);
        shuffle($candidateCols);

        foreach ($candidateCols as $c) {
            if ($remaining <= 0) {
                break;
            }
            $add = min($remaining, 2);
            $colCounts[$c] += $add;
            $remaining -= $add;
        }

        // 2. Construir el pool de números por columna (ordenados de menor a mayor en la columna)
        $colNumbers = [];
        foreach ($colRanges as $c => [$min, $max]) {
            $cnt = $colCounts[$c];
            $pool = range($min, $max);
            if ($excludeNum !== null) {
                $pool = array_values(array_filter($pool, fn(int $n) => $n !== $excludeNum));
            }

            shuffle($pool);
            $nums = array_slice($pool, 0, min($cnt, count($pool)));

            if ($includeNum !== null && $includeNum >= $min && $includeNum <= $max && $includeNum !== $excludeNum) {
                if (! in_array($includeNum, $nums, true) && count($nums) > 0) {
                    $nums[0] = $includeNum;
                }
            }

            sort($nums);
            $colNumbers[$c] = $nums;
        }

        // 3. Asignar exactamente 5 celdas por fila (3 filas x 5 = 15) respetando cuántos números tiene cada columna
        $grid = [
            array_fill(0, 9, null),
            array_fill(0, 9, null),
            array_fill(0, 9, null),
        ];

        $rowRemaining = [5, 5, 5];
        $colRemaining = array_map(fn(array $nums) => count($nums), $colNumbers);
        $colCursor = array_fill(0, 9, 0);

        // Ordenar columnas de mayor a menor cantidad de números para asignar primero las más cargadas
        $colsByLoad = range(0, 8);
        usort($colsByLoad, function (int $a, int $b) use ($colRemaining) {
            return ($colRemaining[$b] <=> $colRemaining[$a]) ?: ($a <=> $b);
        });

        foreach ($colsByLoad as $c) {
            $neededInCol = $colRemaining[$c];
            if ($neededInCol <= 0) {
                continue;
            }

            // Filas disponibles (con cupo restante < 5) que aún no tengan número en esta columna
            $availableRows = array_values(array_filter(
                [0, 1, 2],
                fn(int $r) => $rowRemaining[$r] > 0 && $grid[$r][$c] === null
            ));

            // Priorizar filas que tengan más cupo libre para balancear las 3 filas a 5 números
            usort($availableRows, function (int $rA, int $rB) use ($rowRemaining) {
                return ($rowRemaining[$rB] <=> $rowRemaining[$rA]) ?: (mt_rand(0, 1) ? -1 : 1);
            });

            $chosenRows = array_slice($availableRows, 0, $neededInCol);
            sort($chosenRows); // Mantener orden vertical ascendente de los números de la columna

            foreach ($chosenRows as $r) {
                $val = $colNumbers[$c][$colCursor[$c]] ?? null;
                if ($val !== null) {
                    $grid[$r][$c] = $val;
                    $colCursor[$c]++;
                    $rowRemaining[$r]--;
                }
            }
        }

        // 4. Respaldo de seguridad: garantizar que cada fila tenga exactamente 5 números
        for ($r = 0; $r < 3; $r++) {
            $currentCount = count(array_filter($grid[$r], fn($v) => $v !== null));
            if ($currentCount < 5) {
                for ($c = 0; $c < 9 && $currentCount < 5; $c++) {
                    if ($grid[$r][$c] === null && isset($colNumbers[$c][$colCursor[$c]])) {
                        $grid[$r][$c] = $colNumbers[$c][$colCursor[$c]];
                        $colCursor[$c]++;
                        $currentCount++;
                    }
                }
            }
        }

        return $grid;
    }
}
