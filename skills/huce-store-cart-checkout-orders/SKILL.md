---
name: huce-store-cart-checkout-orders
description: Quy trình nghiệp vụ chi tiết của giỏ hàng (Guest và Customer, gộp giỏ), thanh toán (checkout, COD, mã QR VietQR), vòng đời và trạng thái đơn hàng, hủy đơn và hoàn kho, xác nhận thanh toán, cùng đánh giá sản phẩm (UC05, UC06, UC07, UC10). Dùng khi viết CartService, OrderService, PaymentService, ReviewService, các Observer và Blade/JS của giỏ hàng, thanh toán, đơn hàng, đánh giá.
---

# Giỏ hàng, thanh toán, đơn hàng, đánh giá

## 1. Giỏ hàng (UC05)
- **Chủ giỏ:** Customer theo `carts.user_id`; Guest theo cookie `cart_token` ghi vào `carts.session_token` (`user_id` NULL). Cookie do Controller đặt khi Guest thêm sản phẩm đầu tiên (token ngẫu nhiên, ví dụ `Str::random(40)`, thời hạn khoảng 30 ngày, `httpOnly`). KHÔNG dùng session id của Laravel (đổi khi đăng nhập). Guest tắt trình duyệt mở lại vẫn còn giỏ.
- **Đơn vị lưu là biến thể** (`product_variant_id`): cùng sản phẩm khác size là hai dòng khác nhau. Mỗi cặp (giỏ, biến thể) chỉ một dòng.
- **Quy tắc số lượng (BR1):** `1 <= quantity <= stock_quantity` của biến thể. Thêm một biến thể đã có trong giỏ thì cộng dồn rồi kiểm tra lại với tồn kho. Vi phạm: `InsufficientException` ("Số lượng mua không được vượt quá số lượng tồn kho của Size này"), giữ nguyên số lượng cũ. Số âm, 0, chữ bị FormRequest chặn.
- **Hiển thị:** mỗi dòng gồm ảnh chính, tên sản phẩm, size (ẩn nếu là `Mặc định`), giá, ô số lượng có mũi tên, `Subtotal = final_price x quantity`, nút "Remove"; `Total = tổng Subtotal`. Giá lấy theo giá bán hiện tại (giá giảm nếu có). Giỏ trống: "Giỏ hàng của bạn đang trống" + nút "Tiếp tục mua sắm".
- **Badge ở header** (cho cả Guest): tổng số lượng của các dòng trong giỏ (thống nhất một định nghĩa giữa `CartService::getMine` và header), cấp bằng View Composer cho `partials.header`. Cập nhật tức thì sau mỗi thao tác AJAX từ `count` trong JSON.
- **Giỏ chứa sản phẩm bị ẩn/hết hàng sau khi thêm:** khi hiển thị, đánh dấu dòng không còn đủ hàng và chặn thanh toán đến khi chỉnh lại (kiểm tra lần cuối ở `checkout`).

### Gộp giỏ khi đăng nhập hoặc đăng ký (`CartService::mergeCart($userId, $guestToken)`)
1. Không có `$guestToken` hoặc không tìm thấy giỏ Guest: bỏ qua.
2. Tài khoản chưa có giỏ: gán `user_id` cho giỏ Guest và đặt `session_token = null`.
3. Tài khoản đã có giỏ: với mỗi dòng giỏ Guest, nếu biến thể đã có trong giỏ tài khoản thì cộng số lượng và giới hạn tối đa bằng tồn kho; chưa có thì chuyển dòng sang giỏ tài khoản. Sau đó xóa giỏ Guest (`deleteCart`).
4. Chạy trong `DB::transaction`. Controller xóa cookie `cart_token` sau khi gộp.
5. Sau đăng nhập, `redirect()->intended()` đưa Guest về `/checkout` nếu họ đến từ nút "Thanh toán".

