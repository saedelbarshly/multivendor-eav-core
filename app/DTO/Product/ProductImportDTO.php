<?php

namespace App\DTO\Product;



class ProductImportDTO
{
    public function __construct(
        public ?string $sku,
        public ?string $barcode,
        public ?string $productType,
        public ?float  $price,
        public ?int    $quantity,
        public ?int    $brandId,
        public array   $categoryIds,
        public array   $translations,
        public int     $userId
    ) {}

    public static function fromRow(array $row, int $userId): self
    {
        return new self(
            sku: self::v($row['sku'] ?? null),
            barcode: self::v($row['barcode'] ?? null),
            productType: self::v($row['product_type'] ?? null),
            price: isset($row['price']) ? (float)$row['price'] : null,
            quantity: isset($row['quantity']) ? (int)$row['quantity'] : null,
            brandId: self::id($row['brand'] ?? null),
            categoryIds: [
                'cat_1' => self::id($row['cat_1'] ?? null),
                'cat_2' => self::id($row['cat_2'] ?? null),
            ],
            translations: [
                'ar' => self::t($row, 'ar'),
                'en' => self::t($row, 'en'),
            ],
            userId: $userId
        );
    }

    private static function t(array $row, string $locale): array
    {
        return [
            'name'        => self::v($row["name_{$locale}"] ?? null),
            'description' => self::v($row["desc_{$locale}"] ?? null),
        ];
    }



    private static function id($v): ?int
    {
        if (!$v) return null;
        $id = trim(explode('-', (string)$v)[0]);
        return ctype_digit($id) ? (int)$id : null;
    }

    private static function v($v): ?string
    {
        $v = trim((string)($v ?? ''));
        return $v === '' ? null : $v;
    }
}
