<?php

namespace App\Console\Commands;

use App\Enums\ProfileUpdateRequestStatus;
use App\Models\ProfileUpdateRequest;
use Illuminate\Console\Command;
use Illuminate\Support\Arr;
use Modules\Media\Models\Media;

class CleanAttachment extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'attachment:clean';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Command to clean unusable attachment';

    /**
     * Execute the console command.
     */
    public function handle()
    {
        // Files a vendor sent for approval are linked only after the admin accepts them
        $waiting = ProfileUpdateRequest::where('status', ProfileUpdateRequestStatus::PENDING)
            ->pluck('profile_data')
            ->flatMap(fn ($data) => array_values(Arr::only($data ?? [], ['logo', 'commercial_register_file'])))
            ->filter();

        // A day, so that nobody loses a file while still filling in a form
        $media = Media::where('is_attached', false)
            ->where('model_id', null)
            ->where('created_at', '<=', now()->subDay())
            ->where('model_type', '!=', '')
            ->whereNotIn('id', $waiting)
            ->get();

        foreach ($media as $item) {
            $item->delete();
        }
    }
}
