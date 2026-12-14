<?php

namespace App\Services;

use App\Enums\OrderStatus;
use App\Enums\PaymentMethod;
use App\Enums\PaymentStatus;
use App\Enums\Role;
use App\Exceptions\InsufficientException;
use App\Exceptions\OrderCantBeCancelledException;
use App\Exceptions\PaymentException;
use App\Models\Order;
use App\Models\User;
use App\Repositories\CartRepository;
use App\Repositories\OrderRepository;
use App\Repositories\ProductRepository;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Phụ thuộc: OrderRepository, ProductRepository, CartRepository, PaymentService.
 */
class OrderService
{
    public function __construct(
        private readonly OrderRepository $orders,
        private readonly ProductRepository $products,
        private readonly CartRepository $carts,
        private readonly PaymentService $paymentService,
    ) {}

    /**
     * Đặt hàng (UC06, Seq04). Trả về đơn và URL mã QR (null nếu COD hoặc sinh QR lỗi).
     */
    public function checkout(User $user, array $data): array
    {
        // TODO: DB::transaction: sinh order_code; saveOrder (order_status = pending, payment_status = unpaid); saveOrderItems (snapshot)
        // TODO: deductStock từng biến thể; hết hàng -> InsufficientException (rollback); clearCart; commit
        // TODO: chuyển khoản: gọi $this->paymentService->getQr($order) SAU khi commit; PaymentException -> qrCodeUrl = null, đơn vẫn giữ pending
        // TODO: return ['order' => $order, 'qrCodeUrl' => $qrUrl]
        $cart = $this->carts->findByUserOrSession($user->id, null);

        if (! $cart || $cart->items->isEmpty()) {
            throw new InsufficientException('Giỏ hàng của bạn đang trống.');
        }

        $paymentMethod = $data['payment_method'] instanceof PaymentMethod
            ? $data['payment_method']
            : PaymentMethod::from((string) $data['payment_method']);

        $order = DB::transaction(function () use ($user, $data, $cart, $paymentMethod) {
            $itemsPayload = [];
            $totalAmount = 0;

            foreach ($cart->items as $cartItem) {
                $variant = $cartItem->variant;
                $product = $variant?->product;

                if (! $variant || ! $product || ! $product->is_active) {
                    throw new InsufficientException('Một sản phẩm trong giỏ hàng hiện không còn khả dụng.');
                }

                $qty = (int) $cartItem->quantity;
                // Trừ tồn kho từng biến thể (lockForUpdate, không đủ -> ném InsufficientException & rollback)
                $this->products->deductStock((int) $variant->id, $qty);

                $hasDiscount = $product->sale_price && $product->sale_price > 0 && $product->sale_price < $product->base_price;
                $unitPrice = (int) ($hasDiscount ? $product->sale_price : $product->base_price);
                $subtotal = $unitPrice * $qty;
                $totalAmount += $subtotal;

                $itemsPayload[] = [
                    'product_variant_id' => (int) $variant->id,
                    'product_name_snapshot' => $product->name,
                    'size_snapshot' => $variant->size,
                    'unit_price_snapshot' => $unitPrice,
                    'quantity' => $qty,
                    'subtotal' => $subtotal,
                ];
            }

            $savedOrder = $this->orders->saveOrder([
                'order_code' => $this->generateUniqueOrderCode(),
                'user_id' => $user->id,
                'recipient_name' => $data['recipient_name'],
                'recipient_phone' => $data['recipient_phone'],
                'shipping_address' => $data['shipping_address'],
                'payment_method' => $paymentMethod,
                'payment_status' => PaymentStatus::Unpaid,
                'order_status' => OrderStatus::Pending,
                'total_amount' => $totalAmount,
                'note' => $data['note'] ?? null,
            ]);

            $this->orders->saveOrderItems($savedOrder->id, $itemsPayload);
            $this->carts->clearCart($user->id);

            return $savedOrder;
        });

        $qrUrl = null;
        $qrError = null;

        if ($paymentMethod === PaymentMethod::BankTransfer) {
            try {
                $qrUrl = $this->paymentService->getQr($order);
            } catch (PaymentException $e) {
                $qrUrl = null;
                $qrError = $e->getMessage();
            }
        }

        return [
            'order' => $order->load('items'),
            'qrCodeUrl' => $qrUrl,
            'qrError' => $qrError,
        ];
    }

