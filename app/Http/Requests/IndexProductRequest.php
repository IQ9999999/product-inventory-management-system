<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class IndexProductRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        $maxPriceRules = ['sometimes', 'nullable', 'numeric', 'between:0,999999999.99'];

        if ($this->filled('min_price')) {
            $maxPriceRules[] = 'gte:min_price';
        }

        return [
            'category_id' => ['sometimes', 'nullable', 'integer', 'exists:categories,id'],
            'min_price' => ['sometimes', 'nullable', 'numeric', 'between:0,999999999.99'],
            'max_price' => $maxPriceRules,
            'stock_level' => ['sometimes', 'nullable', 'in:in_stock,low_stock,out_of_stock'],
            'page' => ['sometimes', 'nullable', 'integer', 'min:1'],
        ];
    }

    public function messages(): array
    {
        return [
            'category_id.integer' => 'The category_id filter must be an integer.',
            'category_id.exists' => 'The selected category_id does not exist.',
            'min_price.numeric' => 'The min_price filter must be a number.',
            'min_price.between' => 'The min_price filter must be between 0 and 999999999.99.',
            'max_price.numeric' => 'The max_price filter must be a number.',
            'max_price.between' => 'The max_price filter must be between 0 and 999999999.99.',
            'max_price.gte' => 'The max_price filter must be greater than or equal to min_price.',
            'stock_level.in' => 'The stock_level filter must be one of: in_stock, low_stock, out_of_stock.',
            'page.integer' => 'The page parameter must be a positive integer.',
            'page.min' => 'The page parameter must be a positive integer.',
        ];
    }
}
