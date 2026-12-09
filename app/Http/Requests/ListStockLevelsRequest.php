<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class ListStockLevelsRequest extends FormRequest
{
    public function authorize(): bool { return true; }

    public function rules(): array
    {
        return [
            'product_id'   => ['sometimes', 'integer', 'min:1'],
            'warehouse_id' => ['sometimes', 'integer', 'min:1'],
            'per_page'     => ['sometimes', 'integer', 'min:1', 'max:100'],
        ];
    }
}