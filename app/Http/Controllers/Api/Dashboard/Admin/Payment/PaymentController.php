<?php

namespace App\Http\Controllers\Api\Dashboard\Admin\Payment;

use Carbon\Carbon;
use App\Models\Payment;
use App\Enums\PaymentStatus;
use App\Enums\PaymentMethod;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use App\Http\Controllers\Controller;
use App\Http\Resources\Api\Dashboard\Admin\Payment\PaymentResource;

class PaymentController extends Controller
{
    public function index(Request $request)
    {

        $payments = Payment::query()
            ->orderByDesc('created_at')
            ->paginate($request->per_page ?? 10);

        PaymentResource::wrap('payments');
        return json(
            PaymentResource::collection($payments)
                ->response()
                ->getData(true)
        );
    }

    public function statistics(Request $request)
    {
        $date = getDateRange($request);

        /**
         * =========================================================
         * 1️⃣ Payment Status Summary
         * =========================================================
         */
        $paymentStats = Payment::selectRaw("
        COUNT(*) as total_payments,
        SUM(CASE WHEN payment_status = ? THEN 1 ELSE 0 END) as paid,
        SUM(CASE WHEN payment_status = ? THEN 1 ELSE 0 END) as not_paid,
        SUM(CASE WHEN payment_status = ? THEN 1 ELSE 0 END) as failed,
        SUM(CASE WHEN payment_status = ? THEN 1 ELSE 0 END) as partially_paid
    ", [
            PaymentStatus::PAID->value,
            PaymentStatus::NOT_PAID->value,
            PaymentStatus::FAILED->value,
            PaymentStatus::PARTIALLY_PAID->value,
        ])->first();

        $totalPayments = (int) ($paymentStats->total_payments ?? 0);
        $paidCount     = (int) ($paymentStats->paid ?? 0);
        $notPaidCount  = (int) ($paymentStats->not_paid ?? 0);
        $failedCount   = (int) ($paymentStats->failed ?? 0);
        $partiallyPaidCount = (int) ($paymentStats->partially_paid ?? 0);

        $paidPercentage     = $totalPayments > 0 ? round(($paidCount / $totalPayments) * 100, 2) : 0;
        $notPaidPercentage  = $totalPayments > 0 ? round(($notPaidCount / $totalPayments) * 100, 2) : 0;
        $failedPercentage   = $totalPayments > 0 ? round(($failedCount / $totalPayments) * 100, 2) : 0;
        $partiallyPaidPercentage = $totalPayments > 0 ? round(($partiallyPaidCount / $totalPayments) * 100, 2) : 0;

        /**
         * =========================================================
         * 2️⃣ Financial Summary
         * =========================================================
         */
        $financialStats = Payment::selectRaw("
        SUM(total) as total_amount,
        SUM(paid_amount) as total_paid_amount,
        SUM(vendor_payout) as total_vendor_payout,
        SUM(commission_amount) as total_commission,
        SUM(vat_amount) as total_vat,
        SUM(discount) as total_discount,
        SUM(shipping_cost) as total_shipping,
        SUM(refund_amount) as total_refund
    ")->first();

        /**
         * =========================================================
         * 3️⃣ Revenue Line Chart (Last 12 Months)
         * =========================================================
         */
        $lineLabels = [];
        $lineData   = [];

        for ($i = 11; $i >= 0; $i--) {
            $month = now()->subMonthsNoOverflow($i);

            $lineLabels[] = $month->format('M Y');

            $monthlyRevenue = Payment::whereIn('payment_status', [PaymentStatus::PAID, PaymentStatus::PARTIALLY_PAID])
                ->whereYear('created_at', $month->year)
                ->whereMonth('created_at', $month->month)
                ->sum('paid_amount');

            $lineData[] = round($monthlyRevenue, 2);
        }

        /**
         * =========================================================
         * 4️⃣ Payment Method Breakdown (ALWAYS 3 METHODS)
         * =========================================================
         */
        $paymentMethods = Payment::selectRaw("
        payment_method,
        COUNT(*) as count,
        SUM(paid_amount) as total_amount
    ")
            ->whereNotNull('payment_method')
            ->groupBy('payment_method')
            ->get()
            ->keyBy(fn($row) => $row->payment_method?->value);

        // Build ALL enum cases (online, cod, wallet)
        $allMethods = collect(PaymentMethod::cases())->map(function ($enum) use ($paymentMethods) {

            $found = $paymentMethods->get($enum->value);

            return [
                'method' => $enum->value,
                'label'  => $enum->getLabel(),
                'count'  => (int) ($found->count ?? 0),
                'amount' => round(($found->total_amount ?? 0), 2),
            ];
        });

        $totalMethodCount = $allMethods->sum('count');

        $paymentMethodsChart = [
            'labels' => $allMethods->pluck('label')->toArray(),

            'data' => $allMethods->map(
                fn($m) =>
                $totalMethodCount > 0
                    ? round(($m['count'] / $totalMethodCount) * 100, 2)
                    : 0
            )->toArray(),

            'counts' => $allMethods->toArray(),
        ];

        /**
         * =========================================================
         * ✅ Final Response
         * =========================================================
         */
        return json([
            'summary' => [
                'total_payments' => $totalPayments,
                'paid'           => $paidCount,
                'not_paid'       => $notPaidCount,
                'failed'         => $failedCount,
                'partially_paid' => $partiallyPaidCount,
            ],

            'financial' => [
                'total_amount'        => round($financialStats->total_amount ?? 0, 2),
                'total_paid_amount'   => round($financialStats->total_paid_amount ?? 0, 2),
                'total_vendor_payout' => round($financialStats->total_vendor_payout ?? 0, 2),
                'total_commission'    => round($financialStats->total_commission ?? 0, 2),
                'total_vat'           => round($financialStats->total_vat ?? 0, 2),
                'total_discount'      => round($financialStats->total_discount ?? 0, 2),
                'total_shipping'      => round($financialStats->total_shipping ?? 0, 2),
                'total_refund'        => round($financialStats->total_refund ?? 0, 2),
            ],

            'pie_chart' => [
                'labels' => [
                    PaymentStatus::PAID->getLabel(),
                    PaymentStatus::NOT_PAID->getLabel(),
                    PaymentStatus::FAILED->getLabel(),
                    PaymentStatus::PARTIALLY_PAID->getLabel(),
                ],
                'data' => [
                    $paidPercentage,
                    $notPaidPercentage,
                    $failedPercentage,
                    $partiallyPaidPercentage,
                ],
                'counts' => [
                    'paid'     => $paidCount,
                    'not_paid' => $notPaidCount,
                    'failed'   => $failedCount,
                    'partially_paid' => $partiallyPaidCount,
                ],
            ],

            'line_chart' => [
                'labels' => $lineLabels,
                'data'   => $lineData,
            ],

            'payment_methods_chart' => $paymentMethodsChart,

        ], trans('Payment statistics retrieved successfully'));
    }
}
