<?php

namespace App\Http\Controllers;

use App\Enums\ReviewStatus;
use App\Http\Requests\ProductRequest;
use App\Services\ProductService;
use Illuminate\Contracts\View\View;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class ProductController extends Controller
{
    public function __construct(
        private readonly ProductService $productService,
    ) {}

    /**
     * GET /
     */
    public function home(): View
    {
        $data = $this->productService->getHomeData();

        return view('home.index', $data);
    }

    /**
     * GET /products, /accessories, /admin/products
     * tham số route: $request->route('group') = 'shoe' | 'accessory'; $request->route('scope') = 'admin'
     */
    public function list(Request $request): View|JsonResponse
    {
        $scope = $request->route('scope');
        $group = $request->route('group')
            ?? ($scope === 'admin' ? null : ($request->routeIs('accessories.*') ? 'accessory' : 'shoe'));

        $filters = array_merge(
            $request->only(['sort', 'gender', 'size', 'category', 'category_id', 'keyword', 'q', 'search', 'status', 'is_active']),
            [
                'group' => $group,
                'scope' => $scope,
                'per_page' => $scope === 'admin' ? 10 : 12,
            ]
        );

        $products = $this->productService->list($filters);

        if ($request->expectsJson()) {
            return response()->json($products);
        }

        if ($scope === 'admin') {
            $categories = $this->productService->getFormCategories();

            return view('admin.products.index', compact('products', 'categories', 'filters'));
        }

        if ($group === 'accessory') {
            $accessoryCategories = $this->productService->getAccessoryCategories();

            return view('accessories.index', compact('products', 'filters', 'accessoryCategories'));
        }

        $sizes = $this->productService->getInStockShoeSizes();

        return view('products.index', compact('products', 'filters', 'sizes'));
    }

    /**
     * GET /products/{id} (Seq01)
     */
    public function getById(int $id): View
    {
        $product = $this->productService->getById($id);

        $approvedReviewsQuery = $product->reviews()->where('status', ReviewStatus::Approved);

        $ratingCounts = [
            0 => (clone $approvedReviewsQuery)->count(),
            5 => (clone $approvedReviewsQuery)->where('rating', 5)->count(),
            4 => (clone $approvedReviewsQuery)->where('rating', 4)->count(),
            3 => (clone $approvedReviewsQuery)->where('rating', 3)->count(),
            2 => (clone $approvedReviewsQuery)->where('rating', 2)->count(),
            1 => (clone $approvedReviewsQuery)->where('rating', 1)->count(),
        ];

        $initialReviews = $product->reviews()
            ->with('user')
            ->where('status', ReviewStatus::Approved)
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->paginate(5);

        return view('products.show', compact('product', 'ratingCounts', 'initialReviews'));
    }

    public function showCreateForm(): View
    {
        $categories = $this->productService->getFormCategories();

        return view('admin.products.create', compact('categories'));
    }

    /**
     * POST /admin/products (Seq06)
     */
    public function create(ProductRequest $request): RedirectResponse|JsonResponse
    {
        $data = $request->validated();
        $data['has_sizes'] = $request->boolean('has_sizes');
        $data['is_active'] = $request->boolean('is_active');
        if ($request->hasFile('image')) {
            $data['image'] = $request->file('image');
        }
        if ($request->hasFile('images')) {
            $data['images'] = $request->file('images');
        }

        $product = $this->productService->create($data);

        if ($request->ajax() || $request->wantsJson()) {
            return response()->json([
                'message' => 'Thêm sản phẩm thành công.',
                'data' => $product,
            ], 201);
        }

        return redirect()->route('admin.products.index')->with('success', 'Thêm sản phẩm thành công.');
    }

    public function showEditForm(int $id): View
    {
        $product = $this->productService->getById($id, false);
        $categories = $this->productService->getFormCategories();

        return view('admin.products.edit', compact('product', 'categories'));
    }

    /**
     * PUT /admin/products/{id} (Seq06)
     */
    public function update(ProductRequest $request, int $id): RedirectResponse|JsonResponse
    {
        $data = $request->validated();
        $data['has_sizes'] = $request->boolean('has_sizes');
        $data['is_active'] = $request->boolean('is_active');
        if ($request->hasFile('image')) {
            $data['image'] = $request->file('image');
        }
        if ($request->hasFile('images')) {
            $data['images'] = $request->file('images');
        }

        $product = $this->productService->update($id, $data);

        if ($request->ajax() || $request->wantsJson()) {
            return response()->json([
                'message' => 'Cập nhật sản phẩm thành công.',
                'data' => $product,
            ]);
        }

        return redirect()->route('admin.products.index')->with('success', 'Cập nhật sản phẩm thành công.');
    }

    public function showStock(int $id): View
    {
        $product = $this->productService->getById($id, false);

        return view('admin.products.stock', compact('product'));
    }

    /**
     * PATCH /admin/products/{id}/stock
     */
    public function updateStock(Request $request, int $id): RedirectResponse|JsonResponse
    {
        $validated = $request->validate([
            'stocks' => 'required|array',
            'stocks.*' => 'required|integer|min:0',
        ]);

        $this->productService->updateStock($id, $validated['stocks']);

        if ($request->ajax() || $request->wantsJson()) {
            return response()->json([
                'message' => 'Cập nhật tồn kho thành công.',
            ]);
        }

        return redirect()->route('admin.products.index')->with('success', 'Cập nhật tồn kho thành công.');
    }

    /**
     * DELETE /admin/products/{id} (xóa mềm)
     */
    public function close(int $id): RedirectResponse|JsonResponse
    {
        $this->productService->close($id);

        if (request()->ajax() || request()->wantsJson()) {
            return response()->json(['message' => 'Đã xóa sản phẩm.']);
        }

        return redirect()->route('admin.products.index')->with('success', 'Đã xóa sản phẩm.');
    }
}
