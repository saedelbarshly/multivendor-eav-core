<?php

namespace Tests\Feature;

use App\Enums\WithdrawalStatus;
use App\Models\User;
use App\Models\Wallet;
use App\Models\WithdrawalRequest;
use App\Services\General\WithdrawalService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * Each request model is loaded twice before the first answer, like two admins
 * who open the same request and answer it at the same moment.
 */
class WithdrawalServiceTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    private User $admin;

    private Wallet $wallet;

    protected function setUp(): void
    {
        parent::setUp();

        $this->user = User::factory()->create();
        $this->admin = User::factory()->create();
        $this->wallet = $this->user->wallet()->create(['balance' => 160]);
    }

    #[DataProvider('answers')]
    public function test_a_request_is_answered_once(string $first, string $second, float $balance): void
    {
        $request = $this->service()->create($this->user, 80);
        $other = $this->service()->create($this->user, 80);
        $copy = WithdrawalRequest::find($request->id);

        $this->answer($first, $request);

        $error = null;
        try {
            $this->answer($second, $copy);
        } catch (\Exception $e) {
            $error = $e->getMessage();
        }

        $this->assertStringContainsString('Only pending withdrawal requests', (string) $error);
        $this->wallet->refresh();
        $this->assertEquals($balance, $this->wallet->balance);
        $this->assertEquals(80, $this->wallet->hold_balance);
        $this->assertSame(WithdrawalStatus::PENDING, $other->refresh()->status);
    }

    public static function answers(): array
    {
        return [
            'approve twice'       => ['approve', 'approve', 80],
            'reject twice'        => ['reject', 'reject', 160],
            'approve then reject' => ['approve', 'reject', 80],
            'reject then approve' => ['reject', 'approve', 160],
        ];
    }

    private function answer(string $answer, WithdrawalRequest $request): void
    {
        $this->service()->{$answer}($request, $this->admin, 'note');
    }

    private function service(): WithdrawalService
    {
        return WithdrawalService::make($this->user);
    }
}
