<?php

namespace App\Repositories;

use App\Enums\CategoryGroupType;
use App\Exceptions\InsufficientException;
use App\Models\Product;
use App\Models\ProductVariant;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;

/**
 * Truy vấn nhóm bảng products, product_variants, product_images. Dùng các scope trong Model Product.
 */
class ProductRepository
{
    /**
     * Chi tiết sản phẩm kèm ảnh và các size (Seq01).
     */
    public function findWithSizes(int $id, bool $onlyActive = true): ?Product
    {
        return Product::query()
            ->when($onlyActive, fn ($q) => $q->where('is_active', true))
            ->with([
                'category.sizeChartGroup',
                'images' => fn ($q) => $q->orderBy('sort_order')->orderBy('id'),
                'variants' => fn ($q) => $q->orderBy('id'),
            ])
            ->find($id);
    }

    /**
     * Danh sách có lọc (giá, giảm giá, giới tính, size, loại) và phân trang. Mặc định bán chạy nhất lên trước.
     */
    public function list(array $filters = []): LengthAwarePaginator
    {
        $isAdminScope = ($filters['scope'] ?? null) === 'admin';

        $query = Product::query()
            ->with([
                'images' => fn ($q) => $q->orderBy('sort_order')->orderBy('id'),
                'category',
                'variants' => fn ($q) => $q->orderBy('id'),
            ]);

        // Nếu không phải trang quản trị (scope = admin) thì chỉ lấy sản phẩm đang hiển thị
        if (! $isAdminScope) {
            $query->where('is_active', true);
        } else {
            $status = $filters['status'] ?? null;
            if ($status === 'deleted') {
                $query->onlyTrashed();
            } elseif ($status === 'inactive' || $status === 'hidden') {
                $query->where('is_active', false);
            } elseif ($status === 'active') {
                $query->where('is_active', true);
            } elseif (isset($filters['is_active']) && $filters['is_active'] !== '') {
                $query->where('is_active', (bool) $filters['is_active']);
            }
        }

        // Lọc theo nhóm danh mục ('shoe' hoặc 'accessory')
        if (! empty($filters['group'])) {
            $groupValue = $filters['group'] instanceof CategoryGroupType
                ? $filters['group']->value
                : (string) $filters['group'];
            $query->whereHas('category', fn ($q) => $q->where('group_type', $groupValue));
        }

        // Lọc theo danh mục cụ thể (id hoặc slug)
        $categoryFilter = $filters['category'] ?? $filters['category_id'] ?? null;
        if (! empty($categoryFilter)) {
            $query->whereHas('category', function ($q) use ($categoryFilter) {
                is_numeric($categoryFilter)
                    ? $q->where('id', (int) $categoryFilter)
                    : $q->where('slug', $categoryFilter);
            });
        }

        // Tìm kiếm theo tên hoặc SKU
        $keyword = trim((string) ($filters['keyword'] ?? $filters['q'] ?? $filters['search'] ?? ''));
        if ($keyword !== '') {
            $query->where(function ($q) use ($keyword) {
                $q->where('name', 'like', "%{$keyword}%")
                    ->orWhere('sku', 'like', "%{$keyword}%");
            });
        }

        // Lọc theo giới tính (male, female, unisex)
        if (! empty($filters['gender'])) {
            $query->where('gender', $filters['gender']);
        }

        // Lọc theo size còn tồn kho (> 0)
        if (! empty($filters['size'])) {
            $size = (string) $filters['size'];
            $query->whereHas('variants', function ($q) use ($size) {
                $q->where('size', $size)
                    ->where('stock_quantity', '>', 0);
            });
        }

        // Lọc chỉ sản phẩm đang giảm giá
        if (! empty($filters['on_sale'])) {
            $query->whereNotNull('sale_price')
                ->where('sale_price', '>', 0)
                ->whereColumn('sale_price', '<', 'base_price');
        }

        // Lọc theo khoảng giá
        if (isset($filters['min_price']) && $filters['min_price'] !== '') {
            $query->whereRaw('COALESCE(NULLIF(sale_price, 0), base_price) >= ?', [(int) $filters['min_price']]);
        }
        if (isset($filters['max_price']) && $filters['max_price'] !== '') {
            $query->whereRaw('COALESCE(NULLIF(sale_price, 0), base_price) <= ?', [(int) $filters['max_price']]);
        }

        // Sắp xếp (mặc định storefront: bán chạy nhất; admin: mới nhất)
        $sort = $filters['sort'] ?? ($isAdminScope ? 'newest' : 'default');

        if ($sort === 'sale') {
            $query->whereNotNull('sale_price')
                ->where('sale_price', '>', 0)
                ->whereColumn('sale_price', '<', 'base_price')
                ->orderByDesc('sold_count')
                ->orderByDesc('id');
        } elseif ($sort === 'price_asc') {
            $query->orderByRaw('COALESCE(NULLIF(sale_price, 0), base_price) ASC')
                ->orderByDesc('id');
        } elseif ($sort === 'price_desc') {
            $query->orderByRaw('COALESCE(NULLIF(sale_price, 0), base_price) DESC')
                ->orderByDesc('id');
        } elseif ($sort === 'newest') {
            $query->latest('id');
        } else {
            $query->orderByDesc('sold_count')
                ->orderByDesc('id');
        }

        return $query->paginate((int) ($filters['per_page'] ?? 12))->withQueryString();
    }

