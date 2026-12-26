<?php

namespace App\Http\Controllers\Api\Dashboard\Vendor\Home;

use App\Models\Order;
use App\Models\Product;
use App\Models\Variant;
use App\Models\OrderItem;
use App\Enums\OrderStatus;
use App\Enums\ProductType;
use Illuminate\Http\Request;
use App\Models\WalletTransaction;
use Illuminate\Support\Facades\DB;
use App\Enums\WalletTransactionType;
use App\Http\Controllers\Controller;
use App\Services\General\RateService;
use App\Services\General\WalletService;
use App\Http\Resources\Api\Dashboard\Vendor\Order\SimpleOrderResource;

class HomeController extends Controller
{
    private int $vendorId;

    public function __construct(private readonly WalletService $wallet_service, private readonly RateService $rate_service)
    {
        $this->vendorId = auth('api')->id();
    }

    public function navbar()
    {
        $vendorId = $this->vendorId;

        $walletHoldBalance = $this->wallet_service->getHoldBalance();
        $walletAvailableBalance = $this->wallet_service->getAvailableBalance();
        // Optimize order counts with single query
        $orderStats = Order::where('vendor_id', $vendorId)
            ->selectRaw('
                COUNT(*) as total,
                SUM(CASE WHEN status = ? THEN 1 ELSE 0 END) as pending,
                SUM(CASE WHEN status = ? THEN 1 ELSE 0 END) as processing,
                SUM(CASE WHEN status = ? THEN 1 ELSE 0 END) as delivered,
                SUM(CASE WHEN status = ? THEN 1 ELSE 0 END) as completed,
                SUM(CASE WHEN status = ? THEN 1 ELSE 0 END) as cancelled
            ', [
                OrderStatus::PENDING->value,
                OrderStatus::PROCESSING->value,
                OrderStatus::DELIVERED->value,
                OrderStatus::COMPLETED->value,
                OrderStatus::CANCELLED->value
            ])
            ->first();

        // Optimize product counts with single query
        $productStats = Product::where('user_id', $vendorId)
            ->selectRaw('
                COUNT(*) as total,
                SUM(CASE WHEN product_type = ? THEN 1 ELSE 0 END) as simple,
                SUM(CASE WHEN product_type = ? THEN 1 ELSE 0 END) as variant
            ', [ProductType::SIMPLE->value, ProductType::VARIANT->value])
            ->first();

        // Count total variants across all variant products
        $variantCount = Variant::whereHas('product', function ($q) use ($vendorId) {
            $q->where('user_id', $vendorId);
        })->count();

        return json([
            'products' => [
                'total'         => (int) $productStats->total,
                'simple'        => (int) $productStats->simple,
                'variant'       => (int) $productStats->variant,
                'variant_count' => $variantCount,
            ],
            'orders' => [
                'pending'    => (int) $orderStats->pending,
                'processing' => (int) $orderStats->processing,
                'completed'  => (int) $orderStats->completed,
                'cancelled'  => (int) $orderStats->cancelled,
            ],

            'wallet' => [
                'balance'       => $walletAvailableBalance,
                'hold_balance'  => $walletHoldBalance,
            ],
        ]);
    }

    public function newOrders()
    {
        $newOrders = Order::where('vendor_id', $this->vendorId)
            ->where('status', OrderStatus::PENDING)
            ->latest()
            ->limit(5)
            ->get();

        return SimpleOrderResource::collection($newOrders);
    }

    public function bestSelling()
    {
        $salesData = OrderItem::query()
            ->select(
                'product_id',
                DB::raw('SUM(quantity) as total_quantity'),
                DB::raw('SUM(total) as total_revenue'),
                DB::raw('COUNT(DISTINCT order_id) as order_count')
            )
            ->whereHas('order', function ($query) {
                $query->where('status', OrderStatus::COMPLETED);
            })
            ->whereHas('product', function ($query) {
                $query->where('user_id', $this->vendorId);
            })
            ->whereNotNull('product_id')
            ->groupBy('product_id')
            ->orderByDesc('total_quantity')
            ->limit(5)
            ->get();

        $products = Product::whereIn('id', $salesData->pluck('product_id'))
            ->get()
            ->keyBy('id');

        return  json($salesData->map(function ($item) use ($products) {
            $product = $products[$item->product_id] ?? null;

            return [
                'product_id'     => $item->product_id,
                'total_quantity' => (int) $item->total_quantity,
                'total_revenue'  => (float) $item->total_revenue,
                'order_count'    => (int) $item->order_count,
                'name'           => $product?->name,
                'sku'            => $product?->sku,
                'main'           => $product?->main,
            ];
        }));
    }

    public function rate()
    {
        $rates = $this->rate_service->showRates('vendor', $this->vendorId);
        return json($rates);
    }

