<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\SaveProductRequest;
use App\Models\AdminActivityLog;
use App\Models\Brand;
use App\Models\Category;
use App\Models\Inventory;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Services\CloudinaryStorage;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

class ProductController extends Controller
{
    public function __construct(private readonly CloudinaryStorage $cloudinaryStorage) {}

    public function index(Request $request): View
    {
        $filters = $request->validate([
            'q' => ['nullable', 'string', 'max:120'],
            'status' => ['nullable', 'in:0,1'],
        ]);

        return view('admin.products.index', [
            'products' => Product::query()
                ->with(['category:id,name', 'brand:id,name', 'images:id,product_id,image_url,is_primary'])
                ->withCount([
                    'reviews',
                    'variants as order_items_count' => static fn (Builder $query): Builder => $query->whereHas('orderItems'),
                    'variants as inventory_transactions_count' => static fn (Builder $query): Builder => $query->whereHas('inventoryTransactions'),
                ])
                ->when($filters['q'] ?? null, static fn (Builder $query, string $term): Builder => $query
                    ->where(static fn (Builder $productQuery): Builder => $productQuery
                        ->where('name', 'like', '%'.$term.'%')
                        ->orWhere('slug', 'like', '%'.$term.'%')))
                ->when(isset($filters['status']), static fn (Builder $query): Builder => $query->where('status', $filters['status']))
                ->orderByDesc('id')
                ->paginate(20)
                ->withQueryString(),
        ]);
    }

    public function create(): View
    {
        return view('admin.products.form', [
            'product' => new Product(['status' => 1]),
            'primaryVariant' => new ProductVariant(['status' => 1, 'price' => 0]),
            ...$this->formOptions(),
        ]);
    }

    public function store(SaveProductRequest $request): RedirectResponse
    {
        $validated = $request->validated();
        $actorId = (int) $request->user()->getAuthIdentifier();

        DB::transaction(function () use ($request, $validated, $actorId): void {
            $product = Product::query()->create([
                'category_id' => $validated['category_id'],
                'brand_id' => $validated['brand_id'] ?? null,
                'name' => $validated['name'],
                'slug' => $validated['slug'],
                'description' => $validated['description'] ?? null,
                'status' => $validated['status'],
                'is_featured' => $validated['is_featured'] ?? false,
            ]);

            foreach ($validated['variants'] as $variantInput) {
                $variant = $product->variants()->create([
                    ...$this->variantDetails([
                        ...$variantInput,
                        'status' => $validated['status'],
                    ]),
                ]);
                Inventory::query()->create([
                    'variant_id' => $variant->id,
                    'quantity' => 0,
                    'reserved_quantity' => 0,
                ]);
            }

            $this->storeProductImages($request, $product);

            AdminActivityLog::query()->create([
                'user_id' => $actorId,
                'action' => 'product.created',
                'subject_type' => 'product',
                'subject_id' => $product->id,
                'subject_label' => $product->name,
                'description' => 'Thêm sản phẩm "'.$product->name.'".',
                'created_at' => now(),
            ]);
        });

        return redirect()->route('admin.products.index')->with('status', 'Sản phẩm và các biến thể đã được tạo.');
    }

    public function edit(Product $product): View
    {
        $product->load([
            'variants' => static fn (Relation $query): Relation => $query->orderBy('id')->with('inventory'),
            'images' => static fn (Relation $query): Relation => $query->orderByDesc('is_primary')->orderBy('sort_order'),
        ]);

        return view('admin.products.form', [
            'product' => $product,
            'primaryVariant' => $product->variants->first() ?? new ProductVariant(['status' => 1, 'price' => 0]),
            ...$this->formOptions(),
        ]);
    }

