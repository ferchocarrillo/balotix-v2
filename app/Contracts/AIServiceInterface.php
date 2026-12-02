<?php

namespace App\Contracts;

interface AIServiceInterface
{
    /**
     * Envía un prompt o texto al modelo y retorna la respuesta en texto plano.
     */
    public function generateText(string $prompt, array $options = []): string;

    /**
     * Envía un prompt y solicita una estructura JSON tipada y validada.
     */
    public function generateStructuredJson(string $prompt, array $schema = []): array;
}
