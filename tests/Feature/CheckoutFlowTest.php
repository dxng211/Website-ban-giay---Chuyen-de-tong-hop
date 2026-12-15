<?php

namespace Tests\Feature;

use App\Enums\OrderStatus;
use App\Enums\PaymentMethod;
use App\Enums\PaymentStatus;
use App\Enums\Role;
use App\Models\Cart;
use App\Models\CartItem;
use App\Models\Category;
use App\Models\Order;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CheckoutFlowTest extends TestCase
{
    use RefreshDatabase;

    public function test_guest_visiting_checkout_is_redirected_to_account(): void
    {
        // Arrange

        // Act
        $response = $this->get('/checkout');

        // Assert
        $response->assertRedirect(route('account'));
    }

    public function test_customer_with_empty_cart_visiting_checkout_is_redirected_to_cart(): void
    {
        // Arrange
        $customer = $this->createCustomer('empty@example.com');

        // Act
        $response = $this->actingAs($customer)->get('/checkout');

        // Assert
        $response->assertRedirect(route('cart.index'));
    }

    public function test_customer_checkout_deducts_stock_and_clears_cart(): void
    {
        // Arrange
        $customer = $this->createCustomer('buyer@example.com');

        $category = Category::create([
            'name' => 'Giày thể thao',
            'group_type' => 'shoe',
            'slug' => 'giay-the-thao',
            'size_chart_key' => null,
        ]);

        $product = Product::create([
            'category_id' => $category->id,
            'sku' => 'SHOE-001',
            'name' => 'Giày Sneaker Classic',
            'gender' => 'unisex',
            'base_price' => 500000,
            'is_active' => true,
        ]);

        $variant = ProductVariant::create([
            'product_id' => $product->id,
            'size' => '41',
            'variant_sku' => 'SHOE-001-41',
            'stock_quantity' => 10,
        ]);

        $cart = Cart::create([
            'user_id' => $customer->id,
            'session_token' => null,
        ]);

        CartItem::create([
            'cart_id' => $cart->id,
            'product_variant_id' => $variant->id,
            'quantity' => 3,
        ]);

        $payload = [
            'recipient_name' => 'Nguyen Van A',
            'recipient_phone' => '0901234567',
            'shipping_address' => '123 Le Loi, Ha Noi',
            'payment_method' => PaymentMethod::Cod->value,
            'note' => 'Giao giờ hành chính',
        ];

        // Act
        $response = $this->actingAs($customer)->post('/checkout', $payload);

        // Assert
        $response->assertRedirect(route('account'));
        $response->assertSessionHas('success');

        $this->assertDatabaseHas('orders', [
            'user_id' => $customer->id,
            'recipient_name' => 'Nguyen Van A',
            'payment_method' => PaymentMethod::Cod->value,
            'order_status' => OrderStatus::Pending->value,
            'total_amount' => 1500000,
        ]);

        $this->assertDatabaseHas('order_items', [
            'product_variant_id' => $variant->id,
            'quantity' => 3,
            'subtotal' => 1500000,
        ]);

        $this->assertDatabaseHas('product_variants', [
            'id' => $variant->id,
            'stock_quantity' => 7,
        ]);

        $this->assertDatabaseMissing('cart_items', [
            'cart_id' => $cart->id,
        ]);
    }

    public function test_customer_a_cannot_cancel_order_belonging_to_customer_b(): void
    {
        // Arrange
        $customerA = $this->createCustomer('customera@example.com');
        $customerB = $this->createCustomer('customerb@example.com');

        $order = Order::create([
            'order_code' => 'HUCE2612140001',
            'user_id' => $customerB->id,
            'recipient_name' => 'Customer B',
            'recipient_phone' => '0987654321',
            'shipping_address' => '456 Tran Hung Dao, Ha Noi',
            'payment_method' => PaymentMethod::Cod,
            'payment_status' => PaymentStatus::Unpaid,
            'order_status' => OrderStatus::Pending,
            'total_amount' => 500000,
        ]);

        // Act
        $response = $this->actingAs($customerA)->post("/orders/{$order->id}/cancel");

        // Assert
        $response->assertForbidden();

        $this->assertDatabaseHas('orders', [
            'id' => $order->id,
            'order_status' => OrderStatus::Pending->value,
        ]);
    }

    private function createCustomer(string $email): User
    {
        return User::create([
            'full_name' => 'Test Customer',
            'email' => $email,
            'password' => 'password',
            'role' => Role::Customer,
            'is_locked' => false,
        ]);
    }
}
