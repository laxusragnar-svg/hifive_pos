<?php

namespace App\Support;

use App\Models\Product;
use App\Models\RegisterSession;
use Illuminate\Database\Connection;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;

class ChartData
{
    public static function salesByDay(Builder $query, int $days = 30): array
    {
        /** @var Connection $connection */
        $connection = $query->getConnection();
        $driver = $connection->getDriverName();

        $dateExpression = match ($driver) {
            'pgsql' => 'CAST(created_at AS DATE)',
            'sqlite' => "strftime('%Y-%m-%d', created_at)",
            default => 'DATE(created_at)',
        };

        $rows = (clone $query)
            ->selectRaw("{$dateExpression} as chart_label, SUM(total - COALESCE(refunded_total, 0)) as chart_value")
            ->where('created_at', '>=', now()->subDays($days - 1)->startOfDay())
            ->groupByRaw($dateExpression)
            ->orderByRaw($dateExpression)
            ->pluck('chart_value', 'chart_label');

        $result = [];

        for ($day = $days - 1; $day >= 0; $day--) {
            $date = today()->subDays($day)->toDateString();
            $result[] = [
                'label' => Carbon::parse($date)->format('M j'),
                'value' => round((float) ($rows[$date] ?? 0), 2),
            ];
        }

        return $result;
    }

    /**
     * Completed POS sales totals for the last N days, with no sample fallback.
     * Days with no sales are returned as 0 so sparklines render smoothly.
     *
     * @return array<int, array{label: string, value: float}>
     */
    public static function posSalesByDay(Builder $query, int $days = 7): array
    {
        $days = max(1, $days);
        /** @var Connection $connection */
        $connection = $query->getConnection();
        $driver = $connection->getDriverName();

        $dateExpression = match ($driver) {
            'pgsql' => 'CAST(created_at AS DATE)',
            'sqlite' => "strftime('%Y-%m-%d', created_at)",
            default => 'DATE(created_at)',
        };

        $rows = (clone $query)
            ->whereIn('payment_method', ['cash', 'gcash', 'card'])
            ->whereIn('status', ['paid', 'partially_refunded', 'refunded'])
            ->selectRaw("{$dateExpression} as chart_label, SUM(total - COALESCE(refunded_total, 0)) as chart_value")
            ->where('created_at', '>=', today()->subDays($days - 1)->startOfDay())
            ->groupByRaw($dateExpression)
            ->orderByRaw($dateExpression)
            ->pluck('chart_value', 'chart_label');

        $result = [];
        for ($day = $days - 1; $day >= 0; $day--) {
            $date = today()->subDays($day)->toDateString();
            $result[] = [
                'label' => Carbon::parse($date)->format('M j'),
                'value' => round((float) ($rows[$date] ?? 0), 2),
            ];
        }

        return $result;
    }

    public static function salesByHour(Builder $query): array
    {
        /** @var Connection $connection */
        $connection = $query->getConnection();
        $driver = $connection->getDriverName();

        $hourExpression = match ($driver) {
            'pgsql' => 'CAST(EXTRACT(HOUR FROM created_at) AS INTEGER)',
            'sqlite' => "CAST(strftime('%H', created_at) AS INTEGER)",
            default => 'HOUR(created_at)',
        };

        $rows = (clone $query)
            ->selectRaw("{$hourExpression} as chart_label, SUM(total - COALESCE(refunded_total, 0)) as chart_value")
            ->whereDate('created_at', today())
            ->groupByRaw($hourExpression)
            ->orderByRaw($hourExpression)
            ->pluck('chart_value', 'chart_label');

        $result = [];

        for ($hour = 0; $hour < 24; $hour++) {
            $result[] = [
                'label' => Carbon::createFromTime($hour)->format('gA'),
                'value' => round((float) ($rows[(string) $hour] ?? $rows[$hour] ?? 0), 2),
            ];
        }

        return $result;
    }

    /**
     * Opening vs counted (closing) cash for closed register sessions per day.
     *
     * @return array{labels: array<int, string>, opening: array<int, float>, closing: array<int, float>}
     */
    public static function registerBalanceByDay(int $days = 7): array
    {
        $days = max(1, $days);
        $start = today()->subDays($days - 1)->startOfDay();

        $sessions = RegisterSession::query()
            ->where('status', 'closed')
            ->where('closed_at', '>=', $start)
            ->get(['closed_at', 'opening_cash', 'counted_cash']);

        $opening = [];
        $closing = [];

        foreach ($sessions as $session) {
            if (! $session->closed_at) {
                continue;
            }

            $key = $session->closed_at->toDateString();
            $opening[$key] = ($opening[$key] ?? 0) + (float) $session->opening_cash;
            $closing[$key] = ($closing[$key] ?? 0) + (float) $session->counted_cash;
        }

        $labels = [];
        $openingValues = [];
        $closingValues = [];

        for ($day = $days - 1; $day >= 0; $day--) {
            $date = today()->subDays($day)->toDateString();
            $labels[] = Carbon::parse($date)->format('M j');
            $openingValues[] = round($opening[$date] ?? 0, 2);
            $closingValues[] = round($closing[$date] ?? 0, 2);
        }

        return [
            'labels' => $labels,
            'opening' => $openingValues,
            'closing' => $closingValues,
        ];
    }

    public static function stockByUnit(): array
    {
        return Product::active()
            ->selectRaw("COALESCE(NULLIF(unit_type, ''), 'Unspecified') as chart_label, SUM(stock) as chart_value")
            ->groupBy('unit_type')
            ->orderByDesc('chart_value')
            ->limit(30)
            ->get()
            ->map(fn ($row) => [
                'label' => $row->chart_label,
                'value' => round((float) $row->chart_value, 2),
            ])
            ->all();
    }

    public static function lowStockByUnit(): array
    {
        return Product::active()
            ->lowStock()
            ->selectRaw("COALESCE(NULLIF(unit_type, ''), 'Unspecified') as chart_label, COUNT(*) as chart_value")
            ->groupBy('unit_type')
            ->orderByDesc('chart_value')
            ->limit(30)
            ->get()
            ->map(fn ($row) => [
                'label' => $row->chart_label,
                'value' => (int) $row->chart_value,
            ])
            ->all();
    }
}
