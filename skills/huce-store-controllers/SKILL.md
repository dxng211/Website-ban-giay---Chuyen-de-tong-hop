---
name: huce-store-controllers
description: Mô tả chi tiết từng hàm của 10 Controller trong Huce Store (route, trang hoặc chức năng phục vụ, FormRequest, Service được gọi, kiểu phản hồi, phân quyền), cùng bảng validation của các FormRequest, middleware và cách biến Exception thành phản hồi. Dùng khi viết hoặc sửa Controller, route, FormRequest, Middleware.
---

# Controller của Huce Store

Quy tắc chung: Controller chỉ (1) nhận request đã được FormRequest kiểm tra, (2) gọi đúng Service, (3) trả View / JSON / redirect. Không viết nghiệp vụ, không gọi Repository hay Model. Mỗi Controller nhận Service cùng tên qua constructor. Chữ "(thêm mới)" nghĩa là hàm chưa có trong Class Diagram, chỉ để phục vụ route.

Cách đọc mỗi hàm: **Phục vụ** = chức năng và trang giao diện; **Route**; **Làm gì**; **Trả về**.

Kiểu phản hồi: trang thường trả `View`; thao tác form trả `RedirectResponse` kèm flash (`with('success', ...)`); AJAX trả `JsonResponse` hoặc HTML dựng sẵn (ghi rõ ở từng hàm). Người dùng hiện tại lấy bằng `Auth::user()` / `Auth::id()`. Cookie giỏ hàng Guest là `cart_token`.

## AuthController (đăng ký, đăng nhập, đăng xuất) - gọi `AuthService`
- `register(RegisterRequest)`: **Phục vụ** UC01 Option A, form Đăng ký ở trang `/account` (khi chưa đăng nhập). **Route** `POST /register` (chỉ Guest, throttle 10/phút). **Làm gì**: gọi `AuthService::register($request->validated(), $request->cookie('cart_token'))` (tự đăng nhập và gộp giỏ). **Trả về** redirect: Admin không đăng ký ở đây; Customer về `redirect()->intended(route('account'))` (nếu Guest đến từ giỏ hàng thì quay lại `/checkout`). Lỗi trùng email: `withErrors` (hiện ngay tại form).
- `login(LoginRequest)`: **Phục vụ** UC01 Option B, form Đăng nhập ở `/account`. **Route** `POST /login`. **Làm gì**: `AuthService::login($credentials, $request->cookie('cart_token'), $remember)`. Sai thông tin hoặc tài khoản bị khóa thì `withErrors` ("Email hoặc mật khẩu không đúng" / "Tài khoản đã bị khóa"). **Trả về** `redirect()->intended(route('account'))`. Nếu người dùng là Admin thì về `admin.dashboard`.
- `logout(Request)`: **Phục vụ** nút Đăng xuất ở trang hồ sơ và sidebar Admin. **Route** `POST /logout` (middleware `auth`). **Làm gì**: `AuthService::logout()`, `$request->session()->invalidate()`, `regenerateToken()`. **Trả về** về `route('home')`; nếu người gọi là Admin thì về `admin.login`.
- `showAdminLogin()` (thêm mới): **Phục vụ** trang đăng nhập Admin. **Route** `GET /admin/login` (middleware `guest`). Trả `view('admin.auth.login')` dùng layout `admin-guest`.
- `adminLogin(AdminLoginRequest|LoginRequest)` (thêm mới): **Phục vụ** gửi form đăng nhập Admin. **Route** `POST /admin/login` (throttle 10/phút). **Làm gì**: `AuthService::login(...)` kèm yêu cầu role = admin; tài khoản Customer bị từ chối với thông báo chung "Thông tin đăng nhập không hợp lệ" (không tiết lộ tài khoản có tồn tại). **Trả về** redirect `admin.dashboard`.

