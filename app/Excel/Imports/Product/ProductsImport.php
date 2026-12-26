<?php

namespace App\Excel\Imports\Product;

use App\DTO\Product\ProductImportDTO;
use App\Enums\InventoryType;
use App\Models\Product;
use App\Models\User;
use App\Notifications\GeneralNotification;
use App\Services\General\NotificationMessages;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Maatwebsite\Excel\Concerns\ToCollection;
use Maatwebsite\Excel\Concerns\WithBatchInserts;
use Maatwebsite\Excel\Concerns\WithChunkReading;
use Maatwebsite\Excel\Concerns\WithEvents;
use Maatwebsite\Excel\Concerns\WithHeadingRow;
use Maatwebsite\Excel\Events\AfterImport;

class ProductsImport implements
    ToCollection,
    WithHeadingRow,
    WithChunkReading,
    WithBatchInserts,
    ShouldQueue,
    WithEvents
{
    use Queueable;

    public function __construct(
        public int $userId,
        public string $filePath
    ) {
        $this->onQueue('imports');
    }

    /** Rows per queued job (SAFE for 1M rows) */
    public function chunkSize(): int
    {
        return 200;
    }

    /** DB insert batch size */
    public function batchSize(): int
    {
        return 200;
    }

    /** Delete temp file AFTER all chunks finish */
    public function registerEvents(): array
    {
        return [
            AfterImport::class => function () {
                Storage::disk('imports')->delete($this->filePath);
                notifySafely(
                    User::find($this->userId),
                    new GeneralNotification(NotificationMessages::productsImport())
                );
            },
        ];
    }

    // -------------------------------------------------------------------------
    // Public entry point
    // -------------------------------------------------------------------------

    /** Handle ONE chunk */
    public function collection(Collection $rows): void
    {
        $timestamp = now();
        $products  = $this->parseRows($rows, $timestamp);

        if (empty($products)) {
            return;
        }

        DB::transaction(fn() => $this->persistProducts($products, $timestamp));
    }

    // -------------------------------------------------------------------------
    // Row parsing
    // -------------------------------------------------------------------------

    /**
     * Convert raw rows to validated product arrays.
     *
     * @return array<int, array<string, mixed>>
     */
    private function parseRows(Collection $rows, mixed $timestamp): array
    {
        $products = [];

        foreach ($rows as $row) {
            if ($this->isRowEmpty($row)) {
                continue;
            }

            $product = $this->parseRow($row->toArray(), $timestamp);
            if ($product !== null) {
                $products[] = $product;
            }
        }

        return $products;
    }

    /** @return array<string, mixed>|null */
    private function parseRow(array $row, mixed $timestamp): ?array
    {
        try {
            $dto = ProductImportDTO::fromRow($row, $this->userId);

            if (!$dto->sku || !$dto->categoryIds['cat_1']) {
                Log::warning('Product skipped - missing required fields', [
                    'sku'      => $dto->sku      ?? 'N/A',
                    'category' => $dto->categoryIds['cat_1'] ?? 'N/A',
                ]);
                return null;
            }

            return [
                'user_id'         => $dto->userId,
                'brand_id'        => $dto->brandId,
                'category_id'     => $dto->categoryIds['cat_1'],
                'sub_category_id' => $dto->categoryIds['cat_2'],
                'product_type'    => $dto->productType,
                'sku'             => $dto->sku,
                'barcode'         => $dto->barcode,
                'created_at'      => $timestamp,
                'updated_at'      => $timestamp,
                'translations'    => $dto->translations,
                'price'           => $dto->price,
                'quantity'        => $dto->quantity,
            ];
        } catch (\Throwable $e) {
            Log::error('Import row failed', ['error' => $e->getMessage(), 'row' => $row]);
            return null;
        }
    }

    // -------------------------------------------------------------------------
    // Persistence (runs inside a transaction)
    // -------------------------------------------------------------------------

    /** @param array<int, array<string, mixed>> $products */
    private function persistProducts(array $products, mixed $timestamp): void
    {
        $newProducts = $this->filterExistingSkus($products);

        if (empty($newProducts)) {
            Log::info('All products already exist, skipping import chunk');
            return;
        }

        $productIds = $this->insertProductsAndFetchIds($newProducts);

        [$translationBatch, $priceBatch, $inventoryBatch] =
            $this->buildRelationBatches($newProducts, $productIds, $timestamp);

        $this->bulkInsert('product_translations', $translationBatch);
        $this->bulkInsert('prices',               $priceBatch);
        $this->bulkInsert('inventories',          $inventoryBatch);

        $this->insertInventoryMovements($inventoryBatch, $timestamp);
    }

    /**
     * Remove products whose SKUs already exist in the DB.
     *
     * @param  array<int, array<string, mixed>> $products
     * @return array<int, array<string, mixed>>
     */
    private function filterExistingSkus(array $products): array
    {
        $existingSkus = DB::table('products')
            ->whereIn('sku', array_column($products, 'sku'))
            ->pluck('sku')
            ->toArray();

        return array_values(
            array_filter($products, fn($p) => !in_array($p['sku'], $existingSkus, true))
        );
    }

    /**
     * Bulk-insert product rows and return a sku→id map.
     *
     * @param  array<int, array<string, mixed>> $products
     * @return \Illuminate\Support\Collection<string, int>
     */
    private function insertProductsAndFetchIds(array $products): \Illuminate\Support\Collection
    {
        $rows = array_map(
            fn($p) => collect($p)->except(['translations', 'price', 'quantity'])->toArray(),
            $products
        );

        DB::table('products')->insert($rows);

        return DB::table('products')
            ->whereIn('sku', array_column($products, 'sku'))
            ->pluck('id', 'sku');
    }

    /**
     * Build translation, price, and inventory batch arrays in a single pass.
     *
     * @param  array<int, array<string, mixed>>         $products
     * @param  \Illuminate\Support\Collection<string,int> $productIds
     * @return array{0: array<mixed>, 1: array<mixed>, 2: array<mixed>}
     */
    private function buildRelationBatches(
        array $products,
        \Illuminate\Support\Collection $productIds,
        mixed $timestamp
    ): array {
        $translationBatch = [];
        $priceBatch       = [];
        $inventoryBatch   = [];

        foreach ($products as $product) {
            $productId = $productIds[$product['sku']] ?? null;
            if ($productId === null) {
                continue;
            }

            array_push($translationBatch, ...$this->buildTranslations($product, $productId));

            $priceRow = $this->buildPriceRow($product, $productId, $timestamp);
            if ($priceRow !== null) {
                $priceBatch[] = $priceRow;
            }

            $inventoryRow = $this->buildInventoryRow($product, $productId, $timestamp);
            if ($inventoryRow !== null) {
                $inventoryBatch[] = $inventoryRow;
            }
        }

        return [$translationBatch, $priceBatch, $inventoryBatch];
    }

    // -------------------------------------------------------------------------
    // Per-product row builders
    // -------------------------------------------------------------------------

    /**
     * @param  array<string, mixed> $product
     * @return array<int, array<string, mixed>>
     */
    private function buildTranslations(array $product, int $productId): array
    {
        $rows = [];

        foreach ($product['translations'] as $locale => $t) {
            if (empty($t['name'])) {
                continue;
            }

            $rows[] = [
                'product_id'  => $productId,
                'locale'      => $locale,
                'name'        => $t['name'],
                'description' => $t['description'],
            ];
        }

        return $rows;
    }

    /** @param array<string, mixed> $product */
    private function buildPriceRow(array $product, int $productId, mixed $timestamp): ?array
    {
        if (!$product['price']) {
            return null;
        }

        return [
            'model_id'   => $productId,
            'model_type' => Product::class,
            'price'      => $product['price'],
            'is_active'  => true,
            'created_at' => $timestamp,
            'updated_at' => $timestamp,
        ];
    }

    /** @param array<string, mixed> $product */
    private function buildInventoryRow(array $product, int $productId, mixed $timestamp): ?array
    {
        if (!$product['quantity']) {
            return null;
        }

        return [
            'model_id'         => $productId,
            'model_type'       => Product::class,
            'batch_number'     => null,
            'expiry_date'      => null,
            'initial_quantity' => $product['quantity'],
            'created_at'       => $timestamp,
            'updated_at'       => $timestamp,
        ];
    }

    // -------------------------------------------------------------------------
    // Inventory movements
    // -------------------------------------------------------------------------

    /** @param array<int, array<string, mixed>> $inventoryBatch */
    private function insertInventoryMovements(array $inventoryBatch, mixed $timestamp): void
    {
        if (empty($inventoryBatch)) {
            return;
        }

        $inventoryIds = DB::table('inventories')
            ->whereIn('model_id', array_column($inventoryBatch, 'model_id'))
            ->where('model_type', Product::class)
            ->orderBy('id', 'desc')
            ->pluck('id', 'model_id');

        $movementBatch = $this->buildMovementBatch($inventoryBatch, $inventoryIds, $timestamp);

        $this->bulkInsert('inventory_movements', $movementBatch);
    }

    /**
     * @param  array<int, array<string, mixed>>         $inventoryBatch
     * @param  \Illuminate\Support\Collection<int, int> $inventoryIds
     * @return array<int, array<string, mixed>>
     */
    private function buildMovementBatch(
        array $inventoryBatch,
        Collection $inventoryIds,
        mixed $timestamp
    ): array {
        $rows = [];

        foreach ($inventoryBatch as $inventory) {
            $inventoryId = $inventoryIds[$inventory['model_id']] ?? null;
            if ($inventoryId === null) {
                continue;
            }

            $rows[] = [
                'model_id'     => $inventory['model_id'],
                'model_type'   => Product::class,
                'inventory_id' => $inventoryId,
                'type'         => InventoryType::IN->value,
                'quantity'     => $inventory['initial_quantity'],
                'created_at'   => $timestamp,
                'updated_at'   => $timestamp,
            ];
        }

        return $rows;
    }

    // -------------------------------------------------------------------------
    // Helpers
    // -------------------------------------------------------------------------

    /** @param array<int, array<string, mixed>> $rows */
    private function bulkInsert(string $table, array $rows): void
    {
        foreach (array_chunk($rows, $this->batchSize()) as $chunk) {
            DB::table($table)->insert($chunk);
        }
    }

    /** Skip empty rows */
    private function isRowEmpty(mixed $row): bool
    {
        foreach (['sku', 'barcode', 'name_en', 'price'] as $key) {
            if (!empty(trim((string) data_get($row, $key)))) {
                return false;
            }
        }

        return true;
    }
}
