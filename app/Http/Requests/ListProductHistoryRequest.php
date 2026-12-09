<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class ListProductHistoryRequest extends FormRequest
{
    public function authorize(): bool { return true; }

    public function rules(): array
    {
        return [
            'warehouse_id' => ['sometimes', 'integer', 'min:1'],
            'type'         => ['sometimes', Rule::in(['in', 'out', 'transfer'])],
            'from'         => ['sometimes', 'date'],
            'to'           => ['sometimes', 'date', 'after_or_equal:from'],
            'per_page'     => ['sometimes', 'integer', 'min:1', 'max:100'],
        ];
    }
}