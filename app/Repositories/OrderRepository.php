<?php

namespace App\Repositories;

use App\Enums\OrderStatus;
use App\Enums\PaymentStatus;
use App\Models\Order;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use App\Models\OrderItem;

/**
 * Truy vấn nhóm bảng orders, order_items. Cập nhật qua Model (không dùng DB::table) để Observer chạy.
 */
class OrderRepository
{
    /**
     * Lưu đơn hàng (Seq04).
     */
    public function saveOrder(array $data): Order
    {
        // TODO: Order::create($data)
        return Order::query()->create($data);
    }

    /**
     * Lưu các dòng đơn kèm snapshot tên, size, giá (Seq04).
     */
    public function saveOrderItems(int $orderId, array $items): void
    {
        // TODO: viết truy vấn
        foreach ($items as $item) {
            OrderItem::query()->create([
                'order_id' => $orderId,
                'product_variant_id' => $item['product_variant_id'],
                'product_name_snapshot' => $item['product_name_snapshot'],
                'size_snapshot' => $item['size_snapshot'],
                'unit_price_snapshot' => $item['unit_price_snapshot'],
                'quantity' => $item['quantity'],
                'subtotal' => $item['subtotal'],
            ]);
        }
    }

    /**
     * Đơn hàng kèm dòng đơn (Seq05).
     */
    public function findById(int $id): ?Order
    {
        // TODO: Order::with('items')->find($id)
        return Order::query()
            ->with(['items.variant.product', 'user'])
            ->find($id);
    }

    /**
     * Đổi order_status.
     */
    public function updateStatus(int $id, OrderStatus $status): Order
    {
        // TODO: viết truy vấn
        $order = Order::query()->findOrFail($id);
        $order->update(['order_status' => $status]);

        return $order->fresh(['items', 'user']);
    }

    /**
     * Đổi payment_status (xác nhận đã nhận tiền).
     */
    public function updatePaymentStatus(int $id, PaymentStatus $status): Order
    {
        // TODO: viết truy vấn
        $order = Order::query()->findOrFail($id);
        $order->update(['payment_status' => $status]);

        return $order->fresh(['items', 'user']);
    }

    /**
     * Khách đã mua sản phẩm này (đơn completed) chưa? (Seq07)
     */
    public function hasPurchased(int $userId, int $productId): bool
    {
        // TODO: viết truy vấn
        return Order::query()
            ->where('user_id', $userId)
            ->where('order_status', OrderStatus::Completed)
            ->whereExists(function ($query) use ($productId) {
                $query->selectRaw('1')
                    ->from('order_items')
                    ->join('product_variants', 'product_variants.id', '=', 'order_items.product_variant_id')
                    ->whereColumn('order_items.order_id', 'orders.id')
                    ->where('product_variants.product_id', $productId);
            })
            ->exists();
    }

    /**
     * Danh sách đơn: theo user (Customer) hoặc tất cả (Admin), có lọc trạng thái, phân trang.
     */
    public function list(?int $userId, array $filters = []): LengthAwarePaginator
    {
        // TODO: viết truy vấn
        $query = Order::query()
            ->with(['items', 'user'])
            ->orderByDesc('created_at')
            ->orderByDesc('id');

        if ($userId !== null) {
            $query->where('user_id', $userId);
        }

        if (! empty($filters['status'])) {
            $query->where('order_status', $filters['status']);
        }

        if (! empty($filters['keyword'])) {
            $kw = trim((string) $filters['keyword']);
            $query->where(function ($q) use ($kw) {
                $q->where('order_code', 'like', "%{$kw}%")
                  ->orWhere('recipient_name', 'like', "%{$kw}%")
                  ->orWhere('recipient_phone', 'like', "%{$kw}%");
            });
        }

        return $query->paginate((int) ($filters['per_page'] ?? 15))->withQueryString();
    }

    /**
     * Tổng doanh thu (chỉ đơn completed, cần thống nhất trong nhóm).
     */
    public function sumRevenue(): int
    {
        // TODO: viết truy vấn
        return (int) Order::query()
            ->where('order_status', OrderStatus::Completed)
            ->sum('total_amount');
    }

    /**
     * Tổng số đơn hàng.
     */
    public function countOrder(): int
    {
        // TODO: viết truy vấn
        return Order::query()->count();
    }
}
