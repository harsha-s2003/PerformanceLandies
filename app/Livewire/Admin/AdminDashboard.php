<?php

namespace App\Livewire\Admin;

use App\Enums\UserRole;
use App\Models\User;
use App\Support\SampleStoreData;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Carbon;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

#[Layout('layouts.admin')]
#[Title('Admin Dashboard')]
class AdminDashboard extends Component
{
    /** SVG viewBox size of the revenue chart. */
    private const CHART_WIDTH = 700;

    private const CHART_HEIGHT = 220;

    protected function greeting(): string
    {
        $hour = now()->hour;

        return match (true) {
            $hour < 12 => __('Good morning'),
            $hour < 18 => __('Good afternoon'),
            default => __('Good evening'),
        };
    }

    /**
     * Last 7 days of revenue vs the 7 days before, with SVG paths and
     * per-day "splits" (each day compared with the same weekday last week).
     *
     * @return array<string, mixed>
     */
    #[Computed]
    public function revenue(): array
    {
        $current = SampleStoreData::revenueThisWeek();
        $previous = SampleStoreData::revenueLastWeek();

        $total = array_sum($current);
        $previousTotal = array_sum($previous);
        $max = max([...$current, ...$previous]) * 1.12;

        $currentPoints = $this->chartPoints($current, $max);
        $previousPoints = $this->chartPoints($previous, $max);

        $splits = [];
        foreach ($current as $i => $value) {
            $splits[] = [
                'day' => Carbon::today()->subDays(count($current) - 1 - $i),
                'value' => $value,
                'label' => $this->compactMoney($value),
                'change' => $this->percentChange($value, $previous[$i]),
            ];
        }

        $last = end($currentPoints);

        return [
            'total' => $total,
            'totalLabel' => $this->money($total),
            'change' => $this->percentChange($total, $previousTotal),
            'line' => $this->smoothPath($currentPoints),
            'area' => $this->smoothPath($currentPoints)
                .sprintf(' L %.1f %d L %.1f %d Z', $last[0], self::CHART_HEIGHT, $currentPoints[0][0], self::CHART_HEIGHT),
            'previousLine' => $this->smoothPath($previousPoints),
            'gridlines' => array_map(fn ($f) => round(self::CHART_HEIGHT * $f, 1), [0.25, 0.5, 0.75]),
            'todayTop' => round($last[1] / self::CHART_HEIGHT * 100, 2),
            'todayLeft' => round($last[0] / self::CHART_WIDTH * 100, 2),
            'width' => self::CHART_WIDTH,
            'height' => self::CHART_HEIGHT,
            'splits' => $splits,
        ];
    }

    /**
     * Headline numbers. Customer figures are live from the database; the
     * rest come from sample data until orders exist.
     *
     * @return array<int, array<string, mixed>>
     */
    #[Computed]
    public function kpis(): array
    {
        $orders = SampleStoreData::orderMetrics();
        $revenue = $this->revenue;

        $customers = User::where('role', UserRole::Customer)->count();
        $newCustomers = User::where('role', UserRole::Customer)
            ->where('created_at', '>=', now()->subWeek())
            ->count();

        return [
            [
                'label' => __('Orders, 7 days'),
                'value' => number_format($orders['orders']),
                'change' => $this->percentChange($orders['orders'], $orders['orders_last_week']),
                'live' => false,
            ],
            [
                'label' => __('Average order value'),
                'value' => $this->money($revenue['total'] / max($orders['orders'], 1), 2),
                'change' => $this->percentChange(
                    $revenue['total'] / max($orders['orders'], 1),
                    array_sum(SampleStoreData::revenueLastWeek()) / max($orders['orders_last_week'], 1),
                ),
                'live' => false,
            ],
            [
                'label' => __('Customers'),
                'value' => number_format($customers),
                'note' => trans_choice('{0} No new this week|{1} :count new this week|[2,*] :count new this week', $newCustomers),
                'live' => true,
            ],
            [
                'label' => __('Returning customers'),
                'value' => number_format($orders['returning_rate'], 1).'%',
                'change' => round($orders['returning_rate'] - $orders['returning_rate_last_week'], 1),
                'changeUnit' => ' pts',
                'live' => false,
            ],
        ];
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    #[Computed]
    public function attention(): array
    {
        return SampleStoreData::needsAttention();
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    #[Computed]
    public function recentOrders(): array
    {
        return array_map(fn (array $order) => [
            ...$order,
            'totalLabel' => $this->money($order['total'], 2),
            'placed' => now()->subMinutes($order['minutes_ago'])->diffForHumans(short: true),
        ], SampleStoreData::recentOrders());
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    #[Computed]
    public function topProducts(): array
    {
        $products = SampleStoreData::topProducts();
        $best = max(array_column($products, 'units')) ?: 1;

        return array_map(fn (array $p) => [
            ...$p,
            'revenueLabel' => $this->money($p['revenue']),
            'share' => round($p['units'] / $best * 100),
        ], $products);
    }

    /**
     * The most recently registered customers (live data).
     *
     * @return Collection<int, User>
     */
    #[Computed]
    public function recentCustomers(): Collection
    {
        return User::where('role', UserRole::Customer)
            ->latest()
            ->limit(5)
            ->get(['id', 'name', 'email', 'created_at']);
    }

    protected function money(float $amount, int $precision = 0): string
    {
        return '$'.number_format($amount, $precision);
    }

    protected function compactMoney(float $amount): string
    {
        return $amount >= 1000
            ? '$'.rtrim(rtrim(number_format($amount / 1000, 1), '0'), '.').'k'
            : '$'.number_format($amount);
    }

    public function render(): View
    {
        return view('livewire.admin.admin-dashboard', [
            'greeting' => $this->greeting(),
        ]);
    }

    /**
     * One point per day, centred in its column so it lines up with the
     * splits grid underneath the chart.
     *
     * @param  array<int, float>  $values
     * @return array<int, array{0: float, 1: float}>
     */
    private function chartPoints(array $values, float $max): array
    {
        $count = count($values);
        $step = self::CHART_WIDTH / $count;
        $top = 12;
        $usable = self::CHART_HEIGHT - $top - 6;

        return array_map(fn ($value, $i) => [
            round($step * ($i + 0.5), 1),
            round($top + (1 - $value / $max) * $usable, 1),
        ], $values, array_keys($values));
    }

    /**
     * @param  array<int, array{0: float, 1: float}>  $points
     */
    private function smoothPath(array $points): string
    {
        $path = sprintf('M %.1f %.1f', $points[0][0], $points[0][1]);

        for ($i = 1; $i < count($points); $i++) {
            [$x0, $y0] = $points[$i - 1];
            [$x1, $y1] = $points[$i];
            $mid = ($x0 + $x1) / 2;
            $path .= sprintf(' C %.1f %.1f, %.1f %.1f, %.1f %.1f', $mid, $y0, $mid, $y1, $x1, $y1);
        }

        return $path;
    }

    private function percentChange(float $current, float $previous): float
    {
        return $previous == 0.0 ? 0.0 : round(($current - $previous) / $previous * 100, 1);
    }
}
