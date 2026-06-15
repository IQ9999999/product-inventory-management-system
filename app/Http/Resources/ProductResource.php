<?php

namespace App\Http\Resources;

use App\Models\Product;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class ProductResource extends JsonResource
{

    public function toArray(Request $request): array
    {
        return [
            'id'             => $this->id,
            'name'           => $this->name,
            'description'    => $this->description,

            'price'          => $this->formatted_price,
            'stock_quantity' => (int) $this->stock_quantity,
            'sku'            => $this->sku,

            'stock_level'    => $this->stockLevel(),

            'category'       => new CategoryResource($this->whenLoaded('category')),

            'suppliers'      => SupplierResource::collection($this->whenLoaded('suppliers')),
            'created_at'     => $this->created_at?->toIso8601String(),
            'updated_at'     => $this->updated_at?->toIso8601String(),
        ];
    }

    protected function stockLevel(): string
    {
        $quantity  = (int) $this->stock_quantity;
        $threshold = (int) config('inventory.low_stock_threshold', 10);

        return match (true) {
            $quantity === 0          => 'out_of_stock',
            $quantity <= $threshold  => 'low_stock',
            default                  => 'in_stock',
        };
    }
}
