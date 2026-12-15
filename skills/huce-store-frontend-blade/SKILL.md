---
name: huce-store-frontend-blade
description: "Hướng dẫn xây phần giao diện Blade và JavaScript của Huce Store: cấu trúc resources/views, bảng Controller -> View và biến truyền vào, hành vi từng trang phía khách (header, trang chủ, sản phẩm, phụ kiện, chi tiết, giỏ hàng, thanh toán, tài khoản, pop-up), component dùng chung, quy ước AJAX/CSRF/JS, và cách chuyển giao diện HTML/CSS/JS thuần có sẵn sang Blade. Dùng khi viết hoặc sửa bất kỳ file .blade.php hoặc public/js của phía khách hàng."
---

# Giao diện Blade và JS (phía khách hàng)

## 1. Cách chuyển giao diện HTML/CSS/JS thuần có sẵn sang Blade
Nhóm đã làm sẵn giao diện bằng HTML, CSS, JS thuần. Khi chuyển:
1. **Đọc file HTML tương ứng trước**, giữ NGUYÊN markup và tên class; chỉ thay nội dung mẫu bằng dữ liệu Blade. Không thiết kế lại giao diện.
2. Đưa CSS vào `public/css` (`style.css`, `style2.css`, `admin.css`), ảnh vào `public/images`, JS vào `public/js`; tham chiếu bằng `{{ asset('css/style.css') }}`. Không còn đường dẫn tương đối kiểu `../css/...`.
3. Phần lặp (header, footer) tách thành partial; phần lặp theo dữ liệu (thẻ sản phẩm, dòng giỏ) tách thành component hoặc partial.
4. Đường dẫn trong liên kết và form luôn dùng `route('tên.route')`; URL cho JS truyền qua thuộc tính `data-url="{{ route('...') }}"`, không viết cứng trong file JS.
5. Mọi form `POST/PUT/PATCH/DELETE` có `@csrf` và `@method(...)`. Layout có `<meta name="csrf-token" content="{{ csrf_token() }}">`.

## 2. Cây thư mục `resources/views`
Quy ước: file con (được `@include`) bắt đầu bằng `_` và nằm trong `partials/` của nhóm; riêng `partials/` ở gốc là phần dùng chung toàn site, tên file không có `_`.
```
layouts/       app, admin, admin-guest
partials/      header, footer, flash-messages, size-guide-modal (vỏ rỗng), size-chart-table, login-required-modal
components/    product-card, price-box, rating-stars, modal, admin/status-badge
home.blade.php, about.blade.php, contact.blade.php
home/partials/            _banner, _featured-categories
products/                 index, show
products/partials/        _filter-shoes, _gallery, _info, _size-selector, _reviews, _review-item, _related
accessories/              index
accessories/partials/     _filter-accessories
account/                  index
account/partials/         _redirect-notice, _auth-forms, _profile, _password-form, _orders
cart/                     index
cart/partials/            _item-row
checkout/                 index
checkout/partials/        _shipping-form, _order-summary, _payment-methods, _vietqr
chatbot/partials/         _widget, _form-recommend, _form-size, _message, _turn, _history
admin/...                 xem skill huce-store-admin
errors/                   403, 404, 419, 429, 500
```
Layout `app` gồm: `<head>` (CSRF meta, `@stack('styles')`), `@include('partials.header')`, `@include('partials.flash-messages')`, `@yield('content')`, `@include('partials.footer')`, `partials.size-guide-modal` và `partials.login-required-modal`, `@yield('chatbot')`, `@stack('scripts')`. Mỗi trang chỉ nạp JS của mình: `@push('scripts') <script src="{{ asset('js/xxx.js') }}"></script> @endpush`.

