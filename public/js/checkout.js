document.addEventListener('DOMContentLoaded', function () {
    const form = document.getElementById('checkoutForm');
    if (!form) return;

    const submitBtn = document.getElementById('confirmOrderBtn');
    const alertBox = document.getElementById('checkoutAlert');
    const qrContainer = document.getElementById('vietqrContainer');
    const csrfToken = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '';

    function showAlert(message, type = 'error') {
        if (!alertBox) return;
        alertBox.textContent = message;
        alertBox.className = 'checkout-alert ' + type;
        alertBox.style.display = 'block';
        alertBox.scrollIntoView({ behavior: 'smooth', block: 'center' });
    }

    function formatCurrencyVnd(amount) {
        return Number(amount || 0).toLocaleString('vi-VN') + '₫';
    }

    form.addEventListener('submit', async function (e) {
        e.preventDefault();

        const recipientName = document.getElementById('recipient_name').value.trim();
        const recipientPhone = document.getElementById('recipient_phone').value.trim();
        const shippingAddress = document.getElementById('shipping_address').value.trim();
        const note = document.getElementById('note').value.trim();
        const paymentMethod = form.querySelector('input[name="payment_method"]:checked')?.value || 'cod';

        if (!recipientName || !recipientPhone || !shippingAddress) {
            showAlert('Vui lòng điền đầy đủ họ tên, số điện thoại và địa chỉ nhận hàng.');
            return;
        }

        if (!/^0\d{9}$/.test(recipientPhone)) {
            showAlert('Số điện thoại không hợp lệ (gồm 10 chữ số, bắt đầu bằng số 0).');
            return;
        }

        if (alertBox) alertBox.style.display = 'none';
        submitBtn.disabled = true;
        submitBtn.textContent = 'Đang xử lý đơn hàng...';

        try {
            const response = await fetch(form.dataset.url, {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'Accept': 'application/json',
                    'X-CSRF-TOKEN': csrfToken,
                },
                body: JSON.stringify({
                    recipient_name: recipientName,
                    recipient_phone: recipientPhone,
                    shipping_address: shippingAddress,
                    payment_method: paymentMethod,
                    note: note || null,
                }),
            });

            const data = await response.json();

            if (!response.ok) {
                if (response.status === 422 && data.errors) {
                    const firstError = Object.values(data.errors).flat()[0];
                    showAlert(firstError || 'Thông tin đặt hàng chưa hợp lệ.');
                } else {
                    showAlert(data.message || 'Không thể đặt hàng, vui lòng thử lại.');
                }

                if (data.redirect) {
                    setTimeout(function () {
                        window.location.href = data.redirect;
                    }, 1600);
                    return;
                }

                submitBtn.disabled = false;
                submitBtn.textContent = 'Xác Nhận Đặt Hàng';
                return;
            }

            // Đặt hàng thành công: cập nhật badge giỏ hàng trên Header về 0
            document.querySelectorAll('.cart-badge').forEach(function (badge) {
                badge.textContent = '0';
            });

            // Phương thức COD -> chuyển về trang tài khoản kèm thông báo
            if (data.payment_method === 'cod') {
                window.location.href = data.redirect || form.dataset.accountUrl;
                return;
            }

            // Phương thức Chuyển khoản -> hiển thị VietQR ngay tại trang thanh toán
            showAlert(data.message || 'Đặt hàng thành công!', 'success');

            document.getElementById('qrOrderCode').textContent = data.order_code || '';
            document.getElementById('qrAmount').textContent = formatCurrencyVnd(data.total_amount);
            document.getElementById('qrTransferNote').textContent = data.order_code || '';

            const qrImg = document.getElementById('qrImage');
            const qrImgWrap = document.getElementById('qrImageWrapper');
            const qrErrText = document.getElementById('qrErrorText');

            if (data.qr_code_url) {
                qrImg.src = data.qr_code_url;
                qrImgWrap.style.display = 'block';
                qrErrText.style.display = 'none';
            } else {
                qrImgWrap.style.display = 'none';
                qrErrText.textContent =
                    (data.qr_error || 'Không tạo được mã QR thanh toán.') +
                    ' Đơn hàng của bạn vẫn đã được ghi nhận, vui lòng liên hệ cửa hàng để được hỗ trợ chuyển khoản.';
                qrErrText.style.display = 'block';
            }

            qrContainer.style.display = 'block';

            // Khóa các ô nhập và ẩn nút đặt hàng để tránh gửi trùng đơn
            form.querySelectorAll('input').forEach(function (el) {
                el.disabled = true;
            });
            submitBtn.style.display = 'none';
            qrContainer.scrollIntoView({ behavior: 'smooth', block: 'center' });
        } catch (err) {
            showAlert('Lỗi kết nối tới máy chủ, vui lòng kiểm tra mạng và thử lại.');
            submitBtn.disabled = false;
            submitBtn.textContent = 'Xác Nhận Đặt Hàng';
        }
    });
});