<?php

namespace App\Excel\Exports\Product\Sheets;

use Maatwebsite\Excel\Concerns\FromArray;
use Maatwebsite\Excel\Concerns\WithTitle;
use Maatwebsite\Excel\Concerns\WithEvents;
use Maatwebsite\Excel\Events\AfterSheet;
use PhpOffice\PhpSpreadsheet\Cell\DataValidation;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;
use PhpOffice\PhpSpreadsheet\Style\Protection;

class ProductsSheet implements FromArray, WithTitle, WithEvents
{
    public function __construct(
        public int $rows = 1000
    ) {}

    public function title(): string
    {
        return 'Products';
    }

    /**
     * ⚠️ HEADER KEYS — DO NOT CHANGE
     */
    public function array(): array
    {
        return [[
            'name_ar',
            'desc_ar',
            'name_en',
            'desc_en',
            'product_type',
            'sku',
            'barcode',
            'price',
            'quantity',
            'brand',
            'cat_1',
            'cat_2',
        ]];
    }

    public function registerEvents(): array
    {
        return [
            AfterSheet::class => function (AfterSheet $event) {

                /** @var Worksheet $sheet */
                $sheet = $event->sheet->getDelegate();

                $startRow = 2;
                $endRow   = $this->rows + 1;

                /** 1️⃣ Freeze header */
                $sheet->freezePane('A2');

                /** 2️⃣ Style header row */
                $sheet->getStyle('A1:M1')->applyFromArray([
                    'fill' => [
                        'fillType' => \PhpOffice\PhpSpreadsheet\Style\Fill::FILL_SOLID,
                        'startColor' => ['rgb' => '145c34'], // Blue background
                    ],
                    'font' => [
                        'bold' => true,
                        'color' => ['rgb' => 'FFFFFF'], // White text
                        'size' => 11,
                    ],
                    'alignment' => [
                        'horizontal' => \PhpOffice\PhpSpreadsheet\Style\Alignment::HORIZONTAL_CENTER,
                        'vertical' => \PhpOffice\PhpSpreadsheet\Style\Alignment::VERTICAL_CENTER,
                    ],
                ]);

                /** 3️⃣ Lock header row */
                $sheet->getStyle('A1:M1')
                    ->getProtection()
                    ->setLocked(Protection::PROTECTION_PROTECTED);

                /** 4️⃣ Unlock data rows */
                $sheet->getStyle("A{$startRow}:M{$endRow}")
                    ->getProtection()
                    ->setLocked(Protection::PROTECTION_UNPROTECTED);

                /** 5️⃣ Protect the sheet (NO setEnableSelection) */
                $sheet->getProtection()->setSheet(true);

                /** 6️⃣ Dropdowns */
                $dropdowns = [
                    'E' => '=product_types!$B$2:$B$1048576', // Product Type
                    'I' => '=Brands!$B$2:$B$1048576',         // Brand
                    'J' => '=category!$B$2:$B$1048576',      // Category (cat_1)
                    'K' => '=sub_category!$B$2:$B$1048576',  // SubCategory (cat_2)
                ];

                foreach ($dropdowns as $column => $formula) {
                    for ($row = $startRow; $row <= $endRow; $row++) {
                        $dv = new DataValidation();
                        $dv->setType(DataValidation::TYPE_LIST);
                        $dv->setAllowBlank(true);
                        $dv->setShowDropDown(true);
                        $dv->setFormula1($formula);

                        $sheet->getCell("{$column}{$row}")
                            ->setDataValidation($dv);
                    }
                }

                /** 7️⃣ Column widths */
                foreach (range('A', 'I') as $col) {
                    $sheet->getColumnDimension($col)->setWidth(22);
                }

                foreach (['I', 'J', 'K'] as $col) {
                    $sheet->getColumnDimension($col)->setWidth(35);
                }
            },
        ];
    }
}
