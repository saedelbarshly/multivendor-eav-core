<?php

namespace Modules\Media\Observers;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Modules\Media\Models\Media;

class MediaObserver
{
    public function creating(Media $model): void
    {
        if (empty($model->id)) {
            $model->id = (string) Str::uuid();
        }
    }

    public function deleted(Media $model): void
    {
        // After the commit, so a change that is rolled back keeps its files
        DB::afterCommit(fn () => $this->deleteFiles($model));
    }

    /**
     * Delete the file with its thumbnail and streams. The paths match the ones
     * MediaService saves to.
     */
    private function deleteFiles(Media $model): void
    {
        $folder = pathinfo((string) $model->name, PATHINFO_FILENAME);

        if ($folder === '') {
            return;
        }

        $disk = Storage::disk($model->disk ?? 'public');
        $basePath = trim((string) $model->path, '/');

        $disk->delete($basePath . '/' . $model->name);

        if ($model->thumbnail_name) {
            $disk->delete('thumbnails/' . $basePath . '/' . $model->thumbnail_name);
        }

        $disk->deleteDirectory($basePath . '/hls/' . $folder);
    }
}
