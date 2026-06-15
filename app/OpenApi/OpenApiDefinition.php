<?php

namespace App\OpenApi;

use OpenApi\Attributes as OA;

#[OA\Info(
    version: '1.0.0',
    title: 'Product Inventory Management API',
    description: 'REST API for managing products, categories, and suppliers with '
        .'Sanctum bearer-token authentication, filtering, pagination, soft '
        .'deletes, caching, and rate limiting.',
)]
#[OA\Server(
    url: 'http://localhost:8080',
    description: 'Local Docker environment (web service)',
)]
#[OA\SecurityScheme(
    securityScheme: 'sanctum',
    type: 'http',
    scheme: 'bearer',
    bearerFormat: 'Token',
    description: 'Sanctum personal access token issued by POST /api/login. '
        .'Send as: Authorization: Bearer <token>.',
)]
#[OA\Tag(name: 'Authentication', description: 'Login and logout endpoints.')]
#[OA\Tag(name: 'Products', description: 'Product CRUD, filtering, and pagination.')]
#[OA\Schema(
    schema: 'Category',
    title: 'Category',
    type: 'object',
    properties: [
        new OA\Property(property: 'id', type: 'integer', example: 1),
        new OA\Property(property: 'name', type: 'string', example: 'Electronics'),
        new OA\Property(property: 'description', type: 'string', nullable: true, example: 'Electronic devices'),
    ],
)]
#[OA\Schema(
    schema: 'Supplier',
    title: 'Supplier',
    type: 'object',
    properties: [
        new OA\Property(property: 'id', type: 'integer', example: 1),
        new OA\Property(property: 'name', type: 'string', example: 'Acme Supplies'),
        new OA\Property(property: 'contact_email', type: 'string', nullable: true, example: 'sales@acme.test'),
        new OA\Property(property: 'phone', type: 'string', nullable: true, example: '+1-555-0100'),
    ],
)]
#[OA\Schema(
    schema: 'Product',
    title: 'Product',
    type: 'object',
    properties: [
        new OA\Property(property: 'id', type: 'integer', example: 42),
        new OA\Property(property: 'name', type: 'string', example: 'Wireless Mouse'),
        new OA\Property(property: 'description', type: 'string', nullable: true, example: 'Ergonomic wireless mouse'),
        new OA\Property(property: 'price', type: 'string', description: '2-decimal string', example: '29.99'),
        new OA\Property(property: 'stock_quantity', type: 'integer', example: 120),
        new OA\Property(property: 'sku', type: 'string', example: 'WM-1001'),
        new OA\Property(property: 'stock_level', type: 'string', enum: ['in_stock', 'low_stock', 'out_of_stock'], example: 'in_stock'),
        new OA\Property(property: 'category', ref: '#/components/schemas/Category', nullable: true),
        new OA\Property(
            property: 'suppliers',
            type: 'array',
            items: new OA\Items(ref: '#/components/schemas/Supplier'),
        ),
        new OA\Property(property: 'created_at', type: 'string', format: 'date-time', nullable: true),
        new OA\Property(property: 'updated_at', type: 'string', format: 'date-time', nullable: true),
    ],
)]
#[OA\Schema(
    schema: 'ProductInput',
    title: 'ProductInput',
    type: 'object',
    required: ['name', 'price', 'stock_quantity', 'sku', 'category_id'],
    properties: [
        new OA\Property(property: 'name', type: 'string', maxLength: 255, example: 'Wireless Mouse'),
        new OA\Property(property: 'description', type: 'string', maxLength: 5000, nullable: true, example: 'Ergonomic wireless mouse'),
        new OA\Property(property: 'price', type: 'number', format: 'float', minimum: 0.01, maximum: 999999999.99, example: 29.99),
        new OA\Property(property: 'stock_quantity', type: 'integer', minimum: 0, maximum: 2147483647, example: 120),
        new OA\Property(property: 'sku', type: 'string', maxLength: 100, example: 'WM-1001'),
        new OA\Property(property: 'category_id', type: 'integer', example: 1),
        new OA\Property(
            property: 'supplier_ids',
            type: 'array',
            maxItems: 100,
            nullable: true,
            items: new OA\Items(type: 'integer'),
            example: [1, 2, 3],
        ),
    ],
)]
#[OA\Schema(
    schema: 'ProductUpdateInput',
    title: 'ProductUpdateInput',
    description: 'Partial update — every field is optional; only present fields are changed.',
    type: 'object',
    properties: [
        new OA\Property(property: 'name', type: 'string', maxLength: 255, example: 'Wireless Mouse v2'),
        new OA\Property(property: 'description', type: 'string', maxLength: 5000, nullable: true),
        new OA\Property(property: 'price', type: 'number', format: 'float', minimum: 0.01, maximum: 999999999.99, example: 34.99),
        new OA\Property(property: 'stock_quantity', type: 'integer', minimum: 0, maximum: 2147483647, example: 80),
        new OA\Property(property: 'sku', type: 'string', maxLength: 100, example: 'WM-1002'),
        new OA\Property(property: 'category_id', type: 'integer', example: 2),
        new OA\Property(
            property: 'supplier_ids',
            type: 'array',
            maxItems: 100,
            nullable: true,
            items: new OA\Items(type: 'integer'),
            example: [2, 4],
        ),
    ],
)]
#[OA\Schema(
    schema: 'PaginationMeta',
    title: 'PaginationMeta',
    type: 'object',
    properties: [
        new OA\Property(property: 'current_page', type: 'integer', example: 1),
        new OA\Property(property: 'last_page', type: 'integer', example: 5),
        new OA\Property(property: 'per_page', type: 'integer', example: 15),
        new OA\Property(property: 'total', type: 'integer', example: 73),
    ],
)]
#[OA\Schema(
    schema: 'ProductCollection',
    title: 'ProductCollection',
    type: 'object',
    properties: [
        new OA\Property(
            property: 'data',
            type: 'array',
            items: new OA\Items(ref: '#/components/schemas/Product'),
        ),
        new OA\Property(property: 'meta', ref: '#/components/schemas/PaginationMeta'),
    ],
)]
#[OA\Schema(
    schema: 'ProductResource',
    title: 'ProductResource',
    type: 'object',
    properties: [
        new OA\Property(property: 'data', ref: '#/components/schemas/Product'),
    ],
)]
#[OA\Schema(
    schema: 'ValidationError',
    title: 'ValidationError',
    description: 'HTTP 422 validation failure envelope.',
    type: 'object',
    properties: [
        new OA\Property(property: 'message', type: 'string', example: 'The given data was invalid.'),
        new OA\Property(
            property: 'errors',
            type: 'object',
            additionalProperties: new OA\AdditionalProperties(
                type: 'array',
                items: new OA\Items(type: 'string'),
            ),
            example: ['sku' => ['The sku has already been taken.']],
        ),
    ],
)]
#[OA\Schema(
    schema: 'ErrorMessage',
    title: 'ErrorMessage',
    description: 'Generic error envelope (401 / 404 / 429).',
    type: 'object',
    properties: [
        new OA\Property(property: 'message', type: 'string', example: 'Unauthenticated.'),
    ],
)]
final class OpenApiDefinition
{
}
