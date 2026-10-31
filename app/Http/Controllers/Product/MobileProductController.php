<?php

namespace App\Http\Controllers\Product;

use App\Http\Controllers\Controller;
use App\Http\Resources\Product\ProductResource;
use App\Models\Product\Product;
use App\Services\MobileProductException;
use App\Services\MobileProductService;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

class MobileProductController extends Controller
{
    public function store(Request $request, MobileProductService $service)
    {
        Gate::authorize('create', Product::class);

        try {
            $product = $service->create($request);
        } catch (MobileProductException $e) {
            return response()->json([
                'message' => $e->status,
                'message_text' => $e->getMessage(),
            ], $e->status);
        }

        return response()->json([
            'message' => 200,
            'product' => ProductResource::make($product),
        ], 201);
    }

    public function update(Request $request, string $id, MobileProductService $service)
    {
        Gate::authorize('update', Product::class);

        try {
            $product = $service->update($request, (int) $id);
        } catch (MobileProductException $e) {
            return response()->json([
                'message' => $e->status,
                'message_text' => $e->getMessage(),
            ], $e->status);
        } catch (ModelNotFoundException $e) {
            return response()->json([
                'message' => 404,
                'message_text' => 'Producto no encontrado.',
            ], 404);
        }

        return response()->json([
            'message' => 200,
            'product' => ProductResource::make($product),
        ]);
    }
}
