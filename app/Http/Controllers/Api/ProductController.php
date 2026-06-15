<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\IndexProductRequest;
use App\Http\Requests\StoreProductRequest;
use App\Http\Requests\UpdateProductRequest;
use App\Http\Resources\ProductCollection;
use App\Http\Resources\ProductResource;
use App\Models\Product;
use App\Services\ProductFilter;
use App\Services\ProductService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Response;
use OpenApi\Attributes as OA;

class ProductController extends Controller
{
    public function __construct(
        private readonly ProductService $products,
    ) {
    }

    #[OA\Get(
        path: '/api/products',
        operationId: 'listProducts',
        summary: 'List products with optional filtering and pagination',
        security: [['sanctum' => []]],
        tags: ['Products'],
        parameters: [
            new OA\Parameter(name: 'category_id', in: 'query', required: false, description: 'Filter by category id', schema: new OA\Schema(type: 'integer')),
            new OA\Parameter(name: 'min_price', in: 'query', required: false, description: 'Minimum price (inclusive)', schema: new OA\Schema(type: 'number', format: 'float', minimum: 0, maximum: 999999999.99)),
            new OA\Parameter(name: 'max_price', in: 'query', required: false, description: 'Maximum price (inclusive); must be >= min_price', schema: new OA\Schema(type: 'number', format: 'float', minimum: 0, maximum: 999999999.99)),
            new OA\Parameter(name: 'stock_level', in: 'query', required: false, description: 'Stock availability state', schema: new OA\Schema(type: 'string', enum: ['in_stock', 'low_stock', 'out_of_stock'])),
            new OA\Parameter(name: 'page', in: 'query', required: false, description: 'Page number (15 per page)', schema: new OA\Schema(type: 'integer', minimum: 1)),
        ],
        responses: [
            new OA\Response(
                response: 200,
                description: 'Paginated product collection (empty data + total 0 when nothing matches).',
                content: new OA\JsonContent(ref: '#/components/schemas/ProductCollection'),
            ),
            new OA\Response(response: 401, description: 'Unauthenticated.', content: new OA\JsonContent(ref: '#/components/schemas/ErrorMessage')),
            new OA\Response(response: 422, description: 'Invalid filter/pagination parameter.', content: new OA\JsonContent(ref: '#/components/schemas/ValidationError')),
            new OA\Response(response: 429, description: 'Rate limit exceeded.', content: new OA\JsonContent(ref: '#/components/schemas/ErrorMessage')),
        ],
    )]
    public function index(IndexProductRequest $request): ProductCollection
    {
        $validated = $request->validated();

        $filter = ProductFilter::fromArray($validated);
        $page = (int) $request->validated('page', 1);

        $paginator = $this->products->list(
            $filter,
            $page,
            config('inventory.default_page_size', 15)
        );

        return new ProductCollection($paginator);
    }

    #[OA\Post(
        path: '/api/products',
        operationId: 'createProduct',
        summary: 'Create a product',
        security: [['sanctum' => []]],
        tags: ['Products'],
        requestBody: new OA\RequestBody(
            required: true,
            content: new OA\JsonContent(ref: '#/components/schemas/ProductInput'),
        ),
        responses: [
            new OA\Response(
                response: 201,
                description: 'Product created.',
                content: new OA\JsonContent(ref: '#/components/schemas/ProductResource'),
            ),
            new OA\Response(response: 401, description: 'Unauthenticated.', content: new OA\JsonContent(ref: '#/components/schemas/ErrorMessage')),
            new OA\Response(response: 422, description: 'Validation failed (field bounds, duplicate SKU, or nonexistent category/supplier).', content: new OA\JsonContent(ref: '#/components/schemas/ValidationError')),
            new OA\Response(response: 429, description: 'Rate limit exceeded.', content: new OA\JsonContent(ref: '#/components/schemas/ErrorMessage')),
        ],
    )]
    public function store(StoreProductRequest $request): JsonResponse
    {
        $validated = $request->validated();

        $supplierIds = $validated['supplier_ids'] ?? [];
        unset($validated['supplier_ids']);

        $product = $this->products->create($validated, $supplierIds);

        return (new ProductResource($product))
            ->response()
            ->setStatusCode(Response::HTTP_CREATED);
    }

    #[OA\Get(
        path: '/api/products/{id}',
        operationId: 'showProduct',
        summary: 'Retrieve a single product',
        security: [['sanctum' => []]],
        tags: ['Products'],
        parameters: [
            new OA\Parameter(name: 'id', in: 'path', required: true, description: 'Product id (positive integer)', schema: new OA\Schema(type: 'integer')),
        ],
        responses: [
            new OA\Response(
                response: 200,
                description: 'Product with category and suppliers.',
                content: new OA\JsonContent(ref: '#/components/schemas/ProductResource'),
            ),
            new OA\Response(response: 401, description: 'Unauthenticated.', content: new OA\JsonContent(ref: '#/components/schemas/ErrorMessage')),
            new OA\Response(response: 404, description: 'Product not found, soft-deleted, or malformed id.', content: new OA\JsonContent(ref: '#/components/schemas/ErrorMessage')),
            new OA\Response(response: 429, description: 'Rate limit exceeded.', content: new OA\JsonContent(ref: '#/components/schemas/ErrorMessage')),
        ],
    )]
    public function show(Product $product): ProductResource
    {
        return new ProductResource($product->load(['category', 'suppliers']));
    }

    #[OA\Put(
        path: '/api/products/{id}',
        operationId: 'updateProduct',
        summary: 'Update a product (full or partial)',
        security: [['sanctum' => []]],
        tags: ['Products'],
        parameters: [
            new OA\Parameter(name: 'id', in: 'path', required: true, description: 'Product id (positive integer)', schema: new OA\Schema(type: 'integer')),
        ],
        requestBody: new OA\RequestBody(
            required: true,
            content: new OA\JsonContent(ref: '#/components/schemas/ProductUpdateInput'),
        ),
        responses: [
            new OA\Response(
                response: 200,
                description: 'Product updated.',
                content: new OA\JsonContent(ref: '#/components/schemas/ProductResource'),
            ),
            new OA\Response(response: 401, description: 'Unauthenticated.', content: new OA\JsonContent(ref: '#/components/schemas/ErrorMessage')),
            new OA\Response(response: 404, description: 'Product not found, soft-deleted, or malformed id.', content: new OA\JsonContent(ref: '#/components/schemas/ErrorMessage')),
            new OA\Response(response: 422, description: 'Validation failed (field bounds, duplicate SKU, or nonexistent category/supplier).', content: new OA\JsonContent(ref: '#/components/schemas/ValidationError')),
            new OA\Response(response: 429, description: 'Rate limit exceeded.', content: new OA\JsonContent(ref: '#/components/schemas/ErrorMessage')),
        ],
    )]
    #[OA\Patch(
        path: '/api/products/{id}',
        operationId: 'patchProduct',
        summary: 'Partially update a product',
        security: [['sanctum' => []]],
        tags: ['Products'],
        parameters: [
            new OA\Parameter(name: 'id', in: 'path', required: true, description: 'Product id (positive integer)', schema: new OA\Schema(type: 'integer')),
        ],
        requestBody: new OA\RequestBody(
            required: true,
            content: new OA\JsonContent(ref: '#/components/schemas/ProductUpdateInput'),
        ),
        responses: [
            new OA\Response(
                response: 200,
                description: 'Product updated.',
                content: new OA\JsonContent(ref: '#/components/schemas/ProductResource'),
            ),
            new OA\Response(response: 401, description: 'Unauthenticated.', content: new OA\JsonContent(ref: '#/components/schemas/ErrorMessage')),
            new OA\Response(response: 404, description: 'Product not found, soft-deleted, or malformed id.', content: new OA\JsonContent(ref: '#/components/schemas/ErrorMessage')),
            new OA\Response(response: 422, description: 'Validation failed.', content: new OA\JsonContent(ref: '#/components/schemas/ValidationError')),
            new OA\Response(response: 429, description: 'Rate limit exceeded.', content: new OA\JsonContent(ref: '#/components/schemas/ErrorMessage')),
        ],
    )]
    public function update(UpdateProductRequest $request, Product $product): ProductResource
    {
        $validated = $request->validated();

        $supplierIds = array_key_exists('supplier_ids', $validated)
            ? (array) $validated['supplier_ids']
            : null;
        unset($validated['supplier_ids']);

        $product = $this->products->update($product, $validated, $supplierIds);

        return new ProductResource($product);
    }

    #[OA\Delete(
        path: '/api/products/{id}',
        operationId: 'deleteProduct',
        summary: 'Soft delete a product',
        security: [['sanctum' => []]],
        tags: ['Products'],
        parameters: [
            new OA\Parameter(name: 'id', in: 'path', required: true, description: 'Product id (positive integer)', schema: new OA\Schema(type: 'integer')),
        ],
        responses: [
            new OA\Response(response: 204, description: 'Product soft-deleted; no content.'),
            new OA\Response(response: 401, description: 'Unauthenticated.', content: new OA\JsonContent(ref: '#/components/schemas/ErrorMessage')),
            new OA\Response(response: 404, description: 'Product not found, already soft-deleted, or malformed id.', content: new OA\JsonContent(ref: '#/components/schemas/ErrorMessage')),
            new OA\Response(response: 429, description: 'Rate limit exceeded.', content: new OA\JsonContent(ref: '#/components/schemas/ErrorMessage')),
        ],
    )]
    public function destroy(Product $product): Response
    {
        $this->products->delete($product);

        return response()->noContent();
    }
}
