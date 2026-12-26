<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Modules\Media\Traits\MediaTrait;

class Driver extends Model
{
    use MediaTrait;    
    protected $guarded = ['id', 'created_at', 'updated_at', 'deleted_at'];

    protected array $mediaColumns = [
        'national_id' => [
            'is_single'  => true,
            'type'       => 'image',
            'option'     => 'national_id',
            'default'    => null,
        ],
        'license' => [
            'is_single'  => true,
            'type'       => 'image',
            'option'     => 'license',
            'default'    => null,
        ],
        'vehicle_registration' => [
            'is_single'  => true,
            'type'       => 'image',
            'option'     => 'vehicle_registration',
            'default'    => null,
        ],
        'vehicle_image' => [
            'is_single'  => true,
            'type'       => 'image',
            'option'     => 'vehicle_image',
            'default'    => null,
        ],
    ];

    public function user()
    {
        return $this->belongsTo(User::class);
    }
}
