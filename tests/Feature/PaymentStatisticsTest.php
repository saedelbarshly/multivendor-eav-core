<?php

namespace Tests\Feature;

use App\Enums\PaymentMethod;
use App\Enums\PaymentStatus;
use App\Enums\UserType;
use App\Models\Payment;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PaymentStatisticsTest extends TestCase
{
    use RefreshDatabase;

    public function test_every_status_is_counted(): void
    {
        $this->payment(PaymentStatus::PAID, 100);
        $this->payment(PaymentStatus::PAID, 100);
        $this->payment(PaymentStatus::NOT_PAID, 0);
        $this->payment(PaymentStatus::FAILED, 0);
        // A deferred order: the shipping is paid and the rest is owed
        $this->payment(PaymentStatus::PARTIALLY_PAID, 10);

        $data = $this->statistics();

        $counts = ['paid' => 2, 'not_paid' => 1, 'failed' => 1, 'partially_paid' => 1];
        $this->assertEquals(['total_payments' => 5] + $counts, $data['summary']);
        $this->assertEquals($counts, $data['pie_chart']['counts']);
        $this->assertSame(['Paid', 'Not Paid', 'Failed', 'Partially Paid'], $data['pie_chart']['labels']);
        $this->assertEquals([40, 20, 20, 20], $data['pie_chart']['data']);
    }

    public function test_the_paid_part_is_in_the_revenue(): void
    {
        $this->payment(PaymentStatus::PAID, 100);
        $this->payment(PaymentStatus::PARTIALLY_PAID, 10);

        $data = $this->statistics();

        $this->assertEquals(110, last($data['line_chart']['data']));
        $this->assertEquals(110, $data['financial']['total_paid_amount']);
    }

    public function test_the_statistics_of_no_payments_are_zero(): void
    {
        $data = $this->statistics();

        $this->assertSame(0, $data['summary']['partially_paid']);
        $this->assertEquals([0, 0, 0, 0], $data['pie_chart']['data']);
    }

    private function payment(PaymentStatus $status, float $paid): void
    {
        Payment::create(['payment_status' => $status, 'payment_method' => PaymentMethod::ONLINE, 'total' => 100, 'paid_amount' => $paid]);
    }

    private function statistics(): array
    {
        $this->actingAs(User::factory()->create(['user_type' => UserType::ADMIN, 'is_active' => true, 'is_super' => true]), 'api');

        return $this->getJson('/api/dashboard/admin/payments/statistics', ['user-type' => 'admin'])->assertOk()->json('data');
    }
}
