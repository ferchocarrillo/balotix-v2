<?php

namespace App\Http\Controllers;

use App\Contracts\AIServiceInterface;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Throwable;

class BingoHostScriptController extends Controller
{
    public function polish(Request $request)
    {
        $data = $request->validate([
            'field' => ['required', 'string', 'max:60'],
            'text' => ['required', 'string', 'max:600'],
            'tone' => ['nullable', 'string', 'in:animado,locucion,formal'],
        ]);

        if (blank(config('ai.providers.gemini.api_key'))) {
            return response()->json([
                'message' => 'Falta configurar GEMINI_API_KEY en el .env local.',
            ], 503);
        }

        $tone = $data['tone'] ?? 'animado';
        $cacheKey = 'balotix:host_polish_gemini:' . md5($data['field'] . '|' . $tone . '|' . $data['text']);

        $polished = Cache::remember($cacheKey, now()->addHours(12), function () use ($data, $tone) {
            $fieldLabel = match ($data['field']) {
                'prizes_delivery_script' => 'entrega de premios',
                'schedule_script' => 'horarios de rondas',
                default => 'reglas o aviso extra',
            };

            $toneDesc = match ($tone) {
                'formal' => 'formal, claro y respetuoso para evento empresarial o institucional',
                'locucion' => 'directo, limpio y fácil de leer en voz alta por un locutor',
                default => 'animado, cercano y emocionante estilo anfitrión de bingo',
            };

            $prompt = "Reescribe y mejora este texto para '{$fieldLabel}' de una sala de bingo en Colombia. "
                . "Tono: {$toneDesc}.\n"
                . "Reglas:\n"
                . "- Corrige cualquier error de ortografía, redacción o puntuación.\n"
                . "- Formatea montos en pesos colombianos (ej: $100.000, $200.000, $500.000).\n"
                . "- Resalta premios o montos clave con *asteriscos*.\n"
                . "- Resalta horarios o reglas clave con !signos de admiración!.\n"
                . "- No inventes datos que no estén en el texto original.\n"
                . "- Máximo 450 caracteres. Responde SOLO con el texto final.\n\n"
                . "Texto:\n{$data['text']}";

            $ai = app(\App\Services\AI\GeminiService::class);
            $aiText = trim($ai->generateText($prompt));
            $aiText = preg_replace('/^```[a-z]*\s*|\s*```$/i', '', $aiText);

            return mb_substr(trim($aiText), 0, 500);
        });

        return response()->json(['text' => $polished]);
    }
}
