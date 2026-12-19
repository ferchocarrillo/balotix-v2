<?php

namespace App\Services\AI;

use App\Contracts\AIServiceInterface;

class TextProcessorService
{
    protected AIServiceInterface $aiService;

    public function __construct(AIServiceInterface $aiService)
    {
        $this->aiService = $aiService;
    }

    /**
     * Corrige ortografía, redacción y gramática manteniendo el tono original.
     */
    public function fixOrthography(string $text): string
    {
        $prompt = "Actúa como un corrector de estilo profesional en español. Corrige la ortografía, puntuación y gramática del siguiente texto, manteniendo exactamente el mismo tono y estructura original. Devuelve únicamente el texto corregido sin explicaciones:\n\n\"{$text}\"";

        return $this->aiService->generateText($prompt);
    }
}
