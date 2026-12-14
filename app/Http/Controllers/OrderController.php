<?php

namespace App\Http\Controllers;

use App\Enums\OrderStatus;
use App\Exceptions\InsufficientException;
use App\Exceptions\OrderCantBeCancelledException;
use App\Http\Requests\CheckoutRequest;
use App\Http\Requests\UpdateOrderStatusRequest;
use App\Services\CartService;
use App\Services\OrderService;
use Illuminate\Contracts\View\View;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class OrderController extends Controller
{
    //
    public function __construct(
        private readonly OrderService $orderService,
    ) {}

    /**
     * GET /checkout (thêm mới: hàm chưa có trong Class Diagram)
     */
    public function showCheckout(): View|RedirectResponse
    {
        // TODO: giỏ rỗng -> redirect về giỏ hàng; ngược lại trả view thanh toán (tự điền users.default_address, phone)
        $user = Auth::user();
        $cart = app(CartService::class)->getMine($user->id, null);

        if (! $cart || $cart->items->isEmpty()) {
            return redirect()->route('cart.index')
                ->with('warning', 'Giỏ hàng của bạn đang trống, vui lòng chọn sản phẩm trước khi thanh toán.');
        }

        return view('checkout.index', [
            'user' => $user,
            'cart' => $cart,
        ]);
    }

    /**
     * POST /checkout (Seq04)
     */
    public function checkout(CheckoutRequest $request): RedirectResponse|JsonResponse
    {
        // TODO: gọi $this->orderService->checkout(Auth::user(), $request->validated()); nhận Order + qrCodeUrl (có thể null)
        // TODO: bắt InsufficientException (hết hàng) -> quay lại giỏ hàng kèm thông báo
        try {
            $result = $this->orderService->checkout(Auth::user(), $request->validated());
        } catch (InsufficientException $e) {
            if ($request->expectsJson()) {
                return response()->json([
                    'message' => $e->getMessage(),
                    'redirect' => route('cart.index'),
                ], 422);
            }

            return redirect()->route('cart.index')->with('error', $e->getMessage());
        }

        /** @var \App\Models\Order $order */
        $order = $result['order'];
        $paymentValue = is_object($order->payment_method) ? $order->payment_method->value : $order->payment_method;

        if ($paymentValue === 'cod') {
            $successMsg = "Đặt hàng thành công! Mã đơn hàng của bạn là {$order->order_code}.";

            if ($request->expectsJson()) {
                session()->flash('success', $successMsg);

                return response()->json([
                    'message' => $successMsg,
                    'order_code' => $order->order_code,
                    'payment_method' => 'cod',
                    'redirect' => route('account'),
                ]);
            }

            return redirect()->route('account')->with('success', $successMsg);
        }

        // Chuyển khoản (bank_transfer): trả JSON kèm URL QR (hoặc thông báo nếu sinh QR lỗi)
        if ($request->expectsJson()) {
            return response()->json([
                'message' => 'Đặt hàng thành công! Vui lòng quét mã VietQR để hoàn tất thanh toán.',
                'order_code' => $order->order_code,
                'total_amount' => $order->total_amount,
                'payment_method' => 'bank_transfer',
                'qr_code_url' => $result['qrCodeUrl'],
                'qr_error' => $result['qrError'],
                'account_url' => route('account'),
            ]);
        }

        return redirect()->route('account')->with('success', "Đặt hàng thành công! Mã đơn: {$order->order_code}.");
    }

    /**
     * GET /orders, /admin/orders
     */
    public function list(Request $request): View
    {
        // TODO: gọi $this->orderService->list(Auth::user(), $filters); Service quyết định phạm vi theo vai trò
        $filters = $request->only(['status', 'keyword']);
        $orders = $this->orderService->list(Auth::user(), $filters);

        return view('admin.orders.index', compact('orders', 'filters'));
    }

    /**
     * GET /orders/{id}, /admin/orders/{id}
     */
    public function getById(int $id): View
    {
        // TODO: gọi $this->orderService->getById($id, Auth::user())
        $order = $this->orderService->getById($id, Auth::user());

        return view('admin.orders.show', compact('order'));
    }

    /**
     * PATCH /admin/orders/{id}/status (UC10)
     */
    public function updateStatus(UpdateOrderStatusRequest $request, int $id): RedirectResponse|JsonResponse
    {
        // TODO: gọi $this->orderService->updateStatus($id, trạng thái mới)
        try {
            $newStatus = OrderStatus::from((string) $request->validated('order_status'));
            $order = $this->orderService->updateStatus($id, $newStatus);
        } catch (OrderCantBeCancelledException $e) {
            if ($request->expectsJson()) {
                return response()->json(['message' => $e->getMessage()], 422);
            }

            return back()->with('error', $e->getMessage());
        }

        if ($request->expectsJson()) {
            return response()->json([
                'message' => 'Cập nhật trạng thái đơn hàng thành công.',
                'order' => $order,
            ]);
        }

        return back()->with('success', 'Cập nhật trạng thái đơn hàng thành công.');
    }

    /**
     * POST /orders/{id}/cancel, /admin/orders/{id}/cancel (Seq05)
     */
    public function cancel(Request $request, int $id): RedirectResponse|JsonResponse
    {
        // TODO: gọi $this->orderService->cancel($id, Auth::user()); bắt OrderCantBeCancelledException
        try {
            $order = $this->orderService->cancel($id, Auth::user());
        } catch (OrderCantBeCancelledException $e) {
            if ($request->expectsJson()) {
                return response()->json(['message' => $e->getMessage()], 422);
            }

            return back()->with('error', $e->getMessage());
        }

        $msg = "Đã hủy đơn hàng {$order->order_code} và hoàn lại tồn kho.";

        if ($request->expectsJson()) {
            return response()->json(['message' => $msg]);
        }

        return back()->with('success', $msg);
    }
}
