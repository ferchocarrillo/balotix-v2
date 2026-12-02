<?php

namespace App\Events;

use Illuminate\Broadcasting\Channel;
use Illuminate\Broadcasting\InteractsWithSockets;
use Illuminate\Contracts\Broadcasting\ShouldBroadcastNow;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

class BingoWinnerDeclared implements ShouldBroadcastNow
{
    use Dispatchable, InteractsWithSockets, SerializesModels;

    public function __construct(
        public string $roomCode,
        public array $winnerData
    ) {}

    public function broadcastOn(): array
    {
        return [new Channel("bingo.room.{$this->roomCode}")];
    }

    public function broadcastAs(): string
    {
        return 'winner.declared';
    }
}
