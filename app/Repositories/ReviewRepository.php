<?php

namespace App\Repositories;

use App\Enums\ReviewStatus;
use App\Models\Review;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;

/**
 * Truy vấn bảng reviews.
 */
class ReviewRepository
{
    /**
     * Lưu đánh giá, status = pending (Seq07).
     */
    public function save(array $data): Review
    {
        return Review::create($data);
    }

    /**
     * Đánh giá đã duyệt của sản phẩm, lọc theo số sao, mới nhất trước, phân trang.
     */
    public function listByProduct(int $productId, ?int $rating = null, int $perPage = 5): LengthAwarePaginator
    {
        return Review::query()
            ->with('user')
            ->where('product_id', $productId)
            ->where('status', ReviewStatus::Approved)
            ->when($rating && $rating >= 1 && $rating <= 5, fn ($q) => $q->where('rating', $rating))
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->paginate($perPage);
    }

    /**
     * Danh sách cho Admin, lọc theo trạng thái và số sao.
     */
    public function list(?ReviewStatus $status = null, int $perPage = 15, ?string $ratingFilter = null): LengthAwarePaginator
    {
        $query = Review::query()->with(['user', 'product', 'order']);

        if ($status !== null) {
            $query->where('status', $status);
        }

        if ($ratingFilter === '1-2') {
            $query->whereIn('rating', [1, 2]);
        } elseif ($ratingFilter !== null && is_numeric($ratingFilter)) {
            $query->where('rating', (int) $ratingFilter);
        }

        $perPage = $perPage > 0 ? min($perPage, 100) : 15;

        return $query->latest('id')->paginate($perPage)->withQueryString();
    }

    /**
     * Đổi trạng thái đánh giá (update qua Model để ReviewObserver chạy).
     */
    public function updateStatus(int $id, ReviewStatus $status): Review
    {
        $review = Review::query()->findOrFail($id);
        $review->update(['status' => $status]);

        return $review->fresh(['user', 'product']);
    }
}
