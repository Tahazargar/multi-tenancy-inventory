<?php

namespace App\Console\Commands;

use App\Models\Tenant;
use App\Support\CurrentTenant;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class ReconcileInventory extends Command
{
    protected $signature = 'inventory:reconcile {tenant : Tenant id or subdomain}';
    protected $description = 'Recompute stock_levels from stock_movements and log discrepancies (read-only).';

    public function handle(CurrentTenant $current): int
    {
        $tenant = Tenant::where('id', $this->argument('tenant'))
            ->orWhere('subdomain', $this->argument('tenant'))
            ->first();

        if (! $tenant) {
            $this->error('Tenant not found.');
            return self::FAILURE;
        }

        return $current->runAs($tenant, fn () => $this->reconcile($tenant->id));
    }

    private function reconcile(int $tenantId): int
    {
        $discrepancies = 0;

        DB::transaction(function () use ($tenantId, &$discrepancies) {
            $expected = DB::table(DB::raw('(
                    SELECT product_id, warehouse_id,
                           CASE type WHEN "in" THEN quantity ELSE -quantity END AS delta
                    FROM stock_movements WHERE tenant_id = ?
                    UNION ALL
                    SELECT product_id,
                           CAST(JSON_UNQUOTE(JSON_EXTRACT(meta, "$.to_warehouse_id")) AS UNSIGNED),
                           quantity
                    FROM stock_movements WHERE tenant_id = ? AND type = "transfer"
                ) m'))
                ->setBindings([$tenantId, $tenantId])
                ->selectRaw('product_id, warehouse_id, SUM(delta) AS expected')
                ->groupBy('product_id', 'warehouse_id')
                ->get()
                ->keyBy(fn ($r) => "{$r->product_id}:{$r->warehouse_id}");

            $seen = [];
            foreach (DB::table('stock_levels')->where('tenant_id', $tenantId)->cursor() as $level) {
                $key = "{$level->product_id}:{$level->warehouse_id}";
                $seen[$key] = true;
                $exp = (int) ($expected[$key]->expected ?? 0);

                if ($exp !== (int) $level->quantity) {
                    $discrepancies++;
                    $this->logDiscrepancy($tenantId, $level->product_id, $level->warehouse_id, $exp, $level->quantity);
                }
            }

            foreach ($expected as $key => $row) {
                if (! isset($seen[$key]) && (int) $row->expected !== 0) {
                    $discrepancies++;
                    $this->logDiscrepancy($tenantId, $row->product_id, $row->warehouse_id, (int) $row->expected, 0);
                }
            }
        });

        $this->info("Reconciliation finished: {$discrepancies} discrepancies.");

        return $discrepancies === 0 ? self::SUCCESS : self::FAILURE;
    }

    private function logDiscrepancy(int $tenantId, int $product, int $warehouse, int $expected, int $actual): void
    {
        Log::warning('Stock discrepancy', compact('tenantId', 'product', 'warehouse', 'expected', 'actual'));
        $this->warn("product {$product} / warehouse {$warehouse}: expected {$expected}, actual {$actual}");
    }
}