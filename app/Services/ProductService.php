<?php

namespace App\Services;

use App\Exceptions\TransactionFailedException;
use App\Models\Category;
use App\Models\Product;
use App\Repositories\ProductRepository;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Throwable;

/**
 * Phụ thuộc: ProductRepository.
 */
class ProductService
{
    public function __construct(
        private readonly ProductRepository $products,
    ) {}

    /**
     * Dữ liệu trang chủ.
     */
    public function getHomeData(int $limit = 4): array
    {
        $bestSellers = $this->products->getBestSellers($limit);
        $newestProducts = $this->products->getNewest($limit);

        $featuredCategories = Category::query()
            ->orderBy('id')
            ->limit(3)
            ->get();

        return [
            'featuredCategories' => $featuredCategories,
            'bestSellerProducts' => $bestSellers,
            'newestProducts' => $newestProducts,
            'bestSellers' => $bestSellers,
            'newest' => $newestProducts,
        ];
    }

    /**
     * Danh sách sản phẩm có lọc và phân trang (UC03). Mặc định sắp bán chạy nhất.
     */
    public function list(array $filters = []): LengthAwarePaginator
    {
        return $this->products->list($filters);
    }

    /**
     * Lấy danh sách size giày đang còn hàng (phục vụ bộ lọc trang Giày).
     */
    public function getInStockShoeSizes(): array
    {
        return $this->products->getInStockShoeSizes();
    }

    /**
     * Lấy danh sách danh mục phụ kiện (phục vụ bộ lọc trang Phụ kiện).
     */
    public function getAccessoryCategories(): Collection
    {
        return Category::query()
            ->where('group_type', 'accessory')
            ->orderBy('name')
            ->get();
    }

    /**
     * Lấy danh sách danh mục phục vụ form tạo/sửa sản phẩm.
     */
    public function getFormCategories(): Collection
    {
        return Category::query()->orderBy('name')->get();
    }

    /**
     * Chi tiết sản phẩm (UC04, Seq01), kèm sản phẩm liên quan.
     */
    public function getById(int $id, bool $onlyActive = true): Product
    {
        $product = $this->products->findWithSizes($id, $onlyActive);

        if (! $product) {
            throw (new ModelNotFoundException)->setModel(Product::class, [$id]);
        }

        $product->setRelation('relatedProducts', $this->products->getRelated($product, 4));

        return $product;
    }

    /**
     * Admin thêm sản phẩm (Seq06): lưu ảnh, mở Transaction, lưu sản phẩm và các size.
     */
    public function create(array $data): Product
    {
        $uploadedPaths = $this->storeUploadedImages($data);

        try {
            return DB::transaction(function () use ($data, $uploadedPaths) {
                $payload = $data;
                unset($payload['variants'], $payload['has_sizes'], $payload['stock_quantity']);

                if (! empty($uploadedPaths)) {
                    $payload['images'] = $uploadedPaths;
                }

                $variants = $this->resolveVariants($data);

                return $this->products->saveProductAndVariants($payload, $variants);
            });
        } catch (Throwable $e) {
            foreach ($uploadedPaths as $path) {
                $this->deleteImage($path);
            }
            throw new TransactionFailedException('Không thể tạo sản phẩm: ' . $e->getMessage(), 0, $e);
        }
    }

    /**
     * Admin sửa sản phẩm (Seq06).
     */
    public function update(int $id, array $data): Product
    {
        $existing = $this->getById($id, false);
        $oldImagePaths = $existing->images->pluck('image_url')->all();
        $newUploadedPaths = $this->storeUploadedImages($data);

        try {
            $product = DB::transaction(function () use ($id, $data, $newUploadedPaths) {
                $payload = $data;
                unset($payload['variants'], $payload['has_sizes'], $payload['stock_quantity']);

                if (! empty($newUploadedPaths)) {
                    $payload['images'] = $newUploadedPaths;
                }

                $variants = $this->resolveVariants($data);

                return $this->products->saveProductAndVariants($payload, $variants, $id);
            });

            if (! empty($newUploadedPaths)) {
                foreach ($oldImagePaths as $oldPath) {
                    if (! in_array($oldPath, $newUploadedPaths, true)) {
                        $this->deleteImage($oldPath);
                    }
                }
            }

            return $product;
        } catch (Throwable $e) {
            foreach ($newUploadedPaths as $path) {
                $this->deleteImage($path);
            }
            throw new TransactionFailedException('Không thể cập nhật sản phẩm: ' . $e->getMessage(), 0, $e);
        }
    }

    private function resolveVariants(array $data): array
    {
        $hasSizes = array_key_exists('has_sizes', $data)
            ? filter_var($data['has_sizes'], FILTER_VALIDATE_BOOLEAN)
            : true;

        if (! $hasSizes) {
            return [[
                'size' => 'Mặc định',
                'sku' => ($data['sku'] ?? 'PRD') . '-DEFAULT',
                'stock_quantity' => max(0, (int) ($data['stock_quantity'] ?? 0)),
            ]];
        }

        if (! empty($data['variants']) && is_array($data['variants'])) {
            return array_values(array_filter(
                $data['variants'],
                fn ($v) => is_array($v) && trim((string) ($v['size'] ?? '')) !== ''
            ));
        }

        return [];
    }

    /**
     * Admin cập nhật tồn kho theo size.
     */
    public function updateStock(int $id, array $stocks): void
    {
        $this->getById($id, false);

        $sanitized = [];
        foreach ($stocks as $variantId => $qty) {
            $sanitized[$variantId] = max(0, (int) $qty);
        }

        $this->products->updateStock($id, $sanitized);
    }

    /**
     * Admin xóa mềm sản phẩm (BR2-UC09).
     */
    public function close(int $id): void
    {
        $this->getById($id, false);
        $this->products->softDelete($id);
    }

    private function storeUploadedImages(array $data): array
    {
        $paths = [];

        if (! empty($data['image'])) {
            $main = $this->storeImage($data['image']);
            if ($main !== null) {
                $paths[] = $main;
            }
        }

        if (! empty($data['images']) && is_array($data['images'])) {
            foreach ($data['images'] as $img) {
                $p = $this->storeImage($img);
                if ($p !== null) {
                    $paths[] = $p;
                }
            }
        }

        return array_slice($paths, 0, 5);
    }

    private function storeImage(mixed $file): ?string
    {
        if (! $file instanceof UploadedFile) {
            return is_string($file) && $file !== '' ? $file : null;
        }

        $storedPath = $file->store('products', 'public');

        return $storedPath ? 'storage/' . $storedPath : null;
    }

    private function deleteImage(?string $path): void
    {
        if (! $path || str_starts_with($path, 'http')) {
            return;
        }

        $diskPath = ltrim(preg_replace('/^storage\//', '', $path), '/');

        if ($diskPath !== '' && Storage::disk('public')->exists($diskPath)) {
            Storage::disk('public')->delete($diskPath);
        }
    }
}