## UserController (hồ sơ, trang /account, quản lý người dùng) - gọi `UserService`
- `getById(Request)`: **Phục vụ** trang Tài khoản `/account` (UC02, UC07 phần "Đơn hàng của tôi"). **Route** `GET /account` (**công khai**, không đặt trong nhóm `auth` vì Guest bị chuyển về đây). **Làm gì**: nếu `!Auth::check()` trả view `account.index` (Blade tự hiện `_auth-forms` nhờ `@guest`); nếu đã đăng nhập: lấy `UserService::getById(Auth::id())` và `UserService::getMyOrders(Auth::id())` rồi trả `account.index` (Blade hiện `_profile`, `_password-form`, `_orders`). **Trả về** `View`.
- `update(UpdateProfileRequest)`: **Phục vụ** nút "Lưu thay đổi" ở `_profile` (họ tên, SĐT, địa chỉ mặc định). **Route** `PUT /account`. **Làm gì**: `UserService::update(Auth::id(), $request->validated())`; không nhận trường `email`. **Trả về** redirect `account` + "Cập nhật thông tin thành công".
- `changePassword(ChangePasswordRequest)`: **Phục vụ** form đổi mật khẩu ở `_password-form`. **Route** `PUT /account/password`. **Làm gì**: `UserService::changePassword(Auth::id(), $current, $new)`; sai mật khẩu cũ thì lỗi trên trường `current_password`. **Trả về** redirect kèm thông báo.
- `list(Request)` (thêm mới): **Phục vụ** trang Admin "Người dùng". **Route** `GET /admin/users`. Đọc `?keyword=`; gọi `UserService::list($keyword)`. Trả `admin.users.index`.
- `lockAccount(int $id)` / `unlockAccount(int $id)`: **Phục vụ** nút Khóa / Mở khóa ở trang Admin Người dùng. **Route** `PATCH /admin/users/{id}/lock` và `/unlock`. Gọi `UserService::lockAccount/unlockAccount($id)`. Trả redirect về `admin.users.index` kèm thông báo.

## CategoryController (danh mục và bảng size) - gọi `CategoryService`
Phía khách chỉ có `getSizeChart`. Các hàm còn lại dành cho Admin (không có SizeChartController riêng).
- `getSizeChart(string $key)`: **Phục vụ** pop-up "Hướng dẫn chọn kích cỡ" ở trang chi tiết và gợi ý của chatbot. **Route** `GET /categories/{key}/size-chart` (AJAX). **Làm gì**: `CategoryService::getSizeChart($key)`; không có thì 404. **Trả về** HTML của `partials.size-chart-table` (dùng chung với bản xem trước ở Admin); JS chèn vào pop-up.
- `list(Request)`: **Phục vụ** Admin: danh sách danh mục. **Route** `GET /admin/categories`. Trả `admin.categories.index`.
- `showCreateForm()` (thêm mới) / `showEditForm(int $id)` (thêm mới): trang form Thêm / Sửa danh mục. **Route** `GET /admin/categories/create`, `/{id}/edit`. Truyền danh sách nhóm bảng size để chọn.
- `create(CategoryRequest)` / `update(CategoryRequest, int $id)`: lưu danh mục. **Route** `POST /admin/categories`, `PUT /admin/categories/{id}`. Gọi `CategoryService::create/update`. Redirect về danh sách.
- `delete(int $id)`: xóa danh mục. **Route** `DELETE /admin/categories/{id}`. Không cho xóa khi còn sản phẩm (Service ném lỗi, hiện thông báo).
- `listSizeCharts()` (thêm mới): **Phục vụ** Admin: danh sách nhóm bảng size. **Route** `GET /admin/size-charts`.
- `showCreateSizeChartForm()` / `showEditSizeChartForm(string $key)` (thêm mới): trang form nhóm bảng size (kèm các dòng và xem trước). **Route** `GET /admin/size-charts/create`, `/{key}/edit`. **Chú ý tham số là `{key}` (chuỗi), không phải `{id}`.**
- `createSizeChart(SizeChartGroupRequest)` / `updateSizeChart(SizeChartGroupRequest, string $key)`: lưu nhóm và **thay toàn bộ các dòng**. **Route** `POST /admin/size-charts`, `PUT /admin/size-charts/{key}`.
- `deleteSizeChart(string $key)`: **Route** `DELETE /admin/size-charts/{key}`. Chặn nếu còn danh mục đang dùng.

