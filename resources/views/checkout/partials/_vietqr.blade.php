{{-- Khối VietQR: ẩn mặc định, JS bật lên ngay sau khi POST /checkout tạo đơn chuyển khoản thành công --}}
<div class="qr-box" id="vietqrContainer">
    <h4>Quét mã VietQR để thanh toán</h4>
    <p style="font-size: 13px; margin: 6px 0;">
        Mã đơn hàng: <strong id="qrOrderCode"></strong> —
        Số tiền: <strong id="qrAmount" style="color: #ff523b;"></strong>
    </p>

    <div id="qrImageWrapper" style="margin: 10px 0;">
        <img id="qrImage" src="" alt="Mã thanh toán VietQR" style="max-width: 220px; width: 100%; border-radius: 6px; padding: 0;">
    </div>

    <p id="qrErrorText" style="display: none; color: #d9534f; font-size: 13px; margin: 10px 0;"></p>

    <p style="font-size: 12px; color: #666; line-height: 1.5;">
        Nội dung chuyển khoản: <strong id="qrTransferNote"></strong><br>
    </p>

    <a href="{{ route('account') }}" class="btn" style="margin-top: 14px; margin-bottom: 4px;">
        Về Trang Tài Khoản
    </a>
</div>