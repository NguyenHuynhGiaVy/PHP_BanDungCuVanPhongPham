<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AdminActivityLog;
use App\Models\Product;
use App\Models\ProductImage;
use App\Services\CloudinaryStorage;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class ProductImageController extends Controller
{
    public function __construct(private readonly CloudinaryStorage $cloudinaryStorage) {}

    public function setPrimary(Request $request, Product $product, ProductImage $image): RedirectResponse
    {
        $actorId = (int) $request->user()->getAuthIdentifier();

        DB::transaction(function () use ($product, $image, $actorId): void {
            $product->images()->lockForUpdate()->get();
            $product->images()->update(['is_primary' => false]);
            $image->update(['is_primary' => true]);

            AdminActivityLog::query()->create([
                'user_id' => $actorId,
                'action' => 'product.updated',
                'subject_type' => 'product',
                'subject_id' => $product->id,
                'subject_label' => $product->name,
                'description' => 'Cập nhật ảnh chính của sản phẩm "'.$product->name.'".',
                'created_at' => now(),
            ]);
        });

        return redirect()->route('admin.products.edit', $product)->with('status', 'Ảnh chính đã được cập nhật.');
    }

    public function destroy(Request $request, Product $product, ProductImage $image): RedirectResponse
    {
        $actorId = (int) $request->user()->getAuthIdentifier();

        DB::transaction(function () use ($product, $image, $actorId): void {
            $wasPrimary = $image->is_primary;
            $this->cloudinaryStorage->delete($image->image_url);
            $image->delete();

            if ($wasPrimary) {
                $product->images()
                    ->orderBy('sort_order')
                    ->orderBy('id')
                    ->first()
                    ?->update(['is_primary' => true]);
            }

            AdminActivityLog::query()->create([
                'user_id' => $actorId,
                'action' => 'product.updated',
                'subject_type' => 'product',
                'subject_id' => $product->id,
                'subject_label' => $product->name,
                'description' => 'Xóa ảnh của sản phẩm "'.$product->name.'".',
                'created_at' => now(),
            ]);
        });

        return redirect()->route('admin.products.edit', $product)->with('status', 'Ảnh sản phẩm đã được xóa.');
    }
}