## ProductController (trang chủ, danh sách, chi tiết, quản lý sản phẩm) - gọi `ProductService`
- `home()` (thêm mới): **Phục vụ** Trang chủ (ý tưởng mục 1): sản phẩm bán chạy và mới nhất. **Route** `GET /`. Gọi `ProductService::getHomeData()`. Trả `home`.
- `list(Request)`: **Phục vụ** Trang sản phẩm (giày), Trang phụ kiện (UC03), và danh sách sản phẩm của Admin. **Route** `GET /products` (default `group=shoe`), `GET /accessories` (default `group=accessory`), `GET /admin/products` (default `scope=admin`). **Làm gì**: lấy `$request->route('group')` / `route('scope')`, đọc bộ lọc từ query: `sort=price_asc|price_desc`, `sale=1`, `gender`, `size`, `category` (slug loại phụ kiện), `page`; admin có thêm `keyword`, `status` (hiển thị/ẩn). Gọi `ProductService::list($filters)`. **Trả về** `products.index` (giày), `accessories.index` (phụ kiện), `admin.products.index` (admin). Danh sách rỗng thì view hiện "Không tìm thấy sản phẩm phù hợp với bộ lọc" + nút "Xóa bộ lọc".
- `getById(int $id)`: **Phục vụ** Trang chi tiết sản phẩm (UC04), dùng chung cho giày và phụ kiện. **Route** `GET /products/{id}`. Gọi `ProductService::getById($id)` (404 nếu không có hoặc đã ẩn/xóa) và `getRelated($product)`. Trả `products.show`.
- `showCreateForm()` / `showEditForm(int $id)` / `showStock(int $id)` (thêm mới): trang Admin Thêm, Sửa, Cập nhật tồn kho theo size. **Route** `GET /admin/products/create`, `/{id}/edit`, `/{id}/stock`. Dùng `ProductService::getFormOptions()` để lấy danh mục.
- `create(ProductRequest)`: **Phục vụ** UC09 Sub-flow A (thêm). **Route** `POST /admin/products`. Gọi `ProductService::create($request->validated())` kèm file ảnh. Redirect về danh sách. Lỗi `TransactionFailedException` thì quay lại form giữ dữ liệu.
- `update(ProductRequest, int $id)`: UC09 Sub-flow A (sửa). **Route** `PUT /admin/products/{id}`.
- `updateStock(Request, int $id)`: UC09 Sub-flow B. **Route** `PATCH /admin/products/{id}/stock`. Nhận mảng `stocks[variant_id] = số lượng` (số nguyên >= 0). Gọi `ProductService::updateStock`.
- `close(int $id)`: UC09 Sub-flow C (xóa mềm). **Route** `DELETE /admin/products/{id}`. Gọi `ProductService::close($id)`.

