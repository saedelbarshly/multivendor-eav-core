<?php

namespace App\Http\Requests\Api\Dashboard\Admin\Permission;

use App\Http\Requests\ApiMasterRequest;

class PermissionRequest extends ApiMasterRequest
{
    public function authorize()
    {
        return true;
    }

    /**
     * The prefix and back_route_name are left out because the code depends on them.
     */
    public function rules()
    {
        $rules = [
            'front_route_name' => 'sometimes|nullable|string|max:255',
        ];
        foreach (config('translatable.locales') as $locale) {
            $rules[$locale . '.name'] = 'required|string|between:3,250';
        }
        return $rules;
    }
}
