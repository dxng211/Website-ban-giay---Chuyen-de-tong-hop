<?php

namespace App\Http\Controllers;

use App\Services\StatisticsService;
use Illuminate\Contracts\View\View;
use Illuminate\Http\JsonResponse;

class DashboardController extends Controller
{
    public function __construct(
        private readonly StatisticsService $statisticsService,
    ) {}

    /**
     * GET /admin/dashboard
     */
    public function index(): View
    {
        $revenue = $this->statisticsService->getRevenue();
        $orderCount = $this->statisticsService->getOrderCount();
        $pendingOrderCount = $this->statisticsService->getPendingOrderCount();
        $pendingOrdersCount = $pendingOrderCount;
        $orderCountByStatus = $this->statisticsService->getOrderCountByStatus();
        $ordersByStatus = $orderCountByStatus;
        $lowStockProducts = $this->statisticsService->getLowStockProducts();
        $bestSellers = $this->statisticsService->getBestSellers();
        $recentOrders = $this->statisticsService->getRecentOrders();

        return view('admin.dashboard.index', compact(
            'revenue',
            'orderCount',
            'pendingOrderCount',
            'pendingOrdersCount',
            'orderCountByStatus',
            'ordersByStatus',
            'lowStockProducts',
            'bestSellers',
            'recentOrders'
        ));
    }

    /**
     * JSON endpoint cho doanh thu
     */
    public function getRevenue(): JsonResponse
    {
        return response()->json(['data' => $this->statisticsService->getRevenue()]);
    }

    /**
     * JSON endpoint cho tổng số đơn hàng
     */
    public function getOrderCount(): JsonResponse
    {
        return response()->json(['data' => $this->statisticsService->getOrderCount()]);
    }

    /**
     * JSON endpoint cho sản phẩm bán chạy
     */
    public function getBestSellers(): JsonResponse
    {
        return response()->json(['data' => $this->statisticsService->getBestSellers()]);
    }
}
