<?php

namespace App\Events;

use Illuminate\Broadcasting\Channel;
use Illuminate\Broadcasting\InteractsWithSockets;
use Illuminate\Contracts\Broadcasting\ShouldBroadcastNow;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

class BingoRoomUpdated implements ShouldBroadcastNow
{
    use Dispatchable, InteractsWithSockets, SerializesModels;

    public string $roomCode;
    public array $payload;

    /**
     * Crea una nueva instancia del evento.
     */
    public function __construct(string $roomCode, array $payload = [])
    {
        $this->roomCode = $roomCode;
        $this->payload = $payload;
    }

    /**
     * Canal de difusión aislado por código de sala.
     */
    public function broadcastOn(): array
    {
        return [
            new Channel("bingo.room.{$this->roomCode}"),
        ];
    }

    /**
     * Nombre del evento escuchado por Echo en Vue (.room.updated).
     */
    public function broadcastAs(): string
    {
        return 'room.updated';
    }

    /**
     * Datos enviados directamente al cliente en la raíz del evento.
     */
    public function broadcastWith(): array
    {
        return $this->payload;
    }
}
