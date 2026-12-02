<?php

namespace App\Services\AI;

use App\Contracts\AIServiceInterface;
use Illuminate\Support\Facades\Http;
use Exception;

class GeminiService implements AIServiceInterface
{
    protected string $apiKey;
    protected string $model;
    protected string $baseUrl;

    public function __construct()
    {
        $this->apiKey = config('ai.providers.gemini.api_key');
        $this->model = config('ai.providers.gemini.model', 'gemini-2.5-flash');
        $this->baseUrl = "https://generativelanguage.googleapis.com/v1beta/models/{$this->model}:generateContent";
    }

    public function generateText(string $prompt, array $options = []): string
    {
        $response = Http::withQueryParameters(['key' => $this->apiKey])
            ->post($this->baseUrl, [
                'contents' => [
                    [
                        'parts' => [
                            ['text' => $prompt]
                        ]
                    ]
                ]
            ]);

        if ($response->failed()) {
            throw new Exception("Error al comunicar con Gemini API: " . $response->body());
        }

        $data = $response->json();

        return $data['candidates'][0]['content']['parts'][0]['text'] ?? '';
    }

    public function generateStructuredJson(string $prompt, array $schema = []): array
    {
        $jsonPrompt = $prompt . "\n\nResponde estrictamente en formato JSON válido, sin texto adicional.";
        $textResponse = $this->generateText($jsonPrompt);

        // Limpieza de bloques de código Markdown si la IA los incluye
        $cleanJson = preg_replace('/^```json\s*|\s*```$/i', '', trim($textResponse));

        return json_decode($cleanJson, true) ?? [];
    }
}
