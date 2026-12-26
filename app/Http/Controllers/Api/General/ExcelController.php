<?php

namespace App\Http\Controllers\Api\General;

use Illuminate\Http\Request;
use App\Http\Controllers\Controller;
use App\Services\General\ExcelService;

class ExcelController extends Controller
{
    public function __construct(protected ExcelService $svc) {}
    public function template()
    {
        return $this->svc->downloadTemplate(rows: 1000);
    }

    public function import(Request $request)
    {
        $request->validate(['file' => ['required', 'file', 'mimes:xlsx', 'max:102400'],'user_id' => ['sometimes', 'integer','exists:users,id']]);
        $userId = $request->input('user_id') ?? auth('api')->id();
        return $this->svc->import($request->file('file'), $userId);
    }
}
