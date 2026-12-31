<?php

namespace App\Http\Controllers\Api\Dashboard\Admin\Home;

use App\Enums\OrderStatus;
use App\Enums\PaymentStatus;
use App\Enums\ReturnStatus;
use App\Enums\ReturnType;
use App\Enums\DeferredInvoiceStatus;
use App\Enums\SubscriptionStatus;
use App\Enums\UserType;
use App\Enums\WalletTransactionType;
use App\Http\Controllers\Controller;
use App\Http\Resources\Api\Dashboard\Admin\Home\ClientResource;
use App\Http\Resources\Api\Dashboard\Admin\Home\DriverResource;
use App\Http\Resources\Api\Dashboard\Admin\Order\SimpleOrderResource;
use App\Models\Contact;
use App\Models\ContactReply;
use App\Models\Coupon;
use App\Models\OrderGroup;
use App\Models\Payment;
use App\Models\ReturnOrder;
use App\Models\Subscription;
use App\Models\User;
use App\Models\Wallet;
use App\Models\WalletTransaction;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpFoundation\JsonResponse;

class HomeController extends Controller
{
    public function client(): JsonResponse
    {
        // Count total clients
        $totalClients = User::where('user_type', UserType::CLIENT)->count();

        // Count clients registered in deferred invoices (with accepted deferred invoices)
        $deferredInvoiceClients = User::where('user_type', UserType::CLIENT)
            ->whereHas('deferredInvoices', function ($q) {
                $q->where('status', DeferredInvoiceStatus::ACCEPTED);
            })
            ->count();

        // Count regular clients (without accepted deferred invoices)
        $regularClients = User::where('user_type', UserType::CLIENT)
            ->whereDoesntHave('deferredInvoices', function ($q) {
                $q->where('status', DeferredInvoiceStatus::ACCEPTED);
            })
            ->count();

        // Get 5 newest clients
        $newClients = User::where('user_type', UserType::CLIENT)
            ->latest()
            ->take(5)
            ->get();

        // Get top 5 clients by order count (only those with orders)
        $topClients = User::where('user_type', UserType::CLIENT)
            ->withCount(['clientOrders as total_orders'])
            ->having('total_orders', '>', 0)
            ->orderByDesc('total_orders')
            ->take(5)
            ->get(['id', 'name', 'email', 'phone', 'total_orders']);

        // Get total wallet balances
        $walletStats = Wallet::whereHas('user', function ($q) {
            $q->where('user_type', UserType::CLIENT);
        })
            ->selectRaw('
                SUM(balance) as total_balance,
                SUM(hold_balance) as total_hold_balance
            ')
            ->first();

        return json([
            'summary' => [
                'total_clients'              => $totalClients,
                'regular_clients'            => $regularClients,
                'deferred_invoice_clients'   => $deferredInvoiceClients,
            ],
            'wallet_totals' => [
                'total_balance'      => round($walletStats->total_balance ?? 0, 2),
            ],
            'new_clients' => ClientResource::collection($newClients),
            'top_clients' => ClientResource::collection($topClients),
            'client_growth' => $this->usersGrowth(User::class, 'created_at', 'clients', UserType::CLIENT->value),

        ], trans('Client statistics retrieved successfully'));
    }

    public function driver(): JsonResponse
    {
        // Count total drivers
        $totalDrivers = User::where('user_type', UserType::DRIVER)->count();

        // Count active drivers
        $activeDrivers = User::where('user_type', UserType::DRIVER)
            ->where('is_active', true)
            ->count();

        // Count inactive drivers
        $inactiveDrivers = User::where('user_type', UserType::DRIVER)
            ->where('is_active', false)
            ->count();

        // Get 5 newest drivers
        $newDrivers = User::where('user_type', UserType::DRIVER)
            ->latest()
            ->take(5)
            ->get();

        // Get top 5 drivers by delivery count (only those with deliveries)
        $topDrivers = User::where('user_type', UserType::DRIVER)
            ->withCount(['driverOrders as total_deliveries' => function ($q) {
                $q->whereNotNull('driver_id');
            }])
            ->having('total_deliveries', '>', 0)
            ->orderByDesc('total_deliveries')
            ->take(5)
            ->get(['id', 'name', 'phone', 'total_deliveries']);

        // Get total wallet balances for drivers
        $walletStats = Wallet::whereHas('user', function ($q) {
            $q->where('user_type', UserType::DRIVER);
        })
            ->selectRaw('
                SUM(balance) as total_balance,
                SUM(hold_balance) as total_hold_balance
            ')
            ->first();

        return json([
            'summary' => [
                'total_drivers'    => $totalDrivers,
                'active_drivers'   => $activeDrivers,
                'inactive_drivers' => $inactiveDrivers,
            ],
            'wallet_totals' => [
                'total_balance'      => round($walletStats->total_balance ?? 0, 2),
                'total_hold_balance' => round($walletStats->total_hold_balance ?? 0, 2),
            ],
            'new_drivers' => DriverResource::collection($newDrivers),
            'top_drivers' => DriverResource::collection($topDrivers),
            'driver_growth' => $this->usersGrowth(User::class, 'created_at', 'drivers', UserType::DRIVER->value),

        ], trans('Driver statistics retrieved successfully'));
    }

    public function vendor(): JsonResponse
    {
        // Count total vendors
        $totalVendors = User::where('user_type', UserType::VENDOR)->count();

        // Count active vendors
        $activeVendors = User::where('user_type', UserType::VENDOR)
            ->where('is_active', true)
            ->count();

        // Count inactive vendors
        $inactiveVendors = User::where('user_type', UserType::VENDOR)
            ->where('is_active', false)
            ->count();

        // Get 5 newest vendors
        $newVendors = User::where('user_type', UserType::VENDOR)
            ->latest()
            ->take(5)
            ->get();

        // Get top 5 vendors by order count (only those with orders)
        $topVendors = User::where('user_type', UserType::VENDOR)
            ->withCount(['vendorOrders as total_orders'])
            ->having('total_orders', '>', 0)
            ->orderByDesc('total_orders')
            ->take(5)
            ->get(['id', 'name', 'email', 'phone', 'total_orders']);

        // Get total wallet balances
        $walletStats = Wallet::whereHas('user', function ($q) {
            $q->where('user_type', UserType::VENDOR);
        })
            ->selectRaw('
                SUM(balance) as total_balance,
                SUM(hold_balance) as total_hold_balance
            ')
            ->first();

        return json([
            'summary' => [
                'total_vendors'    => $totalVendors,
                'active_vendors'   => $activeVendors,
                'inactive_vendors' => $inactiveVendors,
            ],
            'wallet_totals' => [
                'total_balance'      => round($walletStats->total_balance ?? 0, 2),
                'total_hold_balance' => round($walletStats->total_hold_balance ?? 0, 2),
            ],
            'new_vendors' => ClientResource::collection($newVendors),
            'top_vendors' => ClientResource::collection($topVendors),
            'vendor_growth' => $this->usersGrowth(User::class, 'created_at', 'vendors', UserType::VENDOR->value),
        ], trans('Vendor statistics retrieved successfully'));
    }

    public function subscription(): JsonResponse
    {
        // Count subscriptions by status
        $totalSubscriptions = Subscription::count();
        $activeSubscriptions = Subscription::where('status', SubscriptionStatus::ACTIVE)
            ->where('end_at', '>', now())
            ->count();
        $expiredSubscriptions = Subscription::where('status', SubscriptionStatus::EXPIRED)->count();

        // Calculate total revenue from subscription payments
        $totalRevenue = Payment::where('payable_type', Subscription::class)
            ->where('payment_status', PaymentStatus::PAID)
            ->sum('paid_amount');

        // Calculate renewal frequency rate
        // Count users who have renewed at least once
        $usersWithRenewals = Subscription::where('renewal_count', '>', 0)
            ->distinct('user_id')
            ->count('user_id');

        $totalSubscribedUsers = Subscription::distinct('user_id')->count('user_id');
        $renewalRate = $totalSubscribedUsers > 0
            ? round(($usersWithRenewals / $totalSubscribedUsers) * 100, 2)
            : 0;

        // Get monthly subscription data for chart (last 12 months)
        $months = [];
        $newSubscriptions = [];
        $revenue = [];

        for ($i = 11; $i >= 0; $i--) {
            $date = Carbon::now()->subMonthsNoOverflow($i);
            $monthLabel = $date->format('M Y');

            // Count new subscriptions in this month
            $count = Subscription::whereYear('created_at', $date->year)
                ->whereMonth('created_at', $date->month)
                ->count();

            // Calculate revenue for this month
            $monthRevenue = Payment::where('payable_type', Subscription::class)
                ->where('payment_status', PaymentStatus::PAID)
                ->whereYear('created_at', $date->year)
                ->whereMonth('created_at', $date->month)
                ->sum('paid_amount');

            $months[] = $monthLabel;
            $newSubscriptions[] = $count;
            $revenue[] = round($monthRevenue, 2);
        }

        return json([
            'summary' => [
                'total_subscriptions'   => $totalSubscriptions,
                'active_subscriptions'  => $activeSubscriptions,
                'expired_subscriptions' => $expiredSubscriptions,
                'total_revenue'         => round($totalRevenue, 2),
                'renewal_rate'          => $renewalRate . '%',
                'users_with_renewals'   => $usersWithRenewals,
                'total_subscribed_users' => $totalSubscribedUsers,
            ],
            'chart_data' => [
                'labels' => $months,
                'datasets' => [
                    [
                        'label' => 'New Subscriptions',
                        'data' => $newSubscriptions,
                    ],
                    [
                        'label' => 'Revenue',
                        'data' => $revenue,
                    ],
                ],
            ],
        ], trans('Subscription statistics retrieved successfully'));
    }
    protected function usersGrowth($model, $dateColumn, $label, $type): array
    {
        $data = [];
        $labels = [];

        # Last 12 months
        for ($i = 11; $i >= 0; $i--) {
            $date = Carbon::now()->subMonthsNoOverflow($i);
            $labels[] = $date->format('M Y');

            $data[$label][] = $model::where('user_type', $type)->whereYear($dateColumn, $date->year)
                ->whereMonth($dateColumn, $date->month)
                ->count();
        }

        # Last 7 days
        $dailyLabels = [];
        $dailyData = [];
        for ($i = 6; $i >= 0; $i--) {
            $date = Carbon::now()->subDays($i);
            $dailyLabels[] = $date->format('D');

            $dailyData[$label][] = $model::where('user_type', $type)->whereDate($dateColumn, $date->format('Y-m-d'))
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

    public function coupons(): JsonResponse
    {
        $now = now();

        // Get coupon counts with proper active/inactive logic
        $couponStats = Coupon::selectRaw('
            COUNT(*) as total,
            SUM(CASE 
                WHEN is_active = 1 
                AND (start_at IS NULL OR start_at <= ?) 
                AND (end_at IS NULL OR end_at >= ?) 
                THEN 1 
                ELSE 0 
            END) as active,
            SUM(CASE 
                WHEN is_active = 0 
                OR (start_at IS NOT NULL AND start_at > ?) 
                OR (end_at IS NOT NULL AND end_at < ?) 
                THEN 1 
                ELSE 0 
            END) as inactive
        ', [$now, $now, $now, $now])->first();

        $totalCoupons = (int) $couponStats->total;
        $activeCoupons = (int) $couponStats->active;
        $inactiveCoupons = (int) $couponStats->inactive;

        // Get usage statistics - count total coupon uses
        $usageStats = DB::table('coupon_users')
            ->selectRaw('
                COUNT(*) as usage_count,
                COUNT(DISTINCT user_id) as unique_users
            ')
            ->first();

        // Get total discount amount from payments (only for OrderGroup payments)
        $totalDiscountAmount = Payment::where('payable_type', OrderGroup::class)
            ->where('payment_status', PaymentStatus::PAID)
            ->sum('discount') ?? 0;

        // Get most used coupons (top 5)
        $mostUsedCoupons = Coupon::withCount('couponUsed')
            ->having('coupon_used_count', '>', 0)
            ->orderByDesc('coupon_used_count')
            ->take(5)
            ->get(['id', 'code', 'type', 'value', 'is_active', 'coupon_used_count']);

        return json([
            'summary' => [
                'total_coupons'         => $totalCoupons,
                'active_coupons'        => $activeCoupons,
                'inactive_coupons'      => $inactiveCoupons,
            ],
            'usage' => [
                'total_uses'            => (int) $usageStats->usage_count,
                'unique_users'          => (int) $usageStats->unique_users,
                'total_discount_amount' => round($totalDiscountAmount, 2),
            ],
            // 'most_used_coupons' => $mostUsedCoupons,
        ], trans('Coupon statistics retrieved successfully'));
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
        $chartData = WalletTransaction::whereIn('type', array_map(fn($type) => $type->value, $displayTypes))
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

    public function cashFlow(Request $request)
    {
        $period = $request->input('filters.period', 'day');

        [$currentStart, $currentEnd, $prevStart, $prevEnd] = getPeriodRange($period);

        // ✅ Current Totals
        $currentTotals = Payment::where('payment_status', PaymentStatus::PAID)
            ->whereBetween('created_at', [$currentStart, $currentEnd])
            ->selectRaw("
                SUM(total) as cash_flow,
                SUM(total - (vat_amount + shipping_cost + vendor_payout)) as profit,
                SUM(vat_amount + shipping_cost + vendor_payout) as expenses
            ")
            ->first();

        // ✅ Previous Totals
        $previousTotals = Payment::where('payment_status', PaymentStatus::PAID)
            ->whereBetween('created_at', [$prevStart, $prevEnd])
            ->selectRaw("
                SUM(total) as cash_flow,
                SUM(total - (vat_amount + shipping_cost + vendor_payout)) as profit,
                SUM(vat_amount + shipping_cost + vendor_payout) as expenses
            ")
            ->first();

        // Generate dynamic labels based on period
        [$currentLabel, $previousLabel] = match ($period) {
            'day'   => [$currentStart->format('d M Y'), $prevStart->format('d M Y')],
            'week'  => [
                $currentStart->format('d M') . ' - ' . $currentEnd->format('d M Y'),
                $prevStart->format('d M') . ' - ' . $prevEnd->format('d M Y')
            ],
            'month' => [$currentStart->format('F Y'), $prevStart->format('F Y')],
            'year'  => [$currentStart->format('Y'), $prevStart->format('Y')],
            default => ['Current', 'Previous'],
        };

        return json([
            "current" => [
                "label" => $currentLabel,
                'cash_flow' => (float) ($currentTotals->cash_flow ?? 0),
                "profit" => (float) ($currentTotals->profit ?? 0),
                "expenses" => (float) ($currentTotals->expenses ?? 0),
            ],
            "previous" => [
                "label" => $previousLabel,
                'cash_flow' => (float) ($previousTotals->cash_flow ?? 0),
                "profit" => (float) ($previousTotals->profit ?? 0),
                "expenses" => (float) ($previousTotals->expenses ?? 0),
            ]
        ]);
    }


    public function orders(): JsonResponse
    {
        /**
         * ✅ 1. Order Summary Counts (By Status)
         */
        $orderStats = OrderGroup::selectRaw("
        COUNT(*) as total_orders,
        SUM(CASE WHEN status = ? THEN 1 ELSE 0 END) as pending,
        SUM(CASE WHEN status = ? THEN 1 ELSE 0 END) as accepted,
        SUM(CASE WHEN status = ? THEN 1 ELSE 0 END) as processing,
        SUM(CASE WHEN status = ? THEN 1 ELSE 0 END) as in_the_way,
        SUM(CASE WHEN status = ? THEN 1 ELSE 0 END) as delivered,
        SUM(CASE WHEN status = ? THEN 1 ELSE 0 END) as cancelled,
        SUM(CASE WHEN status = ? THEN 1 ELSE 0 END) as completed,
        SUM(CASE WHEN status = ? THEN 1 ELSE 0 END) as failed
    ", [
            OrderStatus::PENDING->value,
            OrderStatus::ACCEPTED->value,
            OrderStatus::PROCESSING->value,
            OrderStatus::IN_THE_WAY->value,
            OrderStatus::DELIVERED->value,
            OrderStatus::CANCELLED->value,
            OrderStatus::COMPLETED->value,
            OrderStatus::FAILED->value,
        ])->first();

        /**
         * ✅ 2. Revenue Line Chart (Last 12 Months)
         */
        $revenueLine = $this->getRevenueLineChart();


        /**
         * ✅ 3. Order Status Bar Chart (Summary)
         */
        $orderStatusBar = [
            'labels' => [
                'Pending',
                'Accepted',
                'Processing',
                'In The Way',
                'Delivered',
                'Cancelled',
                'Completed',
                'Failed'
            ],
            'data' => [
                (int) $orderStats->pending,
                (int) $orderStats->accepted,
                (int) $orderStats->processing,
                (int) $orderStats->in_the_way,
                (int) $orderStats->delivered,
                (int) $orderStats->cancelled,
                (int) $orderStats->completed,
                (int) $orderStats->failed,
            ]
    ];

        /**
         * ✅ 4. Financial Summary
         */
        $financialStats = Payment::where('payable_type', OrderGroup::class)
            ->join('order_groups', 'payments.payable_id', '=', 'order_groups.id')
            ->whereIn('order_groups.status', [
                OrderStatus::DELIVERED->value,
                OrderStatus::COMPLETED->value
            ])
            ->where('payments.payment_status', PaymentStatus::PAID)
            ->selectRaw("
                SUM(payments.total) as total_revenue,
                SUM(payments.commission_amount) as total_commission
            ")
            ->first();


        /**
         * ✅ 5. Return Orders Count
         */
        $totalReturns = ReturnOrder::count();


        $newOrders = OrderGroup::where('status', OrderStatus::PENDING)
            ->latest()
            ->limit(5)
            ->get();

        /**
         * ✅ Final Clean Response
         */
        return json([
            'new_order' =>  SimpleOrderResource::collection($newOrders),
            'summary' => [
                'total_orders'  => (int) $orderStats->total_orders,
                'total_returns' => (int) $totalReturns,
            ],

            'financial' => [
                'total_revenue_from_completed_orders'    => round($financialStats->total_revenue ?? 0, 2),
                'total_commission_from_completed_orders' => round($financialStats->total_commission ?? 0, 2),
            ],

            'line_chart' => $revenueLine,

            'bar_chart' => $orderStatusBar,

        ], trans('Order statistics retrieved successfully'));
    }


    public function returnOrders(): JsonResponse
    {
        /**
         * ✅ 1. Return Order Summary Counts (By Status)
         */
        $returnStats = ReturnOrder::selectRaw("
            COUNT(*) as total_returns,
            SUM(CASE WHEN status = ? THEN 1 ELSE 0 END) as pending,
            SUM(CASE WHEN status = ? THEN 1 ELSE 0 END) as approved,
            SUM(CASE WHEN status = ? THEN 1 ELSE 0 END) as rejected,
            SUM(CASE WHEN status = ? THEN 1 ELSE 0 END) as picked,
            SUM(CASE WHEN status = ? THEN 1 ELSE 0 END) as delivered
        ", [
            ReturnStatus::PENDING->value,
            ReturnStatus::APPROVED->value,
            ReturnStatus::REJECTED->value,
            ReturnStatus::PICKED->value,
            ReturnStatus::DELIVERED->value,
        ])->first();


        /**
         * ✅ 2. Return Type Breakdown (For Pie Chart)
         */
        $returnTypeStats = ReturnOrder::selectRaw("
            SUM(CASE WHEN type = ? THEN 1 ELSE 0 END) as return_count,
            SUM(CASE WHEN type = ? THEN 1 ELSE 0 END) as exchange_count
        ", [
            ReturnType::RETURN->value,
            ReturnType::EXCHANGE->value,
        ])->first();

        $totalReturns = (int) $returnStats->total_returns;
        $returnCount = (int) $returnTypeStats->return_count;
        $exchangeCount = (int) $returnTypeStats->exchange_count;

        // Calculate percentages for pie chart
        $returnPercentage = $totalReturns > 0
            ? round(($returnCount / $totalReturns) * 100, 2)
            : 0;
        $exchangePercentage = $totalReturns > 0
            ? round(($exchangeCount / $totalReturns) * 100, 2)
            : 0;


        /**
         * ✅ 3. Return Status Bar Chart
         */
        $returnStatusBar = [
            'labels' => [
                'Pending',
                'Approved',
                'Rejected',
                'Picked',
                'Delivered'
            ],
            'data' => [
                (int) $returnStats->pending,
                (int) $returnStats->approved,
                (int) $returnStats->rejected,
                (int) $returnStats->picked,
                (int) $returnStats->delivered,
            ]
        ];

        $financialStats = DB::table('return_order_items')
            ->join('return_orders', 'return_order_items.return_order_id', '=', 'return_orders.id')
            ->where('return_orders.status', ReturnStatus::DELIVERED)
            ->where('return_orders.type', ReturnType::RETURN)
            ->selectRaw("
                SUM(return_order_items.total_price - return_order_items.commission) as total_deduction,
                SUM(return_order_items.commission + return_order_items.vat) as total_commission,
                SUM(return_order_items.total_price + return_order_items.vat) as total_refund
            ")
            ->first();

        $shippingStats = DB::table('return_order_items')
            ->join('return_orders', 'return_order_items.return_order_id', '=', 'return_orders.id')
            ->where('return_orders.status', ReturnStatus::DELIVERED)
            ->sum('return_order_items.shipping_cost');

        $totalDeductionFromVendor = $financialStats->total_deduction ?? 0;
        $totalDeductionFromPlatform = $financialStats->total_commission ?? 0;
        $totalRefundForClient = $financialStats->total_refund ?? 0;
        $totalShipping = $shippingStats ?? 0;


        /**
         * ✅ 5. Return Order Rate
         * Calculate the percentage of vendor orders that resulted in returns
         * Note: return_orders are linked to 'orders' (vendor orders), not 'order_groups'
         */
        $totalCompletedOrders = DB::table('orders')
            ->whereIn('status', [
                OrderStatus::DELIVERED->value,
                OrderStatus::RECEIVED->value
            ])
            ->count();

        $returnOrderRate = $totalCompletedOrders > 0
            ? round(($totalReturns / $totalCompletedOrders) * 100, 2)
            : 0;


        /**
         * ✅ Final Clean Response
         */
        return json([
            'summary' => [
                'total_returns'       => $totalReturns,
                // 'return_order_rate'   => $returnOrderRate . '%',
                // 'total_items_returned' => (int) $totalItemsReturned,
            ],

            'financial' => [
                'total_deduction_from_vendor'  => round($totalDeductionFromVendor, 2),
                'total_deduction_from_platform' => round($totalDeductionFromPlatform, 2),
                'total_refund_for_client'     => round($totalRefundForClient, 2),
                'total_shipping'   => round($totalShipping, 2),
            ],

            'bar_chart' => $returnStatusBar,

            'pie_chart' => [
                'labels' => ['Return', 'Exchange'],
                'data'   => [$returnPercentage, $exchangePercentage],
                'counts' => [
                    'return'   => $returnCount,
                    'exchange' => $exchangeCount,
                ],
            ],

        ], trans('Return order statistics retrieved successfully'));
    }

    protected function getRevenueLineChart(): array
    {
        $labels = [];
        $data   = [];

        // ✅ Last 12 Months Revenue
        for ($i = 11; $i >= 0; $i--) {

            $month = Carbon::now()->subMonthsNoOverflow($i);

            $labels[] = $month->format('M');

            $totalRevenue = Payment::where('payment_status', PaymentStatus::PAID)
                ->whereYear('created_at', $month->year)
                ->whereMonth('created_at', $month->month)
                ->sum('total');

            $data[] = round($totalRevenue, 2);
        }

        return [
            'labels' => $labels,
            'data'   => $data,
        ];
    }

    public function contacts(): JsonResponse
    {
        $contactStats = Contact::selectRaw(
            "COUNT(*) as total_contacts,
                SUM(CASE WHEN type = 'contact' THEN 1 ELSE 0 END) as contact,
                SUM(CASE WHEN type = 'complaint' THEN 1 ELSE 0 END) as complaint,
                SUM(CASE WHEN type = 'ticket' THEN 1 ELSE 0 END) as ticket"
        )->first();

        $replies = ContactReply::count();

        // Get top 3 users who sent the most contacts
        $topUsers = DB::table('contacts')
            ->join('users', 'contacts.user_id', '=', 'users.id')
            ->select('users.id', 'users.name', 'users.user_type', DB::raw('COUNT(contacts.id) as contact_count'))
            ->groupBy('users.id', 'users.name', 'users.user_type')
            ->orderByDesc('contact_count')
            ->limit(3)
            ->get();

        // Get ticket type breakdown
        $ticketTypeStats = Contact::where('type', 'ticket')
            ->selectRaw("
                COUNT(*) as total_tickets,
                SUM(CASE WHEN ticket_type = 'order' THEN 1 ELSE 0 END) as order_tickets,
                SUM(CASE WHEN ticket_type = 'payment' THEN 1 ELSE 0 END) as payment_tickets,
                SUM(CASE WHEN ticket_type = 'return' THEN 1 ELSE 0 END) as return_tickets,
                SUM(CASE WHEN ticket_type = 'account' THEN 1 ELSE 0 END) as account_tickets,
                SUM(CASE WHEN ticket_type = 'offer' THEN 1 ELSE 0 END) as offer_tickets,
                SUM(CASE WHEN ticket_type = 'other' THEN 1 ELSE 0 END) as other_tickets
            ")
            ->first();

        $totalContacts = (int) $contactStats->total_contacts;
        $contactCount = (int) $contactStats->contact;
        $complaintCount = (int) $contactStats->complaint;
        $ticketCount = (int) $contactStats->ticket;

        // Calculate contact/complaint/ticket percentages
        $contactPercentage = $totalContacts > 0
            ? round(($contactCount / $totalContacts) * 100, 2)
            : 0;
        $complaintPercentage = $totalContacts > 0
            ? round(($complaintCount / $totalContacts) * 100, 2)
            : 0;
        $ticketPercentage = $totalContacts > 0
            ? round(($ticketCount / $totalContacts) * 100, 2)
            : 0;

        // Calculate ticket type percentages
        $totalTickets = (int) $ticketTypeStats->total_tickets;
        $orderTickets = (int) $ticketTypeStats->order_tickets;
        $paymentTickets = (int) $ticketTypeStats->payment_tickets;
        $returnTickets = (int) $ticketTypeStats->return_tickets;
        $accountTickets = (int) $ticketTypeStats->account_tickets;
        $offerTickets = (int) $ticketTypeStats->offer_tickets;
        $otherTickets = (int) $ticketTypeStats->other_tickets;

        $ticketTypePercentages = [
            'order'   => $totalTickets > 0 ? round(($orderTickets / $totalTickets) * 100, 2) : 0,
            'payment' => $totalTickets > 0 ? round(($paymentTickets / $totalTickets) * 100, 2) : 0,
            'return'  => $totalTickets > 0 ? round(($returnTickets / $totalTickets) * 100, 2) : 0,
            'account' => $totalTickets > 0 ? round(($accountTickets / $totalTickets) * 100, 2) : 0,
            'offer'   => $totalTickets > 0 ? round(($offerTickets / $totalTickets) * 100, 2) : 0,
            'other'   => $totalTickets > 0 ? round(($otherTickets / $totalTickets) * 100, 2) : 0,
        ];

        return json([
            'summary' => [
                'total_contacts' => $totalContacts,
                'contact'        => $contactCount,
                'complaint'      => $complaintCount,
                'ticket'         => $ticketCount,
                'replied'        => (int) $replies,
            ],

            'pie_chart' => [
                'labels' => ['Contact', 'Complaint', 'Ticket'],
                'data'   => [$contactPercentage, $complaintPercentage, $ticketPercentage],
            ],

            'ticket_type_chart' => [
                'labels' => ['Order', 'Payment', 'Return', 'Account', 'Offer', 'Other'],
                'data'   => [
                    $ticketTypePercentages['order'],
                    $ticketTypePercentages['payment'],
                    $ticketTypePercentages['return'],
                    $ticketTypePercentages['account'],
                    $ticketTypePercentages['offer'],
                    $ticketTypePercentages['other'],
                ],
                'counts' => [
                    'order'   => $orderTickets,
                    'payment' => $paymentTickets,
                    'return'  => $returnTickets,
                    'account' => $accountTickets,
                    'offer'   => $offerTickets,
                    'other'   => $otherTickets,
                ],
            ],

            'top_users' => $topUsers->map(fn($user) => [
                'id'            => $user->id,
                'name'          => $user->name,
                'user_type'     => $user->user_type,
                'contact_count' => (int) $user->contact_count,
            ]),
        ], trans('Contact statistics retrieved successfully'));
    }
}
