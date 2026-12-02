<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class BingoPlan extends Model
{
    protected $fillable = [
        'name',
        'description',
        'max_cards',
        'max_players',
        'price_cop',
        'allow_ai_flyer',
        'is_active',
    ];

    protected $casts = [
        'price_cop' => 'decimal:2',
        'allow_ai_flyer' => 'boolean',
        'is_active' => 'boolean',
    ];

    public function rooms(): HasMany
    {
        return $this->hasMany(BingoRoom::class);
    }
}
