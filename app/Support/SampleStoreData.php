<?php

namespace App\Support;

/**
 * Placeholder sales figures for the admin dashboard.
 *
 * The project has no orders or products tables yet, so the dashboard reads
 * its commerce numbers from here. The UI labels these as sample data. When
 * real Order/Product models exist, replace each method's body with a query
 * that returns the same shape, and remove the "Sample sales data" badge.
 */
class SampleStoreData
{
    /**
     * Daily revenue for the last 7 days, oldest first (today last).
     *
     * @return array<int, float>
     */
    public static function revenueThisWeek(): array
    {
        return [1840, 2210, 1975, 2630, 3120, 3890, 3405];
    }

    /**
     * Daily revenue for the 7 days before that, aligned day-for-day.
     *
     * @return array<int, float>
     */
    public static function revenueLastWeek(): array
    {
        return [1720, 1980, 2150, 2240, 2875, 3310, 3560];
    }

    /**
     * Work waiting on the store team.
     *
     * @return array<int, array{label: string, count: int, detail: string, urgent: bool}>
     */
    public static function needsAttention(): array
    {
        return [
            ['label' => 'Orders to ship', 'count' => 14, 'detail' => 'Oldest placed 2 days ago', 'urgent' => true],
            ['label' => 'Low-stock products', 'count' => 5, 'detail' => '2 will sell out this week', 'urgent' => true],
            ['label' => 'Return requests', 'count' => 3, 'detail' => 'Awaiting approval', 'urgent' => false],
        ];
    }

    /**
     * @return array{orders: int, orders_last_week: int, returning_rate: float, returning_rate_last_week: float}
     */
    public static function orderMetrics(): array
    {
        return [
            'orders' => 312,
            'orders_last_week' => 284,
            'returning_rate' => 38.4,
            'returning_rate_last_week' => 36.1,
        ];
    }

    /**
     * @return array<int, array{number: string, customer: string, items: int, total: float, status: string, minutes_ago: int}>
     */
    public static function recentOrders(): array
    {
        return [
            ['number' => '10482', 'customer' => 'Amira Haddad', 'items' => 3, 'total' => 142.00, 'status' => 'Paid', 'minutes_ago' => 12],
            ['number' => '10481', 'customer' => 'Jonas Pereira', 'items' => 1, 'total' => 58.50, 'status' => 'Processing', 'minutes_ago' => 47],
            ['number' => '10480', 'customer' => 'Priya Nair', 'items' => 2, 'total' => 96.00, 'status' => 'Shipped', 'minutes_ago' => 95],
            ['number' => '10479', 'customer' => 'Chloe Martin', 'items' => 4, 'total' => 211.20, 'status' => 'Shipped', 'minutes_ago' => 180],
            ['number' => '10478', 'customer' => 'Tomás Ruiz', 'items' => 1, 'total' => 34.00, 'status' => 'Refunded', 'minutes_ago' => 260],
            ['number' => '10477', 'customer' => 'Hana Kobayashi', 'items' => 2, 'total' => 118.90, 'status' => 'Paid', 'minutes_ago' => 340],
        ];
    }

    /**
     * Best sellers this week, highest first.
     *
     * @return array<int, array{name: string, category: string, units: int, revenue: float}>
     */
    public static function topProducts(): array
    {
        return [
            ['name' => 'Seamless training leggings', 'category' => 'Bottoms', 'units' => 86, 'revenue' => 5160.00],
            ['name' => 'Breathable running tee', 'category' => 'Tops', 'units' => 64, 'revenue' => 2240.00],
            ['name' => 'High-support sports bra', 'category' => 'Tops', 'units' => 51, 'revenue' => 2397.00],
            ['name' => 'Compression socks, 3-pack', 'category' => 'Accessories', 'units' => 38, 'revenue' => 836.00],
            ['name' => 'Insulated bottle 750 ml', 'category' => 'Accessories', 'units' => 29, 'revenue' => 725.00],
        ];
    }
}
