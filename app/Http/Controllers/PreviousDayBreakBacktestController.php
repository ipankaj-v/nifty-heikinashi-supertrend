<?php

namespace App\Http\Controllers;

use App\Services\PreviousDayBreakBacktest;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;
use RuntimeException;
use Symfony\Component\HttpFoundation\StreamedResponse;

class PreviousDayBreakBacktestController extends Controller
{
    public function instruments(PreviousDayBreakBacktest $backtest): JsonResponse
    {
        try {
            return response()->json(['instruments' => $backtest->instruments()]);
        } catch (RuntimeException $exception) {
            return response()->json(['message' => $exception->getMessage()], 422);
        }
    }

    public function index(Request $request, PreviousDayBreakBacktest $backtest): JsonResponse
    {
        $validated = $this->validatedInputs($request);

        try {
            return response()->json($backtest->run(
                $validated['instrument'],
                $validated['timeframe'],
                $validated['start_date'],
                $validated['end_date'],
            ));
        } catch (InvalidArgumentException|RuntimeException $exception) {
            return response()->json(['message' => $exception->getMessage()], 422);
        }
    }

    public function export(Request $request, PreviousDayBreakBacktest $backtest): JsonResponse|StreamedResponse
    {
        $validated = $this->validatedInputs($request);

        try {
            $result = $backtest->run(
                $validated['instrument'],
                $validated['timeframe'],
                $validated['start_date'],
                $validated['end_date'],
            );
        } catch (InvalidArgumentException|RuntimeException $exception) {
            return response()->json(['message' => $exception->getMessage()], 422);
        }

        return $this->download($result, 'day');
    }

    public function periodIndex(Request $request, PreviousDayBreakBacktest $backtest): JsonResponse
    {
        $validated = $this->validatedInputs($request, true);

        try {
            return response()->json($backtest->run(
                $validated['instrument'],
                $validated['timeframe'],
                $validated['start_date'],
                $validated['end_date'],
                $validated['period'],
            ));
        } catch (InvalidArgumentException|RuntimeException $exception) {
            return response()->json(['message' => $exception->getMessage()], 422);
        }
    }

    public function periodExport(Request $request, PreviousDayBreakBacktest $backtest): JsonResponse|StreamedResponse
    {
        $validated = $this->validatedInputs($request, true);

        try {
            $result = $backtest->run(
                $validated['instrument'],
                $validated['timeframe'],
                $validated['start_date'],
                $validated['end_date'],
                $validated['period'],
            );
        } catch (InvalidArgumentException|RuntimeException $exception) {
            return response()->json(['message' => $exception->getMessage()], 422);
        }

        return $this->download($result, $validated['period']);
    }

    public function orbIndex(Request $request, PreviousDayBreakBacktest $backtest): JsonResponse
    {
        $validated = $this->validatedInputs($request);

        try {
            return response()->json($backtest->run(
                $validated['instrument'],
                $validated['timeframe'],
                $validated['start_date'],
                $validated['end_date'],
                'orb',
            ));
        } catch (InvalidArgumentException|RuntimeException $exception) {
            return response()->json(['message' => $exception->getMessage()], 422);
        }
    }

    public function orbExport(Request $request, PreviousDayBreakBacktest $backtest): JsonResponse|StreamedResponse
    {
        $validated = $this->validatedInputs($request);

        try {
            $result = $backtest->run(
                $validated['instrument'],
                $validated['timeframe'],
                $validated['start_date'],
                $validated['end_date'],
                'orb',
            );
        } catch (InvalidArgumentException|RuntimeException $exception) {
            return response()->json(['message' => $exception->getMessage()], 422);
        }

        return $this->download($result, 'orb');
    }

    /**
     * @param  array{
     *     instrument: string,
     *     timeframe: string,
     *     timeframe_label: string,
     *     start_date: string,
     *     end_date: string,
     *     entries: list<array<string, mixed>>
     * }  $result
     */
    private function download(array $result, string $period): StreamedResponse
    {
        $filenamePrefix = $period === 'orb' ? 'opening-range-break' : 'previous-'.$period.'-break';
        $filename = sprintf(
            '%s-%s-%s-%s-to-%s.csv',
            $filenamePrefix,
            Str::slug($result['instrument']),
            $result['timeframe'],
            $result['start_date'],
            $result['end_date'],
        );

        return response()->streamDownload(function () use ($result, $period): void {
            $handle = fopen('php://output', 'wb');

            if ($handle === false) {
                throw new RuntimeException('Unable to open the previous-period-break export stream.');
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
                        match ($period) {
                            'orb' => 'Opening range high/low',
                            'day' => 'Previous day high/low',
                            default => 'Previous '.$period.' high/low',
                        },
                        'Stop price (previous candle)',
                        'SL points',
                        'Trailing SL at exit',
                        'Favour points',
                        'Max R achieved',
                        'Highest whole RR achieved',
                        'Exit date',
                        'Exit time',
                        'Exit price',
                        'Exit reason',
                        'Points',
                        'Status',
                    ]) === false) {
                    throw new RuntimeException('Unable to write the previous-period-break export headers.');
                }

                foreach ($result['entries'] as $entry) {
                    $entryDateTime = CarbonImmutable::parse($entry['entry_time'])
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
                        $entry['opening_range_level'] ?? $entry['previous_period_level'] ?? $entry['previous_day_level'],
                        $entry['stop_price'],
                        $entry['risk_points'],
                        $entry['exit_stop_price'],
                        $entry['favourable_points'],
                        $entry['max_rr_achieved'],
                        $entry['highest_whole_rr'] === null ? null : $entry['highest_whole_rr'].'R',
                        $exitDateTime?->format('d M Y'),
                        $exitDateTime?->format('h:i A'),
                        $entry['exit_price'],
                        $entry['exit_reason'],
                        $entry['points'],
                        strtoupper(str_replace('_', ' ', $entry['status'])),
                    ]) === false) {
                        throw new RuntimeException('Unable to write a previous-period-break export row.');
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
     * @return array{instrument: string, timeframe: string, start_date: string, end_date: string, period: string}
     */
    private function validatedInputs(Request $request, bool $includePeriod = false): array
    {
        $now = CarbonImmutable::now((string) config('angelone.timezone'));
        $rules = [
            'instrument' => ['required', 'string', 'max:120'],
            'timeframe' => ['required', 'string', Rule::in(array_keys(PreviousDayBreakBacktest::TIMEFRAMES))],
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
        ];

        if ($includePeriod) {
            $rules['period'] = ['required', 'string', Rule::in(['week', 'month'])];
        }

        $validated = $request->validate($rules);
        $startDate = CarbonImmutable::parse($validated['start_date'], $now->getTimezone());
        $endDate = CarbonImmutable::parse($validated['end_date'], $now->getTimezone());

        if (! $includePeriod && $startDate->diffInDays($endDate) > 30) {
            throw ValidationException::withMessages([
                'start_date' => 'The selected intraday timeframe supports a maximum date range of 30 days.',
            ]);
        }

        return [
            ...$validated,
            'period' => $includePeriod ? $validated['period'] : 'day',
        ];
    }
}
