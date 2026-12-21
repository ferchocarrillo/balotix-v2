<?php

namespace App\Http\Controllers;

use App\Models\BingoCardOrder;
use App\Models\BingoRoom;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use ZipArchive;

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

        $isCourtesyRoom = ($bingoRoom->billing_type ?? 'paid') === 'courtesy';

        $validated = $request->validate([
            'player_name' => ['required', 'string', 'max:120'],
            'player_phone' => ['required', 'string', 'max:30'],
            'cards_quantity' => ['required', 'integer', 'min:1', 'max:4'],
            'amount' => [$isCourtesyRoom ? 'nullable' : 'required', 'numeric', 'min:0'],
            'paid_amount' => ['nullable', 'numeric', 'min:0'],
            'payment_status' => [$isCourtesyRoom ? 'nullable' : 'required', 'in:approved,partial,pending'],
            'payment_method' => [$isCourtesyRoom ? 'nullable' : 'required', 'in:por_definir,nequi,daviplata,transferencia,efectivo,cortesia'],
            'transaction_reference' => ['nullable', 'string', 'max:150'],
        ]);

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

        if ($bingoRoom->max_cards_allowed !== null) {
            $roomUsedCards = (int) BingoCardOrder::where('bingo_room_id', $bingoRoom->id)
                ->where('status', '!=', 'rejected')
                ->sum('cards_quantity');

            if (($roomUsedCards + $requestedQty) > (int) $bingoRoom->max_cards_allowed) {
                $availableRoom = max(0, (int) $bingoRoom->max_cards_allowed - $roomUsedCards);

                return back()->withErrors([
                    'cards_quantity' => "Cupo de sala insuficiente: quedan {$availableRoom} cartón(es) disponibles de {$bingoRoom->max_cards_allowed}.",
                ]);
            }
        }

        if ($isCourtesyRoom) {
            $paymentMethod = 'cortesia';
            $paymentStatus = 'approved';
            $amount = 0;
            $paidAmount = 0;
        } else {
            $paymentMethod = $validated['payment_method'];
            $paymentStatus = $validated['payment_status'];
            $amount = $paymentMethod === 'cortesia' ? 0 : (float) ($validated['amount'] ?? 0);

            if ($paymentStatus === 'pending') {
                $paymentMethod = 'por_definir';
                $paidAmount = 0;
            } else {
                $paidAmount = $paymentStatus === 'approved'
                    ? $amount
                    : min($amount, (float) ($validated['paid_amount'] ?? 0));
            }
        }

        BingoCardOrder::create([
            'bingo_room_id' => $bingoRoom->id,
            'player_name' => $validated['player_name'],
            'player_phone' => $cleanPhone,
            'cards_quantity' => $requestedQty,
            'amount' => $amount,
            'paid_amount' => $paidAmount,
            'payment_method' => $paymentMethod,
            'transaction_reference' => $validated['transaction_reference'] ?? null,
            'status' => $paymentStatus,
            'verified_by' => ($paymentStatus === 'approved' || $paidAmount > 0) ? $request->user()->id : null,
            'verified_at' => ($paymentStatus === 'approved' || $paidAmount > 0) ? now() : null,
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

    private function normalizeHeaderKey(string $key): string
    {
        $ascii = iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE', $key);
        $clean = strtolower(trim((string) ($ascii !== false ? $ascii : $key)));

        return preg_replace('/\s+/', ' ', $clean);
    }

    private function parseNumericAmount($value): ?float
    {
        if ($value === null) {
            return null;
        }
        $str = trim((string) $value);
        if ($str === '') {
            return null;
        }

        $cleaned = preg_replace('/[^\d.,-]/', '', $str);
        if ($cleaned === '' || $cleaned === '-') {
            return null;
        }

        if (preg_match('/^\d{1,3}(\.\d{3})+$/', $cleaned)) {
            $cleaned = str_replace('.', '', $cleaned);
        } elseif (str_contains($cleaned, ',') && ! str_contains($cleaned, '.')) {
            $cleaned = str_replace(',', '.', $cleaned);
        } else {
            $cleaned = str_replace(',', '', $cleaned);
        }

        return is_numeric($cleaned) ? (float) $cleaned : null;
    }

    private function mapPaymentMethodFromRaw(string $rawMethod, string $status, ?string $fallbackMethod = null, float $paidAmount = 0.0): string
    {
        if ($status === 'pending' && $paidAmount <= 0) {
            return 'por_definir';
        }

        $ascii = iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE', $rawMethod);
        $m = strtolower(trim((string) ($ascii !== false ? $ascii : $rawMethod)));

        if ($m === '' || str_contains($m, 'por definir') || str_contains($m, 'sin pago')) {
            if ($fallbackMethod && $fallbackMethod !== 'por_definir') {
                return $fallbackMethod;
            }

            return $paidAmount > 0 ? 'efectivo' : 'por_definir';
        }
        if (str_contains($m, 'nequi')) {
            return 'nequi';
        }
        if (str_contains($m, 'daviplata')) {
            return 'daviplata';
        }
        if (str_contains($m, 'transfer')) {
            return 'transferencia';
        }
        if (str_contains($m, 'efectivo')) {
            return 'efectivo';
        }
        if (str_contains($m, 'cortes')) {
            return 'cortesia';
        }

        return ($fallbackMethod && $fallbackMethod !== 'por_definir')
            ? $fallbackMethod
            : ($paidAmount > 0 ? 'efectivo' : 'por_definir');
    }

    /**
     * Extrae filas de la hoja de jugadores de un archivo .xlsx sin requerir paquetes externos.
     */
    private function parseXlsxRows(string $filePath): array
    {
        $zip = new ZipArchive();
        if ($zip->open($filePath) !== true) {
            return [];
        }

        $sharedStrings = [];
        $sharedXml = $zip->getFromName('xl/sharedStrings.xml');
        if ($sharedXml !== false) {
            $sx = @simplexml_load_string($sharedXml);
            if ($sx !== false) {
                foreach ($sx->xpath('//*[local-name()="si"]') ?: [] as $si) {
                    $textParts = [];
                    foreach ($si->xpath('.//*[local-name()="t"]') ?: [] as $tNode) {
                        $textParts[] = (string) $tNode;
                    }
                    $sharedStrings[] = implode('', $textParts);
                }
            }
        }

        $sheetTargets = [];
        $wbXml = $zip->getFromName('xl/workbook.xml');
        $relsXml = $zip->getFromName('xl/_rels/workbook.xml.rels');

        $ridToTarget = [];
        if ($relsXml !== false) {
            $rels = @simplexml_load_string($relsXml);
            if ($rels !== false) {
                foreach ($rels->xpath('//*[local-name()="Relationship"]') ?: [] as $rel) {
                    $id = (string) ($rel['Id'] ?? '');
                    $target = ltrim((string) ($rel['Target'] ?? ''), '/');
                    if (! str_starts_with($target, 'xl/')) {
                        $target = 'xl/' . $target;
                    }
                    if ($id !== '' && $target !== '') {
                        $ridToTarget[$id] = $target;
                    }
                }
            }
        }

        if ($wbXml !== false) {
            $wb = @simplexml_load_string($wbXml);
            if ($wb !== false) {
                foreach ($wb->xpath('//*[local-name()="sheet"]') ?: [] as $sh) {
                    $name = (string) ($sh['name'] ?? '');
                    $rId = (string) ($sh->attributes('http://schemas.openxmlformats.org/officeDocument/2006/relationships')['id'] ?? '');
                    if ($rId !== '' && isset($ridToTarget[$rId])) {
                        $sheetTargets[] = [
                            'name' => $name,
                            'path' => $ridToTarget[$rId],
                        ];
                    }
                }
            }
        }

        if (empty($sheetTargets)) {
            $sheetTargets[] = [
                'name' => 'sheet1',
                'path' => 'xl/worksheets/sheet1.xml',
            ];
        }

        usort($sheetTargets, function ($a, $b) {
            $aScore = preg_match('/jugador|prueba|actualiz|datos|orden|recaudo/i', $a['name']) ? 0 : 1;
            $bScore = preg_match('/jugador|prueba|actualiz|datos|orden|recaudo/i', $b['name']) ? 0 : 1;

            return $aScore <=> $bScore;
        });

        $fallbackRows = [];

        foreach ($sheetTargets as $sheetInfo) {
            $sheetXml = $zip->getFromName($sheetInfo['path']);
            if ($sheetXml === false) {
                continue;
            }

            $sheet = @simplexml_load_string($sheetXml);
            if ($sheet === false) {
                continue;
            }

            $rows = [];
            foreach ($sheet->xpath('//*[local-name()="row"]') ?: [] as $row) {
                $rowValues = [];
                foreach ($row->xpath('./*[local-name()="c"]') ?: [] as $cell) {
                    $cellRef = (string) ($cell['r'] ?? '');
                    $colLetters = preg_replace('/\d+/', '', $cellRef);
                    $colIndex = 0;
                    for ($i = 0; $i < strlen($colLetters); $i++) {
                        $colIndex = $colIndex * 26 + (ord($colLetters[$i]) - 64);
                    }
                    $colIndex = max(0, $colIndex - 1);

                    $type = (string) ($cell['t'] ?? '');
                    $val = '';

                    $vNodes = $cell->xpath('./*[local-name()="v"]');
                    $vText = (! empty($vNodes)) ? (string) $vNodes[0] : '';

                    if ($type === 's') {
                        $idx = is_numeric($vText) ? (int) $vText : -1;
                        $val = ($idx >= 0 && isset($sharedStrings[$idx])) ? $sharedStrings[$idx] : '';
                    } elseif ($type === 'inlineStr') {
                        $parts = [];
                        foreach ($cell->xpath('./*[local-name()="is"]//*[local-name()="t"]') ?: [] as $tNode) {
                            $parts[] = (string) $tNode;
                        }
                        $val = implode('', $parts);
                    } elseif ($type === 'str') {
                        $val = $vText;
                    } else {
                        if ($vText !== '') {
                            $val = $vText;
                        } else {
                            $parts = [];
                            foreach ($cell->xpath('./*[local-name()="is"]//*[local-name()="t"]') ?: [] as $tNode) {
                                $parts[] = (string) $tNode;
                            }
                            $val = implode('', $parts);
                        }
                    }

                    $rowValues[$colIndex] = $val;
                }

                if (! empty($rowValues)) {
                    $maxCol = max(array_keys($rowValues));
                    $normalized = [];
                    for ($c = 0; $c <= $maxCol; $c++) {
                        $normalized[] = $rowValues[$c] ?? '';
                    }
                    $rows[] = $normalized;
                }
            }

            if (! empty($rows)) {
                if (empty($fallbackRows)) {
                    $fallbackRows = $rows;
                }

                foreach ($rows as $r) {
                    $joined = strtolower(implode(' ', $r));
                    if (str_contains($joined, 'nombre') && (str_contains($joined, 'telefono') || str_contains($joined, 'celular') || str_contains($joined, 'carton'))) {
                        $zip->close();

                        return $rows;
                    }
                }
            }
        }

        $zip->close();

        return $fallbackRows;
    }

    /**
     * Importación masiva (UPSERT): actualiza registros existentes por teléfono en la sala y crea los nuevos.
     */
    public function importOrders(Request $request, BingoRoom $bingoRoom)
    {
        $this->authorizeRoomAccess($request, $bingoRoom);

        $request->validate([
            'file' => ['required', 'file', 'mimes:xlsx,csv,txt', 'max:5120'],
            'default_status' => ['nullable', 'in:approved,pending'],
        ]);

        $file = $request->file('file');
        $extension = strtolower((string) $file->getClientOriginalExtension());
        $defaultStatus = $request->input('default_status', 'approved');
        $isCourtesyRoom = ($bingoRoom->billing_type ?? 'paid') === 'courtesy';

        $rows = [];
        if ($extension === 'xlsx') {
            $rows = $this->parseXlsxRows($file->getRealPath());
        } else {
            $lines = file($file->getRealPath(), FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) ?: [];
            foreach ($lines as $rawLine) {
                $delimiter = str_contains($rawLine, ';') ? ';' : (str_contains($rawLine, "\t") ? "\t" : ',');
                $rows[] = str_getcsv($rawLine, $delimiter);
            }
        }

        if (empty($rows)) {
            return back()->withErrors(['file' => 'El archivo está vacío o no tiene filas legibles.']);
        }

        $headerRowIndex = null;
        $colMap = [
            'name' => 0,
            'phone' => 1,
            'qty' => 2,
            'amount' => null,
            'paid' => null,
            'status' => null,
            'method' => 3,
            'reference' => 4,
        ];

        foreach ($rows as $rIdx => $cols) {
            $normalizedCells = [];
            foreach ($cols as $cIdx => $val) {
                $normalizedCells[$cIdx] = $this->normalizeHeaderKey((string) $val);
            }

            if (in_array('nombre', $normalizedCells, true) || in_array('name', $normalizedCells, true) || in_array('jugador', $normalizedCells, true)) {
                $headerRowIndex = $rIdx;
                $colMap['amount'] = null;
                $colMap['paid'] = null;
                $colMap['status'] = null;
                $colMap['method'] = null;
                $colMap['reference'] = null;

                foreach ($normalizedCells as $cIdx => $hKey) {
                    if (in_array($hKey, ['nombre', 'name', 'jugador'], true)) {
                        $colMap['name'] = $cIdx;
                    } elseif (in_array($hKey, ['telefono', 'celular', 'whatsapp', 'phone'], true)) {
                        $colMap['phone'] = $cIdx;
                    } elseif (str_contains($hKey, 'carton') || in_array($hKey, ['cantidad', 'qty', 'cards'], true)) {
                        $colMap['qty'] = $cIdx;
                    } elseif (str_contains($hKey, 'valor orden') || in_array($hKey, ['monto', 'total', 'valor', 'amount'], true)) {
                        $colMap['amount'] = $cIdx;
                    } elseif (str_contains($hKey, 'pagado') || str_contains($hKey, 'abonado') || in_array($hKey, ['abono', 'paid_amount'], true)) {
                        $colMap['paid'] = $cIdx;
                    } elseif (str_contains($hKey, 'estatus') || str_contains($hKey, 'estado') || in_array($hKey, ['status'], true)) {
                        $colMap['status'] = $cIdx;
                    } elseif (str_contains($hKey, 'medio') || str_contains($hKey, 'metodo') || in_array($hKey, ['payment_method'], true)) {
                        $colMap['method'] = $cIdx;
                    } elseif (str_contains($hKey, 'referencia') || str_contains($hKey, 'comprobante') || in_array($hKey, ['ref', 'reference'], true)) {
                        $colMap['reference'] = $cIdx;
                    }
                }
                break;
            }
        }

        $created = 0;
        $updated = 0;
        $errors = [];

        foreach ($rows as $index => $cols) {
            if ($headerRowIndex !== null && $index <= $headerRowIndex) {
                continue;
            }

            if ($headerRowIndex === null && $index === 0 && isset($cols[0]) && preg_match('/^(nombre|name|jugador)/i', trim((string) $cols[0]))) {
                continue;
            }

            $name = trim((string) ($cols[$colMap['name']] ?? ''));
            $phone = preg_replace('/\D+/', '', (string) ($cols[$colMap['phone']] ?? ''));
            $qtyRaw = trim((string) ($cols[$colMap['qty']] ?? ''));
            $qty = $qtyRaw === '' ? 1 : (int) $qtyRaw;

            if ($name === '' && $phone === '') {
                continue;
            }
            if ($phone === '' && preg_match('/\b(total|totales|jugadores)\b/i', $name)) {
                continue;
            }

            if ($name === '' || strlen($phone) < 7 || $qty < 1 || $qty > 4) {
                $errors[] = 'Fila ' . ($index + 1) . ': datos inválidos (nombre, celular o cantidad 1..4).';
                continue;
            }

            $existingOrder = BingoCardOrder::where('bingo_room_id', $bingoRoom->id)
                ->where('player_phone', $phone)
                ->whereIn('status', ['approved', 'partial', 'pending'])
                ->latest('id')
                ->first();

            $otherOrdersCards = (int) BingoCardOrder::where('bingo_room_id', $bingoRoom->id)
                ->where('player_phone', $phone)
                ->whereIn('status', ['approved', 'partial', 'pending'])
                ->when($existingOrder, fn($q) => $q->where('id', '!=', $existingOrder->id))
                ->sum('cards_quantity');

            if (($otherOrdersCards + $qty) > 4) {
                $errors[] = 'Fila ' . ($index + 1) . " ({$phone}): supera el máximo de 4 cartones por jugador.";
                continue;
            }

            if ($bingoRoom->max_cards_allowed !== null) {
                $roomUsedCards = (int) BingoCardOrder::where('bingo_room_id', $bingoRoom->id)
                    ->where('status', '!=', 'rejected')
                    ->when($existingOrder, fn($q) => $q->where('id', '!=', $existingOrder->id))
                    ->sum('cards_quantity');

                if (($roomUsedCards + $qty) > (int) $bingoRoom->max_cards_allowed) {
                    $availableRoom = max(0, (int) $bingoRoom->max_cards_allowed - $roomUsedCards);
                    $errors[] = 'Fila ' . ($index + 1) . " ({$phone}): supera el cupo de cartones de la sala ({$bingoRoom->max_cards_allowed}, disponibles: {$availableRoom}).";
                    continue;
                }
            }

            $rowAmount = $colMap['amount'] !== null ? $this->parseNumericAmount($cols[$colMap['amount']] ?? null) : null;
            $rowPaid = $colMap['paid'] !== null ? $this->parseNumericAmount($cols[$colMap['paid']] ?? null) : null;
            $rawStatus = $colMap['status'] !== null ? trim((string) ($cols[$colMap['status']] ?? '')) : '';
            $rawMethod = $colMap['method'] !== null ? trim((string) ($cols[$colMap['method']] ?? '')) : '';
            $reference = $colMap['reference'] !== null ? trim((string) ($cols[$colMap['reference']] ?? '')) : '';

            if ($isCourtesyRoom) {
                $paymentMethod = 'cortesia';
                $status = 'approved';
                $amount = 0.0;
                $paidAmount = 0.0;
            } else {
                $asciiStatus = iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE', $rawStatus);
                $stNorm = strtolower(trim((string) ($asciiStatus !== false ? $asciiStatus : $rawStatus)));

                $calculatedAmount = $qty * (float) ($bingoRoom->card_price ?: 0);
                $amount = ($rowAmount !== null && $rowAmount > 0) ? $rowAmount : $calculatedAmount;

                if ($rowPaid !== null) {
                    $paidAmount = max(0.0, $rowPaid);
                } elseif (str_contains($stNorm, 'pendiente') || str_contains($stNorm, 'sin pago')) {
                    $paidAmount = 0.0;
                } elseif (str_contains($stNorm, '100') || str_contains($stNorm, 'pagado') || str_contains($stNorm, 'aprobado')) {
                    $paidAmount = $amount;
                } elseif ($existingOrder) {
                    $paidAmount = max(0.0, (float) $existingOrder->paid_amount);
                } else {
                    $paidAmount = $defaultStatus === 'approved' ? $amount : 0.0;
                }

                if (str_contains($stNorm, 'pendiente') || str_contains($stNorm, 'sin pago')) {
                    if ($paidAmount <= 0) {
                        $status = 'pending';
                        $paidAmount = 0.0;
                    } elseif ($amount > 0 && $paidAmount >= $amount) {
                        $paidAmount = $amount;
                        $status = 'approved';
                    } else {
                        $status = 'partial';
                    }
                } elseif (str_contains($stNorm, 'parcial') || str_contains($stNorm, 'abono')) {
                    if ($paidAmount <= 0) {
                        $status = 'pending';
                        $paidAmount = 0.0;
                    } elseif ($amount > 0 && $paidAmount >= $amount) {
                        $paidAmount = $amount;
                        $status = 'approved';
                    } else {
                        $status = 'partial';
                    }
                } elseif (str_contains($stNorm, '100') || str_contains($stNorm, 'pagado') || str_contains($stNorm, 'aprobado')) {
                    if ($amount > 0 && $paidAmount < $amount) {
                        $status = $paidAmount > 0 ? 'partial' : 'pending';
                    } else {
                        $paidAmount = $amount;
                        $status = 'approved';
                    }
                } else {
                    if ($amount > 0 && $paidAmount >= $amount) {
                        $paidAmount = $amount;
                        $status = 'approved';
                    } elseif ($paidAmount > 0) {
                        $status = 'partial';
                    } else {
                        $status = $defaultStatus;
                    }
                }

                $fallbackMethod = $existingOrder?->payment_method;
                $paymentMethod = $this->mapPaymentMethodFromRaw($rawMethod, $status, $fallbackMethod, $paidAmount);

                if ($paymentMethod === 'cortesia') {
                    $amount = 0.0;
                    $paidAmount = 0.0;
                    $status = 'approved';
                }
            }

            $payload = [
                'player_name' => $name,
                'player_phone' => $phone,
                'cards_quantity' => $qty,
                'amount' => $amount,
                'paid_amount' => $paidAmount,
                'payment_method' => $paymentMethod,
                'transaction_reference' => $reference !== '' ? $reference : ($existingOrder?->transaction_reference),
                'status' => $status,
                'verified_by' => ($status === 'approved' || $paidAmount > 0) ? $request->user()->id : null,
                'verified_at' => ($status === 'approved' || $paidAmount > 0) ? now() : null,
            ];

            if ($existingOrder) {
                $existingOrder->update($payload);
                $updated++;
            } else {
                BingoCardOrder::create(array_merge($payload, [
                    'bingo_room_id' => $bingoRoom->id,
                ]));
                $created++;
            }
        }

        return back()->with('import_summary', [
            'imported' => $created + $updated,
            'created' => $created,
            'updated' => $updated,
            'errors' => $errors,
        ]);
    }
    public function updateCards(Request $request, BingoRoom $bingoRoom, BingoCardOrder $order)
    {
        abort_unless((int) $order->bingo_room_id === (int) $bingoRoom->id, 404);

        $validated = $request->validate([
            'cards_quantity' => ['required', 'integer', 'min:1', 'max:4'],
            'recalculate_amount' => ['nullable', 'boolean'],
        ]);

        $newQty = (int) $validated['cards_quantity'];
        $recalc = (bool) ($validated['recalculate_amount'] ?? false);

        // Límite de 4 cartones por jugador en la sala (excluyendo esta orden y rechazadas)
        $otherPlayerCards = (int) BingoCardOrder::where('bingo_room_id', $bingoRoom->id)
            ->where('player_phone', $order->player_phone)
            ->where('status', '!=', 'rejected')
            ->where('id', '!=', $order->id)
            ->sum('cards_quantity');

        if (($otherPlayerCards + $newQty) > 4) {
            $maxAllowedForOrder = max(0, 4 - $otherPlayerCards);

            return back()->withErrors([
                'cards_quantity' => "El jugador ya tiene {$otherPlayerCards} cartón(es) en otras órdenes de esta sala. Máximo permitido en esta orden: {$maxAllowedForOrder}.",
            ]);
        }

        // Cupo total de la sala (si está configurado)
        if ($bingoRoom->max_cards_allowed !== null) {
            $otherRoomCards = (int) BingoCardOrder::where('bingo_room_id', $bingoRoom->id)
                ->where('status', '!=', 'rejected')
                ->where('id', '!=', $order->id)
                ->sum('cards_quantity');

            if (($otherRoomCards + $newQty) > (int) $bingoRoom->max_cards_allowed) {
                return back()->withErrors([
                    'cards_quantity' => 'Se excedería el cupo máximo de cartones habilitados para esta sala.',
                ]);
            }
        }

        DB::transaction(function () use ($bingoRoom, $order, $newQty, $recalc) {
            $updates = [
                'cards_quantity' => $newQty,
            ];

            $isCourtesy = ($bingoRoom->billing_type ?? 'paid') === 'courtesy';
            if ($recalc && ! $isCourtesy) {
                $cardPrice = (float) ($bingoRoom->card_price ?? 0);
                $updates['amount'] = $newQty * $cardPrice;

                if ($order->status === 'approved') {
                    $updates['paid_amount'] = $updates['amount'];
                } elseif ($order->status === 'partial') {
                    $updates['paid_amount'] = min((float) $order->paid_amount, $updates['amount']);
                }
            }

            $order->update($updates);
        });

        return back();
    }
}