## CartController (giỏ hàng) - gọi `CartService`; dùng cho Guest và Customer
Chủ giỏ: `Auth::id()` nếu đã đăng nhập, nếu không thì cookie `cart_token`.
- `getMine(Request)`: **Phục vụ** Trang giỏ hàng (UC05 Sub-flow B) và số trên badge giỏ hàng. **Route** `GET /cart`. Trả `cart.index`. Có view composer riêng cấp `$cartCount` cho header ở mọi trang.
- `addItem(CartItemRequest)`: **Phục vụ** nút "Thêm vào giỏ hàng" ở trang chi tiết (UC05 Sub-flow A). **Route** `POST /cart/add` (AJAX). Guest chưa có cookie thì tạo token ngẫu nhiên, gắn bằng `Cookie::queue('cart_token', $token, 60*24*30)` (hoặc `->withCookie`). **Trả về JSON** `{message, count, total}`; hết hàng thì 422 "Số lượng mua không được vượt quá số lượng tồn kho của Size này".
- `updateItem(CartItemRequest, int $id)`: **Phục vụ** mũi tên tăng/giảm số lượng ở trang giỏ hàng. **Route** `PATCH /cart/items/{id}` (AJAX). **Trả về JSON** `{subtotal, total, count}` để JS cập nhật không reload.
- `removeItem(Request, int $id)`: **Phục vụ** nút "Remove". **Route** `DELETE /cart/items/{id}` (AJAX). **Trả về JSON** `{total, count, empty}`; giỏ trống thì giao diện hiện "Giỏ hàng của bạn đang trống" + nút "Tiếp tục mua sắm".

## OrderController (thanh toán, đơn hàng) - gọi `OrderService`
- `showCheckout()` (thêm mới): **Phục vụ** Trang thanh toán (UC06 bước 2): form thông tin, tóm tắt đơn, chọn COD hoặc chuyển khoản. **Route** `GET /checkout` (auth). Giỏ rỗng thì redirect về `cart.index`. Tự điền sẵn họ tên, SĐT, địa chỉ từ tài khoản (BR3 UC06). Trả `checkout.index`.
- `checkout(CheckoutRequest)`: **Phục vụ** nút "Xác nhận đặt hàng" (UC06 bước 5 đến 8). **Route** `POST /checkout` (AJAX). Gọi `OrderService::checkout(Auth::user(), $data)` nhận `['order', 'qrCodeUrl']`. **Trả về JSON**: COD: `{redirect: route('account'), message: 'Đặt hàng thành công'}` (đặt `session()->flash` để `/account` hiện thông báo). Chuyển khoản: `{order_code, total, qrCodeUrl}` (JS hiện khối `_vietqr` và nút "Về trang tài khoản"); nếu `qrCodeUrl` null thì thêm `{qr_error: true}`. `InsufficientException` -> 422 nêu rõ sản phẩm/size không đủ, JS đưa về giỏ.
- `list(Request)`: **Phục vụ** Admin "Đơn hàng" (UC10). **Route** `GET /admin/orders`. Lọc `?status=`. Gọi `OrderService::list(Auth::user(), $filters)`. Trả `admin.orders.index`. (Khách không có trang danh sách riêng: đơn nằm trong `/account`.)
- `getById(int $id)`: **Phục vụ** Admin chi tiết đơn. **Route** `GET /admin/orders/{id}`. Trả `admin.orders.show`.
- `updateStatus(UpdateOrderStatusRequest, int $id)`: **Phục vụ** nút đổi trạng thái ở chi tiết đơn Admin. **Route** `PATCH /admin/orders/{id}/status`. Gọi `OrderService::updateStatus($id, OrderStatus)`. Redirect về chi tiết đơn.
- `cancel(Request, int $id)`: **Phục vụ** nút "Hủy đơn" trong bảng "Đơn hàng của tôi" (khách) và ở chi tiết đơn (Admin). **Route** `POST /orders/{id}/cancel` và `POST /admin/orders/{id}/cancel`. Gọi `OrderService::cancel($id, Auth::user())`. `OrderCantBeCancelledException` -> thông báo "Đơn hàng đang trong quá trình vận chuyển, không thể tự hủy. Vui lòng liên hệ hỗ trợ". Redirect về `/account` hoặc chi tiết đơn Admin.

