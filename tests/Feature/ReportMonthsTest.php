<?php

namespace Tests\Feature;

use App\Enums\PaymentStatus;
use App\Enums\UserType;
use App\Http\Controllers\Api\Dashboard\Admin\Home\HomeController;
use App\Models\Order;
use App\Models\Payment;
use App\Models\Product;
use App\Models\User;
use App\Services\Dashboard\Report\AdminProductService;
use App\Services\Dashboard\Report\ProductService;
use App\Services\Dashboard\Report\SubOrderService;
use App\Services\Dashboard\Report\VendorProductService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * One month back from the 31st can land in the same month. A chart then shows
 * that month twice and skips the one before it.
 */
class ReportMonthsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo('2026-12-31 12:00:00');
        $this->actingAs(User::factory()->create(['user_type' => UserType::ADMIN, 'is_active' => true, 'is_super' => true]), 'api');
    }

    #[DataProvider('charts')]
    public function test_a_chart_shows_each_month_once(string $class, string $method, array $arguments, string $path): void
    {
        $chart = (fn () => $this->{$method}(...$arguments))->call(app($class));

        $this->assertMonths(data_get($chart, $path));
    }

    public static function charts(): array
    {
        return [
            'home, users'      => [HomeController::class, 'usersGrowth', [User::class, 'created_at', 'users', UserType::CLIENT], 'monthly.labels'],
            'home, revenue'    => [HomeController::class, 'getRevenueLineChart', [], 'labels'],
            'admin products'   => [AdminProductService::class, 'getTimeBasedStats', [Product::class, 'created_at', 'products'], 'monthly.labels'],
            'products'         => [ProductService::class, 'getTimeBasedStats', [Product::class, 'created_at', 'products'], 'monthly.labels'],
            'vendor products'  => [VendorProductService::class, 'getTimeBasedStats', [Product::class, 'created_at', 'products'], 'monthly.labels'],
            'orders'           => [SubOrderService::class, 'getTimeBasedStats', [Order::class, 'created_at', 'orders', null], 'monthly.labels'],
            'orders by status' => [SubOrderService::class, 'getStatusTrend', [Order::class, ['new' => ['pending']], null], 'labels'],
        ];
    }

    public function test_the_subscriptions_chart_shows_each_month_once(): void
    {
        $response = app(HomeController::class)->subscription()->getData(true);

        $labels = collect($response['data'])->dot()->filter(fn ($value) => is_string($value) && preg_match('/^[A-Z][a-z]{2} 2026$/', $value));
        $this->assertMonths($labels->values()->all());
    }

    public function test_the_payments_chart_has_the_revenue_of_every_month(): void
    {
        $this->travelTo('2026-11-15');
        Payment::create(['payment_status' => PaymentStatus::PAID, 'total' => 100, 'paid_amount' => 100]);
        $this->travelTo('2026-12-31');

        $chart = $this->getJson('/api/dashboard/admin/payments/statistics', ['user-type' => 'admin'])->assertOk()->json('data.line_chart');

        $this->assertMonths($chart['labels']);
        $this->assertEquals([0, 0, 0, 0, 0, 0, 0, 0, 0, 0, 100, 0], $chart['data']);
    }

    public function test_the_month_before_december_is_november(): void
    {
        [$start, $end, $previousStart, $previousEnd] = getPeriodRange('month');

        $this->assertSame('2026-12-01', $start->toDateString());
        $this->assertSame('2026-12-31', $end->toDateString());
        $this->assertSame('2026-11-01', $previousStart->toDateString());
        $this->assertSame('2026-11-30', $previousEnd->toDateString());
    }

    /** The labels are "Dec" or "Dec 2026", and the chart ends with December */
    private function assertMonths(array $labels): void
    {
        $months = ['Jan', 'Feb', 'Mar', 'Apr', 'May', 'Jun', 'Jul', 'Aug', 'Sep', 'Oct', 'Nov', 'Dec'];

        $this->assertNotEmpty($labels);
        $this->assertSame(array_slice($months, -count($labels)), array_map(fn ($label) => substr($label, 0, 3), $labels));
    }
}
