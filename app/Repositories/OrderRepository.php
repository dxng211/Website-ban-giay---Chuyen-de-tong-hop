<?php

namespace App\Repositories;

use App\Enums\OrderStatus;
use App\Enums\PaymentStatus;
use App\Models\Order;
use App\Models\OrderItem;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;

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
        return Order::query()->create($data);
    }

    /**
     * Lưu các dòng đơn kèm snapshot tên, size, giá (Seq04).
     */
    public function saveOrderItems(int $orderId, array $items): void
    {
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
        return Order::query()
            ->with(['items.variant.product', 'user'])
            ->find($id);
    }

    /**
     * Đổi order_status.
     */
    public function updateStatus(int $id, OrderStatus $status): Order
    {
        $order = Order::query()->findOrFail($id);
        $order->update(['order_status' => $status]);

        return $order->fresh(['items', 'user']);
    }

    /**
     * Đổi payment_status (xác nhận đã nhận tiền).
     */
    public function updatePaymentStatus(int $id, PaymentStatus $status): Order
    {
        $order = Order::query()->findOrFail($id);
        $order->update(['payment_status' => $status]);

        return $order->fresh(['items', 'user']);
    }

    /**
     * Khách đã mua sản phẩm này (đơn completed) chưa? (Seq07)
     */
    public function hasPurchased(int $userId, int $productId): bool
    {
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
        $query = Order::query()
            ->with(['items', 'user'])
            ->orderByDesc('created_at')
            ->orderByDesc('id');

        if ($userId !== null) {
            $query->where('user_id', $userId);
        }

        $status = $filters['status'] ?? $filters['order_status'] ?? null;
        if (! empty($status)) {
            $query->where('order_status', $status);
        }

        if (! empty($filters['payment_status'])) {
            $query->where('payment_status', $filters['payment_status']);
        }

        $keyword = trim((string) ($filters['keyword'] ?? $filters['q'] ?? $filters['search'] ?? ''));
        if ($keyword !== '') {
            $query->where(function ($q) use ($keyword) {
                $q->where('order_code', 'like', "%{$keyword}%")
                    ->orWhere('recipient_name', 'like', "%{$keyword}%")
                    ->orWhere('recipient_phone', 'like', "%{$keyword}%");
            });
        }

        $perPage = (int) ($filters['per_page'] ?? 15);
        $perPage = $perPage > 0 ? min($perPage, 100) : 15;

        return $query->paginate($perPage)->withQueryString();
    }

    /**
     * Tổng doanh thu (chỉ đơn completed).
     */
    public function sumRevenue(): int
    {
        return (int) Order::query()
            ->where('order_status', OrderStatus::Completed)
            ->sum('total_amount');
    }

    /**
     * Tổng số đơn hàng.
     */
    public function countOrder(): int
    {
        return (int) Order::query()->count();
    }

    /**
     * Đếm số đơn theo từng trạng thái (trả về mảng ['pending' => ..., ...]).
     */
    public function countGroupByStatus(): array
    {
        $rows = Order::query()
            ->selectRaw('order_status, COUNT(*) as total')
            ->groupBy('order_status')
            ->get();

        $result = [];
        foreach ($rows as $row) {
            $status = $row->order_status instanceof \BackedEnum
                ? (string) $row->order_status->value
                : (string) ($row->order_status ?? '');
            $result[$status] = (int) $row->total;
        }

        return $result;
    }

    /**
     * Danh sách đơn hàng gần nhất.
     */
    public function getRecent(int $limit = 10): Collection
    {
        return Order::query()
            ->with(['user', 'items'])
            ->latest('id')
            ->limit($limit)
            ->get();
    }
}
