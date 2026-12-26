<?php

namespace App\Console\Commands;

use App\Enums\InventoryType;
use App\Models\Inventory;
use App\Models\InventoryMovement;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class CheckExpiredInventory extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'inventory:check-expired';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Check for expired inventory batches and mark available quantities as expired';

    /**
     * Execute the console command.
     */
    public function handle()
    {
        $this->info('Checking for expired inventory batches...');

        // Get all inventory batches that have expired and haven't been fully processed
        $expiredInventories = Inventory::whereNotNull('expiry_date')
            ->where('expiry_date', '<', now())
            ->get();

        if ($expiredInventories->isEmpty()) {
            $this->info('No expired inventory batches found.');
            return Command::SUCCESS;
        }

        $processedCount = 0;
        $totalExpiredQty = 0;

        DB::transaction(function () use ($expiredInventories, &$processedCount, &$totalExpiredQty) {
            foreach ($expiredInventories as $inventory) {
                // Calculate available quantity for this batch
                $availableQty = $inventory->available_quantity;

                // Skip if no available quantity
                if ($availableQty <= 0) {
                    continue;
                }

                // Create inventory movement for expired quantity
                InventoryMovement::create([
                    'inventory_id' => $inventory->id,
                    'model_type' => $inventory->model_type,
                    'model_id' => $inventory->model_id,
                    'type' => InventoryType::EXPIRED,
                    'quantity' => $availableQty,
                    'notes' => 'Automatically marked as expired on ' . now()->format('Y-m-d H:i:s'),
                ]);

                $processedCount++;
                $totalExpiredQty += $availableQty;

                $this->line("Batch ID {$inventory->id}: Marked {$availableQty} units as expired (Expiry: {$inventory->expiry_date->format('Y-m-d')})");
            }
        });

        $this->info("✅ Processed {$processedCount} expired inventory batches.");
        $this->info("📦 Total expired quantity: {$totalExpiredQty} units.");

        return Command::SUCCESS;
    }
}
