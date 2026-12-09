<?php

namespace Database\Seeders;

use App\Models\Product;
use App\Models\Tenant;
use App\Models\User;
use App\Models\Warehouse;
use App\Support\CurrentTenant;
use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    use WithoutModelEvents;

    /**
     * Seed the application's database.
     */
    public function run(): void
    {
        $tenant = Tenant::firstOrCreate(
            ['subdomain' => 'acme'],
            ['name' => 'Acme Corp'],
        );

        app(CurrentTenant::class)->set($tenant);

        Product::firstOrCreate(
            ['tenant_id' => $tenant->id, 'sku' => 'SKU-1'],
            ['name' => 'Widget', 'unit_price' => 1000],
        );

        Warehouse::firstOrCreate(
            ['tenant_id' => $tenant->id, 'name' => 'Main'],
            ['location' => 'Montreal'],
        );

        Warehouse::firstOrCreate(
            ['tenant_id' => $tenant->id, 'name' => 'Overflow'],
            ['location' => 'Laval'],
        );

        User::firstOrCreate(
            ['email' => 'test@example.com'],
            ['name' => 'Test User', 'password' => 'password'],
        );
    }
}
