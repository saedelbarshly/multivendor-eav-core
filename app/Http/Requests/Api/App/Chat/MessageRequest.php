<?php

namespace App\Http\Requests\Api\App\Chat;

use App\Enums\UserType;
use App\Http\Requests\ApiMasterRequest;
use Illuminate\Validation\Rule;

class MessageRequest extends ApiMasterRequest
{
    public function authorize(): true
    {
        return true;
    }

    public function rules(): array
    {
        $user = auth('api')->user();
        $userType = $user?->user_type;
        
        // Determine which field to check based on user type
        $orderValidation = match ($userType) {
            UserType::DRIVER => Rule::exists('order_groups', 'id')->where('driver_id', $user->id),
            UserType::CLIENT => Rule::exists('order_groups', 'id')->where('client_id', $user->id),
            default => Rule::exists('order_groups', 'id'),
        };
        
        return [
            'orderId'       => ['required', $orderValidation],
            'type'          => 'required|in:text,file,image,video,audio',
            'message'       => 'required_if:type,text|string',
            'media.media'   => ['required_if:type,file,image,video,audio', Rule::exists('media', 'id')],
        ];
    }
}
