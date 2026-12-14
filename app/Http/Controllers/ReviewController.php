<?php

namespace App\Http\Controllers;

use App\Enums\ReviewStatus;
use App\Http\Requests\ReviewRequest;
use App\Services\ReviewService;
use Illuminate\Contracts\View\View;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class ReviewController extends Controller
{
    public function __construct(
        private readonly ReviewService $reviewService,
    ) {}

    /**
     * POST /reviews (Seq07) - route đã có middleware auth
     */
    public function create(ReviewRequest $request): JsonResponse
    {
        try {
            $review = $this->reviewService->create($request->user(), $request->validated());

            return response()->json([
                'message' => 'Đã gửi đánh giá thành công, đang chờ quản trị viên kiểm duyệt.',
                'data' => $review,
            ], 201);
        } catch (\Throwable $e) {
            return response()->json([
                'message' => $e->getMessage() ?: 'Cần mua sản phẩm trước khi đánh giá.',
            ], 422);
        }
    }

    /**
     * GET /products/{id}/reviews (AJAX): lọc theo số sao, tải thêm
     */
    public function listByProduct(Request $request, int $id): JsonResponse
    {
        $rating = (int) $request->query('rating', 0);
        $reviews = $this->reviewService->listByProduct($id, $rating > 0 ? $rating : null, 5);

        $html = view('products.partials._review-list', [
            'reviews' => $reviews,
            'isAppend' => $reviews->currentPage() > 1,
        ])->render();

        return response()->json([
            'html' => $html,
            'has_more' => $reviews->hasMorePages(),
            'next_page' => $reviews->currentPage() + 1,
            'total' => $reviews->total(),
        ]);
    }

    /**
     * GET /admin/reviews
     */
    public function list(Request $request): View
    {
        $filters = [
            'status' => $request->query('status'),
            'rating' => $request->query('rating'),
        ];

        $status = $filters['status'];
        $reviews = $this->reviewService->list(
            is_string($status) && $status !== '' ? ReviewStatus::tryFrom($status) : null,
            10,
            is_string($filters['rating']) && $filters['rating'] !== '' ? $filters['rating'] : null
        );

        return view('admin.reviews.index', compact('reviews', 'filters'));
    }

    /**
     * PATCH /admin/reviews/{id}/status
     */
    public function updateStatus(Request $request, int $id): RedirectResponse|JsonResponse
    {
        $validated = $request->validate([
            'status' => ['required', Rule::enum(ReviewStatus::class)],
        ]);

        $newStatus = $validated['status'] instanceof ReviewStatus
            ? $validated['status']
            : ReviewStatus::from((string) $validated['status']);

        $review = $this->reviewService->updateStatus($id, $newStatus);

        if ($request->ajax() || $request->expectsJson()) {
            return response()->json([
                'message' => 'Cập nhật trạng thái đánh giá thành công.',
                'data' => $review,
            ]);
        }

        return back()->with('success', 'Cập nhật trạng thái đánh giá thành công.');
    }
}
