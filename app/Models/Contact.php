<?php

namespace App\Models;

use App\Enums\ContactType;

use App\Enums\PriorityType;
use App\Filter\ContactFilter;
use Modules\Media\Traits\MediaTrait;
use Illuminate\Database\Eloquent\Model;
use App\Notifications\GeneralNotification;
use Illuminate\Database\Eloquent\SoftDeletes;
use App\Services\General\NotificationMessages;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Contact extends Model
{
    use MediaTrait, SoftDeletes;
    protected $guarded = ['id', 'created_at', 'updated_at', 'deleted_at'];
    protected $dates   = ['read_at'];

    protected $casts   = [
        'read_at'     => 'datetime',
        'ticket_type' => ContactType::class,
        'type'        => ContactType::class,
        'priority'    => PriorityType::class,
    ];

    protected array $mediaColumns = [
        'files' => [
            'is_single'  => false,
            'type'       => 'mix',
            'option'     => 'files',
            'default'    => null,
        ]
    ];

    protected $with = ['user'];

    protected static function boot()
    {
        parent::boot();

        static::creating(function ($model) {
            $model->ticket_number = static::generateTicketNumber();
        });

        static::created(function ($model) {
            notifySafely(supervisors(), new GeneralNotification(NotificationMessages::contact($model)));
        });
    }

    protected static function generateTicketNumber()
    {
        $number = mt_rand(100000000, 999999999);

        if (static::where('ticket_number', $number)->exists()) {
            return static::generateTicketNumber();
        }

        return (string) $number;
    }
    public function scopeFilter($query, ContactFilter $filter)
    {
        return $filter->apply($query);
    }
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
    public function replies()
    {
        return $this->hasMany(ContactReply::class, 'contact_id');
    }
}