## 3. Controller -> View và biến truyền vào (hợp đồng)
| Hàm | View | Biến chính |
|---|---|---|
| `ProductController::home` | `home` | `$bestSellers`, `$newest` |
| `ProductController::list` (shoe) | `products.index` | `$products` (paginator), `$filters`, `$sizes` (các size có trong bảng size giày để vẽ bộ lọc) |
| `ProductController::list` (accessory) | `accessories.index` | `$products`, `$filters`, `$categories` (danh mục phụ kiện) |
| `ProductController::getById` | `products.show` | `$product` (kèm `images`, `variants`), `$related`, `$hasSizeChart`, `$sizeChartKey` |
| `CartController::getMine` | `cart.index` | `$cart` (hoặc null), `$total` |
| `OrderController::showCheckout` | `checkout.index` | `$cart`, `$total`, `$defaults` (họ tên, SĐT, địa chỉ) |
| `UserController::getById` | `account.index` | `$user` (null nếu Guest), `$orders` |
| `AuthController::showAdminLogin` | `admin.auth.login` | |
Các trang tĩnh: `about`, `contact` (`Route::view`). Lỗi: `errors.404` cho sản phẩm không tồn tại hoặc đã ẩn, `errors.403` khi Customer vào `/admin`.

## 4. Hành vi từng trang
- **Header** (`partials/header`): Trang chủ, Sản phẩm, Phụ kiện, Giới thiệu, Liên hệ, Tài khoản, Giỏ hàng; cố định vị trí khi cuộn. Mục của trang hiện tại có class active (`request()->routeIs(...)`). Bấm mục của trang đang đứng thì **không tải lại**, chỉ cuộn mượt lên đầu trang (JS: nếu `link.pathname === location.pathname` thì `preventDefault()` + `scrollTo({top:0,behavior:'smooth'})`). Biểu tượng giỏ hàng có badge số lượng, dữ liệu `$cartCount` từ View Composer (đăng ký trong `AppServiceProvider`), cập nhật bằng JS sau thao tác giỏ. **Footer:** thông tin nhỏ, liên kết mạng xã hội.
- **Trang chủ:** banner, sản phẩm bán chạy, sản phẩm mới nhất (dùng `<x-product-card>`). Có chatbot chế độ tư vấn.
- **Trang sản phẩm (giày):** chỉ giày, mặc định bán chạy nhất trước. Ba nhóm lọc (đặt trong form GET, giữ giá trị khi tải lại): (1) giá tăng/giảm + chỉ sản phẩm giảm giá; (2) giới tính nam/nữ/unisex; (3) size (chọn size 43 thì chỉ hiện mẫu còn size 43). Phân trang. Rỗng thì "Không tìm thấy sản phẩm phù hợp với bộ lọc" + nút "Xóa bộ lọc". Có chatbot chế độ tư vấn.
- **Trang phụ kiện:** lọc (1) giá + giảm giá; (2) loại phụ kiện (tất, lót giày, vệ sinh giày, dây giày), mặc định bán chạy trước. Không có chatbot.
- **Trang chi tiết** (dùng chung cho giày và phụ kiện):
  - Ảnh: ảnh 1 ở khung lớn, ảnh nhỏ 2-5 bên dưới; bấm ảnh nhỏ thì đổi chỗ với ảnh lớn (`_gallery`, JS).
  - Thông tin (`_info`): tên, mã (SKU), tổng tồn kho mọi size (`total_stock`), số sao + số đánh giá, giá bằng `<x-price-box>` (giá sau giảm -> giá gốc gạch ngang -> tag % giảm).
  - Nút "Hướng dẫn xem kích cỡ" chỉ hiện khi danh mục có bảng size; bấm thì gọi `categories.size-chart` (AJAX trả HTML) và điền vào pop-up dùng chung.
  - Ô size (`_size-selector`): mỗi size là một ô vuông; còn hàng thì bấm được (chọn xong hiện bên dưới "Còn X sản phẩm"), hết hàng thì mờ và vô hiệu. Sản phẩm không có size (biến thể `Mặc định`): ẩn khối chọn size, tự chọn sẵn biến thể duy nhất.
  - Ô số lượng có mũi tên lên/xuống: tối thiểu 1, tối đa bằng tồn kho của size đã chọn, không số âm; đổi size thì đặt lại giới hạn.
  - Nút "Thêm vào giỏ hàng": chưa chọn size thì nhắc "Vui lòng chọn size"; gửi AJAX `cart.add` (`product_variant_id`, `quantity`), cập nhật badge và báo thành công; lỗi vượt tồn hiện thông báo.
  - Mô tả sản phẩm; khối đánh giá (`_reviews`, `_review-item`): bộ lọc 1-5 sao, mới nhất trước, 5 đánh giá mỗi lần, nút "Hiển thị thêm đánh giá"; form gửi đánh giá (Guest nhận 401 thì mở pop-up đăng nhập); sản phẩm liên quan (`_related`).
  - Có chatbot chế độ hỏi size với lời chào theo tên sản phẩm.