## 2. Thanh toán (UC06)
**Trước khi vào:** nút "Thanh toán" ở trang giỏ hàng dẫn tới `GET /checkout` có middleware `auth`. Guest bị chuyển về `/account` (có thông báo yêu cầu đăng nhập hoặc đăng ký), đăng nhập xong tự về `/checkout`.
**Trang `/checkout`** (`OrderController::showCheckout`): giỏ trống thì về giỏ hàng. Form họ tên, SĐT, địa chỉ nhận hàng (tự điền từ tài khoản, sửa được), ghi chú, chọn COD hoặc Chuyển khoản; tóm tắt đơn.
**Bấm "Xác nhận đặt hàng":** JS gửi `POST /checkout` bằng `fetch` (AJAX, header `X-CSRF-TOKEN`, `Accept: application/json`). Chống bấm đúp: vô hiệu hóa nút khi đang gửi.

### `OrderService::checkout(User $user, array $data)` theo đúng thứ tự (Seq04)
1. Lấy giỏ của user; rỗng thì `ValidationException` "Giỏ hàng trống".
2. `DB::transaction`:
   1. Với từng dòng giỏ: khóa biến thể (`lockForUpdate`), nếu `stock_quantity < quantity` thì ném `InsufficientException` nêu tên sản phẩm và size (toàn bộ rollback).
   2. Tính tổng tiền ở server từ giá hiện tại (không tin số tiền client gửi).
   3. `OrderRepository::saveOrder`: `order_code` duy nhất (ví dụ `HC` + `ymd` + 6 ký tự ngẫu nhiên, chỉ chữ và số), `user_id`, `recipient_*`, `shipping_address`, `payment_method`, `payment_status = unpaid`, `order_status = pending`, `total_amount`, `note`.
   4. `saveOrderItems`: với mỗi dòng ghi snapshot `product_name_snapshot`, `size_snapshot`, `unit_price_snapshot` (giá bán thực lúc đặt), `quantity`, `subtotal`.
   5. `ProductRepository::deductStock($variantId, $qty)` cho từng biến thể.
   6. `CartRepository::clearCart($user->id)`.
3. Sau khi commit, nếu `payment_method = bank_transfer`: `PaymentService::getQr($order)`; `PaymentException` thì `qrCodeUrl = null` (đơn vẫn được giữ). COD không có QR.
4. Trả `['order' => $order, 'qrCodeUrl' => ?string]`.

### Phản hồi cho giao diện
| Tình huống | JSON | Giao diện |
|---|---|---|
| COD thành công | `{redirect: "/account", message: "Đặt hàng thành công"}` (flash để `/account` hiện thông báo) | Chuyển về `/account`, đơn xuất hiện ở "Đơn hàng của tôi" |
| Chuyển khoản thành công | `{order_code, total, qrCodeUrl}` | Hiện khối `checkout/partials/_vietqr` ngay tại trang (ảnh QR, số tiền, nội dung chuyển khoản = mã đơn, hướng dẫn) + nút "Về trang tài khoản". QR chỉ hiện một lần, không có route xem lại |
| Chuyển khoản, lỗi sinh QR | `{order_code, total, qrCodeUrl: null, qr_error: true}` | Báo "Không thể tạo mã QR lúc này", đơn vẫn được ghi nhận (chờ xử lý), hướng dẫn liên hệ cửa hàng + nút về `/account` |
| Hết hàng | 422 `{message}` nêu sản phẩm/size | Báo lỗi và đưa khách về giỏ hàng |
Không có trang "đặt hàng thành công" riêng. Tồn kho đã trừ ngay cả với đơn chuyển khoản chưa trả tiền.

