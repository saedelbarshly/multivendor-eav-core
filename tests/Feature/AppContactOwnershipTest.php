<?php

namespace Tests\Feature;

use App\Enums\UserType;
use App\Models\Contact;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * The support contacts of the client and driver apps.
 */
class AppContactOwnershipTest extends TestCase
{
    use RefreshDatabase;

    #[DataProvider('contactRoutes')]
    public function test_a_contact_of_another_user_is_not_found(string $app, string $method, string $url, array $payload = []): void
    {
        $contact = $this->contactOf($this->user($app));
        $this->actingIn($app, $this->user($app));

        $this->assertRefused(404, $app, $method, $url, $payload, $contact);
    }

    #[DataProvider('contactRoutes')]
    public function test_a_guest_cannot_reach_a_contact(string $app, string $method, string $url, array $payload = []): void
    {
        $contact = $this->contactOf($this->user($app));
        $this->actingIn($app);

        $this->assertRefused(401, $app, $method, $url, $payload, $contact);
    }

    public static function contactRoutes(): array
    {
        $routes = [];

        foreach (['client', 'driver'] as $app) {
            $routes["$app show"] = [$app, 'GET', '/{id}'];
            $routes["$app reply"] = [$app, 'POST', '/reply', ['contact_id' => '{id}', 'reply' => 'Hello']];
            $routes["$app delete"] = [$app, 'DELETE', '/{id}'];
        }

        return $routes;
    }

    /**
     * The contacts of all guests have no user, so a list for "no user" would show them all.
     */
    #[DataProvider('apps')]
    public function test_a_guest_cannot_list_the_contacts_of_guests(string $app): void
    {
        $this->contactOf(null);
        $this->actingIn($app);

        $this->getJson($this->contactsUrl($app))->assertUnauthorized();
    }

    /**
     * The email rule looks up the domain, so this stops at the validation: past the login check.
     */
    public function test_a_guest_of_the_client_app_may_send_a_contact(): void
    {
        $this->actingIn('client');

        $this->postJson($this->contactsUrl('client'), [])
            ->assertUnprocessable()
            ->assertJsonPath('message', 'Contact type is required');
    }

    #[DataProvider('apps')]
    public function test_the_list_has_only_own_contacts(string $app): void
    {
        $user = $this->user($app);
        $contact = $this->contactOf($user);
        $this->contactOf($this->user($app));
        $this->contactOf(null);
        $this->actingIn($app, $user);

        $this->getJson($this->contactsUrl($app))->assertOk()->assertJsonPath('data.contacts.*.id', [$contact->id]);
    }

    #[DataProvider('apps')]
    public function test_a_user_can_read_their_own_contact(string $app): void
    {
        $contact = $this->contactOf($user = $this->user($app));
        $contact->replies()->create(['user_id' => $user->id, 'reply' => 'First reply']);
        $this->actingIn($app, $user);

        $this->getJson($this->contactsUrl($app, "/{$contact->id}"))
            ->assertOk()
            ->assertJsonPath('data.message', 'Private message')
            ->assertJsonPath('data.replies.0.reply', 'First reply');
    }

    #[DataProvider('apps')]
    public function test_a_user_can_reply_to_their_own_contact(string $app): void
    {
        $contact = $this->contactOf($user = $this->user($app));
        $this->actingIn($app, $user);

        $this->postJson($this->contactsUrl($app, '/reply'), ['contact_id' => $contact->id, 'reply' => 'Hello'])->assertOk();

        $this->assertDatabaseHas('contact_replies', ['contact_id' => $contact->id, 'user_id' => $user->id, 'reply' => 'Hello']);
        $this->assertNotNull($contact->fresh()->read_at);
    }

    #[DataProvider('apps')]
    public function test_a_user_can_delete_their_own_contact(string $app): void
    {
        $contact = $this->contactOf($user = $this->user($app));
        $this->actingIn($app, $user);

        $this->deleteJson($this->contactsUrl($app, "/{$contact->id}"))->assertOk();

        $this->assertSoftDeleted($contact);
    }

    public static function apps(): array
    {
        return ['client' => ['client'], 'driver' => ['driver']];
    }

    private function assertRefused(int $status, string $app, string $method, string $url, array $payload, Contact $contact): void
    {
        $fill = fn ($value) => str_replace('{id}', $contact->id, $value);
        $before = $this->contactTables();

        $response = $this->json($method, $this->contactsUrl($app, $fill($url)), array_map($fill, $payload));

        $this->assertSame($status, $response->status(), $response->content());
        $response->assertJsonPath('status', 'fail')->assertJsonPath('data', null);
        $this->assertEquals($before, $this->contactTables());
    }

    private function actingIn(string $app, ?User $user = null): void
    {
        $this->withHeaders(['user-type' => $app, 'Agent-Token' => 'any-text']);

        if ($user) {
            $this->actingAs($user, 'api');
        }
    }

    private function user(string $app): User
    {
        return User::factory()->create(['user_type' => UserType::from($app), 'is_active' => true]);
    }

    private function contactOf(?User $user): Contact
    {
        return Contact::create(['user_id' => $user?->id, 'name' => 'Sender', 'message' => 'Private message']);
    }

    private function contactsUrl(string $app, string $path = ''): string
    {
        return "/api/app/$app/contacts$path";
    }

    private function contactTables(): array
    {
        return array_map(fn ($table) => DB::table($table)->orderBy('id')->get()->all(), ['contacts', 'contact_replies']);
    }
}
