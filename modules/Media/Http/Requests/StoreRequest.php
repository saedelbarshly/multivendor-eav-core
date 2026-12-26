<?php

namespace Modules\Media\Http\Requests;
use Illuminate\Validation\Rule;
use Illuminate\Support\Facades\DB;
use App\Http\Requests\ApiMasterRequest;
use Modules\Media\Services\ModelService;

class StoreRequest extends ApiMasterRequest
{
    public function authorize()
    {
        return true;
    }

    public function rules()
    {
        $modelService = new ModelService();
        $model =  $modelService->modelNames();
        $res = array_map(fn($model) => current((array) $model), $model);

        return [
            'file'                  => ['required', 'file','max:102400'],
            'media_type'            => ['required', Rule::in(['image', 'video', 'audio' ,'file'])],
            'model'                 => ['required', Rule::in($res)],
            'deleted_media'         => ['sometimes', 'string', Rule::exists('media', 'id')],
            'width'                 => ['sometimes', 'numeric'],
            'height'                => ['sometimes', 'numeric'],
            'quality'               => ['sometimes', 'numeric', 'min:1', 'max:100'],
            'generate_thumbnail'    => ['sometimes', 'boolean'],
            'generate_slh'          => ['sometimes', 'boolean'],
        ];
    }
}
