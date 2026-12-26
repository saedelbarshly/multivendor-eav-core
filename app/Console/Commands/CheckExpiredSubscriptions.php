<?php
namespace App\Console\Commands;
use Carbon\Carbon;
use App\Models\Subscription;
use Illuminate\Console\Command;
use App\Enums\SubscriptionStatus;
use Illuminate\Support\Facades\Log;
use App\Notifications\GeneralNotification;
use Illuminate\Support\Facades\Notification;
use App\Services\General\NotificationMessages;

class CheckExpiredSubscriptions extends Command
{
     /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'subscription:check-expired';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Check for expired subscriptions and notify users';
    public function handle(): int
    {
        $this->notifyExpiringTomorrow();
        $this->expireActiveSubscriptions();

        return Command::SUCCESS;
    }

    private function notifyExpiringTomorrow(): void
    {
        $start = Carbon::tomorrow()->startOfDay();
        $end   = Carbon::tomorrow()->endOfDay();

        $count = 0;

        Subscription::query()
            ->where('status', SubscriptionStatus::ACTIVE)
            ->whereBetween('end_at', [$start, $end])
            ->with('user:id') // load only what you need
            ->chunkById(200, function ($subscriptions) use (&$count) {
                foreach ($subscriptions as $subscription) {
                    if (! $subscription->user) {
                        continue;
                    }

                    Notification::send(
                        $subscription->user,
                        new GeneralNotification(
                            NotificationMessages::subscriptionExpiringTomorrow($subscription)
                        )
                    );

                    $count++;

                    // Log::channel('subscription')->info(
                    //     "[Subscription:{$subscription->id}] Expiry reminder sent (User: {$subscription->user_id})"
                    // );
                }
            });

        $this->info("✔ {$count} subscriptions expiring tomorrow were notified.");
    }

    private function expireActiveSubscriptions(): void
    {
        $now   = Carbon::now();
        $count = 0;

        Subscription::query()
            ->where('status', SubscriptionStatus::ACTIVE)
            ->where('end_at', '<=', $now)
            ->with('user:id')
            ->chunkById(200, function ($subscriptions) use (&$count) {
                foreach ($subscriptions as $subscription) {
                    $subscription->update([
                        'status' => SubscriptionStatus::EXPIRED,
                    ]);

                    if ($subscription->user) {
                        Notification::send(
                            $subscription->user,
                            new GeneralNotification(
                                NotificationMessages::expiredSubscription($subscription)
                            )
                        );
                    }

                    $count++;

                    // Log::channel('subscription')->info(
                    //     "[Subscription:{$subscription->id}] Expired (User: {$subscription->user_id})"
                    // );
                }
            });

        $this->info("✔ {$count} subscriptions marked as expired.");
    }
}