    /**
     * Lấy danh sách các size giày hiện đang còn hàng (stock_quantity > 0) để hiển thị ở bộ lọc.
     */
    public function getInStockShoeSizes(): array
    {
        $sizes = ProductVariant::query()
            ->where('stock_quantity', '>', 0)
            ->whereHas('product', function ($q) {
                $q->where('is_active', true)
                    ->whereHas('category', fn ($c) => $c->where('group_type', 'shoe'));
            })
            ->distinct()
            ->pluck('size')
            ->filter()
            ->values()
            ->all();

        natsort($sizes);

        return array_values($sizes);
    }

    /**
     * Ứng viên cho Chatbot (Seq02): đúng size, trong khoảng giá (theo giá bán thực tế), còn hàng, bán chạy trước, tối đa $limit mẫu.
     */
    public function getProductsBySizeAndPrice(string $size, ?int $priceMin, ?int $priceMax, int $limit = 10, ?string $gender = null): Collection
    {
        $query = Product::query()
            ->where('is_active', true)
            ->whereHas('category', fn ($q) => $q->where('group_type', 'shoe'))
            ->whereHas('variants', function ($q) use ($size) {
                $q->where('size', $size)
                    ->where('stock_quantity', '>', 0);
            })
            ->with([
                'images' => fn ($q) => $q->orderBy('sort_order')->orderBy('id'),
                'category',
            ]);

        if (! empty($gender)) {
            $query->where('gender', $gender);
        }

        if ($priceMin !== null) {
            $query->whereRaw('COALESCE(NULLIF(sale_price, 0), base_price) >= ?', [$priceMin]);
        }

        if ($priceMax !== null) {
            $query->whereRaw('COALESCE(NULLIF(sale_price, 0), base_price) <= ?', [$priceMax]);
        }

        return $query
            ->orderByDesc('sold_count')
            ->orderByDesc('id')
            ->limit($limit)
            ->get();
    }

    /**
     * Tồn kho hiện tại của một biến thể (Seq03).
     */
    public function checkStock(int $variantId): int
    {
        return (int) (ProductVariant::whereKey($variantId)->value('stock_quantity') ?? 0);
    }

    /**
     * Trừ kho khi đặt hàng (Seq04). Dùng lockForUpdate và điều kiện stock_quantity >= $qty.
     */
    public function deductStock(int $variantId, int $qty): void
    {
        $variant = ProductVariant::query()
            ->with('product')
            ->whereKey($variantId)
            ->lockForUpdate()
            ->first();

        if (! $variant || ! $variant->product || ! $variant->product->is_active) {
            throw new InsufficientException('Một sản phẩm trong giỏ hàng hiện không còn kinh doanh.');
        }

        if ($variant->stock_quantity < $qty) {
            $name = $variant->product->name;
            $sizeText = $variant->size !== 'Mặc định' ? " (Size {$variant->size})" : '';
            throw new InsufficientException(
                "Sản phẩm \"{$name}\"{$sizeText} chỉ còn {$variant->stock_quantity} sản phẩm trong kho."
            );
        }

        $variant->decrement('stock_quantity', $qty);
    }

    /**
     * Hoàn kho khi hủy đơn (Seq05).
     */
    public function restoreStock(int $variantId, int $qty): void
    {
        ProductVariant::query()
            ->whereKey($variantId)
            ->increment('stock_quantity', $qty);
    }

