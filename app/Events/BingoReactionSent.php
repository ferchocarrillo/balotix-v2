<?php

namespace App\Events;

use Illuminate\Broadcasting\Channel;
use Illuminate\Broadcasting\InteractsWithSockets;
use Illuminate\Contracts\Broadcasting\ShouldBroadcastNow;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

class BingoReactionSent implements ShouldBroadcastNow
{
    use Dispatchable, InteractsWithSockets, SerializesModels;

    public string $roomCode;
    public array $payload;

    public function __construct(string $roomCode, array $payload = [])
    {
        $this->roomCode = $roomCode;
        $this->payload = $payload;
    }

    public function broadcastOn(): array
    {
        return [
            new Channel("bingo.room.{$this->roomCode}"),
        ];
    }

    public function broadcastAs(): string
    {
        return 'reaction.sent';
    }

    public function broadcastWith(): array
    {
        return $this->payload;
    }
}
