<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Modules\Media\Traits\MediaTrait;

class ContactReply extends Model
{
    use MediaTrait;
    protected $guarded = ['id', 'created_at', 'updated_at', 'deleted_at'];

    protected array $mediaColumns = [
    'files' => [
        'is_single'  => false,
        'type'       => 'mix',
        'option'     => 'files',
        'default'    => null,
    ]
    ];

    protected $with = [
        'sender'
    ];
    public function sender(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }
}
