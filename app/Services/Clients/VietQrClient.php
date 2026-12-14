<?php

namespace App\Services\Clients;
use App\Exceptions\PaymentException;

/**
 * Dựng URL ảnh mã QR VietQR (Quick Link). Cấu hình ngân hàng trong config('services.vietqr').
 */
class VietQrClient
{
    /**
     * URL ảnh QR có sẵn số tiền và nội dung chuyển khoản là mã đơn (BR2-UC06).
     */
    public function generateQrUrl(int $amount, string $orderCode): string
    {
        // TODO: ghép URL từ bank_id, account_no, template, amount, addInfo = $orderCode; lỗi cấu hình -> throw PaymentException
        $bankId = trim((string) config('services.vietqr.bank_id'));
        $accountNo = trim((string) config('services.vietqr.account_no'));
        $accountName = trim((string) config('services.vietqr.account_name', 'HUCE STORE'));
        $template = trim((string) config('services.vietqr.template', 'compact2'));

        if ($bankId === '' || $accountNo === '' || $amount <= 0 || trim($orderCode) === '') {
            throw new PaymentException('Cấu hình VietQR chưa đầy đủ hoặc thông tin đơn hàng không hợp lệ.');
        }

        $query = http_build_query([
            'amount' => $amount,
            'addInfo' => $orderCode,
            'accountName' => $accountName,
        ]);

        return "https://img.vietqr.io/image/{$bankId}-{$accountNo}-{$template}.png?{$query}";
    }
}