## ReviewController (đánh giá) - gọi `ReviewService`
- `listByProduct(Request, int $id)`: **Phục vụ** khối đánh giá ở trang chi tiết: lọc theo sao, nút "Hiển thị thêm đánh giá" (UC07 Sub-flow B, 5 đánh giá mỗi lần). **Route** `GET /products/{id}/reviews?rating=&page=` (AJAX, công khai). **Trả về JSON** `{html, has_more, next_page}` với `html` là các `_review-item`; chỉ review `approved`, mới nhất trước.
- `create(ReviewRequest)`: **Phục vụ** nút "Gửi đánh giá". **Route** `POST /reviews` (middleware `auth`; Guest nhận 401 JSON, JS mở pop-up "Vui lòng đăng nhập để đánh giá sản phẩm"). Gọi `ReviewService::create(Auth::user(), $data)`. Chưa mua: 422 "Cần mua sản phẩm trước khi đánh giá". Thành công: JSON "Đánh giá đã gửi, chờ duyệt".
- `list(Request)` (thêm mới): **Phục vụ** Admin "Đánh giá". **Route** `GET /admin/reviews`. Lọc `?status=` (mặc định chờ duyệt), `?rating=`. Trả `admin.reviews.index`.
- `updateStatus(Request, int $id)`: **Phục vụ** nút Duyệt / Từ chối. **Route** `PATCH /admin/reviews/{id}/status`. Validate `status` bằng `Rule::enum(ReviewStatus::class)`.

## AiController (chatbot) - gọi `AiService`
- `suggest(ChatbotRequest)`: **Phục vụ** gửi form chatbot (UC08). **Route** `POST /chatbot/recommend` (throttle 10/phút, Guest được dùng). Tham số `mode`: `recommend` (trang chủ, trang sản phẩm: nhu cầu, chiều dài chân, khoảng giá) hoặc `size` (trang chi tiết: chiều dài chân + `product_id`). Chế độ `recommend` gọi `AiService::suggest($data, Auth::user(), session()->getId())`; chế độ `size` gọi `AiService::suggestForProduct(...)`. Bắt `AiServiceException` -> trả `{error: 'Hệ thống AI đang bận, vui lòng thử lại sau ít phút'}`. **Trả về** HTML dựng sẵn từ partial `chatbot.partials._turn` (hoặc `_message`) bọc trong JSON `{html}`.
- `listMine(Request)`: **Phục vụ** nạp lịch sử khi mở khung chat (chỉ chế độ tư vấn, chỉ người đã đăng nhập). **Route** `GET /chatbot/history` (auth). Lấy 10 lượt gần nhất, trả HTML `_history`.
Chi tiết luồng: skill `huce-store-chatbot`.

## PaymentController - gọi `PaymentService`
- `confirmPayment(int $id)`: **Phục vụ** nút "Xác nhận đã nhận tiền" ở chi tiết đơn Admin (đơn chuyển khoản). **Route** `PATCH /admin/orders/{id}/payment`. Gọi `PaymentService::confirmPayment($id)`; đổi `payment_status` thành `paid`.
- `getQr(int $id)`: hiện KHÔNG có route (mã QR không xem lại được). Chỉ giữ nếu nhóm quyết định thêm; `PaymentService::getQr` vẫn dùng khi đặt hàng.

## DashboardController (thống kê Admin) - gọi `StatisticsService`
- `index()` (thêm mới): **Phục vụ** trang tổng quan Admin. **Route** `GET /admin/dashboard`. Gọi các hàm thống kê rồi trả `admin.dashboard`.
- `getRevenue()`, `getOrderCount()`, `getBestSellers()`: trả JSON từng ô thống kê nếu giao diện nạp bằng AJAX (không bắt buộc có route).

