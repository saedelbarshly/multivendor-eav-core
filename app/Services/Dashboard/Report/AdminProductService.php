<?php

namespace App\Services\Dashboard\Report;

use App\Enums\InventoryType;
use App\Enums\OrderStatus;
use App\Enums\ProductType;
use App\Models\InventoryMovement;
use App\Models\OrderItem;
use App\Models\Product;
use App\Services\General\RateService;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

class AdminProductService
{
    public function __construct(
        readonly protected RateService $rateService
    ) {}

    /**
     * Get comprehensive product statistics
     */
    public function statisticsForProduct(Product $product): array
    {
        return [
            'performance'  => $this->performance($product),
            'inventory'    => $this->inventoryAnalysis($product),
            'ratings'      => $this->rateService->showRates('product', $product->id),
            'customers'    => $this->customers($product),
        ];
    }

    /**
     * Product Performance Report
     * Sales metrics, revenue, profit, ranking
     */
    protected function performance(Product $product): array
    {
        // Get all order items for this product (excluding cancelled/failed orders)
        $orderItems = OrderItem::where('product_id', $product->id)
            ->whereHas('order', function ($q) {
                $q->whereNotIn('status', ['cancelled', 'failed']);
            })
            ->get();

        // Calculate total sold from orders
        $totalUnitsSold = $orderItems->sum('quantity');
        $totalRevenue = $orderItems->sum('total');
        // Commission is stored per unit, so multiply by quantity
        $totalCommission = $orderItems->sum(function ($item) {
            return $item->commission * $item->quantity;
        });

        // Calculate net values
        $netUnitsSold = $totalUnitsSold;
        $netRevenue = $totalRevenue;
        $netCommission = $totalCommission;
        $netProfit = $netRevenue - $netCommission;
        $avgSellingPrice = $netUnitsSold > 0 ? $netRevenue / $netUnitsSold : 0;
        $orderCount = $orderItems->pluck('order_id')->unique()->count();

        // Get vendor's product ranking (based on net sales)
        $vendorProducts = Product::where('user_id', $product->user_id)
            ->withCount(['orderItem as total_sold' => function ($q) {
                $q->select(DB::raw('COALESCE(SUM(quantity), 0)'))
                    ->whereHas('order', function ($query) {
                        $query->whereNotIn('status', ['cancelled', 'failed']);
                    });
            }])
            ->orderByDesc('total_sold')
            ->get();

        $rank = $vendorProducts->search(function ($p) use ($product) {
            return $p->id === $product->id;
        }) + 1;

        return [
            'units_sold'         => (int) $netUnitsSold,
            'total_revenue'      => round($netRevenue, 2),
            'total_commission'   => round($netCommission, 2),
            'net_profit'         => round($netProfit, 2),
            'avg_selling_price'  => round($avgSellingPrice, 2),
            'order_count'        => $orderCount,
            'rank_in_vendor'     => $rank,
            'total_vendor_products' => $vendorProducts->count(),
        ];
    }

    /**
     * Inventory Analysis Report
     * Stock levels, movements, alerts, coverage
     */
    protected function inventoryAnalysis(Product $product): array
    {
        // Get movements based on product type
        if ($product->product_type == ProductType::SIMPLE) {
            $movements = $product->inventoryMovements;
        } else {
            // For variant products, get movements from all variants
            $movements = InventoryMovement::where('model_type', \App\Models\Variant::class)
                ->whereIn('model_id', $product->variants->pluck('id'))
                ->get();
        }

        $currentStock = $product->product_type == ProductType::SIMPLE
            ? $product->available_quantity
            : $product->variant_available_quantity;

        // Calculate movement quantities by type
        $inQuantity = $movements->where('type', InventoryType::IN)->sum('quantity');
        $outQuantity = $movements->where('type', InventoryType::SALE)->sum('quantity');

        // Calculate total movements for percentage calculation
        $totalMovements = $inQuantity + $outQuantity;

        // Build movements data with numbers and percentages for bar chart
        $movementsByType = [
            'chart_data' => [
                'labels' => ['In', 'Out'],
                'datasets' => [
                    [
                        'label' => 'Quantity',
                        'data' => [
                            (int) $inQuantity,
                            (int) $outQuantity,
                        ],
                    ],
                ],
            ],
            'details' => [
                'in' => [
                    'quantity' => (int) $inQuantity,
                    'percentage' => $totalMovements > 0 ? round(($inQuantity / $totalMovements) * 100, 2) : 0,
                ],
                'out' => [
                    'quantity' => (int) $outQuantity,
                    'percentage' => $totalMovements > 0 ? round(($outQuantity / $totalMovements) * 100, 2) : 0,
                ],
            ],
            'total_movements' => (int) $totalMovements,
        ];

        // Calculate average daily sales (last 30 days)
        if ($product->product_type == ProductType::SIMPLE) {
            $recentSales = InventoryMovement::where('model_id', $product->id)
                ->where('model_type', Product::class)
                ->where('type', InventoryType::SALE)
                ->where('created_at', '>=', now()->subDays(30))
                ->sum('quantity');
        } else {
            // For variant products, sum sales from all variants
            $recentSales = InventoryMovement::where('model_type', \App\Models\Variant::class)
                ->whereIn('model_id', $product->variants->pluck('id'))
                ->where('type', InventoryType::SALE)
                ->where('created_at', '>=', now()->subDays(30))
                ->sum('quantity');
        }

        $avgDailySales = $recentSales / 30;
        $stockCoverageDays = $avgDailySales > 0 ? ceil($currentStock / $avgDailySales) : null;

        // Calculate dynamic reorder point based on sales velocity
        // Formula: Reorder Point = (Average Daily Sales × Lead Time) + Safety Stock
        $leadTimeDays = 7; // Default lead time (could be configurable per product/vendor)
        $safetyStockDays = 3; // Buffer for unexpected demand (could be configurable)

        $reorderPoint = $avgDailySales > 0
            ? ceil($avgDailySales * ($leadTimeDays + $safetyStockDays))
            : 10; // Fallback to minimum if no sales data

        // Determine stock status
        $status = match (true) {
            $currentStock <= 0 => 'out_of_stock',
            $currentStock <= $reorderPoint => 'low_stock',
            $currentStock <= $reorderPoint * 1.5 => 'reorder_soon',
            default => 'healthy'
        };

        return [
            'current_stock'       => max(0, $currentStock),
            'reorder_point'       => $reorderPoint,
            'stock_coverage_days' => $stockCoverageDays,
            'avg_daily_sales'     => round($avgDailySales, 2),
            'status'              => $status,
            'movements'           => $movementsByType,
        ];
    }

