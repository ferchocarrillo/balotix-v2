<?php

namespace App\Http\Controllers\SuperAdmin;

use App\Http\Controllers\Controller;
use App\Models\BingoPricingRule;
use App\Models\BingoRoom;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Inertia\Inertia;

class BingoRoomController extends Controller
{
    public function index()
    {
        $rooms = BingoRoom::with([
            'admin:id,name,email,wallet_balance,commercial_contact_whatsapp,commercial_approval_status',
            'creator:id,name',
        ])
            ->latest()
            ->paginate(12)
            ->withQueryString();

        return Inertia::render('SuperAdmin/BingoRooms/Index', [
            'rooms' => $rooms,
            'tarifas' => BingoPricingRule::getTarifas(),
            'wompiPublicKey' => config('services.wompi.public_key'),
        ]);
    }

    public function create(Request $request)
    {
        $admins = User::select('id', 'name', 'email')
            ->orderBy('name')
            ->get();

        $pricingRule = BingoPricingRule::where('is_active', true)->latest('id')->first()
            ?? BingoPricingRule::first();

        $initialRoom = null;
        if ($request->filled('room')) {
            $initialRoom = BingoRoom::with(['admin:id,name,email', 'creator:id,name'])
                ->find($request->integer('room'));
        }

        return Inertia::render('SuperAdmin/BingoRooms/Create', [
            'admins' => $admins,
            'pricingRule' => $pricingRule,
            'tarifas' => BingoPricingRule::getTarifas(),
            'initialRoom' => $initialRoom,
            'wompiPublicKey' => config('services.wompi.public_key'),
        ]);
    }

