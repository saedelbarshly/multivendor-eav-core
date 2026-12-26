<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Modules\Notification\Services\FcmClient;
use Modules\Notification\Broadcasting\Payloads\AndroidPayload;
use Modules\Notification\Broadcasting\Payloads\IosPayload;

class SendFcm extends Command
{
    protected $signature = 'fcm:send 
                            {token : FCM device token} 
                            {device : android|ios}
                            {--title=Test Notification : Notification title}
                            {--body=This is a test FCM message : Notification body}';

    protected $description = 'Send test FCM notification using the Notification module';

    public function __construct(
        protected FcmClient $fcmClient
    ) {
        parent::__construct();
    }

    public function handle()
    {
        $token  = $this->argument('token');
        $device = $this->argument('device');
        $title  = $this->option('title');
        $body   = $this->option('body');

        if (!in_array($device, ['android', 'ios'])) {
            $this->error('❌ Device type must be android or ios');
            return Command::FAILURE;
        }

        // Build notification data
        $data = [
            'title'       => $title,
            'body'        => $body,
            'notify_type' => 'test',
            'notify_id'   => null,
        ];

        try {
            // Build platform-specific payload
            $payload = match ($device) {
                'android' => AndroidPayload::build($token, $data),
                'ios'     => IosPayload::build($token, $data),
            };

            // Send via FcmClient
            $this->fcmClient->send($payload);

            $this->info("✅ FCM sent successfully to {$device}");
            $this->line("   Title: {$title}");
            $this->line("   Body: {$body}");

            return Command::SUCCESS;
        } catch (\Throwable $e) {
            $this->error("❌ FCM failed to send");
            $this->error("   Error: {$e->getMessage()}");

            return Command::FAILURE;
        }
    }
}
