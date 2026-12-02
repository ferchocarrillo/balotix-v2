<?php

namespace App\Events;

use Illuminate\Broadcasting\Channel;
use Illuminate\Broadcasting\InteractsWithSockets;
use Illuminate\Contracts\Broadcasting\ShouldBroadcastNow;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

class BingoPollUpdated implements ShouldBroadcastNow
{
    use Dispatchable, InteractsWithSockets, SerializesModels;

    public function __construct(
        public string $roomCode,
        public array $pollResults
    ) {}

    public function broadcastOn(): array
    {
        return [new Channel("bingo.room.{$this->roomCode}")];
    }

    public function broadcastAs(): string
    {
        return 'poll.updated';
    }
}
