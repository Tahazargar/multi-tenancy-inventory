<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use App\Models\Concerns\BelongsToTenant;

class StockLevel extends Model
{
    use BelongsToTenant;

    protected $fillable = ['tenant_id', 'product_id', 'warehouse_id', 'quantity'];
}
