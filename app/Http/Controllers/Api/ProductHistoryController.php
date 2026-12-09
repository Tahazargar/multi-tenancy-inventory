<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\ListProductHistoryRequest;
use App\Http\Resources\StockMovementResource;
use App\Models\Product;
use App\Models\StockMovement;

class ProductHistoryController extends Controller
{
    public function index(string $sku, ListProductHistoryRequest $request)
    {
        $product = Product::where('sku', $sku)->firstOrFail();

        $movements = StockMovement::where('product_id', $product->id)
            ->when($request->filled('type'), fn ($q) => $q->where('type', $request->input('type')))
            ->when($request->filled('warehouse_id'), function ($q) use ($request) {
                $w = $request->integer('warehouse_id');
                $q->where(fn ($q) => $q->where('warehouse_id', $w)->orWhere('meta->to_warehouse_id', $w));
            })
            ->when($request->filled('from'), fn ($q) => $q->where('created_at', '>=', $request->date('from')))
            ->when($request->filled('to'),   fn ($q) => $q->where('created_at', '<=', $request->date('to')->endOfDay()))
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->paginate($request->integer('per_page', 15));

        return StockMovementResource::collection($movements);
    }
}