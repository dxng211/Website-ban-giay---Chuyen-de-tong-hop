<?php

namespace Tests\Unit;

use App\Enums\OrderStatus;
use App\Enums\PaymentMethod;
use App\Enums\PaymentStatus;
use App\Enums\Role;
use App\Exceptions\InsufficientException;
use App\Exceptions\OrderCantBeCancelledException;
use App\Models\Cart;
use App\Models\CartItem;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\User;
use App\Repositories\CartRepository;
use App\Repositories\OrderRepository;
use App\Repositories\ProductRepository;
use App\Services\OrderService;
use App\Services\PaymentService;
use Closure;
use Illuminate\Database\ConnectionInterface;
use Illuminate\Database\ConnectionResolverInterface;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\SQLiteConnection;
use Illuminate\Support\Facades\DB;
use Mockery;
use Mockery\MockInterface;
use Tests\TestCase;

class OrderServiceTest extends TestCase
{
    private OrderRepository|MockInterface $orderRepo;

    private ProductRepository|MockInterface $productRepo;

    private CartRepository|MockInterface $cartRepo;

    private PaymentService|MockInterface $paymentService;

    private OrderService $service;

    private ?ConnectionResolverInterface $originalResolver = null;

    protected function setUp(): void
    {
        parent::setUp();

        $this->originalResolver = Model::getConnectionResolver();

        $this->orderRepo = Mockery::mock(OrderRepository::class);
        $this->productRepo = Mockery::mock(ProductRepository::class);
        $this->cartRepo = Mockery::mock(CartRepository::class);
        $this->paymentService = Mockery::mock(PaymentService::class);

        $this->service = new OrderService(
            $this->orderRepo,
            $this->productRepo,
            $this->cartRepo,
            $this->paymentService,
        );
    }

    protected function tearDown(): void
    {
        if ($this->originalResolver !== null) {
            Model::setConnectionResolver($this->originalResolver);
        } else {
            Model::unsetConnectionResolver();
        }

        parent::tearDown();
    }

    public function test_checkout_cod_succeeds(): void
    {
        // Arrange
        $user = $this->makeUser(1, Role::Customer);
        $cart = $this->makeCartWithItem(1, $user->id, variantId: 10, quantity: 2, basePrice: 500000);

        $this->mockOrderCodeUniquenessCheck();

        $savedOrder = new class extends Order {
            public bool $itemsLoaded = false;

            public function load($relations)
            {
                if ($relations === 'items') {
                    $this->itemsLoaded = true;
                }

                return $this;
            }
        };
        $savedOrder->id = 99;

        $this->cartRepo->shouldReceive('findByUserOrSession')
            ->once()
            ->with($user->id, null)
            ->andReturn($cart);

        DB::shouldReceive('transaction')
            ->once()
            ->andReturnUsing(fn (Closure $callback) => $callback());

        $this->productRepo->shouldReceive('deductStock')
            ->once()
            ->with(10, 2);

        $this->orderRepo->shouldReceive('saveOrder')
            ->once()
            ->with(Mockery::on(function (array $payload) use ($user): bool {
                return str_starts_with($payload['order_code'], 'HUCE')
                    && $payload['user_id'] === $user->id
                    && $payload['recipient_name'] === 'Nguyen Van A'
                    && $payload['recipient_phone'] === '0901234567'
                    && $payload['shipping_address'] === '123 Le Loi, Ha Noi'
                    && $payload['payment_method'] === PaymentMethod::Cod
                    && $payload['payment_status'] === PaymentStatus::Unpaid
                    && $payload['order_status'] === OrderStatus::Pending
                    && $payload['total_amount'] === 1000000
                    && $payload['note'] === 'Giao giờ hành chính';
            }))
            ->andReturn($savedOrder);

        $this->orderRepo->shouldReceive('saveOrderItems')
            ->once()
            ->with(99, Mockery::on(function (array $items): bool {
                return count($items) === 1
                    && $items[0]['product_variant_id'] === 10
                    && $items[0]['product_name_snapshot'] === 'Giày Sneaker Test'
                    && $items[0]['size_snapshot'] === '41'
                    && $items[0]['unit_price_snapshot'] === 500000
                    && $items[0]['quantity'] === 2
                    && $items[0]['subtotal'] === 1000000;
            }));

        $this->cartRepo->shouldReceive('clearCart')
            ->once()
            ->with($user->id);

        $this->paymentService->shouldNotReceive('getQr');

        // Act
        $result = $this->service->checkout($user, [
            'recipient_name' => 'Nguyen Van A',
            'recipient_phone' => '0901234567',
            'shipping_address' => '123 Le Loi, Ha Noi',
            'payment_method' => PaymentMethod::Cod->value,
            'note' => 'Giao giờ hành chính',
        ]);

        // Assert
        $this->assertSame($savedOrder, $result['order']);
        $this->assertTrue($savedOrder->itemsLoaded);
        $this->assertNull($result['qrCodeUrl']);
        $this->assertNull($result['qrError']);
    }

