<?php

namespace Tests\Feature;

use App\Enums\UserType;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Mockery\MockInterface;
use Modules\Notification\Services\FcmClient;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class NotificationTest extends TestCase
{
    use RefreshDatabase;

    #[DataProvider('walletMessages')]
    public function test_a_wallet_push_uses_the_language_of_the_client(string $adminLocale, string $clientLocale, string $title, string $body): void
    {
        $client = $this->createClient($clientLocale);
        $client->devices()->create(['device_token' => 'token-1', 'device_type' => 'android', 'status' => true]);

        $sent = [];
        $this->mock(FcmClient::class, function (MockInterface $mock) use (&$sent) {
            $mock->shouldReceive('send')->andReturnUsing(function (array $payload) use (&$sent) {
                $sent[] = $payload['message']['notification'];

                return true;
            });
        });

        $this->depositAsAdmin($client, $adminLocale);

        $this->assertSame([['title' => $title, 'body' => $body]], $sent);
    }

    #[DataProvider('walletMessages')]
    public function test_a_wallet_notification_is_listed_in_the_language_of_the_client(string $adminLocale, string $clientLocale, string $title, string $body): void
    {
        $client = $this->createClient($clientLocale);

        $this->depositAsAdmin($client, $adminLocale);

        $this->actingAs($client, 'api')
            ->withHeaders(['user-type' => 'client', 'agent-token' => 'test-token', 'Accept-Language' => $clientLocale])
            ->getJson('/api/app/client/notifications')
            ->assertOk()
            ->assertJsonFragment(['title' => $title, 'body' => $body]);
    }

    public function test_every_notification_text_has_an_arabic_translation(): void
    {
        $source = file_get_contents(app_path('Services/General/NotificationMessages.php'));
        preg_match_all("/^\s*'(?:title|body)'\s*=>\s*'([^']+)'/m", $source, $texts);
        $arabic = json_decode(file_get_contents(lang_path('ar.json')), true);

        $this->assertNotEmpty($texts[1]);
        $this->assertSame([], array_values(array_diff(array_unique($texts[1]), array_keys($arabic))));
    }

    public static function walletMessages(): array
    {
        $arabic = ['اكتمل إيداع المحفظة', 'تمت إضافة مبلغ 50.00 إلى محفظتك.'];
        $english = ['Wallet deposit completed', 'An amount of 50.00 has been added to your wallet.'];

        return [
            'English admin, Arabic client' => ['en', 'ar', ...$arabic],
            'Arabic admin, English client' => ['ar', 'en', ...$english],
        ];
    }

    private function createClient(string $locale): User
    {
        return User::factory()->create([
            'user_type' => UserType::CLIENT,
            'is_active' => true,
            'is_notify' => true,
            'locale'    => $locale,
        ]);
    }

    private function depositAsAdmin(User $client, string $locale): void
    {
        $admin = User::factory()->create(['user_type' => UserType::ADMIN, 'is_super' => true, 'is_active' => true]);

        $this->actingAs($admin, 'api')
            ->withHeaders(['user-type' => 'admin', 'Accept-Language' => $locale])
            ->postJson('/api/dashboard/admin/wallets/transaction', [
                'user_id'   => $client->id,
                'type'      => 'deposit',
                'amount'    => 50,
                'reference' => 'test-1',
            ])
            ->assertCreated();
    }
}
