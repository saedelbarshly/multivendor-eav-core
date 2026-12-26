<?php

namespace Tests\Feature;

use App\Enums\UserType;
use App\Models\Contact;
use App\Models\Merchant;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class VendorContactOwnershipTest extends TestCase
{
    use RefreshDatabase;

    private const CONTACTS = '/api/dashboard/vendor/contacts';

    private User $vendor;

    protected function setUp(): void
    {
        parent::setUp();

        $this->vendor = Merchant::factory()->create()->user;

        $this->withHeader('user-type', UserType::VENDOR->value);
        $this->actingAs($this->vendor, 'api');
    }

    #[DataProvider('contactRoutes')]
    public function test_a_contact_of_another_user_is_not_found(string $method, string $url, array $payload = []): void
    {
        $contact = $this->contactOf(Merchant::factory()->create()->user);
        $before = $this->contactTables();

        $response = $this->json($method, self::CONTACTS . str_replace('{id}', $contact->id, $url), $this->fill($payload, $contact));

        $this->assertSame(404, $response->status(), $response->content());
        $response->assertJsonPath('status', 'fail')->assertJsonPath('data', null);
        $this->assertEquals($before, $this->contactTables());
    }

    public static function contactRoutes(): array
    {
        return [
            'show'   => ['GET', '/{id}'],
            'reply'  => ['POST', '/reply', ['contact_id' => '{id}', 'reply' => 'Hello']],
            'delete' => ['DELETE', '/{id}'],
        ];
    }

    public function test_the_list_has_only_own_contacts(): void
    {
        $contact = $this->contactOf($this->vendor);
        $this->contactOf(Merchant::factory()->create()->user);

        $this->getJson(self::CONTACTS)->assertOk()->assertJsonPath('data.contacts.*.id', [$contact->id]);
    }

    public function test_a_vendor_can_read_their_own_contact(): void
    {
        $contact = $this->contactOf($this->vendor);
        $contact->replies()->create(['user_id' => $this->vendor->id, 'reply' => 'First reply']);

        $this->getJson(self::CONTACTS . "/{$contact->id}")
            ->assertOk()
            ->assertJsonPath('data.message', 'Private message')
            ->assertJsonPath('data.replies.0.reply', 'First reply');
    }

    public function test_a_vendor_can_reply_to_their_own_contact(): void
    {
        $contact = $this->contactOf($this->vendor);

        $this->postJson(self::CONTACTS . '/reply', ['contact_id' => $contact->id, 'reply' => 'Hello'])->assertOk();

        $this->assertDatabaseHas('contact_replies', ['contact_id' => $contact->id, 'user_id' => $this->vendor->id, 'reply' => 'Hello']);
        $this->assertNotNull($contact->fresh()->read_at);
    }

    public function test_a_vendor_can_delete_their_own_contact(): void
    {
        $contact = $this->contactOf($this->vendor);

        $this->deleteJson(self::CONTACTS . "/{$contact->id}")->assertOk();

        $this->assertSoftDeleted($contact);
    }

    private function contactOf(User $user): Contact
    {
        return Contact::create(['user_id' => $user->id, 'name' => 'Sender', 'message' => 'Private message']);
    }

    private function fill(array $payload, Contact $contact): array
    {
        return array_map(fn ($value) => $value === '{id}' ? $contact->id : $value, $payload);
    }

    private function contactTables(): array
    {
        return array_map(fn ($table) => DB::table($table)->orderBy('id')->get()->all(), ['contacts', 'contact_replies']);
    }
}
