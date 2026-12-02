<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\BingoRoom;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;

class WompiWebhookController extends Controller
{
    public function handle(Request $request)
    {
        $payload = $request->all();

        if (($payload['event'] ?? '') !== 'transaction.updated') {
            return response()->json(['status' => 'ignored']);
        }

        $transaction = $payload['data']['transaction'] ?? null;
        $signature = $payload['signature'] ?? null;

        if (!$transaction || !$signature) {
            return response()->json(['message' => 'Invalid payload'], 400);
        }

        // Validación de autenticidad (Checksum oficial de Wompi)
        $properties = $signature['properties'] ?? [];
        $timestamp = $payload['timestamp'] ?? '';
        $eventsSecret = config('services.wompi.events_secret');

        $concatenated = '';
        foreach ($properties as $prop) {
            // Ej: "transaction.id" -> buscamos en $payload['data']['transaction']['id']
            $value = data_get($payload['data'], $prop, '');
            $concatenated .= $value;
        }
        $concatenated .= $timestamp . $eventsSecret;

        $calculatedChecksum = hash('sha256', $concatenated);

        if (!hash_equals($calculatedChecksum, $signature['checksum'] ?? '')) {
            Log::warning('Wompi Webhook: Checksum inválido', ['reference' => $transaction['reference'] ?? null]);
            return response()->json(['message' => 'Invalid checksum'], 401);
        }

        // Buscar la sala por referencia
        $room = BingoRoom::where('payment_reference', $transaction['reference'])->first();

        if (!$room) {
            return response()->json(['message' => 'Room not found'], 404);
        }

        if ($transaction['status'] === 'APPROVED' && $room->payment_status !== 'approved') {
            $room->update([
                'payment_status' => 'approved',
                'wompi_transaction_id' => $transaction['id'],
                'amount_paid' => ($transaction['amount_in_cents'] ?? 0) / 100,
                'paid_at' => now(),
                'status' => 'ready',
            ]);
        } elseif (in_array($transaction['status'], ['DECLINED', 'ERROR', 'VOIDED'])) {
            $room->update([
                'payment_status' => 'rejected',
                'wompi_transaction_id' => $transaction['id'],
            ]);
        }

        return response()->json(['status' => 'processed']);
    }
}
