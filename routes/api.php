<?php

use App\Http\Controllers\Api\AuthController;
use App\Http\Controllers\Api\OpenApiController;
use App\Http\Controllers\Api\ProductController;
use App\Http\Resources\CategoryResource;
use App\Http\Resources\SupplierResource;
use App\Models\Category;
use App\Models\Supplier;
use Illuminate\Support\Facades\Route;

Route::post('/login', [AuthController::class, 'login'])
    ->middleware('throttle:login');

Route::get('/openapi.json', OpenApiController::class);

Route::middleware(['auth:sanctum', 'throttle:api'])->group(function () {

    Route::post('/logout', [AuthController::class, 'logout']);

    Route::apiResource('products', ProductController::class)
        ->whereNumber('product');

    Route::get('/categories', fn () => CategoryResource::collection(Category::all()));
    Route::get('/suppliers', fn () => SupplierResource::collection(Supplier::all()));
});