    public function transactions()
    {
        // Define the transaction types to display in the chart
        $displayTypes = [
            WalletTransactionType::DEPOSIT,
            WalletTransactionType::WITHDRAWAL,
            WalletTransactionType::WITHDRAWAL_REQUEST,
            WalletTransactionType::REFUND,
        ];

        // Aggregate transaction amounts by type
        $chartData = WalletTransaction::where('user_id', $this->vendorId)
            ->whereIn('type', array_map(fn($type) => $type->value, $displayTypes))
            ->selectRaw('type, SUM(amount) as total_amount')
            ->groupBy('type')
            ->get()
            ->keyBy('type');

        // Build chart data for the specified transaction types
        $chart = collect($displayTypes)->map(function ($type) use ($chartData) {
            return [
                'label' => $type->getLabel(),
                'value' => (float) ($chartData[$type->value]->total_amount ?? 0),
            ];
        });

        return json(['chart' => $chart]);
    }

    // public function cashFlow(Request $request)
    // {
    //     $period = $request->input('filters.period', 'day');
    //     [$currentStart, $currentEnd, $prevStart, $prevEnd] = getPeriodRange($period);


    //     $dateFormat = 'Y-m-d';
    //     $labelFormat = 'M d';
    //     $groupBy = 'DATE(updated_at)';

    //     // Get current period completed orders count
    //     $currentOrders = Order::where('vendor_id', $this->vendorId)
    //         ->where('status', OrderStatus::COMPLETED)
    //         ->whereBetween('updated_at', [$currentStart, $currentEnd])
    //         ->selectRaw("{$groupBy} as date, COUNT(*) as total")
    //         ->groupBy('date')
    //         ->get()
    //         ->keyBy('date');

    //     // Get previous period completed orders count
    //     $prevOrders = Order::where('vendor_id', $this->vendorId)
    //         ->where('status', OrderStatus::COMPLETED)
    //         ->whereBetween('updated_at', [$prevStart, $prevEnd])
    //         ->selectRaw("{$groupBy} as date, COUNT(*) as total")
    //         ->groupBy('date')
    //         ->get()
    //         ->keyBy('date');

    //     // Build chart data for current period
    //     $currentData = [];
    //     $currentDate = $currentStart->copy();

    //     while ($currentDate <= $currentEnd) {
    //         $dateKey = $currentDate->format($dateFormat);

    //         $currentData[] = [
    //             'date' => $currentDate->format($labelFormat),
    //             'orders' => (int) ($currentOrders[$dateKey]->total ?? 0),
    //         ];

    //         $currentDate->addDay();
    //     }

    //     // Build chart data for previous period
    //     $prevData = [];
    //     $prevDate = $prevStart->copy();

    //     while ($prevDate <= $prevEnd) {
    //         $dateKey = $prevDate->format($dateFormat);

    //         $prevData[] = [
    //             'date' => $prevDate->format($labelFormat),
    //             'orders' => (int) ($prevOrders[$dateKey]->total ?? 0),
    //         ];

    //         $prevDate->addDay();
    //     }

    //     return json([
    //         'current' => [
    //             'label' => $period,
    //             'data' => $currentData,
    //         ],
    //         'previous' => [
    //             'label' => $period,
    //             'data' => $prevData,
    //         ],
    //     ]);
    // }

    public function cashFlow(Request $request)
    {
        $period = $request->input('filters.period', 'day');

        [$currentStart, $currentEnd, $prevStart, $prevEnd] = getPeriodRange($period);

        // ✅ Current Totals
        $currentTotals = Order::where('vendor_id', $this->vendorId)
            ->where('status', OrderStatus::COMPLETED)
            ->whereBetween('updated_at', [$currentStart, $currentEnd])
            ->selectRaw("SUM(vendor_payout) as profit, SUM(commission) as commission")
            ->first();

        // ✅ Previous Totals
        $previousTotals = Order::where('vendor_id', $this->vendorId)
            ->where('status', OrderStatus::COMPLETED)
            ->whereBetween('updated_at', [$prevStart, $prevEnd])
            ->selectRaw("SUM(vendor_payout) as profit, SUM(commission) as commission")
            ->first();

        // Generate dynamic labels based on period
        switch ($period) {
            case 'day':
                $currentLabel = $currentStart->format('d M Y');
                $previousLabel = $prevStart->format('d M Y');
                break;

            case 'week':
                $currentLabel = $currentStart->format('d M') . ' - ' . $currentEnd->format('d M Y');
                $previousLabel = $prevStart->format('d M') . ' - ' . $prevEnd->format('d M Y');
                break;

            case 'month':
                $currentLabel = $currentStart->format('F Y');
                $previousLabel = $prevStart->format('F Y');
                break;

            case 'year':
                $currentLabel = $currentStart->format('Y');
                $previousLabel = $prevStart->format('Y');
                break;

            default:
                $currentLabel = 'Current';
                $previousLabel = 'Previous';
                break;
        }

        return json([
            "current" => [
                "label" => $currentLabel,
                "profit" => (float) ($currentTotals->profit ?? 0),
                "commission" => (float) ($currentTotals->commission ?? 0),
            ],
            "previous" => [
                "label" => $previousLabel,
                "profit" => (float) ($previousTotals->profit ?? 0),
                "commission" => (float) ($previousTotals->commission ?? 0),
            ]
        ]);
    }
}
