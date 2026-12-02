<?php

namespace App\Http\Controllers;

use App\Models\BingoCardOrder;
use App\Models\BingoRoom;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Inertia\Inertia;

class BingoRoomCollectionController extends Controller
{
    private function isSuperAdmin(User $user): bool
    {
        return $user->hasAnyRole(['Super Administrador', 'super-admin']);
    }

    private function authorizeRoomAccess(Request $request, BingoRoom $bingoRoom): void
    {
        abort_unless($bingoRoom->enable_collection_control, 403, 'Esta sala no tiene habilitado el control de recaudo.');

        /** @var User $user */
        $user = $request->user();
        $isRoomOperator = (int) $bingoRoom->admin_id === (int) $user->id;

        abort_unless($this->isSuperAdmin($user) || $isRoomOperator, 403, 'No tienes permiso para gestionar la caja de esta sala.');
    }

    public function show(Request $request, BingoRoom $bingoRoom)
    {
        $this->authorizeRoomAccess($request, $bingoRoom);

        /** @var User $user */
        $user = $request->user();

        $search = trim((string) $request->input('search', ''));
        $status = $request->input('status', 'all');
        $paymentMethod = $request->input('payment_method', 'all');

        $query = $bingoRoom->cardOrders()->with('verifier:id,name');

        if ($search !== '') {
            $query->where(function ($q) use ($search) {
                $q->where('player_name', 'like', "%{$search}%")
                    ->orWhere('player_phone', 'like', "%{$search}%")
                    ->orWhere('transaction_reference', 'like', "%{$search}%");
            });
        }

        if ($status === 'unpaid') {
            $query->whereIn('status', ['pending', 'partial']);
        } elseif (in_array($status, ['pending', 'partial', 'approved', 'rejected'], true)) {
            $query->where('status', $status);
        }

        if ($paymentMethod !== 'all' && $paymentMethod !== '') {
            $query->where('payment_method', $paymentMethod);
        }

        // Prioriza primero los que tienen cobro pendiente si se filtra por cartera, o los más recientes
        $orders = $query->latest()
            ->paginate(20)
            ->withQueryString();

        $counts = [
            'all' => $bingoRoom->cardOrders()->count(),
            'unpaid' => $bingoRoom->cardOrders()->whereIn('status', ['pending', 'partial'])->count(),
            'approved' => $bingoRoom->cardOrders()->where('status', 'approved')->count(),
            'rejected' => $bingoRoom->cardOrders()->where('status', 'rejected')->count(),
        ];

        return Inertia::render('SuperAdmin/BingoRooms/CollectionPanel', [
            'room' => $bingoRoom,
            'orders' => $orders,
            'counts' => $counts,
            'filters' => [
                'search' => $search,
                'status' => $status,
                'payment_method' => $paymentMethod,
            ],
            'isSuperAdmin' => $this->isSuperAdmin($user),
        ]);
    }

