<?php

namespace App\Console\Commands;

use Carbon\Carbon;
use App\Models\ClientCredit;
use Illuminate\Console\Command;
use App\Enums\ClientCreditStatus;
use App\Notifications\GeneralNotification;
use Illuminate\Support\Facades\Notification;
use App\Services\General\NotificationMessages;

class CheckClientCredit extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'inventory:check-client-credit';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Check for expired client credits, update their status to overdue, and notify clients';

    public function handle(): int
    {
        $this->markOverdueCredits();

        return Command::SUCCESS;
    }

    private function markOverdueCredits(): void
    {
        $now   = Carbon::now();
        $count = 0;

        ClientCredit::query()
            ->whereNotIn('status', [ClientCreditStatus::PAID, ClientCreditStatus::OVERDUE])
            ->where('expires_at', '<', $now)
            ->where('used_credit', '>', 0)
            ->with('client:id')
            ->chunkById(200, function ($credits) use (&$count) {
                foreach ($credits as $credit) {
                    $credit->update([
                        'status' => ClientCreditStatus::OVERDUE,
                    ]);

                    if ($credit->client) {
                        Notification::send(
                            $credit->client,
                            new GeneralNotification(
                                NotificationMessages::expiredClientCredit($credit)
                            )
                        );
                    }

                    $count++;
                }
            });

        $this->info("✔ {$count} client credits marked as overdue and clients notified.");
    }
}
