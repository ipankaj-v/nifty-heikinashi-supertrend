<?php

namespace App\Http\Controllers;

use App\Services\MarketIntelligenceService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use InvalidArgumentException;
use RuntimeException;

class MarketIntelligenceController extends Controller
{
    public function summary(MarketIntelligenceService $marketIntelligence): JsonResponse
    {
        try {
            return response()->json($marketIntelligence->marketSummary());
        } catch (RuntimeException $exception) {
            return response()->json(['message' => $exception->getMessage()], 422);
        }
    }

    public function optionMetadata(Request $request, MarketIntelligenceService $marketIntelligence): JsonResponse
    {
        $validated = $request->validate([
            'underlying' => ['sometimes', 'string', 'max:30'],
        ]);

        try {
            return response()->json($marketIntelligence->optionMetadata($validated['underlying'] ?? null));
        } catch (InvalidArgumentException|RuntimeException $exception) {
            return response()->json(['message' => $exception->getMessage()], 422);
        }
    }

    public function optionChain(Request $request, MarketIntelligenceService $marketIntelligence): JsonResponse
    {
        $validated = $request->validate([
            'underlying' => ['required', 'string', 'max:30'],
            'expiry' => ['required', 'string', 'regex:/^\d{2}[A-Z]{3}\d{4}$/'],
            'strike_count' => ['sometimes', 'integer', 'in:5,11,21'],
        ]);

        try {
            return response()->json($marketIntelligence->optionChain(
                $validated['underlying'],
                $validated['expiry'],
                (int) ($validated['strike_count'] ?? 11),
            ));
        } catch (InvalidArgumentException|RuntimeException $exception) {
            return response()->json(['message' => $exception->getMessage()], 422);
        }
    }

    public function optionChainHistory(Request $request, MarketIntelligenceService $marketIntelligence): JsonResponse
    {
        $validated = $request->validate([
            'underlying' => ['required', 'string', 'max:30'],
            'expiry' => ['required', 'string', 'regex:/^\d{2}[A-Z]{3}\d{4}$/'],
            'days' => ['sometimes', 'integer', 'in:1,7,30'],
        ]);

        try {
            return response()->json($marketIntelligence->optionChainHistory(
                $validated['underlying'],
                $validated['expiry'],
                (int) ($validated['days'] ?? 1),
            ));
        } catch (InvalidArgumentException|RuntimeException $exception) {
            return response()->json(['message' => $exception->getMessage()], 422);
        }
    }

    public function optionChainBacktest(Request $request, MarketIntelligenceService $marketIntelligence): JsonResponse
    {
        $validated = $request->validate([
            'underlying' => ['required', 'string', 'max:30'],
            'expiry' => ['required', 'string', 'regex:/^\d{2}[A-Z]{3}\d{4}$/'],
            'days' => ['sometimes', 'integer', 'in:1,7,30,90'],
            'horizon_minutes' => ['sometimes', 'integer', 'in:5,15,30'],
        ]);

        try {
            return response()->json($marketIntelligence->optionChainBacktest(
                $validated['underlying'],
                $validated['expiry'],
                (int) ($validated['days'] ?? 7),
                (int) ($validated['horizon_minutes'] ?? 15),
            ));
        } catch (InvalidArgumentException|RuntimeException $exception) {
            return response()->json(['message' => $exception->getMessage()], 422);
        }
    }
}
