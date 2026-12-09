<?php

namespace App\Services;

use App\Exceptions\InsufficientStockException;
use App\Models\StockLevel;
use App\Models\StockMovement;
use App\Support\CurrentTenant;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

class StockService
{
    public function __construct(private CurrentTenant $tenant) {}

    public function record(
        string $type,
        int $productId,
        int $quantity,
        ?int $warehouseId = null,
        ?int $toWarehouseId = null,
        ?string $reference = null,
    ): StockMovement {
        if ($quantity < 1) {
            throw new InvalidArgumentException('Quantity must be positive.');
        }

        return DB::transaction(function () use (
            $type, $productId, $quantity, $warehouseId, $toWarehouseId, $reference
        ) {
            return match ($type) {
                'in'       => $this->handleIn($productId, $warehouseId, $quantity, $reference),
                'out'      => $this->handleOut($productId, $warehouseId, $quantity, $reference),
                'transfer' => $this->handleTransfer($productId, $warehouseId, $toWarehouseId, $quantity, $reference),
                default    => throw new InvalidArgumentException("Unknown movement type: {$type}"),
            };
        }, attempts: 3);
    }

    private function handleIn(int $productId, int $warehouseId, int $qty, ?string $ref): StockMovement
    {
        $level = $this->lockLevel($productId, $warehouseId);
        $this->apply($level, +$qty);

        return $this->createMovement('in', $productId, $warehouseId, $qty, $ref);
    }

    private function handleOut(int $productId, int $warehouseId, int $qty, ?string $ref): StockMovement
    {
        $level = $this->lockLevel($productId, $warehouseId);
        $this->apply($level, -$qty);

        return $this->createMovement('out', $productId, $warehouseId, $qty, $ref);
    }

    private function handleTransfer(
        int $productId, int $fromId, int $toId, int $qty, ?string $ref
    ): StockMovement {
        if ($fromId === $toId) {
            throw new InvalidArgumentException('Source and destination warehouses must differ.');
        }

        $levels = [];
        foreach ([$fromId, $toId] as $id) {
            $levels[$id] = null;
        }
        $ids = [$fromId, $toId];
        sort($ids);
        foreach ($ids as $id) {
            $levels[$id] = $this->lockLevel($productId, $id);
        }

        $this->apply($levels[$fromId], -$qty);
        $this->apply($levels[$toId], +$qty);

        return $this->createMovement('transfer', $productId, $fromId, $qty, $ref, [
            'from_warehouse_id' => $fromId,
            'to_warehouse_id'   => $toId,
        ]);
    }

    private function lockLevel(int $productId, int $warehouseId): StockLevel
    {
        $tenantId = $this->tenant->id();

        $level = fn () => StockLevel::withoutGlobalScopes()->where([
            'tenant_id'    => $tenantId,
            'product_id'   => $productId,
            'warehouse_id' => $warehouseId,
        ]);

        // Common path: the row already exists, so go straight for the row lock.
        // Doing INSERT IGNORE here would take a shared lock on the duplicate
        // index entry first and deadlock against concurrent FOR UPDATE writers.
        $existing = $level()->lockForUpdate()->first();

        if ($existing) {
            return $existing;
        }

        // Cold path: create the row, then lock it. This only runs when the
        // product/warehouse pair has never been touched.
        StockLevel::withoutGlobalScopes()->insertOrIgnore([
            'tenant_id'    => $tenantId,
            'product_id'   => $productId,
            'warehouse_id' => $warehouseId,
            'quantity'     => 0,
            'updated_at'   => now(),
        ]);

        return $level()->lockForUpdate()->firstOrFail();
    }

    private function apply(StockLevel $level, int $delta): void
    {
        $new = $level->quantity + $delta;

        if ($new < 0) {
            throw new InsufficientStockException(
                $level->product_id, $level->warehouse_id, $level->quantity, abs($delta)
            );
        }

        $level->quantity = $new;
        $level->save();
    }

    private function createMovement(
        string $type, int $productId, int $warehouseId, int $qty, ?string $ref, ?array $meta = null
    ): StockMovement {
        return StockMovement::create([
            'type'         => $type,
            'product_id'   => $productId,
            'warehouse_id' => $warehouseId,
            'quantity'     => $qty,
            'reference'    => $ref,
            'meta'         => $meta,
        ]);
    }
}
