<?php

namespace Modules\Media\Observers;

use Illuminate\Database\Eloquent\Model;

class UploadMediaObserver
{
    public function saved(Model $model): void
    {
        $mediaColumns = $model->mediaColumns;


        if (empty($mediaColumns)) {
            return;
        }

        $mediaInput = request()->only(array_keys($mediaColumns));


        // Filter out null/empty values to prevent deleting existing media
        $mediaInput = array_filter($mediaInput, fn($value) => !is_null($value) && $value !== '');

        if (empty($mediaInput)) {
            return;
        }
        foreach ($mediaInput as $column => $value) {
            $model->syncMedia($value, $mediaColumns[$column]['option']);
        }
    }


    public function deleting(Model $model): void
    {
        if (method_exists($model, 'media') && $model->media()->exists()) {
            $model->media()->each(function ($media) {
                $media->delete();
            });
        }
    }
}