- **Giỏ hàng:** bảng cột Product (ảnh chính, tên, size nếu có, giá, nút Remove), Quantity (ô số + mũi tên, không vượt tồn, không âm), Subtotal; bên dưới Total và nút "Thanh toán" dẫn đến `checkout`. Mọi thao tác dùng AJAX và cập nhật Subtotal, Total, badge không tải lại trang; hết dòng thì hiện giỏ trống.
- **Thanh toán:** `_shipping-form` (họ tên, SĐT, địa chỉ, ghi chú; tự điền từ tài khoản), `_order-summary`, `_payment-methods` (COD hoặc chuyển khoản), nút "Xác nhận đặt hàng" gửi AJAX (xem skill `huce-store-cart-checkout-orders`). Chọn chuyển khoản thì sau khi đặt, khối `_vietqr` hiện ngay tại trang; COD chuyển về `/account` kèm thông báo.
- **Tài khoản (`account.index`):** `@guest`: `_auth-forms` (tab Đăng nhập / Đăng ký) và `_redirect-notice` khi bị chuyển từ giỏ hàng; `@auth`: `_profile` (họ tên, SĐT, địa chỉ, email chỉ đọc), `_password-form`, `_orders` (bảng "Đơn hàng của tôi" có nút Hủy), nút Đăng xuất.
- **Giới thiệu, Liên hệ:** trang tĩnh. Liên hệ có form Họ tên, Email, Lời nhắn và thông tin cửa hàng; gửi nội dung bằng email (không có bảng riêng), làm sau nếu còn thời gian.

## 5. Component dùng chung
- `<x-product-card :product="$p" />`: ảnh đầu tiên (`images->first()?->url`), tên, `<x-price-box>`, `<x-rating-stars>`, liên kết `route('products.show', $p)`; nhãn "Giảm X%" nếu `discount_percent > 0`.
- `<x-price-box :product="$p" />`: giá sau giảm (`final_price`), giá gốc gạch ngang (chỉ khi giảm), tag phần trăm.
- `<x-rating-stars :value="$avg" :count="$n" />`: 5 sao theo `rating_avg` (làm tròn 0,5).
- `<x-modal id="..." title="...">`: khung pop-up dùng cho bảng size và yêu cầu đăng nhập.
- Định dạng tiền: đăng ký directive `@money($v)` trong `AppServiceProvider` (`number_format($v, 0, ',', '.') . 'đ'`); ngày `d/m/Y H:i` theo múi giờ `Asia/Ho_Chi_Minh`.
- Mọi dữ liệu người dùng và AI in bằng `{{ }}` (escape), không dùng `{!! !!}` trừ HTML do chính server dựng từ partial.

## 6. Quy ước JavaScript (`public/js`)
Tách theo chức năng: `layout.js` (header cuộn lên đầu, mở/đóng pop-up, hàm `fetchJson`), `product-detail.js`, `cart.js`, `reviews.js`, `size-guide.js`, `chatbot.js`, `checkout.js`, `account.js`, `admin.js`.
- `fetchJson(url, {method, body})` luôn gửi `X-CSRF-TOKEN` (lấy từ thẻ meta), `Accept: application/json`, `Content-Type: application/json`.
- Xử lý mã lỗi chung: **401** mở `login-required-modal` (hoặc chuyển `/account`); **419** báo "Phiên làm việc đã hết hạn, vui lòng tải lại trang"; **422** hiện `message`/`errors` ngay tại form; **429** "Bạn thao tác quá nhanh, vui lòng thử lại sau"; **5xx** thông báo lỗi chung.
- Cập nhật giao diện từ JSON (`count`, `total`, `subtotal`) thay vì tải lại trang. Vô hiệu hóa nút trong lúc gửi để tránh gửi trùng.
- Nhận HTML dựng sẵn từ server (bảng size, đánh giá, chatbot) thì chèn bằng `insertAdjacentHTML`/`innerHTML` vào khung có sẵn.
