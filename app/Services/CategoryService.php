<?php

namespace App\Services;

use App\Models\Category;
use App\Models\SizeChartGroup;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;

/**
 * Phụ thuộc: Category, SizeChartGroup, SizeChart (Model, truy cập trực tiếp).
 */
class CategoryService
{
    /**
     * Danh sách danh mục.
     */
    public function list(): Collection
    {
        return Category::query()->orderBy('name')->get();
    }

    /**
     * Bảng chọn size (pop-up) của một nhóm bảng size.
     */
    public function getSizeChart(string $chartKey): ?SizeChartGroup
    {
        return Cache::remember(
            "size_chart_group:{$chartKey}",
            now()->addHours(12),
            fn () => SizeChartGroup::with([
                'sizeCharts' => fn ($q) => $q->orderBy('sort_order')->orderBy('id'),
            ])->find($chartKey)
        );
    }
}