    public function storeManualOrder(Request $request, BingoRoom $bingoRoom)
    {
        $this->authorizeRoomAccess($request, $bingoRoom);

        $validated = $request->validate([
            'player_name' => ['required', 'string', 'max:120'],
            'player_phone' => ['required', 'string', 'max:30'],
            'cards_quantity' => ['required', 'integer', 'min:1', 'max:4'],
            'amount' => ['required', 'numeric', 'min:0'],
            'paid_amount' => ['nullable', 'numeric', 'min:0'],
            'payment_status' => ['required', 'in:approved,partial,pending'],
            'payment_method' => ['required', 'in:por_definir,nequi,daviplata,transferencia,efectivo,cortesia'],
            'transaction_reference' => ['nullable', 'string', 'max:150'],
        ]);

        // Normalizar teléfono y validar cupo acumulado (máx. 4 cartones por teléfono en la sala)
        $cleanPhone = preg_replace('/\D+/', '', (string) $validated['player_phone']);

        if (strlen($cleanPhone) < 7) {
            return back()->withErrors([
                'player_phone' => 'Ingresa un número de teléfono/WhatsApp válido.',
            ]);
        }

        $existingCardsCount = (int) BingoCardOrder::where('bingo_room_id', $bingoRoom->id)
            ->where('player_phone', $cleanPhone)
            ->whereIn('status', ['approved', 'partial', 'pending'])
            ->sum('cards_quantity');

        $requestedQty = (int) $validated['cards_quantity'];

        if (($existingCardsCount + $requestedQty) > 4) {
            $available = max(0, 4 - $existingCardsCount);
            $msg = $available > 0
                ? "El número {$cleanPhone} ya tiene {$existingCardsCount} cartón(es) registrados en esta sala. Solo puedes agregar {$available} más (máx. 4 por teléfono)."
                : "El número {$cleanPhone} ya alcanzó el límite máximo de 4 cartones en esta sala.";

            return back()->withErrors([
                'player_phone' => $msg,
            ]);
        }

        $amount = $validated['payment_method'] === 'cortesia' ? 0 : (float) $validated['amount'];

        if ($validated['payment_status'] === 'pending') {
            $validated['payment_method'] = 'por_definir';
            $paidAmount = 0;
        } else {
            $paidAmount = $validated['payment_status'] === 'approved'
                ? $amount
                : min($amount, (float) ($validated['paid_amount'] ?? 0));
        }

        BingoCardOrder::create([
            'bingo_room_id' => $bingoRoom->id,
            'player_name' => $validated['player_name'],
            'player_phone' => $cleanPhone,
            'cards_quantity' => $requestedQty,
            'amount' => $amount,
            'paid_amount' => $paidAmount,
            'payment_method' => $validated['payment_method'],
            'transaction_reference' => $validated['transaction_reference'] ?? null,
            'status' => $validated['payment_status'],
            'verified_by' => $paidAmount > 0 ? $request->user()->id : null,
            'verified_at' => $paidAmount > 0 ? now() : null,
        ]);

        return redirect()->back();
    }

    public function registerAbono(Request $request, BingoRoom $bingoRoom, BingoCardOrder $order)
    {
        $this->authorizeRoomAccess($request, $bingoRoom);
        abort_unless((int) $order->bingo_room_id === (int) $bingoRoom->id, 404);

        $validated = $request->validate([
            'abono_amount' => ['required', 'numeric', 'min:1'],
            'payment_method' => ['required', 'in:nequi,daviplata,transferencia,efectivo'],
            'transaction_reference' => ['nullable', 'string', 'max:150'],
        ]);

        $newPaid = min((float) $order->amount, (float) $order->paid_amount + (float) $validated['abono_amount']);
        $isCompleted = $newPaid >= (float) $order->amount;

        $order->update([
            'paid_amount' => $newPaid,
            'payment_method' => $validated['payment_method'],
            'status' => $isCompleted ? 'approved' : 'partial',
            'transaction_reference' => $validated['transaction_reference'] ?: $order->transaction_reference,
            'verified_by' => $request->user()->id,
            'verified_at' => now(),
        ]);

        return redirect()->back();
    }

    public function approveOrder(Request $request, BingoRoom $bingoRoom, BingoCardOrder $order)
    {
        $this->authorizeRoomAccess($request, $bingoRoom);
        abort_unless((int) $order->bingo_room_id === (int) $bingoRoom->id, 404);

        $order->update([
            'paid_amount' => $order->amount,
            'status' => 'approved',
            'verified_by' => $request->user()->id,
            'verified_at' => now(),
        ]);

        return redirect()->back();
    }

    public function rejectOrder(Request $request, BingoRoom $bingoRoom, BingoCardOrder $order)
    {
        $this->authorizeRoomAccess($request, $bingoRoom);
        abort_unless((int) $order->bingo_room_id === (int) $bingoRoom->id, 404);

        $validated = $request->validate([
            'rejection_reason' => ['required', 'string', 'max:255'],
        ]);

        $order->update([
            'status' => 'rejected',
            'rejection_reason' => $validated['rejection_reason'],
            'verified_by' => $request->user()->id,
            'verified_at' => now(),
        ]);

        return redirect()->back();
    }

    public function reschedule(Request $request, BingoRoom $bingoRoom)
    {
        $this->authorizeRoomAccess($request, $bingoRoom);

        if ($request->filled('scheduled_at')) {
            $request->merge([
                'scheduled_at' => Carbon::parse($request->input('scheduled_at'), 'America/Bogota'),
            ]);
        }

        $validated = $request->validate([
            'scheduled_at' => ['required', 'date', 'after:now'],
        ]);

        $bingoRoom->update([
            'scheduled_at' => $validated['scheduled_at'],
        ]);

        return redirect()->back();
    }
}
