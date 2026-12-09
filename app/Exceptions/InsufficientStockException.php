<?php

namespace App\Exceptions;

use RuntimeException;

class InsufficientStockException extends RuntimeException
{
    public function __construct(
        public readonly int $productId,
        public readonly int $warehouseId,
        public readonly int $available,
        public readonly int $requested,
    ) {
        parent::__construct(
            "Insufficient stock for product {$productId} in warehouse {$warehouseId}: "
            . "available {$available}, requested {$requested}."
        );
    }

    public function render()
    {
        return response()->json([
            'message'      => $this->getMessage(),
            'product_id'   => $this->productId,
            'warehouse_id' => $this->warehouseId,
            'available'    => $this->available,
            'requested'    => $this->requested,
        ], 422);
    }
}