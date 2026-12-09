<?php

namespace App\Http\Controllers;

use App\Models\Brand;
use App\Models\Category;
use App\Models\OrderItem;
use App\Models\Product;
use App\Models\Review;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class ProductController extends Controller
{
    public function index(Request $request): View
    {
        return $this->listing($request);
    }

    public function category(Request $request, Category $category): View
    {
        abort_unless($category->status === 1, 404);

        return $this->listing($request, $category);
    }

    public function show(string $slug): View
    {
        $product = Product::query()
            ->where('status', 1)
            ->where('slug', $slug)
            ->whereHas('category', static fn (Builder $query): Builder => $query->where('status', 1))
            ->with([
                'category:id,name,slug',
                'brand:id,name,slug,logo',
                'images' => static fn (Relation $query): Relation => $query
                    ->orderByDesc('is_primary')
                    ->orderBy('sort_order')
                    ->orderBy('id'),
                'variants' => static fn (Relation $query): Relation => $query
                    ->where('status', 1)
                    ->orderBy('price')
                    ->orderBy('id')
                    ->with('inventory'),
                'reviews' => static fn (Relation $query): Relation => $query
                    ->where('status', 1)
                    ->with('user:id,full_name')
                    ->orderByDesc('id')
                    ->limit(3),
            ])
            ->withCount(['reviews as approved_reviews_count' => static fn (Builder $query): Builder => $query->where('status', 1)])
            ->withAvg(['reviews as approved_reviews_average' => static fn (Builder $query): Builder => $query->where('status', 1)], 'rating')
            ->firstOrFail();

        $relatedProducts = Product::query()
            ->where('status', 1)
            ->where('category_id', $product->category_id)
            ->whereKeyNot($product->id)
            ->whereHas('category', static fn (Builder $query): Builder => $query->where('status', 1))
            ->whereHas('variants', static fn (Builder $query): Builder => $query->where('status', 1))
            ->with($this->productCardRelations())
            ->withCount(['reviews as approved_reviews_count' => static fn (Builder $query): Builder => $query->where('status', 1)])
            ->withAvg(['reviews as approved_reviews_average' => static fn (Builder $query): Builder => $query->where('status', 1)], 'rating')
            ->withSoldQuantity()
            ->orderByDesc('id')
            ->limit(4)
            ->get();

        return view('products.show', [
            'product' => $product,
            'relatedProducts' => $relatedProducts,
            'userWishlistId' => auth()->check()
                ? $product->wishlists()->where('user_id', auth()->id())->value('id')
                : null,
            'userReview' => auth()->check()
                ? Review::where('user_id', auth()->id())->where('product_id', $product->id)->first()
                : null,
            'eligibleReviewOrderItemId' => auth()->check()
                ? OrderItem::query()
                    ->whereHas('order', static fn (Builder $query): Builder => $query
                        ->where('user_id', auth()->id())
                        ->where('order_status', 'DELIVERED'))
                    ->whereHas('variant', static fn (Builder $query): Builder => $query->where('product_id', $product->id))
                    ->whereDoesntHave('review')
                    ->value('order_items.id')
                : null,
        ]);
    }

    public function suggestions(Request $request): JsonResponse
    {
        $filters = $request->validate([
            'q' => ['nullable', 'string', 'max:120'],
        ]);
        $searchTerm = trim($filters['q'] ?? '');

        if (mb_strlen($searchTerm) < 2) {
            return response()->json(['suggestions' => []]);
        }

        $query = Product::query()
            ->where('status', 1)
            ->whereHas('category', static fn (Builder $query): Builder => $query->where('status', 1))
            ->whereHas('variants', static fn (Builder $query): Builder => $query->where('status', 1))
            ->with([
                'brand:id,name',
                'images' => static fn (Relation $query): Relation => $query
                    ->orderByDesc('is_primary')
                    ->orderBy('sort_order')
                    ->orderBy('id')
                    ->limit(1),
                'variants' => static fn (Relation $query): Relation => $query
                    ->where('status', 1)
                    ->orderBy('price')
                    ->orderBy('id')
                    ->limit(1),
            ]);

        $this->applySearchTerm($query, $searchTerm);

        $suggestions = $query
            ->orderByRaw('CASE WHEN products.name LIKE ? THEN 0 ELSE 1 END', ['%'.$searchTerm.'%'])
            ->orderByDesc('id')
            ->limit(8)
            ->get()
            ->map(static function (Product $product): array {
                $imagePath = $product->images->first()?->image_url;
                $variant = $product->variants->first();

                return [
                    'name' => $product->name,
                    'url' => route('products.show', $product->slug),
                    'image' => $imagePath === null
                        ? null
                        : (str_starts_with($imagePath, 'http') ? $imagePath : asset($imagePath)),
                    'brand' => $product->brand?->name,
                    'price' => $variant === null ? null : (float) $variant->price,
                ];
            })
            ->values()
            ->all();

        return response()->json(['suggestions' => $suggestions]);
    }

    private function listing(Request $request, ?Category $category = null): View
    {
        $filters = $request->validate([
            'q' => ['nullable', 'string', 'max:120'],
            'category' => [
                'nullable',
                'integer',
                Rule::exists('categories', 'id')->where('status', 1),
            ],
            'brand' => [
                'nullable',
                'integer',
                Rule::exists('brands', 'id')->where('status', 1),
            ],
            'min_price' => ['nullable', 'numeric', 'min:0', 'max:9999999999'],
            'max_price' => ['nullable', 'numeric', 'min:0', 'max:9999999999'],
            'stock_status' => ['nullable', Rule::in(['in_stock', 'out_of_stock', 'untracked'])],
            'sort' => ['nullable', Rule::in(['newest', 'price_asc', 'price_desc', 'name'])],
        ]);

        $searchTerm = trim($filters['q'] ?? '');
        $categoryId = $category?->id ?? Arr::get($filters, 'category');
        $minimumPrice = Arr::get($filters, 'min_price');
        $maximumPrice = Arr::get($filters, 'max_price');
        $brandId = Arr::get($filters, 'brand');
        $stockStatus = Arr::get($filters, 'stock_status');

        $matchesSelectedVariants = static function (Builder|Relation $query) use ($minimumPrice, $maximumPrice, $stockStatus): void {
            $query->where('status', 1);

            if ($minimumPrice !== null) {
                $query->where('price', '>=', $minimumPrice);
            }

            if ($maximumPrice !== null) {
                $query->where('price', '<=', $maximumPrice);
            }

            if ($stockStatus === 'in_stock') {
                $query->whereHas('inventory', static fn (Builder $inventoryQuery): Builder => $inventoryQuery
                    ->whereRaw('quantity > reserved_quantity'));
            } elseif ($stockStatus === 'out_of_stock') {
                $query->whereHas('inventory')
                    ->whereDoesntHave('inventory', static fn (Builder $inventoryQuery): Builder => $inventoryQuery
                        ->whereRaw('quantity > reserved_quantity'));
            } elseif ($stockStatus === 'untracked') {
                $query->whereDoesntHave('inventory');
            }
        };

        $productsQuery = Product::query()
            ->where('status', 1)
            ->whereHas('category', static fn (Builder $query): Builder => $query->where('status', 1))
            ->whereHas('variants', $matchesSelectedVariants)
            ->withSoldQuantity()
            ->when($categoryId !== null, static fn (Builder $query): Builder => $query->where('category_id', $categoryId))
            ->when($brandId !== null, static fn (Builder $query): Builder => $query->where('brand_id', $brandId))
            ->when($searchTerm !== '', fn (Builder $query): Builder => $this->applySearchTerm($query, $searchTerm))
            ->with($this->productCardRelations($matchesSelectedVariants));
        $productsQuery
            ->withCount(['reviews as approved_reviews_count' => static fn (Builder $query): Builder => $query->where('status', 1)])
            ->withAvg(['reviews as approved_reviews_average' => static fn (Builder $query): Builder => $query->where('status', 1)], 'rating');

        $sort = $filters['sort'] ?? 'newest';

        if ($sort === 'price_asc' || $sort === 'price_desc') {
            $productsQuery
                ->withMin(['variants as starting_price' => $matchesSelectedVariants], 'price')
                ->orderBy('starting_price', $sort === 'price_asc' ? 'asc' : 'desc')
                ->orderBy('id');
        } elseif ($sort === 'name') {
            $productsQuery->orderBy('name')->orderBy('id');
        } else {
            if ($searchTerm !== '') {
                $productsQuery->orderByRaw('CASE WHEN products.name LIKE ? THEN 0 ELSE 1 END', ['%'.$searchTerm.'%']);
            }

            $productsQuery->orderByDesc('id');
        }

        $products = $productsQuery->paginate(12)->withQueryString();

        $categories = Category::query()
            ->where('status', 1)
            ->orderBy('name')
            ->get(['id', 'name', 'slug']);

        $brands = Brand::query()
            ->where('status', 1)
            ->orderBy('name')
            ->get(['id', 'name', 'slug']);

        $selectedCategory = $category;
        if ($selectedCategory === null && $categoryId !== null) {
            $selectedCategory = $categories->firstWhere('id', (int) $categoryId);
        }

        $listingRoute = $request->routeIs('search') ? 'search' : 'products.index';

        return view('products.index', [
            'products' => $products,
            'categories' => $categories,
            'brands' => $brands,
            'category' => $selectedCategory,
            'routeCategory' => $category,
            'filters' => $filters,
            'listingRoute' => $listingRoute,
        ]);
    }

    private function applySearchTerm(Builder $query, string $searchTerm): Builder
    {
        $terms = preg_split('/[^\p{L}\p{N}]+/u', mb_strtolower($searchTerm), -1, PREG_SPLIT_NO_EMPTY) ?: [];

        return $query->where(function (Builder $query) use ($searchTerm, $terms): void {
            $phrasePattern = '%'.$searchTerm.'%';
            $query->where(function (Builder $phraseQuery) use ($phrasePattern): void {
                $phraseQuery->where('products.name', 'like', $phrasePattern)
                    ->orWhere('products.description', 'like', $phrasePattern)
                    ->orWhereHas('brand', static fn (Builder $brandQuery): Builder => $brandQuery->where('name', 'like', $phrasePattern));
            });

            if ($terms === []) {
                return;
            }

            $query->orWhere(function (Builder $termQuery) use ($terms): void {
                foreach ($terms as $term) {
                    $termQuery->where(function (Builder $matchQuery) use ($term): void {
                        $pattern = '%'.$term.'%';
                        $matchQuery->where('products.name', 'like', $pattern)
                            ->orWhere('products.description', 'like', $pattern)
                            ->orWhereHas('brand', static fn (Builder $brandQuery): Builder => $brandQuery->where('name', 'like', $pattern));

                        foreach ($this->fuzzyPatterns($term) as $fuzzyPattern) {
                            $matchQuery->orWhere('products.name', 'like', $fuzzyPattern);
                        }
                    });
                }
            });
        });
    }

    /**
     * @return list<string>
     */
    private function fuzzyPatterns(string $term): array
    {
        $length = mb_strlen($term);

        if ($length < 3 || $length > 32) {
            return [];
        }

        $patterns = [];

        for ($index = 0; $index < $length; $index++) {
            $prefix = mb_substr($term, 0, $index);
            $character = mb_substr($term, $index, 1);
            $suffix = mb_substr($term, $index + 1);

            $patterns[] = '%'.$prefix.'_'.$suffix.'%';
            $patterns[] = '%'.$prefix.'_'.$character.$suffix.'%';

            if ($length >= 4) {
                $patterns[] = '%'.$prefix.$suffix.'%';
            }

            if ($index < $length - 1) {
                $nextCharacter = mb_substr($term, $index + 1, 1);
                $remaining = mb_substr($term, $index + 2);
                $patterns[] = '%'.$prefix.$nextCharacter.$character.$remaining.'%';
            }
        }

        $patterns[] = '%_'.$term.'%';
        $patterns[] = '%'.$term.'_%';

        return array_values(array_unique($patterns));
    }

    /**
     * @return array<string, string|\Closure>
     */
    private function productCardRelations(?\Closure $variantConstraint = null): array
    {
        return [
            'category:id,name,slug',
            'brand:id,name,logo',
            'images' => static fn (Relation $query): Relation => $query
                ->orderByDesc('is_primary')
                ->orderBy('sort_order')
                ->orderBy('id')
                ->limit(1),
            'variants' => static function (Relation $query) use ($variantConstraint): void {
                if ($variantConstraint !== null) {
                    $variantConstraint($query);
                } else {
                    $query->where('status', 1);
                }

                $query->orderBy('price')
                    ->orderBy('id')
                    ->limit(1)
                    ->with('inventory');
            },
        ];
    }
}
