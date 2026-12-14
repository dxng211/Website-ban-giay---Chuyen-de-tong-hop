<?php

namespace Tests\Unit;

use App\Models\Cart;
use App\Models\CartItem;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Repositories\CartRepository;
use App\Repositories\ProductRepository;
use App\Services\CartService;
use DomainException;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Mockery;
use Mockery\MockInterface;
use PHPUnit\Framework\TestCase;

class CartServiceTest extends TestCase
{
    private CartRepository|MockInterface $cartRepo;

    private ProductRepository|MockInterface $productRepo;

    private CartService $service;

    protected function setUp(): void
    {
        parent::setUp();

        $this->cartRepo = Mockery::mock(CartRepository::class);
        $this->productRepo = Mockery::mock(ProductRepository::class);
        $this->service = new CartService($this->cartRepo, $this->productRepo);
    }

    protected function tearDown(): void
    {
        Mockery::close();

        parent::tearDown();
    }

    public function test_add_item_creates_new_cart_and_adds_item(): void
    {
        // Arrange
        $userId = 1;
        $variantId = 10;
        $quantity = 2;

        $newCart = $this->makeCart(1, $userId);
        $loadedItem = $this->makeCartItem(100, $variantId, $quantity, 500000);
        $loadedCart = $this->makeCart(1, $userId, [$loadedItem]);

        $this->productRepo->shouldReceive('checkStock')
            ->once()
            ->with($variantId)
            ->andReturn(10);

        $this->cartRepo->shouldReceive('findByUserOrSession')
            ->twice()
            ->with($userId, null)
            ->andReturn(null, $loadedCart);

        $this->cartRepo->shouldReceive('createCart')
            ->once()
            ->with($userId, null)
            ->andReturn($newCart);

        $this->cartRepo->shouldReceive('saveItem')
            ->once()
            ->with($newCart, $variantId, $quantity)
            ->andReturn($loadedItem);

        // Act
        $result = $this->service->addItem($userId, null, $variantId, $quantity);

        // Assert
        $this->assertSame($loadedCart, $result);
        $this->assertSame(1000000, $result->total);
        $this->assertSame(2, $result->total_quantity);
    }

    public function test_add_item_accumulates_quantity_when_variant_already_in_cart(): void
    {
        // Arrange
        $userId = 1;
        $variantId = 10;
        $existingQty = 2;
        $addQty = 3;
        $expectedQty = 5;

        $existingCart = $this->makeCart(1, $userId, [
            $this->makeCartItem(100, $variantId, $existingQty, 500000),
        ]);
        $updatedItem = $this->makeCartItem(100, $variantId, $expectedQty, 500000);
        $updatedCart = $this->makeCart(1, $userId, [$updatedItem]);

        $this->productRepo->shouldReceive('checkStock')
            ->once()
            ->with($variantId)
            ->andReturn(10);

        $this->cartRepo->shouldReceive('findByUserOrSession')
            ->twice()
            ->with($userId, null)
            ->andReturn($existingCart, $updatedCart);

        $this->cartRepo->shouldNotReceive('createCart');

        $this->cartRepo->shouldReceive('saveItem')
            ->once()
            ->with($existingCart, $variantId, $expectedQty)
            ->andReturn($updatedItem);

        // Act
        $result = $this->service->addItem($userId, null, $variantId, $addQty);

        // Assert
        $this->assertSame($updatedCart, $result);
        $this->assertSame(2500000, $result->total);
        $this->assertSame($expectedQty, $result->total_quantity);
    }

    public function test_add_item_throws_domain_exception_when_exceeding_stock(): void
    {
        // Arrange
        $userId = 1;
        $variantId = 10;
        $existingCart = $this->makeCart(1, $userId, [
            $this->makeCartItem(100, $variantId, 4, 500000),
        ]);

        $this->productRepo->shouldReceive('checkStock')
            ->once()
            ->with($variantId)
            ->andReturn(5);

        $this->cartRepo->shouldReceive('findByUserOrSession')
            ->once()
            ->with($userId, null)
            ->andReturn($existingCart);

        $this->cartRepo->shouldNotReceive('createCart');
        $this->cartRepo->shouldNotReceive('saveItem');

        // Act
        $thrown = null;
        try {
            $this->service->addItem($userId, null, $variantId, 2);
        } catch (DomainException $e) {
            $thrown = $e;
        }

        // Assert
        $this->assertInstanceOf(DomainException::class, $thrown);
        $this->assertSame('Số lượng đặt vượt quá tồn kho hiện có (còn 5 sản phẩm).', $thrown->getMessage());
    }

    public function test_remove_item_deletes_item_and_returns_updated_cart(): void
    {
        // Arrange
        $userId = 1;
        $itemId = 100;

        $cartBefore = $this->makeCart(1, $userId, [
            $this->makeCartItem($itemId, 10, 2, 500000),
        ]);
        $cartAfter = $this->makeCart(1, $userId, []);

        $this->cartRepo->shouldReceive('findByUserOrSession')
            ->twice()
            ->with($userId, null)
            ->andReturn($cartBefore, $cartAfter);

        $this->cartRepo->shouldReceive('removeItem')
            ->once()
            ->with($cartBefore, $itemId);

        // Act
        $result = $this->service->removeItem($userId, null, $itemId);

        // Assert
        $this->assertSame($cartAfter, $result);
        $this->assertCount(0, $result->items);
        $this->assertSame(0, $result->total);
        $this->assertSame(0, $result->total_quantity);
    }

    private function makeCartItem(
        int $itemId,
        int $variantId,
        int $quantity,
        int $basePrice,
        ?int $salePrice = null
    ): CartItem {
        $product = new Product([
            'name' => 'Giày Sneaker Test',
            'base_price' => $basePrice,
            'sale_price' => $salePrice,
            'is_active' => true,
        ]);
        $product->id = 1;

        $variant = new ProductVariant([
            'product_id' => $product->id,
            'size' => '41',
            'stock_quantity' => 10,
        ]);
        $variant->id = $variantId;
        $variant->setRelation('product', $product);

        $item = new CartItem([
            'cart_id' => 1,
            'product_variant_id' => $variantId,
            'quantity' => $quantity,
        ]);
        $item->id = $itemId;
        $item->setRelation('variant', $variant);

        return $item;
    }

    /**
     * @param  array<int, CartItem>  $items
     */
    private function makeCart(int $cartId, ?int $userId, array $items = []): Cart
    {
        $cart = new Cart([
            'user_id' => $userId,
            'session_token' => null,
        ]);
        $cart->id = $cartId;
        $cart->setRelation('items', new EloquentCollection($items));

        return $cart;
    }
}