    public function store(Request $request)
    {
        $tarifas = BingoPricingRule::getTarifas();
        $maxRoundsAllowed = max(1, (int) ($tarifas['max_rondas_por_sala'] ?? 5));

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:150'],
            'billing_type' => ['required', 'in:paid,internal,courtesy'],
            'admin_id' => ['nullable', 'required_if:billing_type,paid', 'exists:users,id'],
            'enable_collection_control' => ['nullable', 'boolean'],
            'purchased_rooms' => ['nullable', 'integer', 'min:1', 'max:20'],
            'max_cards_allowed' => ['nullable', 'integer', 'min:1'],
            'max_rounds_allowed' => ['nullable', 'integer', 'min:1', "max:{$maxRoundsAllowed}"],
            'max_players_allowed' => ['nullable', 'integer', 'min:1'],
            'extra_days' => ['nullable', 'integer', 'min:0', 'max:2'],
            'prize_amount' => ['nullable', 'numeric', 'min:0'],
            'prize_description' => ['nullable', 'string', 'max:255'],
            'card_price' => ['nullable', 'numeric', 'min:0'],
            'promo_pack_text' => ['nullable', 'string', 'max:100'],
            'flyer_headline' => ['nullable', 'string', 'max:150'],
            'flyer_whatsapp_copy' => ['nullable', 'string', 'max:2000'],
            'flyer_theme' => ['nullable', 'string', 'max:50'],
            'flyer_bg_image' => ['nullable', 'image', 'max:4096'],
            'flyer_config' => ['nullable', 'array'],
            'ball_type' => ['required', 'in:75,90'],
            'winning_patterns' => ['required', 'array', 'min:1'],
            'winning_patterns.*' => ['required', 'string', 'max:80'],
            'draw_mode' => ['required', 'in:manual,auto'],
            'auto_draw_seconds' => ['nullable', 'integer', 'min:2', 'max:60'],
            'announcer_voice' => ['required', 'in:female,male'],
            'scheduled_at' => ['nullable', 'date'],
        ]);

        $isInternal = $validated['billing_type'] === 'internal';
        $isCourtesy = $validated['billing_type'] === 'courtesy';
        $isExempt = $isInternal || $isCourtesy;

        $roomsCount = (int) ($validated['purchased_rooms'] ?? $tarifas['salas_incluidas']);
        $cardsCount = (int) ($validated['max_cards_allowed'] ?? $tarifas['cartones_incluidos']);
        $roundsCount = (int) ($validated['max_rounds_allowed'] ?? $tarifas['rondas_incluidas']);
        $extraDays = (int) ($validated['extra_days'] ?? 0);

        $calculatedPrice = 0;
        if (! $isExempt) {
            $calculatedPrice = (int) $tarifas['precio_base'];

            if ($roomsCount > $tarifas['salas_incluidas']) {
                $calculatedPrice += ($roomsCount - $tarifas['salas_incluidas']) * $tarifas['precio_sala_extra'];
            }
            if ($cardsCount > $tarifas['cartones_incluidos']) {
                $calculatedPrice += ($cardsCount - $tarifas['cartones_incluidos']) * $tarifas['precio_carton_extra'];
            }
            if ($roundsCount > $tarifas['rondas_incluidas']) {
                $calculatedPrice += ($roundsCount - $tarifas['rondas_incluidas']) * $tarifas['precio_ronda_extra'];
            }
            if ($extraDays > 0) {
                $calculatedPrice += $extraDays * $tarifas['precio_dia_extra'];
            }
        }

        $flyerBgPath = null;
        if ($request->hasFile('flyer_bg_image')) {
            $flyerBgPath = $request->file('flyer_bg_image')->store('flyers/backgrounds', 'public');
        }

        $assignedAdminId = $validated['admin_id'] ?: $request->user()->id;

        $scheduledAt = ! empty($validated['scheduled_at'])
            ? Carbon::parse($validated['scheduled_at'], config('app.timezone'))
            : null;

        BingoRoom::create([
            'name' => $validated['name'],
            'created_by' => $request->user()->id,
            'admin_id' => $assignedAdminId,
            'billing_type' => $validated['billing_type'],
            'enable_collection_control' => $validated['enable_collection_control'] ?? ($isInternal || ($validated['prize_amount'] ?? 0) > 0),
            'purchased_rooms' => $roomsCount,
            'max_cards_allowed' => $isInternal ? null : $cardsCount,
            'max_rounds_allowed' => $roundsCount,
            'addon_renewals_count' => 0,
            'current_round' => 1,
            'max_players_allowed' => $validated['max_players_allowed'] ?? null,
            'calculated_price' => $calculatedPrice,
            'payment_status' => $isExempt ? 'exempt' : 'pending',
            'amount_paid' => 0,
            'paid_at' => $isExempt ? now() : null,
            'prize_amount' => $validated['prize_amount'] ?? null,
            'prize_description' => $validated['prize_description'] ?? null,
            'card_price' => $validated['card_price'] ?? ($isInternal ? 10000 : 0),
            'promo_pack_text' => $validated['promo_pack_text'] ?? ($isInternal ? '1×$10k • 2×$15k • 3×$18k • 4×$20k' : null),
            'flyer_headline' => $validated['flyer_headline'] ?? strtoupper($validated['name']),
            'flyer_whatsapp_copy' => $validated['flyer_whatsapp_copy'] ?? null,
            'flyer_theme' => $validated['flyer_theme'] ?? 'gold_red',
            'flyer_bg_path' => $flyerBgPath,
            'flyer_config' => $validated['flyer_config'] ?? null,
            'ball_type' => $validated['ball_type'],
            'winning_patterns' => array_values($validated['winning_patterns']),
            'draw_mode' => $validated['draw_mode'],
            'auto_draw_seconds' => $validated['auto_draw_seconds'] ?? 5,
            'announcer_voice' => $validated['announcer_voice'],
            'status' => $isExempt ? 'ready' : 'pending_payment',
            'scheduled_at' => $scheduledAt,
        ]);

        return redirect()->route('superadmin.bingo-rooms.index');
    }

    /**
     * Genera la liquidación y firma Wompi para la ÚNICA ampliación permitida por sala.
     */
    public function addonCheckoutData(Request $request, BingoRoom $bingoRoom)
    {
        $tarifas = BingoPricingRule::getTarifas();
        $maxRenewals = max(1, (int) ($tarifas['max_addon_renewals'] ?? 1));

        if ((int) ($bingoRoom->addon_renewals_count ?? 0) >= $maxRenewals) {
            return response()->json([
                'message' => "Esta sala ya utilizó su única ampliación permitida ({$maxRenewals}/{$maxRenewals}). Para más capacidad debes crear una sala nueva.",
            ], 422);
        }

        $validated = $request->validate([
            'extra_rounds' => ['nullable', 'integer', 'min:0', 'max:3'],
            'extra_cards' => ['nullable', 'integer', 'min:0', 'max:500'],
            'extra_days' => ['nullable', 'integer', 'min:0', 'max:1'],
            'active_cards_count' => ['nullable', 'integer', 'min:0'],
        ]);

        $extraRounds = (int) ($validated['extra_rounds'] ?? 0);
        $extraCards = (int) ($validated['extra_cards'] ?? 0);
        $extraDays = (int) ($validated['extra_days'] ?? 0);

        if (($extraRounds + $extraCards + $extraDays) <= 0) {
            return response()->json([
                'message' => 'Selecciona al menos una ronda, cartón o día adicional.',
            ], 422);
        }

        $activeCards = isset($validated['active_cards_count'])
            ? (int) $validated['active_cards_count']
            : (int) $bingoRoom->cardOrders()->where('status', 'approved')->sum('cards_quantity');

        $addonTotal = BingoPricingRule::calculateLiveAddonCost(
            $extraRounds,
            $extraCards,
            $extraDays,
            $activeCards
        );

        // Si la sala es interna o cortesía, aplica la ampliación sin pasar por Wompi
        if (in_array($bingoRoom->billing_type, ['internal', 'courtesy'], true)) {
            $bingoRoom->update([
                'max_rounds_allowed' => (int) $bingoRoom->max_rounds_allowed + $extraRounds,
                'max_cards_allowed' => $bingoRoom->max_cards_allowed !== null
                    ? ((int) $bingoRoom->max_cards_allowed + $extraCards)
                    : null,
                'addon_renewals_count' => (int) ($bingoRoom->addon_renewals_count ?? 0) + 1,
            ]);

            return response()->json([
                'exempt' => true,
                'message' => 'Ampliación aplicada directamente (sala exenta).',
            ]);
        }

        $reference = 'BLX-ADD-' . $bingoRoom->code . '-' . strtoupper(Str::random(6));
        $amountInCents = $addonTotal * 100;
        $currency = 'COP';
        $integritySecret = config('services.wompi.integrity_secret');
        $signatureIntegrity = hash('sha256', "{$reference}{$amountInCents}{$currency}{$integritySecret}");

        $bingoRoom->update([
            'pending_addon_reference' => $reference,
            'pending_addon_payload' => [
                'extra_rounds' => $extraRounds,
                'extra_cards' => $extraCards,
                'extra_days' => $extraDays,
                'active_cards' => $activeCards,
                'amount' => $addonTotal,
            ],
        ]);

        return response()->json([
            'exempt' => false,
            'currency' => $currency,
            'amount' => $addonTotal,
            'amount_in_cents' => $amountInCents,
            'reference' => $reference,
            'public_key' => config('services.wompi.public_key'),
            'signature_integrity' => $signatureIntegrity,
            'redirect_url' => route('superadmin.bingo-rooms.index'),
        ]);
    }

    public function reassign(Request $request, BingoRoom $bingoRoom)
    {
        $validated = $request->validate([
            'admin_id' => ['required', 'exists:users,id'],
        ]);

        $bingoRoom->update([
            'admin_id' => $validated['admin_id'],
        ]);

        return redirect()->back();
    }

    public function approveManualPayment(Request $request, BingoRoom $bingoRoom)
    {
        $validated = $request->validate([
            'amount_paid' => ['required', 'numeric', 'min:0'],
            'manual_payment_note' => ['required', 'string', 'max:255'],
        ]);

        $isWalletRecharge = str_starts_with((string) $bingoRoom->payment_reference, 'REC-')
            || str_starts_with((string) $bingoRoom->name, 'Recarga Bolsa Comercial');

        $wasAlreadyApproved = $bingoRoom->payment_status === 'approved';
        $amountToCredit = (int) round((float) $validated['amount_paid']);

        \Illuminate\Support\Facades\DB::transaction(function () use (
            $bingoRoom,
            $validated,
            $isWalletRecharge,
            $wasAlreadyApproved,
            $amountToCredit
        ) {
            $bingoRoom->update([
                'payment_status' => 'approved',
                'status' => 'ready',
                'amount_paid' => $validated['amount_paid'],
                'manual_payment_note' => $validated['manual_payment_note'],
                'paid_at' => now(),
            ]);

            if ($isWalletRecharge && ! $wasAlreadyApproved && $amountToCredit > 0) {
                $ownerId = $bingoRoom->admin_id ?: $bingoRoom->created_by;
                if ($ownerId) {
                    User::whereKey($ownerId)->increment('wallet_balance', $amountToCredit);
                }
            }
        });

        return redirect()->back();
    }

    public function generateFlyerCopy(Request $request)
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:150'],
            'scheduled_at' => ['nullable', 'string'],
            'prize_amount' => ['nullable', 'numeric'],
            'promo_pack_text' => ['nullable', 'string'],
            'code' => ['nullable', 'string'],
        ]);

        $apiKey = config('services.gemini.api_key');
        $prizeFormatted = '$' . number_format((float) ($validated['prize_amount'] ?? 0), 0, ',', '.') . ' COP';
        $roomCode = $validated['code'] ?? 'BLX-NUEVA';
        $joinUrl = url("/sala/{$roomCode}");

        if (empty($apiKey)) {
            return response()->json([
                'headline' => strtoupper($validated['name']),
                'whatsapp_copy' => "🎉 *¡{$validated['name']}!* 🎉\n\n💰 Premio Mayor: *{$prizeFormatted}*\n🎟️ Promo: *{$validated['promo_pack_text']}*\n🔑 Código de sala: *{$roomCode}*\n\n👉 Ingresa y asegura tus cartones aquí:\n{$joinUrl}",
            ]);
        }

        $prompt = "Eres un copywriter experto en eventos y bingos en Colombia. "
            . "Genera un titular corto (máximo 5 palabras, en MAYÚSCULAS, sin emojis) y un mensaje persuasivo para WhatsApp (con emojis, claro y directo) para invitar a un bingo.\n"
            . "Datos del evento:\n"
            . "- Nombre: {$validated['name']}\n"
            . "- Premio mayor: {$prizeFormatted}\n"
            . "- Promoción: " . ($validated['promo_pack_text'] ?? 'Cartones disponibles') . "\n"
            . "- Fecha: " . ($validated['scheduled_at'] ?? 'Pronto') . "\n"
            . "- Enlace de ingreso: {$joinUrl}\n\n"
            . "Responde ÚNICAMENTE con un JSON válido con las llaves \"headline\" y \"whatsapp_copy\".";

        $response = Http::post("https://generativelanguage.googleapis.com/v1beta/models/gemini-2.0-flash:generateContent?key={$apiKey}", [
            'contents' => [
                ['parts' => [['text' => $prompt]]],
            ],
            'generationConfig' => [
                'responseMimeType' => 'application/json',
            ],
        ]);

        $rawText = $response->json('candidates.0.content.parts.0.text', '{}');
        $parsed = json_decode($rawText, true);

        return response()->json([
            'headline' => $parsed['headline'] ?? strtoupper($validated['name']),
            'whatsapp_copy' => $parsed['whatsapp_copy'] ?? "¡Te esperamos en {$validated['name']}! Entra aquí: {$joinUrl}",
        ]);
    }

    public function wompiCheckoutData(BingoRoom $bingoRoom)
    {
        $reference = $bingoRoom->payment_reference ?: $bingoRoom->wompi_reference;
        $amountInCents = (int) round((float) $bingoRoom->calculated_price * 100);
        $currency = 'COP';
        $publicKey = config('services.wompi.public_key');
        $integritySecret = config('services.wompi.integrity_secret');

        if (empty($reference) || $amountInCents <= 0 || empty($publicKey) || empty($integritySecret)) {
            return response()->json([
                'message' => 'Faltan datos de pago o credenciales de Wompi para esta sala.',
            ], 422);
        }

        $signatureIntegrity = hash('sha256', "{$reference}{$amountInCents}{$currency}{$integritySecret}");

        return response()->json([
            'currency' => $currency,
            'amount_in_cents' => $amountInCents,
            'reference' => $reference,
            'public_key' => $publicKey,
            'signature_integrity' => $signatureIntegrity,
            'redirect_url' => route('superadmin.bingo-rooms.index'),
        ]);
    }

    public function destroy(BingoRoom $bingoRoom)
    {
        $hasMoneyCollected = $bingoRoom->cardOrders()
            ->whereIn('status', ['approved', 'partial'])
            ->where('paid_amount', '>', 0)
            ->exists();

        if ($bingoRoom->status === 'live' || $hasMoneyCollected) {
            return redirect()->back()->withErrors([
                'delete' => 'No se puede eliminar una sala en vivo o con abonos/pagos registrados en caja.',
            ]);
        }

        if ($bingoRoom->flyer_bg_path) {
            Storage::disk('public')->delete($bingoRoom->flyer_bg_path);
        }

        $bingoRoom->delete();

        return redirect()->back();
    }

    public function toggleMusic(Request $request, BingoRoom $bingoRoom)
    {
        $payload = [];

        if ($request->has('bgm_enabled')) {
            $enabled = $request->boolean('bgm_enabled');
            $bingoRoom->update(['bgm_enabled' => $enabled]);
            $payload['bgm_enabled'] = $enabled;
        }

        if ($request->filled('bgm_genre')) {
            $genre = strtolower(trim((string) $request->input('bgm_genre')));
            $payload['bgm_genre'] = $genre;
            \Illuminate\Support\Facades\Cache::put("bingo_bgm_genre_{$bingoRoom->id}", $genre, now()->addHours(24));
        }

        if (! empty($payload)) {
            broadcast(new \App\Events\BingoRoomUpdated($bingoRoom->code, $payload));
        }

        return response()->json(array_merge(['ok' => true], $payload));
    }
}
