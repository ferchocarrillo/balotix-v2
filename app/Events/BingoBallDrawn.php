<?php

namespace App\Events;

use Illuminate\Broadcasting\Channel;
use Illuminate\Broadcasting\InteractsWithSockets;
use Illuminate\Contracts\Broadcasting\ShouldBroadcastNow;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

class BingoBallDrawn implements ShouldBroadcastNow
{
    use Dispatchable, InteractsWithSockets, SerializesModels;

    public string $roomCode;
    public int|string $ball;
    public array $drawnBalls;
    public string $status;
    public string $activePattern;
    public ?string $fx;
    public ?array $phrase;
    public ?string $cueId;

    public function __construct(
        string $roomCode,
        int|string $ball,
        array $drawnBalls,
        string $status = 'live',
        string $activePattern = 'full_house',
        ?string $fx = null,
        ?array $phrase = null,
        ?string $cueId = null
    ) {
        $this->roomCode = $roomCode;
        $this->ball = $ball;
        $this->drawnBalls = $drawnBalls;
        $this->status = $status;
        $this->activePattern = $activePattern;
        $this->fx = $fx;
        $this->phrase = $phrase;
        $this->cueId = $cueId;
    }

    public function broadcastOn(): array
    {
        return [
            new Channel("bingo.room.{$this->roomCode}"),
        ];
    }

    public function broadcastAs(): string
    {
        return 'ball.drawn';
    }
}
