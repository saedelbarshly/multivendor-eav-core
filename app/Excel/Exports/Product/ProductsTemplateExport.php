<?php

namespace App\Excel\Exports\Product;

use App\Excel\Exports\Product\Sheets\{BrandSheet, ProductsSheet, CategorySheet, SubCategorySheet, ProductTypeSheet};
use Maatwebsite\Excel\Concerns\WithMultipleSheets;

class ProductsTemplateExport implements WithMultipleSheets
{
    public function __construct(
        public int $rows = 1000
    ) {}

    public function sheets(): array
    {
        return [
            new ProductsSheet($this->rows),
            new BrandSheet(),
            new CategorySheet(),
            new SubCategorySheet(),
            new ProductTypeSheet(),
        ];
    }
}
