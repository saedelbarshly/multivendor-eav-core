<?php

namespace App\Excel\Exports\Product\Sheets;

use Illuminate\Support\Facades\DB;
use Maatwebsite\Excel\Events\AfterSheet;
use Maatwebsite\Excel\Concerns\FromArray;
use Maatwebsite\Excel\Concerns\WithTitle;
use Maatwebsite\Excel\Concerns\WithEvents;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

class BrandSheet implements FromArray, WithTitle, WithEvents
{
    public function title(): string
    {
        return 'Brands';
    }

    public function array(): array
    {
        $rows = [['id', 'display']];

        DB::table('brands')
            ->leftJoin('brand_translations as ar', function ($join) {
                $join->on('ar.brand_id', '=', 'brands.id')
                    ->where('ar.locale', 'ar');
            })
            ->leftJoin('brand_translations as en', function ($join) {
                $join->on('en.brand_id', '=', 'brands.id')
                    ->where('en.locale', 'en');
            })
            ->select(
                'brands.id',
                DB::raw("
            CONCAT(
                brands.id,
                ' - ',
                COALESCE(ar.name, en.name, CONCAT('Brand ', brands.id))
            ) as display
        ")
            )
            ->orderBy(DB::raw("COALESCE(ar.name, en.name)"))
            ->get()
            ->each(function ($row) use (&$rows) {
                $rows[] = [
                    $row->id,
                    $row->display,
                ];
            });
        return $rows;
    }

    public function registerEvents(): array
    {
        return [
            AfterSheet::class => function (AfterSheet $event) {
                /** @var Worksheet $sheet */
                $sheet = $event->sheet->getDelegate();
                $sheet->setSheetState(Worksheet::SHEETSTATE_HIDDEN);
                $sheet->freezePane('A2');
            },
        ];
    }
}
