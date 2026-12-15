<?php

namespace Tests\Feature;

use App\Enums\CategoryGroupType;
use App\Enums\Role;
use App\Models\Category;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class ProductManagementTest extends TestCase
{
    use RefreshDatabase;

    private function createAdmin(): User
    {
        return User::query()->create([
            'full_name' => 'Admin Test',
            'email' => uniqid('admin_', true) . '@example.com',
            'password' => Hash::make('password123'),
            'role' => Role::Admin,
            'is_locked' => false,
        ]);
    }

    private function createShoeCategory(): Category
    {
        return Category::query()->create([
            'name' => 'Giày chạy bộ',
            'group_type' => CategoryGroupType::Shoe,
            'slug' => 'giay-chay-bo-' . uniqid(),
            'size_chart_key' => null,
        ]);
    }

    public function test_create_adminValidDataWithJfifImage_savesProductWithStoragePath(): void
    {
        // Arrange
        Storage::fake('public');
        $admin = $this->createAdmin();
        $category = $this->createShoeCategory();
        $jfifImage = UploadedFile::fake()->create('shoe.jfif', 120, 'image/jpeg');

        $payload = [
            'name' => 'Giày Chạy Bộ JFIF',
            'sku' => 'SHOE-JFIF-01',
            'category_id' => $category->id,
            'gender' => 'unisex',
            'price' => 1500000,
            'sale_price' => 1200000,
            'description' => 'Mô tả sản phẩm test.',
            'has_sizes' => '1',
            'is_active' => '1',
            'image' => $jfifImage,
            'variants' => [
                ['size' => '41', 'sku' => 'SHOE-JFIF-01-41', 'stock_quantity' => 12],
            ],
        ];

        // Act
        $response = $this->actingAs($admin)->post('/admin/products', $payload);

        // Assert
        $response->assertRedirect(route('admin.products.index'));

        $this->assertDatabaseHas('products', [
            'sku' => 'SHOE-JFIF-01',
            'name' => 'Giày Chạy Bộ JFIF',
            'category_id' => $category->id,
            'base_price' => 1500000,
            'sale_price' => 1200000,
            'is_active' => true,
        ]);

        $product = Product::query()->where('sku', 'SHOE-JFIF-01')->with('images')->firstOrFail();
        $this->assertCount(1, $product->images);

        $imageUrl = $product->images->first()->image_url;
        $this->assertStringStartsWith('storage/products/', $imageUrl);

        $diskPath = ltrim(preg_replace('/^storage\//', '', $imageUrl), '/');
        Storage::disk('public')->assertExists($diskPath);

        $this->assertDatabaseHas('product_variants', [
            'product_id' => $product->id,
            'size' => '41',
            'stock_quantity' => 12,
        ]);
    }

    public function test_create_missingName_returnsSessionValidationError(): void
    {
        // Arrange
        $admin = $this->createAdmin();
        $category = $this->createShoeCategory();

        // Act
        $response = $this->actingAs($admin)->post('/admin/products', [
            'sku' => 'NO-NAME-01',
            'category_id' => $category->id,
            'price' => 900000,
        ]);

        // Assert
        $response->assertSessionHasErrors(['name']);
        $this->assertDatabaseMissing('products', ['sku' => 'NO-NAME-01']);
    }

    public function test_create_duplicateSku_returnsValidationError(): void
    {
        // Arrange
        $admin = $this->createAdmin();
        $category = $this->createShoeCategory();
        Product::query()->create([
            'category_id' => $category->id,
            'sku' => 'DUP-SKU-01',
            'name' => 'Existing Shoe',
            'base_price' => 1000000,
            'is_active' => true,
        ]);

        // Act
        $response = $this->actingAs($admin)->postJson('/admin/products', [
            'name' => 'Duplicate SKU Shoe',
            'sku' => 'DUP-SKU-01',
            'category_id' => $category->id,
            'price' => 1100000,
        ]);

        // Assert
        $response->assertStatus(422)
            ->assertJsonValidationErrors(['sku']);
    }

    public function test_create_salePriceGreaterThanPrice_returnsValidationError(): void
    {
        // Arrange
        $admin = $this->createAdmin();
        $category = $this->createShoeCategory();

        // Act
        $response = $this->actingAs($admin)->postJson('/admin/products', [
            'name' => 'Invalid Sale Price Shoe',
            'sku' => 'BAD-SALE-01',
            'category_id' => $category->id,
            'price' => 1000000,
            'sale_price' => 1200000,
        ]);

        // Assert
        $response->assertStatus(422)
            ->assertJsonValidationErrors(['sale_price']);
        $this->assertDatabaseMissing('products', ['sku' => 'BAD-SALE-01']);
    }

    public function test_updateStock_admin_updatesVariantQuantities(): void
    {
        // Arrange
        $admin = $this->createAdmin();
        $category = $this->createShoeCategory();
        $product = Product::query()->create([
            'category_id' => $category->id,
            'sku' => 'STK-TEST-01',
            'name' => 'Stock Shoe',
            'base_price' => 1200000,
            'is_active' => true,
        ]);
        $variant40 = ProductVariant::query()->create([
            'product_id' => $product->id,
            'size' => '40',
            'variant_sku' => 'STK-TEST-01-40',
            'stock_quantity' => 5,
        ]);
        $variant41 = ProductVariant::query()->create([
            'product_id' => $product->id,
            'size' => '41',
            'variant_sku' => 'STK-TEST-01-41',
            'stock_quantity' => 3,
        ]);

        // Act
        $response = $this->actingAs($admin)->patch("/admin/products/{$product->id}/stock", [
            'stocks' => [
                $variant40->id => 20,
                $variant41->id => 0,
            ],
        ]);

        // Assert
        $response->assertRedirect(route('admin.products.index'));
        $this->assertDatabaseHas('product_variants', [
            'id' => $variant40->id,
            'stock_quantity' => 20,
        ]);
        $this->assertDatabaseHas('product_variants', [
            'id' => $variant41->id,
            'stock_quantity' => 0,
        ]);
    }

    public function test_close_admin_softDeletesProductAndMarksInactive(): void
    {
        // Arrange
        $admin = $this->createAdmin();
        $category = $this->createShoeCategory();
        $product = Product::query()->create([
            'category_id' => $category->id,
            'sku' => 'DEL-TEST-01',
            'name' => 'Soft Delete Shoe',
            'base_price' => 1400000,
            'is_active' => true,
        ]);

        // Act
        $response = $this->actingAs($admin)->delete("/admin/products/{$product->id}");

        // Assert
        $response->assertRedirect(route('admin.products.index'));
        $this->assertSoftDeleted('products', ['id' => $product->id]);
        $this->assertDatabaseHas('products', [
            'id' => $product->id,
            'is_active' => false,
        ]);
    }
}