    /**
     * Danh sách đơn: Customer chỉ thấy đơn của mình, Admin thấy tất cả và lọc theo trạng thái.
     */
    public function list(User $actor, array $filters = []): LengthAwarePaginator
    {
        // TODO: quyết định phạm vi theo $actor->isAdmin(); $this->orders->list(...)
        $userId = $this->isAdmin($actor) ? null : $actor->id;

        return $this->orders->list($userId, $filters);
    }

    /**
     * Chi tiết đơn. Customer chỉ xem đơn của mình.
     */
    public function getById(int $id, User $actor): Order
    {
        // TODO: $this->orders->findById($id); kiểm tra quyền
        $order = $this->orders->findById($id);

        if (! $order) {
            abort(404, 'Không tìm thấy đơn hàng.');
        }

        if (! $this->isAdmin($actor) && (int) $order->user_id !== (int) $actor->id) {
            abort(403, 'Bạn không có quyền xem đơn hàng này.');
        }

        return $order;
    }

    /**
     * Admin đổi trạng thái đơn (UC10).
     */
    public function updateStatus(int $id, OrderStatus $status): Order
    {
        // TODO: kiểm tra $order->order_status->canTransitionTo($status); không hợp lệ -> OrderCantBeCancelledException hoặc lỗi nghiệp vụ
        // TODO: chuyển sang cancelled -> hoàn kho như cancel()
        $order = $this->orders->findById($id);

        if (! $order) {
            abort(404, 'Không tìm thấy đơn hàng.');
        }

        if (! $order->order_status->canTransitionTo($status)) {
            throw new OrderCantBeCancelledException(
                "Không thể chuyển trạng thái đơn từ \"{$order->order_status->label()}\" sang \"{$status->label()}\"."
            );
        }

        return DB::transaction(function () use ($order, $status) {
            $updated = $this->orders->updateStatus($order->id, $status);

            if ($status === OrderStatus::Cancelled) {
                foreach ($order->items as $item) {
                    $this->products->restoreStock((int) $item->product_variant_id, (int) $item->quantity);
                }
            }

            return $updated;
        });
    }

    /**
     * Hủy đơn (Seq05). Customer: chỉ khi pending. Admin: pending hoặc shipping. Hoàn kho từng biến thể.
     */
    public function cancel(int $id, User $actor): Order
    {
        // TODO: DB::transaction: updateStatus(cancelled); restoreStock từng dòng; sai điều kiện -> OrderCantBeCancelledException
        $order = $this->orders->findById($id);

        if (! $order) {
            abort(404, 'Không tìm thấy đơn hàng.');
        }

        $isAdmin = $this->isAdmin($actor);

        if (! $isAdmin) {
            if ((int) $order->user_id !== (int) $actor->id) {
                abort(403, 'Bạn không có quyền hủy đơn hàng này.');
            }

            if (! $order->canBeCancelledByCustomer()) {
                throw new OrderCantBeCancelledException(
                    'Chỉ có thể hủy đơn hàng đang ở trạng thái Chờ xử lý. Với đơn đang giao, vui lòng liên hệ cửa hàng.'
                );
            }
        } elseif (! $order->order_status->canTransitionTo(OrderStatus::Cancelled)) {
            throw new OrderCantBeCancelledException(
                "Không thể hủy đơn hàng đang ở trạng thái \"{$order->order_status->label()}\"."
            );
        }

        return DB::transaction(function () use ($order) {
            $cancelledOrder = $this->orders->updateStatus($order->id, OrderStatus::Cancelled);

            foreach ($order->items as $item) {
                $this->products->restoreStock((int) $item->product_variant_id, (int) $item->quantity);
            }

            return $cancelledOrder;
        });
    }

    private function generateUniqueOrderCode(): string
    {
        $baseCode = 'HUCE' . now('Asia/Ho_Chi_Minh')->format('dmyHis');
        $code = $baseCode;
        $suffix = 1;

        while (Order::query()->where('order_code', $code)->exists()) {
            $code = $baseCode . $suffix;
            $suffix++;
        }

        return $code;
    }

    private function isAdmin(User $user): bool
    {
        $role = is_object($user->role) ? $user->role->value : (string) $user->role;

        return $role === Role::Admin->value;
    }
}
