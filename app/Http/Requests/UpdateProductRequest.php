<?php

namespace App\Http\Requests;

use App\Models\Product;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateProductRequest extends FormRequest
{

    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        if ($this->has('sku') && is_string($this->input('sku'))) {
            $this->merge([
                'sku' => strtoupper(trim($this->input('sku'))),
            ]);
        }
    }

    public function rules(): array
    {
        return [
            'name' => ['sometimes', 'required', 'string', 'max:255'],
            'description' => ['sometimes', 'nullable', 'string', 'max:5000'],
            'price' => ['sometimes', 'required', 'numeric', 'between:0.01,999999999.99'],
            'stock_quantity' => ['sometimes', 'required', 'integer', 'between:0,2147483647'],
            'sku' => [
                'sometimes',
                'required',
                'string',
                'max:100',
                Rule::unique('products', 'sku')->ignore($this->currentProductId()),
            ],
            'category_id' => ['sometimes', 'required', 'integer', 'exists:categories,id'],
            'supplier_ids' => ['sometimes', 'nullable', 'array', 'max:'.config('inventory.max_suppliers')],
            'supplier_ids.*' => ['integer', 'distinct', 'exists:suppliers,id'],
        ];
    }

    protected function currentProductId(): int|string|null
    {
        $product = $this->route('product');

        return $product instanceof Product ? $product->getKey() : $product;
    }
}