## FormRequest (validation đề xuất, chỉnh theo giao diện thực tế)
| Request | Quy tắc chính |
|---|---|
| RegisterRequest | `full_name` required max:150; `email` required email max:150 unique:users; `password` required min:8 confirmed; `phone` required (10 số, bắt đầu 0) |
| LoginRequest | `email` required email; `password` required; `remember` boolean |
| UpdateProfileRequest | `full_name` required max:150; `phone` required; `default_address` nullable max:255; cấm gửi `email` |
| ChangePasswordRequest | `current_password` required; `password` required min:8 confirmed |
| ProductRequest | `category_id` exists; `sku` required unique (bỏ qua id đang sửa); `name` required max:200; `description` nullable; `gender` bắt buộc nếu danh mục là giày, rỗng nếu phụ kiện; `base_price` integer min:0; `sale_price` nullable integer lt:base_price; `is_active` boolean; `images` mảng ảnh jpg/png/webp tối đa 2MB; `variants` mảng ít nhất 1 dòng: `size` max:20, `stock_quantity` integer min:0 |
| CartItemRequest | `product_variant_id` exists (khi thêm); `quantity` integer min:1 |
| CheckoutRequest | `recipient_name`, `recipient_phone`, `shipping_address` required; `payment_method` `Rule::enum(PaymentMethod::class)`; `note` nullable max:255 |
| UpdateOrderStatusRequest | `status` `Rule::enum(OrderStatus::class)` |
| ReviewRequest | `product_id` exists; `rating` integer between:1,5; `comment` nullable max:1000 |
| ChatbotRequest | `mode` in:recommend,size; `foot_length_cm` numeric between:15,35 (làm tròn 1 chữ số); recommend: `need_type` required max:50, `price_min`/`price_max` integer min:0, `price_max` gte:price_min; size: `product_id` exists |
| CategoryRequest | `name` required max:100; `slug` required unique, dạng slug; `group_type` enum; `size_chart_key` nullable exists:size_chart_groups,chart_key |
| SizeChartGroupRequest | `chart_key` required `[a-z0-9_]+` unique (khi tạo, không đổi khi sửa); `chart_name`, `size_column_label`, `reference_column_label` required; `unit` nullable; `rows` mảng: `size_label`, `reference_min`, `reference_max` (`max >= min`), `sort_order`; các khoảng trong nhóm không chồng nhau |
Thông báo lỗi viết bằng tiếng Việt (`messages()`), giữ lại dữ liệu cũ (`withInput`).

## Middleware và chuyển hướng (đã đăng ký trong `bootstrap/app.php`)
- `auth`: chưa đăng nhập thì Guest -> `/account`; trong `/admin/*` -> `/admin/login`; AJAX (Accept: application/json) nhận 401 JSON.
- `guest`: đã đăng nhập mà vào route chỉ dành cho Guest thì Admin -> `admin.dashboard`, Customer -> `/account`.
- `not.locked` (`EnsureAccountNotLocked`): nếu `$request->user()?->is_locked` thì `Auth::logout()`, `invalidate()` + `regenerateToken()`, về `/account` kèm "Tài khoản đã bị khóa".
- `role:admin` (`EnsureUserHasRole`, nhận tham số vai trò): `$request->user()?->role->value !== $role` thì `abort(403)`. Customer vào `/admin/*` nhận 403.

## Exception nghiệp vụ -> phản hồi
| Exception | Ném ở | Phản hồi |
|---|---|---|
| `InsufficientException` | CartService, OrderService, ProductRepository | 422, "Số lượng mua không được vượt quá số lượng tồn kho của Size này" (AJAX JSON; form thường: back + lỗi) |
| `OrderCantBeCancelledException` | OrderService | 422 / back + thông báo không thể hủy |
| `PaymentException` | VietQrClient, PaymentService | OrderService bắt: `qrCodeUrl = null`, đơn vẫn tạo; không đến tay người dùng |
| `AiServiceException` | AiApiClient, AiService | AiController bắt: `{error: "Hệ thống AI đang bận..."}` |
| `TransactionFailedException` | ProductService | Quay lại form + "Lỗi cập nhật sản phẩm" |
| `NotFoundException` / `ModelNotFoundException` | Service | 404 (view `errors.404`) |
Mỗi exception tự định nghĩa `render()` để trả JSON khi `expectsJson()`, ngược lại `back()->withErrors(...)`.
