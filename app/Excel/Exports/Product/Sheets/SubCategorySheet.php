<?php

namespace App\Excel\Exports\Product\Sheets;

use Illuminate\Support\Facades\DB;
use Maatwebsite\Excel\Events\AfterSheet;
use Maatwebsite\Excel\Concerns\FromArray;
use Maatwebsite\Excel\Concerns\WithTitle;
use Maatwebsite\Excel\Concerns\WithEvents;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

class SubCategorySheet implements FromArray, WithTitle, WithEvents
{
    public function title(): string
    {
        return 'sub_category';
    }

    public function array(): array
    {
        $rows = [['id', 'display']];

        DB::table('categories')
            ->where('level', 2)
            ->leftJoin('category_translations as ar', function ($join) {
                $join->on('ar.category_id', '=', 'categories.id')
                    ->where('ar.locale', 'ar');
            })
            ->leftJoin('category_translations as en', function ($join) {
                $join->on('en.category_id', '=', 'categories.id')
                    ->where('en.locale', 'en');
            })
            ->select(
                'categories.id',
                DB::raw("
            CONCAT(
                categories.id,
                ' - ',
                COALESCE(ar.name, en.name, CONCAT('Category ', categories.id))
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
