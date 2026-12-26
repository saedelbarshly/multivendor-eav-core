<?php

namespace Modules\Media\Models;

use App\Enums\UserType;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\MorphTo;

class Media extends Model
{
    protected $guarded = ['id', 'created_at', 'updated_at'];

    protected $keyType = 'string';
    public $incrementing = false;

    protected $casts = [
        'metadata' => 'array',
    ];

    public function modelable(): MorphTo
    {
        return $this->morphTo(__FUNCTION__, 'model_type', 'model_id');
    }

    /**
     * The id is enough for a file that no record uses yet, because drivers upload
     * their documents before they have an account. The ids of linked files are in
     * public responses, so those take an admin, the owner of the record or the
     * user who linked the file.
     */
    public function canBeDeletedBy(?User $user): bool
    {
        if (is_null($this->model_id)) {
            return true;
        }

        if (!$user) {
            return false;
        }

        $isAllowedIn = $user->is_active && !$user->is_banned;

        if ($user->user_type === UserType::ADMIN) {
            return $user->is_super || $isAllowedIn;
        }

        return $isAllowedIn
            && in_array($user->id, [$this->uploaded_by, $this->modelable?->mediaOwnerId()]);
    }
}
