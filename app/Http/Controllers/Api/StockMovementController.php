<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\StoreStockMovementRequest;
use App\Http\Resources\StockMovementResource;
use App\Services\StockService;

class StockMovementController extends Controller
{
    public function store(StoreStockMovementRequest $request, StockService $stock)
    {
        $movement = $stock->record(
            type: $request->validated('type'),
            productId: (int) $request->validated('product_id'),
            quantity: (int) $request->validated('quantity'),
            warehouseId: $request->warehouseId(),
            toWarehouseId: $request->toWarehouseId(),
            reference: $request->validated('reference'),
        );

        return (new StockMovementResource($movement))
            ->response()
            ->setStatusCode(201);
    }
}