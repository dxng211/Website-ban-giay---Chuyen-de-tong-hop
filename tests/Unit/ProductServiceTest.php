<?php

namespace Tests\Unit;

use App\Exceptions\TransactionFailedException;
use App\Models\Product;
use App\Models\ProductImage;
use App\Repositories\ProductRepository;
use App\Services\ProductService;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Mockery;
use Mockery\MockInterface;
use RuntimeException;
use Tests\TestCase;

class ProductServiceTest extends TestCase
{
    private ProductRepository&MockInterface $productRepo;

    private ProductService $service;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('public');
        $this->productRepo = Mockery::mock(ProductRepository::class);
        $this->service = new ProductService($this->productRepo);
    }

    protected function tearDown(): void
    {
        Mockery::close();
        parent::tearDown();
    }

    public function test_create_validDataWithJfifImage_storesJpgAndSavesProduct(): void
    {
        // Arrange
        $jfifFile = UploadedFile::fake()->create('sneaker.jfif', 120, 'image/jpeg');
        $data = [
            'category_id' => 1,
            'sku' => 'NIKE-JFIF-01',
            'name' => 'Nike Test JFIF',
            'price' => 1500000,
            'has_sizes' => false,
            'stock_quantity' => 10,
            'image' => $jfifFile,
        ];

        $expectedProduct = new Product([
            'sku' => 'NIKE-JFIF-01',
            'name' => 'Nike Test JFIF',
        ]);
        $capturedPayload = null;
        $capturedVariants = null;

        DB::shouldReceive('transaction')
            ->once()
            ->andReturnUsing(fn (callable $callback) => $callback());

        $this->productRepo
            ->shouldReceive('saveProductAndVariants')
            ->once()
            ->withArgs(function (array $payload, array $variants) use (&$capturedPayload, &$capturedVariants) {
                $capturedPayload = $payload;
                $capturedVariants = $variants;

                return true;
            })
            ->andReturn($expectedProduct);

        // Act
        $result = $this->service->create($data);

        // Assert
        $this->assertSame($expectedProduct, $result);
        $this->assertIsArray($capturedPayload);
        $this->assertNotEmpty($capturedPayload['images']);
        $this->assertStringEndsWith('.jpg', $capturedPayload['images'][0]);

        $diskPath = ltrim(preg_replace('/^storage\//', '', $capturedPayload['images'][0]), '/');
        Storage::disk('public')->assertExists($diskPath);

        $this->assertSame([[
            'size' => 'Mặc định',
            'sku' => 'NIKE-JFIF-01-DEFAULT',
            'stock_quantity' => 10,
        ]], $capturedVariants);
    }

    public function test_create_transactionThrowsException_deletesUploadedImages(): void
    {
        // Arrange
        $imageFile = UploadedFile::fake()->image('rollback-shoe.jpg');
        $data = [
            'category_id' => 1,
            'sku' => 'ERR-01',
            'name' => 'Product Rollback',
            'price' => 1200000,
            'has_sizes' => false,
            'stock_quantity' => 5,
            'image' => $imageFile,
        ];

        DB::shouldReceive('transaction')
            ->once()
            ->andReturnUsing(fn (callable $callback) => $callback());

        $this->productRepo
            ->shouldReceive('saveProductAndVariants')
            ->once()
            ->andThrow(new RuntimeException('Database insert failed'));

        $this->expectException(TransactionFailedException::class);

        try {
            // Act
            $this->service->create($data);
        } finally {
            // Assert
            $this->assertEmpty(Storage::disk('public')->allFiles('products'));
        }
    }

    public function test_update_withNewImage_deletesOldImage(): void
    {
        // Arrange
        $productId = 15;
        $oldImagePath = 'products/old-shoe.jpg';
        Storage::disk('public')->put($oldImagePath, 'old-image-binary');

        $existingProduct = new Product(['sku' => 'UPD-01', 'name' => 'Old Shoe']);
        $existingProduct->id = $productId;
        $existingProduct->setRelation('images', new EloquentCollection([
            new ProductImage(['image_url' => $oldImagePath]),
        ]));

        $newFile = UploadedFile::fake()->image('new-shoe.jpg');
        $data = [
            'category_id' => 1,
            'sku' => 'UPD-01',
            'name' => 'Updated Shoe',
            'price' => 1800000,
            'has_sizes' => true,
            'variants' => [
                ['size' => '41', 'sku' => 'UPD-01-41', 'stock_quantity' => 7],
            ],
            'image' => $newFile,
        ];

        $updatedProduct = new Product(['sku' => 'UPD-01', 'name' => 'Updated Shoe']);
        $capturedPayload = null;

        $this->productRepo
            ->shouldReceive('findWithSizes')
            ->once()
            ->with($productId, false)
            ->andReturn($existingProduct);

        $this->productRepo
            ->shouldReceive('getRelated')
            ->once()
            ->with($existingProduct, 4)
            ->andReturn(new EloquentCollection());

        DB::shouldReceive('transaction')
            ->once()
            ->andReturnUsing(fn (callable $callback) => $callback());

        $this->productRepo
            ->shouldReceive('saveProductAndVariants')
            ->once()
            ->withArgs(function (array $payload, array $variants, int $id) use (&$capturedPayload, $productId) {
                $capturedPayload = $payload;

                return $id === $productId && count($variants) === 1;
            })
            ->andReturn($updatedProduct);

        // Act
        $result = $this->service->update($productId, $data);

        // Assert
        $this->assertSame($updatedProduct, $result);
        Storage::disk('public')->assertMissing($oldImagePath);

        $newDiskPath = ltrim(preg_replace('/^storage\//', '', $capturedPayload['images'][0]), '/');
        Storage::disk('public')->assertExists($newDiskPath);
    }

    public function test_updateStock_negativeQuantity_sanitizesToZero(): void
    {
        // Arrange
        $productId = 7;
        $existingProduct = new Product(['sku' => 'STK-01', 'name' => 'Stock Shoe']);
        $existingProduct->id = $productId;

        $this->productRepo
            ->shouldReceive('findWithSizes')
            ->once()
            ->with($productId, false)
            ->andReturn($existingProduct);

        $this->productRepo
            ->shouldReceive('getRelated')
            ->once()
            ->with($existingProduct, 4)
            ->andReturn(new EloquentCollection());

        $this->productRepo
            ->shouldReceive('updateStock')
            ->once()
            ->with($productId, [
                101 => 0,
                102 => 8,
                103 => 0,
            ]);

        // Act
        $this->service->updateStock($productId, [
            101 => -5,
            102 => 8,
            103 => -1,
        ]);

        // Assert
        $this->addToAssertionCount(1);
    }
}
