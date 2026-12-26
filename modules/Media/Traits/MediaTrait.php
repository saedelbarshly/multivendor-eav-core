<?php

namespace Modules\Media\Traits;

use Modules\Media\Models\Media;
use Modules\Media\Observers\UploadMediaObserver;
use Illuminate\Support\Collection;
use Illuminate\Database\Eloquent\Relations\MorphMany;

trait MediaTrait
{
    public static function bootMediaTrait()
    {
        static::observe(UploadMediaObserver::class);
    }

    protected function getMediaColumnsAttribute()
    {
        return $this->mediaColumns;
    }

    public function media(): MorphMany
    {
        return $this->morphMany(Media::class, 'model');
    }

    /**
     * The user this record belongs to, who can delete its files. A model that
     * keeps its owner somewhere else overrides this.
     */
    public function mediaOwnerId(): ?int
    {
        return $this->getAttribute('user_id');
    }

    /**
     * Link uploaded files to this record. It is safe to call twice with the
     * same ids. A single column drops the file it had before.
     */
    public function syncMedia(array|string $ids, string $option): void
    {
        $files = Media::whereIn('id', array_filter((array) $ids))
            ->get()
            // A file that belongs to another record stays there
            ->filter(fn (Media $media) => is_null($media->model_id)
                || ($media->model_type === $this->getMorphClass() && $media->model_id == $this->getKey()));

        if ($files->isEmpty()) {
            return;
        }

        if ($this->mediaColumns[$option]['is_single'] ?? false) {
            // One by one, so that MediaObserver deletes the files too
            $this->media()
                ->where('option', $option)
                ->whereKeyNot($files->modelKeys())
                ->get()
                ->each(fn (Media $media) => $media->delete());
        }

        $files->each(fn (Media $media) => $media->update([
            'model_type'  => $this->getMorphClass(),
            'model_id'    => $this->getKey(),
            'is_attached' => true,
            'option'      => $option,
            'uploaded_by' => auth('api')->id() ?? $media->uploaded_by,
        ]));

        $this->unsetRelation('media');
    }

    // public function getMediaAttribute($options = null)
    // {
    //     return Media::where('model_id', $this->id)
    //         ->where('model_type', get_class($this))
    //         ->get()
    //         ->map(function ($media) {
    //             return [
    //                 'id'        => $media->id,
    //                 'path'      => asset('storage/' . $media->path . '/' . $media->name),
    //                 'type'      => $media->type,
    //                 'option'    => $media->option
    //             ];
    //         });
    // }

    public function __get($key)
    {
        if (isset($this->mediaColumns[$key])) {
            return $this->getMediaForKey($key);
        }

        return parent::__get($key);
    }

    /**
     * isset() and "??" end up here. Without it, "$brand->image ?? null" never sees
     * the file. (Not __isset, because the Translatable trait has its own.)
     */
    public function offsetExists($offset): bool
    {
        if (isset($this->mediaColumns[$offset])) {
            return !is_null($this->getMediaForKey($offset));
        }

        return parent::offsetExists($offset);
    }

    protected function getMediaForKey($key)
    {
        $isSingle = $this->mediaColumns[$key]['is_single'] ?? false;

        $files = $this->getMediaFiles($key);

        if ($isSingle) {
            $media = $files->first();

            if ($media) {
                return [
                    'id'     => $media->id,
                    'path'   => asset('storage/' . trim($media->path, '/') . '/' . $media->name),
                    'type'   => $media->type,
                    'option' => $media->option,
                ];
            }

            if (isset($this->mediaColumns[$key]['default']) && $this->mediaColumns[$key]['default']) {
                return [
                    'id'     => null,
                    'path'   => $this->mediaColumns[$key]['default'],
                    'type'   => $this->mediaColumns[$key]['type'] ?? 'image',
                    'option' => $key,
                ];
            }
            return null;
        }

        // Multiple images (return collection)
        return $files->map(function ($media) {
            return [
                'id'     => $media->id,
                'path'   => asset('storage/' . trim($media->path, '/') . '/' . $media->name),
                'type'   => $media->type,
                'option' => $media->option,
            ];
        });
    }

    /**
     * The files of a column, newest first. Lists should load the relation with
     * with('media'), otherwise each record runs its own query here.
     */
    private function getMediaFiles(string $key): Collection
    {
        if ($this->relationLoaded('media')) {
            return $this->getRelation('media')->where('option', $key)->sortByDesc('created_at')->values();
        }

        return $this->media()->where('option', $key)->latest()->get();
    }

    /**
     * Optionally, a helper to get all media grouped by option.
     */
    public function getAllMediaByOption(): array
    {
        $media = [];

        foreach ($this->mediaColumns as $option => $isMultiple) {
            $media[$option] = $this->{$option};
        }

        return $media;
    }
}
