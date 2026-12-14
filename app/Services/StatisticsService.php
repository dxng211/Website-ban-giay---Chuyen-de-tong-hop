<?php

namespace App\Services;

use App\Repositories\OrderRepository;
use App\Repositories\ProductRepository;
use Illuminate\Support\Collection;

/**
 * Phụ thuộc: OrderRepository, ProductRepository. Doanh thu chỉ tính đơn completed.
 */
class StatisticsService
{
    public function __construct(
        private readonly OrderRepository $orders,
        private readonly ProductRepository $products,
    ) {}

    /**
     * Tổng doanh thu.
     */
    public function getRevenue(): int
    {
        return (int) $this->orders->sumRevenue();
    }

    /**
     * Tổng số đơn hàng.
     */
    public function getOrderCount(): int
    {
        return (int) $this->orders->countOrder();
    }

    /**
     * Danh sách sản phẩm bán chạy nhất.
     */
    public function getBestSellers(int $limit = 5): Collection
    {
        return $this->products->getBestSellers($limit);
    }

    /**
     * Số đơn chờ xử lý.
     */
    public function getPendingOrderCount(): int
    {
        return (int) ($this->orders->countGroupByStatus()['pending'] ?? 0);
    }

    /**
     * Thống kê số đơn theo trạng thái.
     */
    public function getOrderCountByStatus(): array
    {
        return $this->orders->countGroupByStatus();
    }

    /**
     * Sản phẩm sắp hết hàng.
     */
    public function getLowStockProducts(int $threshold = 10): Collection
    {
        return $this->products->getLowStockProducts($threshold);
    }

    /**
     * Danh sách đơn hàng gần nhất.
     */
    public function getRecentOrders(int $limit = 10): Collection
    {
        return $this->orders->getRecent($limit);
    }
}
