<?php

namespace App\Models;

use App\Casts\ModelCast;
use App\Traits\RelationResolver;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Modules\Media\Traits\MediaTrait;

class Message extends Model
{
    use MediaTrait, RelationResolver {
        RelationResolver::__get insteadof MediaTrait;
    }
    
    protected $table = 'messages';
    protected $guarded = ['id', 'created_at', 'updated_at', 'deleted_at'];
    protected $casts = [
        'read_at'   => 'datetime',
        'user_data' => ModelCast::class . ':' . \App\Models\User::class,
    ];

    protected array $resolvedRelations = ['user' => 'user_data'];
    protected array $mediaColumns = [
        'attachments' => [
            'is_single' => false,
            'type'      => 'image',
            'option'    => 'attachments',
            'default'    => null,
        ]
    ];

    // Override __get to handle both traits
    public function __get($key)
    {
        // First check if it's a media column
        if (isset($this->mediaColumns[$key])) {
            return $this->getMediaForKey($key);
        }
        
        // Then use RelationResolver's __get logic
        if (\Illuminate\Support\Str::startsWith($key, 'resolved')) {
            $relation = \Illuminate\Support\Str::camel(\Illuminate\Support\Str::after($key, 'resolved'));
            $map = property_exists($this, 'resolvedRelations') ? $this->resolvedRelations : [];
            $backupColumn = $map[$relation] ?? "{$relation}_data";
            return $this->resolveRelationOrData($relation, $backupColumn);
        }
        
        return parent::__get($key);
    }


    public function order(): BelongsTo
    {
        return $this->belongsTo(OrderGroup::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }



}