    /**
     * Customer Insights Report
     * Customer demographics, repeat rates
     */
    protected function customers(Product $product): array
    {
        // Get unique customers who bought this product
        $customerIds = OrderItem::where('product_id', $product->id)
            ->join('orders', 'order_items.order_id', '=', 'orders.id')
            ->join('order_groups', 'orders.order_group_id', '=', 'order_groups.id')
            ->whereNotIn('orders.status', ['cancelled', 'failed'])
            ->pluck('order_groups.client_id')
            ->unique();

        $uniqueCustomers = $customerIds->count();

        // Find repeat customers (bought more than once)
        $repeatCustomers = OrderItem::where('product_id', $product->id)
            ->join('orders', 'order_items.order_id', '=', 'orders.id')
            ->join('order_groups', 'orders.order_group_id', '=', 'order_groups.id')
            ->whereNotIn('orders.status', ['cancelled', 'failed'])
            ->select('order_groups.client_id', DB::raw('COUNT(DISTINCT order_groups.id) as order_count'))
            ->groupBy('order_groups.client_id')
            ->having('order_count', '>', 1)
            ->count();

        $repeatRate = $uniqueCustomers > 0 ? ($repeatCustomers / $uniqueCustomers) * 100 : 0;

        // Top cities (from location_data in order_groups)
        $topCities = DB::table('order_groups')
            ->join('orders', 'order_groups.id', '=', 'orders.order_group_id')
            ->join('order_items', 'orders.id', '=', 'order_items.order_id')
            ->where('order_items.product_id', $product->id)
            ->whereNotNull('order_groups.location_data')
            ->select(DB::raw('COUNT(*) as count'))
            ->groupBy('order_groups.location_id')
            ->orderByDesc('count')
            ->limit(5)
            ->get()
            ->map(function ($item) {
                return [
                    'count' => $item->count,
                ];
            });

        return [
            'unique_customers' => $uniqueCustomers,
            'repeat_customers' => $repeatCustomers,
            'repeat_rate'      => round($repeatRate, 2),
            'top_locations_count' => $topCities->count(),
        ];
    }

    //  for all product

    /**
     * Get best selling products
     * Returns top 5 products by quantity sold
     * @param int|null $vendorId Optional vendor ID to filter by vendor's products
     */
    public function bestSelling(?int $vendorId = null)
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
            ->whereNotNull('product_id')
            ->when($vendorId, function ($query) use ($vendorId) {
                $query->whereHas('product', function ($q) use ($vendorId) {
                    $q->where('user_id', $vendorId);
                });
            })
            ->groupBy('product_id')
            ->orderByDesc('total_quantity')
            ->limit(5)
            ->get();

        // Get products with their data
        $products = Product::whereIn('id', $salesData->pluck('product_id'))
            ->get()
            ->keyBy('id');

        return $salesData->map(function ($item) use ($products) {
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
        });
    }

    protected function growthRate(): array
    {
        $newProductsToday = Product::whereDate('created_at', Carbon::today())->count();
        $newProductsThisWeek = Product::whereBetween('created_at', [Carbon::now()->startOfWeek(), Carbon::now()->endOfWeek()])->count();
        $newProductsThisMonth = Product::whereBetween('created_at', [Carbon::now()->startOfMonth(), Carbon::now()->endOfMonth()])->count();

        // $productTypes = Product::count();

        $productGrowth = $this->getTimeBasedStats(Product::class, 'created_at', 'products');

        return [
            'new_today'     => $newProductsToday,
            'new_week'      => $newProductsThisWeek,
            'new_month'     => $newProductsThisMonth,
            // 'types'         => $productTypes,
            'growth'        => $productGrowth,
        ];
    }


    protected function getTimeBasedStats($model, $dateColumn, $label): array
    {
        $data = [];
        $labels = [];

        # Last 12 months
        for ($i = 11; $i >= 0; $i--) {
            $date = Carbon::now()->subMonthsNoOverflow($i);
            $labels[] = $date->format('M Y');

            $data[$label][] = $model::whereYear($dateColumn, $date->year)
                ->whereMonth($dateColumn, $date->month)
                ->count();
        }

        # Last 7 days
        $dailyLabels = [];
        $dailyData = [];
        for ($i = 6; $i >= 0; $i--) {
            $date = Carbon::now()->subDays($i);
            $dailyLabels[] = $date->format('D');

            $dailyData[$label][] = $model::whereDate($dateColumn, $date->format('Y-m-d'))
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
