<?php

namespace App\Services\Dashboard\Report;

use App\Models\Order;
use App\Enums\OrderStatus;
use Illuminate\Support\Carbon;

class SubOrderService
{
    public function navbarStats($vendorId = null)
    {
        return [
            'total_orders' => Order::when($vendorId, fn($q) => $q->where('vendor_id', $vendorId))->count(),
            'total_amount' => Order::when($vendorId, fn($q) => $q->where('vendor_id', $vendorId))->sum('total'),
        ];
    }
    public function statusDonutWithMoney($vendorId = null)
    {
        $query = Order::query()
            ->selectRaw('
            status,
            COUNT(*) as order_count,
            SUM(total) as total_amount
        ')
            ->when($vendorId, fn($q) => $q->where('vendor_id', $vendorId))
            ->groupBy('status')
            ->get()
            ->keyBy(fn($item) => $item->status->value);

        $statuses = [
            OrderStatus::PENDING,
            OrderStatus::PROCESSING,
            OrderStatus::DELIVERED,
            OrderStatus::COMPLETED,
            OrderStatus::CANCELLED,
        ];

        $totalOrders = 0;
        $totalAmount = 0;

        $labels = [];
        $orderCounts = [];
        $orderPercentages = [];
        $amounts = [];
        $amountPercentages = [];

        // First pass: totals
        foreach ($statuses as $status) {
            $row = $query->get($status->value);
            $totalOrders += (int) ($row->order_count ?? 0);
            $totalAmount += (float) ($row->total_amount ?? 0);
        }

        // Second pass: chart data
        foreach ($statuses as $status) {
            $row = $query->get($status->value);

            $count = (int) ($row->order_count ?? 0);
            $amount = round((float) ($row->total_amount ?? 0), 2);

            $labels[] = $status->getLabel();
            $orderCounts[] = $count;
            $amounts[] = $amount;

            $orderPercentages[] = $totalOrders > 0
                ? round(($count / $totalOrders) * 100, 1)
                : 0;

            $amountPercentages[] = $totalAmount > 0
                ? round(($amount / $totalAmount) * 100, 1)
                : 0;
        }

        return [
            'summary' => [
                'total_orders' => $totalOrders,
                'total_amount' => round($totalAmount, 2),
            ],
            'chart' => [
                'type' => 'donut',
                'labels' => $labels,
                'orders' => [
                    'data' => $orderCounts,
                    'percentages' => $orderPercentages,
                ],
                'amounts' => [
                    'data' => $amounts,
                    'percentages' => $amountPercentages,
                ],
            ],
        ];
    }
    public function growth(?int $vendorId)
    {
        return $this->getTimeBasedStats(Order::class, 'created_at', 'orders', $vendorId, 'vendor_id');
    }
    public function line(?int $vendorId): array
    {
        return $this->getStatusTrend(Order::class, [
            'pending'    => [OrderStatus::PENDING],
            'processing' => [OrderStatus::PROCESSING],
            'completed'  => [OrderStatus::COMPLETED],
            'cancelled'  => [OrderStatus::CANCELLED],
        ], $vendorId, 'vendor_id');
    }

    // Driver-specific methods
    public function driverDeliveryDonut(?int $driverId)
    {
        // Get delivery counts by status
        $deliveryStats = \App\Models\OrderGroup::query()
            ->selectRaw('
            status,
            COUNT(*) as delivery_count
        ')
            ->when($driverId, fn($q) => $q->where('driver_id', $driverId))
            ->groupBy('status')
            ->get()
            ->keyBy(fn($item) => $item->status->value);

        // Get total shipping cost earned by driver from payments
        $shippingEarnings = \App\Models\Payment::query()
            ->join('order_groups', 'payments.payable_id', '=', 'order_groups.id')
            ->where('payments.payable_type', \App\Models\OrderGroup::class)
            ->when($driverId, fn($q) => $q->where('order_groups.driver_id', $driverId))
            ->selectRaw('
                order_groups.status,
                SUM(payments.shipping_cost) as total_shipping
            ')
            ->groupBy('order_groups.status')
            ->get()
            ->keyBy('status');

        $statuses = [
            OrderStatus::ACCEPTED,
            OrderStatus::PROCESSING,
            OrderStatus::IN_THE_WAY,
            OrderStatus::DELIVERED,
            OrderStatus::COMPLETED,
            OrderStatus::CANCELLED,
        ];

        $totalDeliveries = 0;
        $totalEarnings = 0;

        $labels = [];
        $deliveryCounts = [];
        $deliveryPercentages = [];
        $earnings = [];
        $earningsPercentages = [];

        // First pass: totals
        foreach ($statuses as $status) {
            $deliveryRow = $deliveryStats->get($status->value);
            $earningsRow = $shippingEarnings->get($status->value);
            
            $totalDeliveries += (int) ($deliveryRow->delivery_count ?? 0);
            $totalEarnings += (float) ($earningsRow->total_shipping ?? 0);
        }

        // Second pass: chart data
        foreach ($statuses as $status) {
            $deliveryRow = $deliveryStats->get($status->value);
            $earningsRow = $shippingEarnings->get($status->value);

            $count = (int) ($deliveryRow->delivery_count ?? 0);
            $earning = round((float) ($earningsRow->total_shipping ?? 0), 2);

            $labels[] = $status->getLabel();
            $deliveryCounts[] = $count;
            $earnings[] = $earning;

            $deliveryPercentages[] = $totalDeliveries > 0
                ? round(($count / $totalDeliveries) * 100, 1)
                : 0;

            $earningsPercentages[] = $totalEarnings > 0
                ? round(($earning / $totalEarnings) * 100, 1)
                : 0;
        }

        return [
            'summary' => [
                'total_deliveries' => $totalDeliveries,
                'total_earnings'   => round($totalEarnings, 2),
            ],
            'chart' => [
                'type' => 'donut',
                'labels' => $labels,
                'deliveries' => [
                    'data' => $deliveryCounts,
                    'percentages' => $deliveryPercentages,
                ],
                'earnings' => [
                    'data' => $earnings,
                    'percentages' => $earningsPercentages,
                ],
            ],
        ];
    }

    public function driverGrowth(?int $driverId)
    {
        return $this->getTimeBasedStats(\App\Models\OrderGroup::class, 'created_at', 'deliveries', $driverId, 'driver_id');
    }

    public function driverLine(?int $driverId): array
    {
        return $this->getStatusTrend(\App\Models\OrderGroup::class, [
            'accepted'    => [OrderStatus::ACCEPTED],
            'processing'  => [OrderStatus::PROCESSING],
            'in_the_way'  => [OrderStatus::IN_THE_WAY],
            'delivered'   => [OrderStatus::DELIVERED],
            'completed'   => [OrderStatus::COMPLETED],
            'cancelled'   => [OrderStatus::CANCELLED],
        ], $driverId, 'driver_id');
    }

    protected function getStatusTrend($model, ?array $statuses, ?int $userId, ?string $userColumn = 'vendor_id'): array
    {
        $labels = [];
        $dataPerGroup = [];

        // Last 6 months
        for ($i = 5; $i >= 0; $i--) {

            $month = Carbon::now()->subMonthsNoOverflow($i);
            $labels[] = $month->translatedFormat('M Y');

            foreach ($statuses as $groupName => $statusList) {

                $count = $model::when($userId, fn($q) => $q->where($userColumn, $userId))
                    ->whereIn('status', $statusList)
                    ->whereYear('created_at', $month->year)
                    ->whereMonth('created_at', $month->month)
                    ->count();

                $dataPerGroup[$groupName][] = $count;
            }
        }

        $datasets = [];

        foreach ($statuses as $groupName => $statusList) {
            $datasets[] = [
                'label'           => ucfirst($groupName),
                'data'            => $dataPerGroup[$groupName],
                'fill'            => false,
            ];
        }

        return [
            'labels'   => $labels,
            'datasets' => $datasets,
        ];
    }

    protected function getTimeBasedStats($model, $dateColumn, $label, ?int $userId, ?string $userColumn = 'vendor_id'): array
    {
        $data = [];
        $labels = [];

        # Last 12 months
        for ($i = 11; $i >= 0; $i--) {
            $date = Carbon::now()->subMonthsNoOverflow($i);
            $labels[] = $date->format('M Y');

            $data[$label][] = $model::when($userId, fn($q) => $q->where($userColumn, $userId))
                ->whereYear($dateColumn, $date->year)
                ->whereMonth($dateColumn, $date->month)
                ->count();
        }

        # Last 7 days
        $dailyLabels = [];
        $dailyData = [];
        for ($i = 6; $i >= 0; $i--) {
            $date = Carbon::now()->subDays($i);
            $dailyLabels[] = $date->format('D');

            $dailyData[$label][] = $model::when($userId, fn($q) => $q->where($userColumn, $userId))
                ->whereDate($dateColumn, $date->format('Y-m-d'))
                ->count();
        }

        return [
            'monthly' => [
                'labels' => $labels,
                'data'   => $data[$label],
            ],
            'daily' => [
                'labels' => $dailyLabels,
                'data'   => $dailyData[$label],
            ]
        ];
    }
}
