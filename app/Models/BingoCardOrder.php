<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class BingoCardOrder extends Model
{
    protected $fillable = [
        'bingo_room_id',
        'user_id',
        'player_name',
        'player_phone',
        'cards_quantity',
        'amount',
        'paid_amount',
        'payment_method',
        'transaction_reference',
        'receipt_path',
        'status',
        'verified_by',
        'verified_at',
        'rejection_reason',
    ];

    protected $casts = [
        'cards_quantity' => 'integer',
        'amount' => 'decimal:2',
        'paid_amount' => 'decimal:2',
        'verified_at' => 'datetime',
    ];

    protected $appends = ['cards'];

    public function room(): BelongsTo
    {
        return $this->belongsTo(BingoRoom::class, 'bingo_room_id');
    }

    public function verifier(): BelongsTo
    {
        return $this->belongsTo(User::class, 'verified_by');
    }

    /**
     * Genera de forma determinística los cartones oficiales (1..cards_quantity)
     * para esta orden (75 balotas 5x5 o 90 balotas 3x9).
     */
    public function getCardsAttribute(): array
    {
        if ($this->status !== 'approved') {
            return [];
        }

        $ballType = (string) ($this->room?->ball_type ?? '75');
        $qty = max(1, min(4, (int) $this->cards_quantity));
        $cards = [];

        for ($i = 1; $i <= $qty; $i++) {
            $cardUid = ($this->id * 10) + $i;
            $serial = sprintf('BLX-%04d-%d', $this->id, $i);
            $seed = crc32("balotix_{$this->bingo_room_id}_{$this->id}_{$i}_{$ballType}");

            $cards[] = [
                'id' => $cardUid,
                'order_id' => $this->id,
                'index' => $i,
                'serial' => $serial,
                'grid' => $ballType === '90'
                    ? self::build90BallGrid($seed)
                    : self::build75BallGrid($seed),
            ];
        }

        return $cards;
    }

    private static function seededShuffle(array $items, int $seed): array
    {
        mt_srand($seed);
        $count = count($items);
        for ($i = $count - 1; $i > 0; $i--) {
            $j = mt_rand(0, $i);
            [$items[$i], $items[$j]] = [$items[$j], $items[$i]];
        }
        mt_srand();

        return $items;
    }

    private static function build75BallGrid(int $seed): array
    {
        $ranges = [
            range(1, 15),   // B
            range(16, 30),  // I
            range(31, 45),  // N
            range(46, 60),  // G
            range(61, 75),  // O
        ];

        $cols = [];
        foreach ($ranges as $cIdx => $pool) {
            $picked = array_slice(self::seededShuffle($pool, $seed + ($cIdx * 97)), 0, 5);
            sort($picked);
            $cols[$cIdx] = $picked;
        }

        $grid = [];
        for ($r = 0; $r < 5; $r++) {
            $row = [];
            for ($c = 0; $c < 5; $c++) {
                $row[] = ($r === 2 && $c === 2) ? 'FREE' : $cols[$c][$r];
            }
            $grid[] = $row;
        }

        return $grid;
    }

    private static function build90BallGrid(int $seed): array
    {
        $colPools = [
            range(1, 9),
            range(10, 19),
            range(20, 29),
            range(30, 39),
            range(40, 49),
            range(50, 59),
            range(60, 69),
            range(70, 79),
            range(80, 90),
        ];

        // 15 números en total (5 por fila, mínimo 1 por columna)
        $colCounts = array_fill(0, 9, 1);
        $extraCols = array_slice(self::seededShuffle(range(0, 8), $seed + 11), 0, 6);
        foreach ($extraCols as $c) {
            $colCounts[$c]++;
        }

        $grid = array_fill(0, 3, array_fill(0, 9, null));
        $rowCounts = [0, 0, 0];

        // Primero columnas con 2 números, luego las de 1
        $orderedCols = range(0, 8);
        usort($orderedCols, fn($a, $b) => $colCounts[$b] <=> $colCounts[$a]);

        foreach ($orderedCols as $c) {
            $need = $colCounts[$c];
            $nums = array_slice(self::seededShuffle($colPools[$c], $seed + ($c * 53)), 0, $need);
            sort($nums);

            $candidateRows = [0, 1, 2];
            usort($candidateRows, fn($r1, $r2) => $rowCounts[$r1] <=> $rowCounts[$r2]);
            $chosenRows = array_slice($candidateRows, 0, $need);
            sort($chosenRows);

            foreach ($chosenRows as $idx => $r) {
                $grid[$r][$c] = $nums[$idx];
                $rowCounts[$r]++;
            }
        }

        return $grid;
    }
}