    /**
     * Lưu sản phẩm và các size (Seq06). Transaction do Service mở.
     */
    public function saveProductAndVariants(array $productData, array $variants, ?int $productId = null): Product
    {
        if (array_key_exists('price', $productData) && ! array_key_exists('base_price', $productData)) {
            $productData['base_price'] = $productData['price'];
        }

        if (array_key_exists('is_active', $productData)) {
            $productData['is_active'] = filter_var($productData['is_active'], FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE) ?? true;
        } else {
            $productData['is_active'] = $productId !== null ? Product::findOrFail($productId)->is_active : true;
        }

        $images = $productData['images'] ?? null;
        unset($productData['price'], $productData['images'], $productData['image']);

        $fillableKeys = (new Product())->getFillable();
        $attributes = array_intersect_key($productData, array_flip($fillableKeys));

        if ($productId !== null) {
            $product = Product::findOrFail($productId);
            $product->update($attributes);
            $product->refresh();
        } else {
            $product = Product::create($attributes);
        }

        if (! empty($variants)) {
            $keepIds = [];
            foreach ($variants as $index => $variant) {
                $size = trim((string) ($variant['size'] ?? 'Mặc định'));
                if ($size === '') {
                    continue;
                }

                $variantSku = trim((string) ($variant['variant_sku'] ?? $variant['sku'] ?? ''));
                if ($variantSku === '') {
                    $variantSku = ($product->sku ?? 'PRD') . '-' . strtoupper(preg_replace('/[^A-Za-z0-9]+/', '', $size)) . '-' . ($index + 1);
                }

                $record = $product->variants()->updateOrCreate(
                    ['size' => $size],
                    [
                        'variant_sku' => $variantSku,
                        'stock_quantity' => max(0, (int) ($variant['stock_quantity'] ?? 0)),
                    ]
                );
                $keepIds[] = $record->id;
            }

            if (! empty($keepIds)) {
                $product->variants()->whereNotIn('id', $keepIds)->delete();
            }
        }

        if (is_array($images) && ! empty($images)) {
            $product->images()->delete();
            foreach ($images as $order => $path) {
                if (is_string($path) && $path !== '') {
                    $product->images()->create([
                        'image_url' => $path,
                        'sort_order' => (int) $order,
                    ]);
                }
            }
        }

        return $product->load(['images', 'variants', 'category']);
    }

    /**
     * Sản phẩm bán chạy nhất (trang chủ, thống kê).
     */
    public function getBestSellers(int $limit = 8): Collection
    {
        return Product::active()
            ->with([
                'images' => fn ($q) => $q->orderBy('sort_order')->orderBy('id'),
                'category',
            ])
            ->orderByDesc('sold_count')
            ->latest('id')
            ->limit($limit)
            ->get();
    }

    /**
     * Sản phẩm mới nhất (trang chủ).
     */
    public function getNewest(int $limit = 8): Collection
    {
        return Product::active()
            ->with([
                'images' => fn ($q) => $q->orderBy('sort_order')->orderBy('id'),
                'category',
            ])
            ->latest('id')
            ->limit($limit)
            ->get();
    }

    /**
     * Sản phẩm liên quan: cùng danh mục, khác id.
     */
    public function getRelated(Product $product, int $limit = 4): Collection
    {
        return Product::query()
            ->where('is_active', true)
            ->where('category_id', $product->category_id)
            ->whereKeyNot($product->id)
            ->with([
                'images' => fn ($q) => $q->orderBy('sort_order')->orderBy('id'),
                'category',
            ])
            ->orderByDesc('sold_count')
            ->orderByDesc('id')
            ->limit($limit)
            ->get();
    }

    /**
     * Sản phẩm sắp hết hàng (tổng tồn kho < $threshold).
     */
    public function getLowStockProducts(int $threshold = 10): Collection
    {
        return Product::query()
            ->where('is_active', true)
            ->withSum('variants as variants_sum_stock_quantity', 'stock_quantity')
            ->whereRaw(
                'COALESCE((SELECT SUM(stock_quantity) FROM product_variants WHERE product_variants.product_id = products.id), 0) < ?',
                [$threshold]
            )
            ->get();
    }

    /**
     * Admin cập nhật tồn kho theo size.
     */
    public function updateStock(int $productId, array $stocks): void
    {
        $product = Product::findOrFail($productId);

        foreach ($stocks as $variantId => $qty) {
            $product->variants()
                ->where('id', (int) $variantId)
                ->update(['stock_quantity' => max(0, (int) $qty)]);
        }
    }

    /**
     * Xóa mềm sản phẩm.
     */
    public function softDelete(int $id): void
    {
        $product = Product::findOrFail($id);
        $product->update(['is_active' => false]);
        $product->delete();
    }
}