## 3. Đơn hàng và trạng thái (UC07, UC10)
| `order_status` | Nhãn | Ý nghĩa |
|---|---|---|
| `pending` | Chờ xử lý | Mới đặt (COD hoặc chuyển khoản), chờ Admin xử lý |
| `shipping` | Đang giao | Admin đã bàn giao vận chuyển |
| `completed` | Đã hoàn thành | Giao xong; tính vào doanh thu và `sold_count`; cho phép khách đánh giá |
| `cancelled` | Đã hủy | Đã hoàn kho |
| `payment_status` | Chưa thanh toán / Đã thanh toán | Độc lập với trạng thái đơn; Admin xác nhận đã nhận tiền chuyển khoản |
- **Luồng Admin (`OrderStatus::canTransitionTo`):** `pending -> shipping | cancelled`; `shipping -> completed | cancelled`; `completed` và `cancelled` là cuối. Sai luồng thì `ValidationException`.
- **Hủy đơn (`OrderService::cancel`):** Khách: chỉ đơn của mình và chỉ `pending` (UC07). Admin: `pending` hoặc `shipping`. Còn lại: `OrderCantBeCancelledException` (với khách đơn đang giao: "Đơn hàng đang trong quá trình vận chuyển, không thể tự hủy. Vui lòng liên hệ hỗ trợ"). Trong một transaction: đặt `cancelled` rồi `restoreStock` cho từng `order_items` (theo `product_variant_id` và `quantity`). Không có hoàn tiền (ngoài phạm vi).
- **Hoàn thành:** `OrderObserver` cộng `sold_count` đúng một lần khi đơn chuyển sang `completed`. Đề xuất chưa chốt: đơn COD chuyển sang `completed` thì tự đặt `payment_status = paid`.
- **Xác nhận thanh toán (`PaymentService::confirmPayment`):** Admin bấm ở chi tiết đơn; chỉ đơn `bank_transfer`, `unpaid`, chưa `cancelled`.
- **Bảng "Đơn hàng của tôi"** trong `/account` (`account/partials/_orders`): cột mã đơn, ngày đặt, sản phẩm (từ snapshot: tên, size, số lượng), tổng tiền, phương thức, trạng thái đơn và thanh toán; nút "Hủy đơn" (POST `orders.cancel`, kèm xác nhận) chỉ hiện khi `canBeCancelledByCustomer()`. Phân trang 10 đơn. Không có trang riêng cho chi tiết đơn của khách.
- **Đơn cũ luôn hiển thị đúng lịch sử** nhờ snapshot, kể cả sản phẩm đã bị xóa mềm hoặc đổi giá.

## 4. Đánh giá sản phẩm (UC07 Sub-flow B)
- **Ai được đánh giá:** chỉ người đã đăng nhập và đã mua sản phẩm (tồn tại đơn của họ `completed` chứa sản phẩm đó: `OrderRepository::hasPurchased`). Guest bấm "Gửi" thì JS nhận 401 và mở `login-required-modal` ("Vui lòng đăng nhập để đánh giá sản phẩm"). Đã đăng nhập nhưng chưa mua: 422 "Cần mua sản phẩm trước khi đánh giá".
- **Vòng đời:** gửi xong `status = pending` (thông báo "Đánh giá đã gửi, chờ duyệt") -> Admin duyệt `approved` hoặc từ chối `rejected` ("xóa" là từ chối, không xóa cứng). Chỉ `approved` hiển thị công khai và tính vào `rating_avg`, `review_count` (`ReviewObserver`).
- **Hiển thị ở trang chi tiết:** tiêu đề số sao trung bình; bộ lọc 1 đến 5 sao (AJAX `GET /products/{id}/reviews?rating=`); mới nhất trên cùng; mỗi lần hiện 5 đánh giá, nút "Hiển thị thêm đánh giá" tải trang kế (`page`) và thêm vào cuối; ẩn nút khi `has_more = false`. Mỗi đánh giá: tên người viết, số sao, nội dung, ngày.
- **Chống lặp:** nên cân nhắc mỗi người một đánh giá cho mỗi sản phẩm (chưa chốt, không bắt buộc).

## 5. Kiểm thử trọng tâm
- Thêm giỏ vượt tồn kho bị chặn; cộng dồn cùng biến thể; Guest và Customer có giỏ độc lập.
- Gộp giỏ: giỏ Guest vào tài khoản chưa có giỏ; vào tài khoản đã có giỏ cùng biến thể (số lượng cộng và bị giới hạn bởi tồn kho); xóa giỏ Guest.
- `checkout`: đủ hàng tạo đơn đúng (`pending`, `unpaid`), `order_items` có snapshot, kho giảm, giỏ rỗng; thiếu hàng rollback toàn bộ; lỗi QR vẫn có đơn.
- `cancel`: khách hủy `pending` hoàn kho đúng; khách hủy `shipping` bị chặn; Admin hủy `shipping` hoàn kho; hủy đơn của người khác bị chặn.
- `updateStatus`: sai luồng bị chặn; sang `completed` tăng `sold_count` đúng một lần.
- Đánh giá: chưa mua bị chặn; mua rồi tạo `pending`; chỉ `approved` tính `rating_avg`.
(Các test này đặt trong `CartServiceTest`, `OrderServiceTest`, `CheckoutFlowTest`.)
