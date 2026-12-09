<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\SaveProductVariantRequest;
use App\Models\AdminActivityLog;
use App\Models\Inventory;
use App\Models\Product;
use App\Models\ProductVariant;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

class ProductVariantController extends Controller
{
    public function create(Product $product): View
    {
        return view('admin.products.variants.form', [
            'product' => $product,
            'variant' => new ProductVariant(['status' => 1, 'price' => 0]),
        ]);
    }

    public function store(SaveProductVariantRequest $request, Product $product): RedirectResponse
    {
        $actorId = (int) $request->user()->getAuthIdentifier();

        DB::transaction(function () use ($request, $product, $actorId): void {
            $variant = $product->variants()->create($this->variantDetails($request->validated()));
            Inventory::query()->create([
                'variant_id' => $variant->id,
                'quantity' => 0,
                'reserved_quantity' => 0,
            ]);

            AdminActivityLog::query()->create([
                'user_id' => $actorId,
                'action' => 'product.updated',
                'subject_type' => 'product',
                'subject_id' => $product->id,
                'subject_label' => $product->name,
                'description' => 'Thêm biến thể "'.$variant->sku.'" cho sản phẩm "'.$product->name.'".',
                'created_at' => now(),
            ]);
        });

        return redirect()->route('admin.products.edit', $product)->with('status', 'Biến thể đã được tạo; số lượng ban đầu là 0 và có thể nhập kho ở trang tồn kho.');
    }

    public function edit(Product $product, ProductVariant $variant): View
    {
        return view('admin.products.variants.form', compact('product', 'variant'));
    }

    public function update(SaveProductVariantRequest $request, Product $product, ProductVariant $variant): RedirectResponse
    {
        $actorId = (int) $request->user()->getAuthIdentifier();

        DB::transaction(function () use ($request, $product, $variant, $actorId): void {
            $variant->update($this->variantDetails($request->validated()));

            AdminActivityLog::query()->create([
                'user_id' => $actorId,
                'action' => 'product.updated',
                'subject_type' => 'product',
                'subject_id' => $product->id,
                'subject_label' => $product->name,
                'description' => 'Cập nhật biến thể "'.$variant->sku.'" của sản phẩm "'.$product->name.'".',
                'created_at' => now(),
            ]);
        });

        return redirect()->route('admin.products.edit', $product)->with('status', 'Biến thể đã được cập nhật.');
    }

    public function destroy(Request $request, Product $product, ProductVariant $variant): RedirectResponse
    {
        $actorId = (int) $request->user()->getAuthIdentifier();
        $hasHistory = $variant->inventory()->exists()
            || $variant->supplierProducts()->exists()
            || $variant->cartItems()->exists()
            || $variant->orderItems()->exists()
            || $variant->inventoryTransactions()->exists();

        if ($hasHistory) {
            DB::transaction(function () use ($variant, $product, $actorId): void {
                $variant->update(['status' => 0]);

                AdminActivityLog::query()->create([
                    'user_id' => $actorId,
                    'action' => 'product.updated',
                    'subject_type' => 'product',
                    'subject_id' => $product->id,
                    'subject_label' => $product->name,
                    'description' => 'Ẩn biến thể "'.$variant->sku.'" của sản phẩm "'.$product->name.'".',
                    'created_at' => now(),
                ]);
            });

            return redirect()->route('admin.products.edit', $product)->with('status', 'Biến thể đã được ẩn để giữ nguyên tồn kho và lịch sử.');
        }

        DB::transaction(function () use ($variant, $product, $actorId): void {
            $variantSku = $variant->sku;
            $variant->delete();

            AdminActivityLog::query()->create([
                'user_id' => $actorId,
                'action' => 'product.updated',
                'subject_type' => 'product',
                'subject_id' => $product->id,
                'subject_label' => $product->name,
                'description' => 'Xóa biến thể "'.$variantSku.'" của sản phẩm "'.$product->name.'".',
                'created_at' => now(),
            ]);
        });

        return redirect()->route('admin.products.edit', $product)->with('status', 'Biến thể đã được xóa.');
    }

    /**
     * @param  array<string, mixed>  $validated
     * @return array<string, mixed>
     */
    private function variantDetails(array $validated): array
    {
        return [
            'sku' => $validated['sku'],
            'variant_name' => $validated['variant_name'],
            'attributes' => $this->attributeValues($validated['attributes'] ?? []),
            'price' => $validated['price'],
            'compare_price' => $validated['compare_price'] ?? null,
            'status' => $validated['status'],
        ];
    }

    /**
     * @param  array<int, array{name?: string|null, value?: string|null}>  $attributes
     * @return array<string, string>|null
     */
    private function attributeValues(array $attributes): ?array
    {
        $values = [];

        foreach ($attributes as $attribute) {
            $name = trim($attribute['name'] ?? '');
            $value = trim($attribute['value'] ?? '');

            if ($name !== '' && $value !== '') {
                $values[$name] = $value;
            }
        }

        return $values === [] ? null : $values;
    }
}
