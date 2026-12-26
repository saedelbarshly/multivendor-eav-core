<?php

namespace App\Jobs;

use App\Models\IncompleteRegistration;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Redis;

class HandleRegistrationStepJob implements ShouldQueue
{
    use Queueable;

    /**
     * Create a new job instance.
     */
    public function __construct(
        public string $step,
        public array $meta = []
    )
    {}

    /**
     * Execute the job.
     */
    public function handle(): void
    {
        try {
            $key = "reg:step:{$this->meta['token']}";
            $data = json_decode(Redis::get($key), true) ?? [];

            $data = array_merge($data, $this->meta);

            Redis::setex($key, (3600), json_encode($data));

            $data_for_update = [
                'steps_done'      => $data,
                'last_step'       => $this->step,
                'last_updated_at' => now(),
                'expires_at'      => now()->addDay(),
            ];

            if (isset($this->meta['expires_at'])) {
                $data_for_update['expires_at'] = $this->meta['expires_at'];
            }

            IncompleteRegistration::query()->updateOrCreate(
                [
                    'token' => $this->meta['token'] ?? null,
                ],
                $data_for_update
            );
        } catch (\Exception $e) {
            log_activity('error', [
                'message' => 'Failed to handle registration step',
                'step'    => $this->step,
                'meta'    => $this->meta,
                'error'   => $e->getMessage(),
            ]);
        }
    }
}
