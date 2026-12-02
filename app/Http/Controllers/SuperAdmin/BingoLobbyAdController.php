<?php

namespace App\Http\Controllers\SuperAdmin;

use App\Http\Controllers\Controller;
use App\Models\BingoLobbyAd;
use App\Models\BingoRoom;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Inertia\Inertia;

class BingoLobbyAdController extends Controller
{
    public function index()
    {
        $ads = BingoLobbyAd::with('room:id,code,name')
            ->orderBy('sort_order')
            ->latest()
            ->get();

        $rooms = BingoRoom::select('id', 'code', 'name')
            ->latest()
            ->get();

        return Inertia::render('SuperAdmin/BingoRooms/LobbyAds', [
            'ads' => $ads,
            'rooms' => $rooms,
        ]);
    }

    public function store(Request $request)
    {
        ini_set('memory_limit', '512M');
        set_time_limit(300);

        $validated = $request->validate([
            'bingo_room_id' => ['nullable', 'exists:bingo_rooms,id'],
            'title' => ['required', 'string', 'max:120'],
            'sponsor_name' => ['required', 'string', 'max:100'],
            'category' => ['required', 'in:platform,service,sponsor'],
            'video_file' => ['nullable', 'file', 'mimetypes:video/mp4,video/webm,video/quicktime,video/x-m4v', 'max:204800'],
            'video_url' => ['nullable', 'url', 'max:500'],
            'cta_label' => ['nullable', 'string', 'max:60'],
            'cta_url' => ['nullable', 'url', 'max:500'],
            'duration_seconds' => ['nullable', 'integer', 'min:1', 'max:600'],
            'sort_order' => ['nullable', 'integer', 'min:0'],
        ]);

        if (! $request->hasFile('video_file') && empty($validated['video_url'])) {
            return redirect()->back()->withErrors([
                'video_file' => 'Debes subir un archivo de video MP4/WebM o ingresar una URL de video.',
            ]);
        }

        $videoPath = null;
        if ($request->hasFile('video_file')) {
            $videoPath = $request->file('video_file')->store('lobby-ads', 'public');
        }

        BingoLobbyAd::create([
            'bingo_room_id' => $validated['bingo_room_id'] ?: null,
            'title' => $validated['title'],
            'sponsor_name' => $validated['sponsor_name'],
            'category' => $validated['category'],
            'video_path' => $videoPath,
            'video_url' => $validated['video_url'] ?? null,
            'cta_label' => $validated['cta_label'] ?? null,
            'cta_url' => $validated['cta_url'] ?? null,
            'duration_seconds' => $validated['duration_seconds'] ?? 30,
            'sort_order' => $validated['sort_order'] ?? 0,
            'is_active' => true,
        ]);

        return redirect()->back();
    }

    public function toggleActive(BingoLobbyAd $lobbyAd)
    {
        $lobbyAd->update(['is_active' => ! $lobbyAd->is_active]);

        return redirect()->back();
    }

    public function destroy(BingoLobbyAd $lobbyAd)
    {
        if ($lobbyAd->video_path) {
            Storage::disk('public')->delete($lobbyAd->video_path);
        }

        $lobbyAd->delete();

        return redirect()->back();
    }

    public function registerImpression(BingoLobbyAd $lobbyAd)
    {
        $lobbyAd->increment('impressions_count');

        return response()->json(['ok' => true]);
    }

    public function registerClick(BingoLobbyAd $lobbyAd)
    {
        $lobbyAd->increment('clicks_count');

        return response()->json(['ok' => true]);
    }
}
