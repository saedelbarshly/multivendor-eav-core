<?php

namespace App\Excel\Exports\Product\Sheets;

use App\Enums\ProductType;
use Maatwebsite\Excel\Events\AfterSheet;
use Maatwebsite\Excel\Concerns\FromArray;
use Maatwebsite\Excel\Concerns\WithTitle;
use Maatwebsite\Excel\Concerns\WithEvents;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

class ProductTypeSheet implements FromArray, WithTitle, WithEvents
{
    public function title(): string
    {
        return 'product_types';
    }

    public function array(): array
    {
        $rows = [['id', 'display']];

        foreach (ProductType::cases() as $type) {
            $rows[] = [
                $type->value,
                $type->getLabel(),
            ];
        }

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
