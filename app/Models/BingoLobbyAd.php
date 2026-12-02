<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\Storage;

class BingoLobbyAd extends Model
{
    protected $fillable = [
        'bingo_room_id',
        'title',
        'sponsor_name',
        'category',
        'video_path',
        'video_url',
        'cta_label',
        'cta_url',
        'duration_seconds',
        'sort_order',
        'is_active',
    ];

    protected $casts = [
        'duration_seconds' => 'integer',
        'sort_order' => 'integer',
        'is_active' => 'boolean',
    ];

    protected $appends = ['resolved_video_url'];

    public function getResolvedVideoUrlAttribute(): ?string
    {
        if ($this->video_path) {
            return Storage::url($this->video_path);
        }

        return $this->video_url;
    }

    public function room(): BelongsTo
    {
        return $this->belongsTo(BingoRoom::class, 'bingo_room_id');
    }
}
