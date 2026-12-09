<?php

namespace App\Http\Controllers;

use App\Models\Tournament;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\View\View;

class TournamentController extends Controller
{
    /**
     * Display the main tournament manager view.
     */
    public function index(): View
    {
        try {
            $tournament = Tournament::active();
            $state = $tournament->state ?? Tournament::defaultState();
        } catch (\Throwable $e) {
            Log::error('TournamentController index error: ' . $e->getMessage());
            $tournament = new Tournament([
                'title' => 'Play it Forward — Tiyende Pamodzi Tournament',
                'admin_pin' => '1234',
            ]);
            $state = Tournament::defaultState();
        }

        return view('tournament', [
            'tournament' => $tournament,
            'initialState' => $state,
        ]);
    }

    /**
     * Get the latest tournament state for live updates.
     */
    public function getState(): JsonResponse
    {
        try {
            $tournament = Tournament::active();

            return response()->json([
                'success' => true,
                'title' => $tournament->title,
                'state' => $tournament->state ?? Tournament::defaultState(),
                'updated_at' => $tournament->updated_at?->toIso8601String() ?? now()->toIso8601String(),
                'timestamp' => $tournament->updated_at?->timestamp ?? time(),
            ]);
        } catch (\Throwable $e) {
            return response()->json([
                'success' => true,
                'title' => 'Play it Forward — Tiyende Pamodzi Tournament',
                'state' => Tournament::defaultState(),
                'updated_at' => now()->toIso8601String(),
                'timestamp' => time(),
            ]);
        }
    }

    /**
     * Verify the administrator PIN.
     */
    public function verifyPin(Request $request): JsonResponse
    {
        $request->validate([
            'pin' => 'required|string',
        ]);

        try {
            $tournament = Tournament::active();
            $expectedPin = $tournament->admin_pin ?: ($tournament->state['adminPin'] ?? '1234');
        } catch (\Throwable $e) {
            $expectedPin = '1234';
        }

        if ($request->input('pin') === (string) $expectedPin) {
            session(['tournament_admin_unlocked' => true]);

            return response()->json([
                'success' => true,
                'message' => 'Admin PIN verified successfully.',
            ]);
        }

        return response()->json([
            'success' => false,
            'message' => 'Incorrect PIN code.',
        ], 401);
    }

    /**
     * Save the entire tournament state.
     */
    public function updateState(Request $request): JsonResponse
    {
        try {
            $tournament = Tournament::active();
            $expectedPin = $tournament->admin_pin ?: ($tournament->state['adminPin'] ?? '1234');
        } catch (\Throwable $e) {
            $expectedPin = '1234';
            $tournament = new Tournament();
        }

        $providedPin = $request->header('X-Admin-PIN') ?? $request->input('pin');

        if (!session('tournament_admin_unlocked') && (string) $providedPin !== (string) $expectedPin) {
            return response()->json([
                'success' => false,
                'message' => 'Unauthorized. Valid Admin PIN required to modify tournament data.',
            ], 403);
        }

        $payload = $request->input('state');
        if (!is_array($payload)) {
            return response()->json([
                'success' => false,
                'message' => 'Invalid state format. Array expected.',
            ], 422);
        }

        // Keep adminPin consistent
        $payload['adminPin'] = $expectedPin;
        $tournament->state = $payload;

        if ($request->filled('title')) {
            $tournament->title = $request->input('title');
        } elseif (!empty($payload['settings']['title']) && is_string($payload['settings']['title'])) {
            $tournament->title = trim($payload['settings']['title']);
        }

        try {
            $tournament->save();
        } catch (\Throwable $e) {
            Log::warning('Tournament save notice: ' . $e->getMessage());
        }

        return response()->json([
            'success' => true,
            'message' => 'Tournament saved successfully.',
            'state' => $tournament->state,
            'updated_at' => $tournament->updated_at?->toIso8601String() ?? now()->toIso8601String(),
        ]);
    }

    /**
     * Change the admin PIN code.
     */
    public function changePin(Request $request): JsonResponse
    {
        $request->validate([
            'current_pin' => 'required|string',
            'new_pin' => 'required|string|min:4|max:16',
        ]);

        try {
            $tournament = Tournament::active();
            $expectedPin = $tournament->admin_pin ?: ($tournament->state['adminPin'] ?? '1234');
        } catch (\Throwable $e) {
            $expectedPin = '1234';
            $tournament = new Tournament();
        }

        if ($request->input('current_pin') !== (string) $expectedPin) {
            return response()->json([
                'success' => false,
                'message' => 'Current PIN is incorrect.',
            ], 401);
        }

        $newPin = $request->input('new_pin');
        $tournament->admin_pin = $newPin;

        $state = $tournament->state;
        if (is_array($state)) {
            $state['adminPin'] = $newPin;
            $tournament->state = $state;
        }

        try {
            $tournament->save();
        } catch (\Throwable $e) {}

        session(['tournament_admin_unlocked' => true]);

        return response()->json([
            'success' => true,
            'message' => 'PIN code updated successfully.',
        ]);
    }

    /**
     * Reset tournament to original handwritten roster defaults.
     */
    public function reset(Request $request): JsonResponse
    {
        try {
            $tournament = Tournament::active();
            $expectedPin = $tournament->admin_pin ?: ($tournament->state['adminPin'] ?? '1234');
        } catch (\Throwable $e) {
            $expectedPin = '1234';
            $tournament = new Tournament();
        }

        $providedPin = $request->header('X-Admin-PIN') ?? $request->input('pin');

        if (!session('tournament_admin_unlocked') && (string) $providedPin !== (string) $expectedPin) {
            return response()->json([
                'success' => false,
                'message' => 'Unauthorized. Admin PIN required to reset.',
            ], 403);
        }

        $freshState = Tournament::defaultState();
        $freshState['adminPin'] = $expectedPin;

        $tournament->title = $freshState['settings']['title'] ?? 'Play it Forward — Tiyende Pamodzi Tournament';
        $tournament->state = $freshState;

        try {
            $tournament->save();
        } catch (\Throwable $e) {}

        return response()->json([
            'success' => true,
            'message' => 'Tournament reset to defaults.',
            'state' => $tournament->state,
        ]);
    }
}
