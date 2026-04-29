<?php

namespace App\Http\Controllers\Api;

use App\Http\Resources\ProductResource;
use App\Models\Product;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Validator;
use App\Http\Controllers\Api\BaseController;
class ProductController extends BaseController
{
    // ── GET /api/products ─────────────────────────────
    public function index(Request $request)
    {
        $query = Product::with('user')->where('is_active', true);

        // Search by name
        if ($request->filled('search')) {
            $query->where('name', 'like', '%' . $request->search . '%');
        }

        // Filter by category
        if ($request->filled('category')) {
            $query->where('category', $request->category);
        }

        // Sort
        $sortBy  = $request->get('sort_by', 'created_at');
        $sortDir = $request->get('sort_dir', 'desc');
        $query->orderBy($sortBy, $sortDir);

        $products = $query->paginate($request->get('per_page', 10));

        return $this->success(
            ProductResource::collection($products)->response()->getData(true),
            'Products retrieved successfully'
        );
    }

    // ── POST /api/products ────────────────────────────
    public function store(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'name'        => 'required|string|max:255',
            'description' => 'nullable|string',
            'price'       => 'required|numeric|min:0',
            'stock'       => 'required|integer|min:0',
            'category'    => 'nullable|string|max:100',
            'image'       => 'nullable|image|mimes:jpeg,png,jpg,webp|max:2048',
            'is_active'   => 'boolean',
        ]);

        if ($validator->fails()) {
            return $this->error('Validation failed', 422, $validator->errors());
        }

        $data            = $validator->validated();
        $data['user_id'] = auth()->id();

        // Handle image upload
        if ($request->hasFile('image')) {
            $data['image'] = $request->file('image')
                                      ->store('products', 'public');
        }

        $product = Product::create($data);

        return $this->success(
            new ProductResource($product->load('user')),
            'Product created successfully',
            201
        );
    }

    // ── GET /api/products/{id} ────────────────────────
    public function show(Product $product)
    {
        return $this->success(
            new ProductResource($product->load('user')),
            'Product retrieved successfully'
        );
    }

    // ── PUT /api/products/{id} ────────────────────────
    public function update(Request $request, Product $product)
    {
        // Only the owner can update
        if ($product->user_id !== auth()->id()) {
            return $this->error('Unauthorized. You do not own this product.', 403);
        }

        $validator = Validator::make($request->all(), [
            'name'        => 'sometimes|string|max:255',
            'description' => 'nullable|string',
            'price'       => 'sometimes|numeric|min:0',
            'stock'       => 'sometimes|integer|min:0',
            'category'    => 'nullable|string|max:100',
            'image'       => 'nullable|image|mimes:jpeg,png,jpg,webp|max:2048',
            'is_active'   => 'boolean',
        ]);

        if ($validator->fails()) {
            return $this->error('Validation failed', 422, $validator->errors());
        }

        $data = $validator->validated();

        // Replace image if a new one is uploaded
        if ($request->hasFile('image')) {
            if ($product->image) {
                Storage::disk('public')->delete($product->image);
            }
            $data['image'] = $request->file('image')
                                      ->store('products', 'public');
        }

        $product->update($data);

        return $this->success(
            new ProductResource($product->load('user')),
            'Product updated successfully'
        );
    }

    // ── DELETE /api/products/{id} ─────────────────────
    public function destroy(Product $product)
    {
        // Only the owner can delete
        if ($product->user_id !== auth()->id()) {
            return $this->error('Unauthorized. You do not own this product.', 403);
        }

        // Remove image from storage
        if ($product->image) {
            Storage::disk('public')->delete($product->image);
        }

        $product->delete(); // soft delete

        return $this->success(null, 'Product deleted successfully');
    }

    // ── GET /api/my-products ──────────────────────────
    public function myProducts(Request $request)
    {
        $products = auth()->user()
                          ->products()
                          ->latest()
                          ->paginate($request->get('per_page', 10));

        return $this->success(
            ProductResource::collection($products)->response()->getData(true),
            'Your products retrieved successfully'
        );
    }
}