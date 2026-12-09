<?php

namespace App\Http\Requests;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use App\Support\CurrentTenant;
use Illuminate\Validation\Rule;

class StoreStockMovementRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        $tenantId = app(CurrentTenant::class)->id();

        $warehouseExists = Rule::exists('warehouses', 'id')->where('tenant_id', $tenantId);

                return [
            'type'       => ['required', Rule::in(['in', 'out', 'transfer'])],
            'product_id' => ['required', 'integer',
                Rule::exists('products', 'id')->where('tenant_id', $tenantId)],
            'quantity'   => ['required', 'integer', 'min:1', 'max:1000000'],
            'reference'  => ['nullable', 'string', 'max:255'],
            'warehouse_id' => ['required_if:type,in,out', 'nullable', 'integer', $warehouseExists],
            'from_warehouse_id' => ['required_if:type,transfer', 'nullable', 'integer', $warehouseExists],
            'to_warehouse_id'   => ['required_if:type,transfer', 'nullable', 'integer', $warehouseExists,
                'different:from_warehouse_id'],
        ];
        
    }

    public function meta(): ?array
    {
        if ($this->input('type') !== 'transfer') {
            return null;
        }

        return [
            'from_warehouse_id' => (int) $this->input('from_warehouse_id'),
            'to_warehouse_id'   => (int) $this->input('to_warehouse_id'),
        ];
    }

    public function warehouseId(): int
    {
        return (int) ($this->input('type') === 'transfer'
            ? $this->input('from_warehouse_id')
            : $this->input('warehouse_id'));
    }

    public function toWarehouseId(): ?int
    {
        return $this->input('type') === 'transfer'
            ? (int) $this->input('to_warehouse_id')
            : null;
    }
}
