<?php

namespace Tests\Feature;

use App\Enums\ClientCreditStatus;
use App\Enums\DeferredInvoiceStatus;
use App\Enums\PaymentMethod;
use App\Enums\UserType;
use App\Models\ClientCredit;
use App\Models\DeferredInvoice;
use App\Models\Merchant;
use App\Models\Order;
use App\Models\OrderGroup;
use App\Models\Rate;
use App\Models\Search;
use App\Models\User;
use App\Services\General\PaymentService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** A client sees and changes only their own data */
class ClientDataOwnershipTest extends TestCase
{
    use RefreshDatabase;

    private const CLIENT = '/api/app/client';

    private User $owner;

    private User $other;

    protected function setUp(): void
    {
        parent::setUp();

        [$this->owner, $this->other] = User::factory(2)->create(['user_type' => UserType::CLIENT, 'is_active' => true])->all();
        $this->withHeaders(['user-type' => 'client', 'Agent-Token' => 'any-text']);
    }

    public function test_an_order_is_shown_to_its_client(): void
    {
        $group = $this->orderGroup();

        $this->actingAs($this->owner, 'api')->getJson(self::CLIENT . "/orders/{$group->id}")
            ->assertOk()
            ->assertJsonPath('data.id', $group->id);
    }

    public function test_an_order_is_hidden_from_other_clients(): void
    {
        $group = $this->orderGroup();

        $this->actingAs($this->other, 'api')->getJson(self::CLIENT . "/orders/{$group->id}")->assertNotFound();
    }

    public function test_credits_are_shown_to_their_client(): void
    {
        $invoice = $this->invoiceWithCredit();

        $this->actingAs($this->owner, 'api')->getJson(self::CLIENT . "/deferred-invoices/{$invoice->id}/credits")
            ->assertOk()
            ->assertJsonCount(1, 'data.credits');
    }

    public function test_credits_are_hidden_from_other_clients(): void
    {
        $invoice = $this->invoiceWithCredit();

        $this->actingAs($this->other, 'api')->getJson(self::CLIENT . "/deferred-invoices/{$invoice->id}/credits")->assertNotFound();
    }

    public function test_only_the_client_of_an_order_rates_it(): void
    {
        $rating = [
            'order_group_id' => $this->orderGroup()->id,
            'rateable_type' => 'vendor',
            'rateable_id' => Merchant::factory()->create()->user_id,
            'rating' => 1,
        ];

        $this->actingAs($this->other, 'api')->postJson(self::CLIENT . '/orders/rate', $rating)->assertStatus(422);

        $this->assertSame(0, Rate::count());
    }

    public function test_a_search_is_deleted_by_its_client_only(): void
    {
        $search = Search::create(['user_id' => $this->owner->id, 'keyword' => 'rice']);

        $this->actingAs($this->other, 'api')->deleteJson(self::CLIENT . "/search/{$search->id}")->assertNotFound();

        $this->assertModelExists($search);
    }

    private function orderGroup(): OrderGroup
    {
        $group = OrderGroup::create(['number' => 'ORDG-1', 'client_id' => $this->owner->id, 'delivery_method' => 'delivery']);
        Order::create(['order_group_id' => $group->id, 'vendor_id' => Merchant::factory()->create()->user_id, 'total' => 115]);
        app(PaymentService::class)->create($group, PaymentMethod::COD);

        return $group;
    }

    private function invoiceWithCredit(): DeferredInvoice
    {
        $invoice = DeferredInvoice::create(['user_id' => $this->owner->id, 'status' => DeferredInvoiceStatus::ACCEPTED]);
        ClientCredit::create([
            'deferred_invoice_id' => $invoice->id,
            'client_id' => $this->owner->id,
            'vendor_id' => Merchant::factory()->create()->user_id,
            'credit_limit' => 500,
            'status' => ClientCreditStatus::ACTIVE,
        ]);

        return $invoice;
    }
}
