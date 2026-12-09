# Multi-Tenant Inventory System (Laravel + MySQL)

A multi-tenant stock management API: every tenant shares one database and schema, but
queries are isolated by a global `tenant_id` scope. Stock movements are recorded under
row-level locking so concurrent writers can never oversell, and a reconciliation command
recomputes balances from the movement log.

## Quick start (Docker — recommended)

You only need Docker Desktop. No PHP, Composer or MySQL on the host.

```bash
docker compose up --build
```

This builds the app image, starts MySQL 8.4, runs the migrations, and serves the API at
**http://localhost:8000**. The MySQL container is exposed on `127.0.0.1:3307` (user
`inventory` / password `secret`) if you want to inspect it with a GUI client.

Load demo data (tenant `acme`, product `SKU-1`, two warehouses):

```bash
docker compose exec app php artisan db:seed
```

Try the API:

```bash
curl -s -X POST http://localhost:8000/api/stock-movements \
  -H "X-Tenant: acme" -H "Accept: application/json" -H "Content-Type: application/json" \
  -d '{"type":"in","product_id":1,"warehouse_id":1,"quantity":10}'

curl -s "http://localhost:8000/api/stock-levels?product_id=1" \
  -H "X-Tenant: acme" -H "Accept: application/json"
```

Run the test suite (including the 100-process concurrency test):

```bash
docker compose exec app php artisan test
```

Stop everything with `docker compose down` (add `-v` to also drop the MySQL volume).

## Local setup (without Docker)

```bash
composer install
cp .env.example .env && php artisan key:generate
# point DB_* in .env at a MySQL 8.0.16+ server (see .env.example)
php artisan migrate
php artisan serve
```

Every API request needs a tenant: send header `X-Tenant: <subdomain>` or call the API on
the tenant's subdomain (e.g. `acme.example.com`).

## API

| Method | Endpoint | Notes |
|---|---|---|
| `POST` | `/api/stock-movements` | Record `in`, `out` or `transfer`. `transfer` uses `from_warehouse_id` / `to_warehouse_id`. |
| `GET` | `/api/stock-levels` | Filter by `product_id`, `warehouse_id`; cursor-paginated. |
| `GET` | `/api/products/{sku}/history` | Paginated movement history for a SKU in the current tenant. |

Validation lives in Form Requests and responses are shaped by API Resources. Insufficient
stock returns HTTP `422` with the available/requested quantities.

## Architecture

**Multi-tenancy.** Single database, `tenant_id` on every tenant table.
`ResolveTenant` middleware resolves the tenant (header or subdomain) into a request-scoped
`CurrentTenant` singleton. The `BelongsToTenant` trait adds a global `TenantScope` (fails
closed if no tenant is set) and fills `tenant_id` on create. Raw queries and `Rule::exists`
do not use the scope, so they filter by `tenant_id` explicitly.

**Concurrency.** All writes go through `StockService::record()`:
1. One DB transaction, retried up to 3 times on deadlock.
2. The `stock_levels` row is locked with `SELECT ... FOR UPDATE` and the balance is checked
   *after* the lock, so concurrent writers on the same row are serialized. A negative result
   throws `InsufficientStockException` and rolls everything back (HTTP 422).
3. The row is locked *before* any insert. `INSERT IGNORE` is only used on the cold path (the
   first time a product/warehouse pair is touched); doing it on every write would take a
   shared lock on the duplicate index entry and deadlock against concurrent `FOR UPDATE`
   writers.
4. Transfers lock source and destination rows in ascending `warehouse_id` order (no deadlocks
   between A->B and B->A) and change both in the same transaction. The destination is stored
   in `meta` (`from_warehouse_id`, `to_warehouse_id`).
5. A `CHECK (quantity >= 0)` constraint is a last line of defense.

**Reconciliation.** `php artisan inventory:reconcile {tenant}` recomputes expected levels from
the movement log inside one consistent snapshot, compares them with `stock_levels`, and logs
every mismatch (product, warehouse, expected, actual). It is read-only, therefore idempotent
and safe to run in production.

## Indexing strategy

| Index | Serves |
|---|---|
| `stock_levels UNIQUE(tenant_id, product_id, warehouse_id)` | uniqueness, row lookup/lock, tenant+product filters, and the `product_id, warehouse_id` ordering |
| `stock_levels (tenant_id, warehouse_id, product_id)` | tenant+warehouse filter, rows already ordered by product_id |
| `stock_movements (tenant_id, product_id, created_at)` | `GET /products/{sku}/history` |
| `stock_movements (tenant_id, product_id, warehouse_id)` | reconcile aggregation |
| `products UNIQUE(tenant_id, sku)` | SKU lookup within a tenant |

`GET /api/stock-levels` orders by `(product_id, warehouse_id)`, which matches the unique
index order (no filesort), and uses **cursor pagination**: no `COUNT(*)` over 1M rows and no
deep `OFFSET`, so latency stays flat on any page. Verify with `EXPLAIN` (type `ref`/`range`,
no "Using filesort").

## Running the concurrency test

The test uses Laravel's `Concurrency` facade (process driver) to fire 100 parallel `out`
movements of quantity 1 against stock 50 in the same warehouse, then asserts exactly 50
succeed, 50 fail, and the final stock is 0. It needs a real MySQL database (row locking),
which the Docker setup provides.

```bash
docker compose exec app php artisan test --filter=ConcurrentStockTest
```

It boots 100 PHP processes, so it takes roughly 1–2 minutes and is given a 300s per-process
timeout. The full suite is `docker compose exec app php artisan test`.