    public function update(SaveProductRequest $request, Product $product): RedirectResponse
    {
        $validated = $request->validated();
        $actorId = (int) $request->user()->getAuthIdentifier();

        DB::transaction(function () use ($request, $product, $validated, $actorId): void {
            $product->update([
                'category_id' => $validated['category_id'],
                'brand_id' => $validated['brand_id'] ?? null,
                'name' => $validated['name'],
                'slug' => $validated['slug'],
                'description' => $validated['description'] ?? null,
                'status' => $validated['status'],
                'is_featured' => $validated['is_featured'] ?? false,
            ]);

            $variant = $product->variants()->orderBy('id')->lockForUpdate()->first();
            $variantDetails = $this->variantDetails($validated);

            if ($variant === null) {
                $variant = $product->variants()->create($variantDetails);
                Inventory::query()->create([
                    'variant_id' => $variant->id,
                    'quantity' => 0,
                    'reserved_quantity' => 0,
                ]);
            } else {
                $variant->update($variantDetails);
            }

            $this->storeProductImages($request, $product);

            AdminActivityLog::query()->create([
                'user_id' => $actorId,
                'action' => 'product.updated',
                'subject_type' => 'product',
                'subject_id' => $product->id,
                'subject_label' => $product->name,
                'description' => 'Cập nhật thông tin sản phẩm "'.$product->name.'".',
                'created_at' => now(),
            ]);
        });

        return redirect()->route('admin.products.index')->with('status', 'Thông tin sản phẩm đã được cập nhật.');
    }

    public function destroy(Request $request, Product $product): RedirectResponse
    {
        $hasOrderHistory = $product->variants()->whereHas('orderItems')->exists();
        $hasInventoryHistory = $product->variants()->whereHas('inventoryTransactions')->exists();

        if ($hasOrderHistory || $hasInventoryHistory || $product->reviews()->exists()) {
            return back()->withErrors([
                'product' => 'Sản phẩm đã phát sinh đơn hàng, giao dịch tồn kho hoặc đánh giá. Hãy ẩn sản phẩm để lưu dữ liệu liên quan.',
            ]);
        }

        $actorId = (int) $request->user()->getAuthIdentifier();
        $productId = $product->id;
        $productName = $product->name;

        DB::transaction(function () use ($product, $productId, $productName, $actorId): void {
            $product->load(['images', 'variants']);

            foreach ($product->images as $image) {
                $this->cloudinaryStorage->delete($image->image_url);
            }

            $product->images()->delete();
            $product->wishlists()->delete();

            foreach ($product->variants as $variant) {
                $variant->cartItems()->delete();
                $variant->supplierProducts()->delete();
                $variant->inventory()->delete();
                $variant->delete();
            }

            $product->delete();

            AdminActivityLog::query()->create([
                'user_id' => $actorId,
                'action' => 'product.deleted',
                'subject_type' => 'product',
                'subject_id' => $productId,
                'subject_label' => $productName,
                'description' => 'Xóa sản phẩm "'.$productName.'".',
                'created_at' => now(),
            ]);
        });

        return redirect()->route('admin.products.index')->with('status', 'Sản phẩm đã được xóa.');
    }

    /**
     * @return array{categories: Collection, brands: Collection}
     */
    private function formOptions(): array
    {
        return [
            'categories' => Category::query()->orderBy('name')->get(['id', 'name']),
            'brands' => Brand::query()->orderBy('name')->get(['id', 'name']),
        ];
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

    private function storeProductImages(SaveProductRequest $request, Product $product): void
    {
        $hasPrimaryImage = $product->images()->where('is_primary', true)->exists();
        $nextSortOrder = (int) $product->images()->max('sort_order') + 1;

        if (! $request->hasFile('images')) {
            $legacyImageUrl = trim((string) $request->input('image_url', ''));
            if ($legacyImageUrl !== '') {
                $product->images()->create([
                    'image_url' => $legacyImageUrl,
                    'is_primary' => ! $hasPrimaryImage,
                    'sort_order' => $nextSortOrder,
                ]);
            }

            return;
        }

        foreach ($request->file('images') as $index => $uploadedFile) {
            if (! $uploadedFile instanceof UploadedFile) {
                continue;
            }

            $uploadedImage = $this->cloudinaryStorage->upload(
                $uploadedFile,
                'products/'.$product->slug,
            );

            $product->images()->create([
                'image_url' => $uploadedImage['secure_url'],
                'is_primary' => ! $hasPrimaryImage && $index === 0,
                'sort_order' => $nextSortOrder + $index,
            ]);
        }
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
