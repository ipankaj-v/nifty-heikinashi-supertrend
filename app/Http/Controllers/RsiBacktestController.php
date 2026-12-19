<?php

namespace App\Http\Controllers;

use App\Services\RsiBacktest;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;
use RuntimeException;
use Symfony\Component\HttpFoundation\StreamedResponse;

class RsiBacktestController extends Controller
{
    public function instruments(RsiBacktest $rsiBacktest): JsonResponse
    {
        try {
            return response()->json(['instruments' => $rsiBacktest->instruments()]);
        } catch (RuntimeException $exception) {
            return response()->json(['message' => $exception->getMessage()], 422);
        }
    }

    public function index(Request $request, RsiBacktest $rsiBacktest): JsonResponse
    {
        $validated = $this->validatedInputs($request);

        try {
            return response()->json($rsiBacktest->run(
                $validated['instrument'],
                $validated['timeframe'],
                $validated['start_date'],
                $validated['end_date'],
            ));
        } catch (InvalidArgumentException|RuntimeException $exception) {
            return response()->json(['message' => $exception->getMessage()], 422);
        }
    }

    public function export(Request $request, RsiBacktest $rsiBacktest): JsonResponse|StreamedResponse
    {
        $validated = $this->validatedInputs($request);

        try {
            $result = $rsiBacktest->run(
                $validated['instrument'],
                $validated['timeframe'],
                $validated['start_date'],
                $validated['end_date'],
            );
        } catch (InvalidArgumentException|RuntimeException $exception) {
            return response()->json(['message' => $exception->getMessage()], 422);
        }

        $filename = sprintf(
            'rsi-%s-%s-%s-to-%s.csv',
            Str::slug($result['instrument']),
            $result['timeframe'],
            $result['start_date'],
            $result['end_date'],
        );

        return response()->streamDownload(function () use ($result): void {
            $handle = fopen('php://output', 'wb');

            if ($handle === false) {
                throw new RuntimeException('Unable to open the RSI export stream.');
            }

            try {
                if (fwrite($handle, "\xEF\xBB\xBF") === false
                    || fputcsv($handle, [
                        'Instrument',
                        'Timeframe',
                        'Direction',
                        'Entry date',
                        'Entry time',
                        'Entry price',
                        'Initial stop',
                        'Current stop',
                        'Target (100 pts)',
                        'Target reached date',
                        'Target reached time',
                        'Exit date',
                        'Exit time',
                        'Exit price',
                        'Exit reason',
                        'Points',
                        'Status',
                        'RSI 7',
                        'RSI 14',
                        'RSI 21',
                    ]) === false) {
                    throw new RuntimeException('Unable to write the RSI export headers.');
                }

                foreach ($result['entries'] as $entry) {
                    $entryDateTime = CarbonImmutable::parse($entry['entry_time'])
                        ->setTimezone((string) config('angelone.timezone'));
                    $targetReachedDateTime = $entry['target_reached_time'] === null
                        ? null
                        : CarbonImmutable::parse($entry['target_reached_time'])
                            ->setTimezone((string) config('angelone.timezone'));
                    $exitDateTime = $entry['exit_time'] === null
                        ? null
                        : CarbonImmutable::parse($entry['exit_time'])
                            ->setTimezone((string) config('angelone.timezone'));

                    if (fputcsv($handle, [
                        $result['instrument'],
                        $result['timeframe_label'],
                        strtoupper($entry['direction']),
                        $entryDateTime->format('d M Y'),
                        $entryDateTime->format('h:i A'),
                        $entry['entry_price'],
                        $entry['initial_stop'],
                        $entry['stop_loss'],
                        $entry['target_price'],
                        $targetReachedDateTime?->format('d M Y'),
                        $targetReachedDateTime?->format('h:i A'),
                        $exitDateTime?->format('d M Y'),
                        $exitDateTime?->format('h:i A'),
                        $entry['exit_price'],
                        $entry['exit_reason'],
                        $entry['points'],
                        strtoupper($entry['status']),
                        $entry['rsi_7'],
                        $entry['rsi_14'],
                        $entry['rsi_21'],
                    ]) === false) {
                        throw new RuntimeException('Unable to write an RSI export row.');
                    }
                }
            } finally {
                fclose($handle);
            }
        }, $filename, [
            'Content-Type' => 'text/csv; charset=UTF-8',
        ]);
    }

    /**
     * @return array{instrument: string, timeframe: string, start_date: string, end_date: string}
     */
    private function validatedInputs(Request $request): array
    {
        $now = CarbonImmutable::now((string) config('angelone.timezone'));
        $validated = $request->validate([
            'instrument' => ['required', 'string', 'max:120'],
            'timeframe' => ['required', 'string', Rule::in(array_keys(RsiBacktest::TIMEFRAMES))],
            'start_date' => [
                'required',
                'date_format:Y-m-d',
                'before_or_equal:end_date',
                'before_or_equal:'.$now->toDateString(),
            ],
            'end_date' => [
                'required',
                'date_format:Y-m-d',
                'after_or_equal:start_date',
                'before_or_equal:'.$now->toDateString(),
            ],
        ]);
        $startDate = CarbonImmutable::parse($validated['start_date'], $now->getTimezone());
        $endDate = CarbonImmutable::parse($validated['end_date'], $now->getTimezone());
        $timeframe = RsiBacktest::TIMEFRAMES[$validated['timeframe']];
        $maximumRangeDays = match ($timeframe['unit']) {
            'minute', 'hour' => 30,
            'week' => ($timeframe['factor'] * 21 * 7) + 365,
            'month' => ($timeframe['factor'] * 21 * 31) + 365,
            default => 365,
        };

        if ($startDate->diffInDays($endDate) > $maximumRangeDays) {
            throw ValidationException::withMessages([
                'start_date' => "The selected timeframe supports a maximum date range of {$maximumRangeDays} days.",
            ]);
        }

        return $validated;
    }
}
