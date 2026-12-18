<?php

declare(strict_types=1);

namespace App\Services\Inventory;

use App\Models\Product;
use App\Models\StockReceipt;
use App\Models\StockMovement;
use App\Pos\Enum\StockMovementType;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class LocationService
{
    public function move(int $productId, int $actor, ?int $receiptId, string $origin, int $quantity, ?string $reason, ?string $operation): void
    {
        DB::transaction(function () use ($productId, $actor, $receiptId, $origin, $quantity, $reason, $operation) {
            $product = Product::lockForUpdate()->findOrFail($productId);
            if ($operation && DB::table('location_events')->where('operation', $operation)->exists()) {
                throw ValidationException::withMessages(['operation' => __('locations.duplicate')]);
            }
            $lots = StockReceipt::where('product_id', $productId)->where('remaining_quantity', '>', 0);
            $lot = $receiptId === null ? null : $lots->lockForUpdate()->findOrFail($receiptId);
            $total = $lot?->remaining_quantity ?? ($product->stock - $lots->sum('remaining_quantity'));
            $warehouse = $lot?->warehouse_quantity ?? $product->unlotted_warehouse;
            $fromWarehouse = $origin === 'warehouse';
            $destination = $reason !== null ? 'loss' : ($fromWarehouse ? 'display' : 'warehouse');
            if ($quantity < 1 || $quantity > ($fromWarehouse ? $warehouse : $total - $warehouse)) {
                throw ValidationException::withMessages(['quantity' => __('locations.insufficient')]);
            }
            if ($destination === 'display' && $lot && $lot->expires_on->toDateString() < LotStock::today()) {
                throw ValidationException::withMessages(['quantity' => __('locations.expired')]);
            }
            $newBalance = $warehouse + ($fromWarehouse ? -$quantity : ($reason === null ? $quantity : 0));
            if ($lot) {
                $lot->warehouse_quantity = $newBalance;
                if ($reason !== null) {
                    $lot->remaining_quantity -= $quantity;
                }
                $lot->save();
            } else {
                $product->unlotted_warehouse = $newBalance;
            }
            if ($reason !== null) {
                $product->stock -= $quantity;
                StockMovement::create([
                    'product_id' => $productId, 'user_id' => $actor, 'type' => StockMovementType::out,
                    'quantity' => -$quantity, 'resulting_stock' => $product->stock,
                    'note' => __('locations.loss').': '.$reason,
                ]);
            }
            $product->save();
            DB::table('location_events')->insert([
                'reason' => $reason, 'operation' => $operation,
                'product_id' => $productId, 'receipt_id' => $receiptId, 'user_id' => $actor,
                'origin' => $origin, 'destination' => $destination, 'quantity' => $quantity,
                'created_at' => now(config('pos.timezone')),
            ]);
        });
    }
}