    public function test_checkout_throws_insufficient_exception_when_stock_is_insufficient(): void
    {
        // Arrange
        $user = $this->makeUser(1, Role::Customer);
        $cart = $this->makeCartWithItem(1, $user->id, variantId: 10, quantity: 5, basePrice: 500000);

        $this->cartRepo->shouldReceive('findByUserOrSession')
            ->once()
            ->with($user->id, null)
            ->andReturn($cart);

        DB::shouldReceive('transaction')
            ->once()
            ->andReturnUsing(fn (Closure $callback) => $callback());

        $this->productRepo->shouldReceive('deductStock')
            ->once()
            ->with(10, 5)
            ->andThrow(new InsufficientException('Sản phẩm "Giày Sneaker Test" (Size 41) chỉ còn 2 sản phẩm trong kho.'));

        $this->orderRepo->shouldNotReceive('saveOrder');
        $this->orderRepo->shouldNotReceive('saveOrderItems');
        $this->cartRepo->shouldNotReceive('clearCart');
        $this->paymentService->shouldNotReceive('getQr');

        // Act
        $thrown = null;
        try {
            $this->service->checkout($user, [
                'recipient_name' => 'Nguyen Van A',
                'recipient_phone' => '0901234567',
                'shipping_address' => '123 Le Loi, Ha Noi',
                'payment_method' => PaymentMethod::Cod->value,
            ]);
        } catch (InsufficientException $e) {
            $thrown = $e;
        }

        // Assert
        $this->assertInstanceOf(InsufficientException::class, $thrown);
        $this->assertStringContainsString('chỉ còn 2 sản phẩm trong kho', $thrown->getMessage());
    }

    public function test_cancel_pending_order_restores_stock(): void
    {
        // Arrange
        $customer = $this->makeUser(1, Role::Customer);

        $item1 = new OrderItem([
            'order_id' => 50,
            'product_variant_id' => 10,
            'quantity' => 2,
        ]);
        $item2 = new OrderItem([
            'order_id' => 50,
            'product_variant_id' => 11,
            'quantity' => 1,
        ]);

        $order = new Order([
            'user_id' => $customer->id,
            'order_status' => OrderStatus::Pending,
        ]);
        $order->id = 50;
        $order->setRelation('items', new EloquentCollection([$item1, $item2]));

        $cancelledOrder = new Order([
            'user_id' => $customer->id,
            'order_status' => OrderStatus::Cancelled,
        ]);
        $cancelledOrder->id = 50;

        $this->orderRepo->shouldReceive('findById')
            ->once()
            ->with(50)
            ->andReturn($order);

        DB::shouldReceive('transaction')
            ->once()
            ->andReturnUsing(fn (Closure $callback) => $callback());

        $this->orderRepo->shouldReceive('updateStatus')
            ->once()
            ->with(50, OrderStatus::Cancelled)
            ->andReturn($cancelledOrder);

        $this->productRepo->shouldReceive('restoreStock')
            ->once()
            ->with(10, 2);

        $this->productRepo->shouldReceive('restoreStock')
            ->once()
            ->with(11, 1);

        // Act
        $result = $this->service->cancel(50, $customer);

        // Assert
        $this->assertSame($cancelledOrder, $result);
        $this->assertSame(OrderStatus::Cancelled, $result->order_status);
    }

    public function test_cancel_delivered_order_throws_order_cant_be_cancelled_exception(): void
    {
        // Arrange
        $customer = $this->makeUser(1, Role::Customer);

        $order = new Order([
            'user_id' => $customer->id,
            'order_status' => OrderStatus::Completed,
        ]);
        $order->id = 51;

        $this->orderRepo->shouldReceive('findById')
            ->once()
            ->with(51)
            ->andReturn($order);

        DB::shouldReceive('transaction')->never();
        $this->orderRepo->shouldNotReceive('updateStatus');
        $this->productRepo->shouldNotReceive('restoreStock');

        // Act
        $thrown = null;
        try {
            $this->service->cancel(51, $customer);
        } catch (OrderCantBeCancelledException $e) {
            $thrown = $e;
        }

        // Assert
        $this->assertInstanceOf(OrderCantBeCancelledException::class, $thrown);
    }

    private function mockOrderCodeUniquenessCheck(): void
    {
        $connection = new class(fn () => null) extends SQLiteConnection {
            public function select($query, $bindings = [], $useReadPdo = true): array
            {
                return [];
            }
        };

        $resolver = new class($connection) implements ConnectionResolverInterface {
            public function __construct(private ConnectionInterface $connection) {}

            public function connection($name = null): ConnectionInterface
            {
                return $this->connection;
            }

            public function getDefaultConnection(): string
            {
                return 'sqlite';
            }

            public function setDefaultConnection($name): void {}
        };

        Model::setConnectionResolver($resolver);
    }

    private function makeUser(int $id, Role $role): User
    {
        $user = new User([
            'full_name' => 'Nguyen Van A',
            'email' => 'customer@example.com',
            'role' => $role,
        ]);
        $user->id = $id;

        return $user;
    }

    private function makeCartWithItem(
        int $cartId,
        int $userId,
        int $variantId,
        int $quantity,
        int $basePrice,
        ?int $salePrice = null
    ): Cart {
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
            'cart_id' => $cartId,
            'product_variant_id' => $variantId,
            'quantity' => $quantity,
        ]);
        $item->id = 100;
        $item->setRelation('variant', $variant);

        $cart = new Cart([
            'user_id' => $userId,
            'session_token' => null,
        ]);
        $cart->id = $cartId;
        $cart->setRelation('items', new EloquentCollection([$item]));

        return $cart;
    }
}
