<?php

namespace App\Providers;

use Illuminate\Support\ServiceProvider;
use App\Contracts\AIServiceInterface;
use App\Services\AI\GeminiService;

class AIServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->bind(AIServiceInterface::class, GeminiService::class);
    }

    public function boot(): void
    {
        // Opcional: si necesitas cargar configuraciones o publicar assets en el futuro
    }
}
