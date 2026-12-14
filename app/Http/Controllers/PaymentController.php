<?php

namespace App\Http\Controllers;

use App\Exceptions\PaymentException;
use App\Services\OrderService;
use App\Services\PaymentService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Auth;

class PaymentController extends Controller
{
    public function __construct(
        private readonly PaymentService $paymentService,
        private readonly OrderService $orderService,
    ) {}

    /**
     * GET /orders/{id}/qr - hiện lại mã QR của đơn chuyển khoản
     */
    public function getQr(int $id): JsonResponse
    {
        $order = $this->orderService->getById($id, Auth::user());

        try {
            $qrUrl = $this->paymentService->getQr($order);

            return response()->json([
                'qr_code_url' => $qrUrl,
                'order_code' => $order->order_code,
                'total_amount' => $order->total_amount,
            ]);
        } catch (PaymentException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }
    }

    /**
     * PATCH /admin/orders/{id}/payment - Admin xác nhận đã nhận tiền
     */
    public function confirmPayment(int $id): RedirectResponse|JsonResponse
    {
        $result = $this->paymentService->confirmPayment($id);

        if (request()->ajax() || request()->wantsJson()) {
            return response()->json([
                'message' => 'Đã xác nhận đã nhận tiền cho đơn hàng.',
                'data' => $result,
            ]);
        }

        return back()->with('success', 'Đã xác nhận đã nhận tiền cho đơn hàng #' . $id . '.');
    }
}
