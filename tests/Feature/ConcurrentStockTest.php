<?php
// tests/Feature/ConcurrentStockTest.php
namespace Tests\Feature;

use App\Exceptions\InsufficientStockException;
use App\Models\Product;
use App\Models\StockLevel;
use App\Models\StockMovement;
use App\Models\Tenant;
use App\Models\Warehouse;
use App\Services\StockService;
use App\Support\CurrentTenant;
use Illuminate\Foundation\Testing\DatabaseTruncation;
use Illuminate\Support\Facades\Concurrency;
use Tests\TestCase;

class ConcurrentStockTest extends TestCase
{
    use DatabaseTruncation;

    public function test_100_concurrent_outs_against_50_stock(): void
    {
        $tenant = Tenant::create(['name' => 'Acme', 'subdomain' => 'acme']);
        app(CurrentTenant::class)->set($tenant);

        $product   = Product::create(['sku' => 'SKU-1', 'name' => 'Widget', 'unit_price' => 10]);
        $warehouse = Warehouse::create(['name' => 'Main', 'location' => 'Montreal']);

        app(StockService::class)->record('in', $product->id, 50, $warehouse->id);

        [$tenantId, $productId, $warehouseId] = [$tenant->id, $product->id, $warehouse->id];

        $task = function () use ($tenantId, $productId, $warehouseId): bool {
            app(CurrentTenant::class)->set(Tenant::findOrFail($tenantId));

            try {
                app(StockService::class)->record('out', $productId, 1, $warehouseId);
                return true;
            } catch (InsufficientStockException) {
                return false;
            }
        };

        $results = Concurrency::driver('process')->run(array_fill(0, 100, $task), timeout: 300);

        $this->assertCount(100, $results);
        $this->assertSame(50, count(array_filter($results)), 'exactly 50 should succeed');
        $this->assertSame(50, count(array_filter($results, fn ($r) => $r === false)), 'exactly 50 should fail');

        $this->assertSame(0, StockLevel::where('product_id', $productId)->value('quantity'));
        // 1 "in" + 50 successful "out"; failed attempts left no trace (rolled back)
        $this->assertSame(51, StockMovement::where('product_id', $productId)->count());
    }

    public function test_transfer_is_atomic_and_rejects_overdraw(): void
    {
        $tenant = Tenant::create(['name' => 'Acme', 'subdomain' => 'acme']);
        app(CurrentTenant::class)->set($tenant);

        $product = Product::create(['sku' => 'SKU-1', 'name' => 'Widget', 'unit_price' => 10]);
        $a = Warehouse::create(['name' => 'A']);
        $b = Warehouse::create(['name' => 'B']);

        $stock = app(StockService::class);
        $stock->record('in', $product->id, 10, $a->id);
        $stock->record('transfer', $product->id, 4, $a->id, $b->id);

        $this->assertSame(6, StockLevel::where(['product_id' => $product->id, 'warehouse_id' => $a->id])->value('quantity'));
        $this->assertSame(4, StockLevel::where(['product_id' => $product->id, 'warehouse_id' => $b->id])->value('quantity'));

        $this->expectException(InsufficientStockException::class);
        $stock->record('transfer', $product->id, 100, $a->id, $b->id);
    }
}
