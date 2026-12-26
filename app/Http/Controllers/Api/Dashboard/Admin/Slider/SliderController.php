<?php

namespace App\Http\Controllers\Api\Dashboard\Admin\Slider;

use App\Models\Slider;  
use Illuminate\Http\Request;
use App\Http\Controllers\Controller;
use App\Http\Controllers\Api\BaseApiController;
use App\Http\Requests\Api\Dashboard\Admin\Slider\SliderRequest;
use App\Http\Resources\Api\Dashboard\Admin\Slider\SliderResource;
use App\Http\Resources\Api\Dashboard\Admin\Slider\SliderDetailsResource;

class SliderController extends BaseApiController
{
    public function __construct()
    {
        parent::__construct(Slider::class, SliderResource::class,SliderDetailsResource::class, SliderRequest::class);
    }
}
