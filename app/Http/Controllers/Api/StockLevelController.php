<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\ListStockLevelsRequest;
use App\Http\Resources\StockLevelResource;
use App\Models\StockLevel;

class StockLevelController extends Controller
{
    public function index(ListStockLevelsRequest $request)
    {
        $levels = StockLevel::query()
            ->when($request->filled('product_id'),   fn ($q) => $q->where('product_id', $request->integer('product_id')))
            ->when($request->filled('warehouse_id'), fn ($q) => $q->where('warehouse_id', $request->integer('warehouse_id')))
            ->orderBy('product_id')
            ->orderBy('warehouse_id')
            ->cursorPaginate($request->integer('per_page', 15));

        return StockLevelResource::collection($levels);
    }
}