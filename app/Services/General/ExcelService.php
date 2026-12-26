<?php

namespace App\Services\General;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Log;
use Maatwebsite\Excel\Facades\Excel;
use Illuminate\Support\Facades\Storage;
use App\Excel\Imports\Product\ProductsImport;
use App\Excel\Exports\Product\ProductsTemplateExport;

class ExcelService
{
    /**
     * Download Excel template
     */
    public function downloadTemplate(int $rows = 1000)
    {
        return Excel::download(
            new ProductsTemplateExport(rows: $rows),
            'products_template.xlsx'
        );
    }

    /**
     * Import products from Excel
     */
    public function import(UploadedFile $file, int $userId)
    {
        $filename = sprintf(
            'products_%d_%s.%s',
            $userId,
            now()->format('YmdHis'),
            $file->getClientOriginalExtension()
        );

        $path = $file->storeAs('', $filename, 'imports');

        try {
            Excel::queueImport(
                new ProductsImport($userId, $path),
                $path,
                'imports'
            )->afterResponse()->onQueue('imports');


            return response()->json([
                'status'  => 'success',
                'message' => trans('Import queued successfully. You will be notified when it completes.'),
                'data' => null,
            ]);
        } catch (\Throwable $e) {
            if (Storage::disk('imports')->exists($path)) {
                Storage::disk('imports')->delete($path);
            }

            Log::error('Failed to queue import', [
                'user_id' => $userId,
                'error'   => $e->getMessage(),
            ]);

            return response()->json([
                'status'  => 'fail',
                'message' => __('Failed to import , try again later'),
                'error'   => $e->getMessage(),
            ], 422);
        }
    }
}
