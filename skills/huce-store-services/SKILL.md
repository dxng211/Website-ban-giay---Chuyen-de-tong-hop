---
name: huce-store-services
description: Mô tả chi tiết từng hàm của 10 Service, 2 Observer và 5 Exception trong Huce Store (chức năng và trang phục vụ, tham số, quy tắc nghiệp vụ, các bước, lỗi ném ra, phụ thuộc). Dùng khi viết hoặc sửa nghiệp vụ trong app/Services, app/Observers, app/Exceptions.
---

# Service của Huce Store

Quy tắc: Service chứa nghiệp vụ, không biết View/redirect/session. Phụ thuộc xem bảng ở skill `huce-store-overview`. Giữ nguyên tên và chữ ký; "(thêm mới)" = hàm chưa có trong Class Diagram. Chủ giỏ hàng luôn được truyền vào rõ ràng bằng `?int $userId, ?string $guestToken`. Lỗi nghiệp vụ ném Exception (cuối file); lỗi dữ liệu form dùng `ValidationException::withMessages`.

## AuthService (đăng ký, đăng nhập) - phụ thuộc `CartService`; Model `User` trực tiếp
- `register(array $data, ?string $guestToken = null): User`. **Phục vụ** UC01 Option A (form Đăng ký ở `/account`). Tạo `User::create([...,'role' => Role::Customer])` (mật khẩu thô, cast `hashed` tự mã hóa); email trùng đã chặn ở FormRequest. Rồi `Auth::login($user)`, `session()->regenerate()` và `CartService::mergeCart($user->id, $guestToken)`. Trả User.
- `login(array $credentials, ?string $guestToken = null, bool $remember = false): User`. **Phục vụ** UC01 Option B. `Auth::attempt(...)`; sai thì `ValidationException` "Email hoặc mật khẩu không đúng". Sau khi đăng nhập, nếu `is_locked` thì `Auth::logout()` và báo "Tài khoản đã bị khóa". Thành công: `session()->regenerate()`, `mergeCart(...)`. Trả User.
- `adminLogin(array $credentials): User` (thêm mới). **Phục vụ** trang `/admin/login`. Như `login` nhưng chỉ chấp nhận `role = admin` và không bị khóa; tài khoản khác thì báo lỗi chung "Thông tin đăng nhập không hợp lệ" và đăng xuất ngay. Không gộp giỏ hàng.
- `logout(): void`. Gọi `Auth::logout()`.

## UserService (hồ sơ, quản lý người dùng) - Model `User` trực tiếp; `OrderRepository`
- `getById(int $id): User`. **Phục vụ** hiển thị hồ sơ ở `/account` (UC02). `User::findOrFail($id)`.
- `getMyOrders(int $userId): LengthAwarePaginator` (thêm mới). **Phục vụ** bảng "Đơn hàng của tôi" ở `/account` (UC07 Sub-flow A). `OrderRepository::list($userId)` (mới nhất trước, 10 đơn/trang, kèm dòng đơn). Mỗi đơn cần: mã đơn, ngày đặt, danh sách sản phẩm (snapshot), tổng tiền, trạng thái (`label()`), cờ hiện nút Hủy (`Order::canBeCancelledByCustomer()`).
- `update(int $id, array $data): User`. **Phục vụ** nút "Lưu thay đổi" hồ sơ (UC02). Chỉ cập nhật `full_name`, `phone`, `default_address`; bỏ qua `email`, `role`, `is_locked`. Dữ liệu này tự điền cho form thanh toán (BR3 UC02).
- `changePassword(int $id, string $currentPassword, string $newPassword): void`. **Phục vụ** form đổi mật khẩu. `Hash::check` sai thì `ValidationException` trên `current_password`; đúng thì gán `password` mới (cast tự mã hóa).
- `list(?string $keyword = null, int $perPage = 15): LengthAwarePaginator` (thêm mới). **Phục vụ** Admin trang Người dùng: tìm theo họ tên hoặc email, mới nhất trước.
- `lockAccount(int $id): void` / `unlockAccount(int $id): void`. **Phục vụ** nút Khóa / Mở khóa của Admin. Đặt `is_locked`. Không cho Admin tự khóa chính mình (và nên không khóa tài khoản role admin). Khóa xong thì người đó bị `not.locked` đăng xuất ở request kế tiếp.

## CategoryService (danh mục, bảng size) - Model `Category`, `SizeChartGroup`, `SizeChart` trực tiếp
- `list(): Collection`. **Phục vụ** Admin danh sách danh mục; ô chọn danh mục trong form sản phẩm. Kèm `sizeChartGroup`.
- `getSizeChart(string $chartKey): ?SizeChartGroup`. **Phục vụ** pop-up "Hướng dẫn chọn kích cỡ" (UC04) và gợi ý của chatbot. `SizeChartGroup::with('sizeCharts')->find($chartKey)`, bọc `Cache::remember("size_chart.$chartKey", 3600, ...)`. Danh mục không có `size_chart_key` thì giao diện không gọi hàm này.
- `create(array $data): Category` / `update(int $id, array $data): Category`. **Phục vụ** Admin Thêm/Sửa danh mục (slug duy nhất, nhóm shoe hoặc accessory, `size_chart_key` hoặc null).
- `delete(int $id): void`. Chặn nếu còn sản phẩm: `Product::withTrashed()->where('category_id', $id)->exists()` (khóa ngoại restrict tính cả sản phẩm đã xóa mềm) thì `ValidationException` "Danh mục còn sản phẩm, không thể xóa".
- `listSizeCharts(): Collection` (thêm mới). Admin: danh sách nhóm bảng size (kèm số danh mục đang dùng).
- `createSizeChart(array $data): SizeChartGroup` / `updateSizeChart(string $key, array $data): SizeChartGroup` (thêm mới). **Phục vụ** Admin trang Thêm/Sửa nhóm bảng size. Trong `DB::transaction`: tạo/cập nhật nhóm (`chart_key` không đổi sau khi tạo), xóa hết dòng cũ rồi tạo lại các dòng từ `rows`. Trước đó kiểm tra: `max >= min` mỗi dòng và các khoảng không chồng nhau (sắp theo `reference_min`, dòng sau phải có `min` lớn hơn `max` dòng trước). Xong: `Cache::forget("size_chart.$key")`.
- `deleteSizeChart(string $key): void` (thêm mới). Chặn nếu còn danh mục dùng (`Category::where('size_chart_key', $key)->exists()`); xóa nhóm (dòng con tự xóa theo cascade) và xóa cache.

## ProductService (sản phẩm) - phụ thuộc `ProductRepository`; Model `Category` trực tiếp
- `getHomeData(): array` (thêm mới). **Phục vụ** Trang chủ: `['bestSellers' => ProductRepository::getBestSellers(8), 'newest' => ProductRepository::getNewest(8)]`.
- `list(array $filters): LengthAwarePaginator`. **Phục vụ** Trang sản phẩm, Trang phụ kiện (UC03) và Admin danh sách. Bộ lọc: `group` (shoe/accessory, bắt buộc phía khách), `sort` (price_asc/price_desc, mặc định bán chạy nhất `sold_count` giảm dần), `sale`, `gender`, `size`, `category` (slug), `keyword`, `status`, `scope=admin`. Chuyển cho `ProductRepository::list`; phía khách luôn thêm `active()` (ẩn sản phẩm `is_active=false`); phía Admin thì không. 12 sản phẩm mỗi trang. Kèm danh mục phụ kiện (`Category::ofGroup(Accessory)`) để vẽ menu lọc loại.
- `getById(int $id, bool $forAdmin = false): Product`. **Phục vụ** Trang chi tiết (UC04, Seq01) và trang Admin Sửa/Tồn kho. `ProductRepository::findWithSizes($id)`. Phía khách: không có hoặc `is_active=false` thì ném `NotFoundException`/404. Trả sản phẩm kèm ảnh (đã xếp), các biến thể, giá (`final_price`, `discount_percent`), `total_stock`, `rating_avg`, `review_count`.
- `getRelated(Product $product): Collection` (thêm mới). **Phục vụ** khối "Sản phẩm liên quan" cuối trang chi tiết: cùng danh mục, khác id, còn hàng, tối đa 4, ưu tiên bán chạy.
- `getFormOptions(): array` (thêm mới). **Phục vụ** form Admin: danh mục (kèm `group_type`, có bảng size hay không), các giá trị Gender.
- `create(array $data): Product` / `update(int $id, array $data): Product`. **Phục vụ** UC09 Sub-flow A (Seq06). Quy trình: (1) lưu file ảnh lên disk `public` thư mục `products` (`Storage::disk('public')->putFile`), `image_url` dạng `products/xxx.jpg`, ảnh đầu `sort_order = 0`; (2) `DB::transaction`: `ProductRepository::saveProductAndVariants($productData, $variants, $productId)`; (3) sản phẩm không có size thì tạo đúng 1 biến thể `size = 'Mặc định'`; `variant_sku` rỗng thì tự sinh `"{sku}-" . Str::upper(Str::slug($size))`; (4) lỗi thì rollback, xóa file vừa upload, ném `TransactionFailedException`. Khi sửa: giữ ảnh cũ trừ ảnh được đánh dấu xóa; không xóa biến thể đã có trong đơn hàng (đặt tồn = 0 thay vì xóa).
- `updateStock(int $id, array $stocks): void`. **Phục vụ** UC09 Sub-flow B, trang "Cập nhật tồn kho". `$stocks` = `[variant_id => số lượng >= 0]`, mọi variant phải thuộc sản phẩm. Gọi `ProductRepository::updateStock`. Tồn về 0 thì ô size ngoài giao diện tự mờ (BR3 UC09), không cần xử lý thêm.
- `close(int $id): void`. **Phục vụ** UC09 Sub-flow C (nút Xóa). `ProductRepository::softDelete($id)` (xóa mềm, không động vào đơn cũ).

## CartService (giỏ hàng) - phụ thuộc `CartRepository`, `ProductRepository`
Chi tiết quy trình: skill `huce-store-cart-checkout-orders`.
- `getMine(?int $userId, ?string $guestToken): ?Cart`. **Phục vụ** Trang giỏ hàng và badge số lượng (UC05 Sub-flow B). Tìm giỏ, nạp `items.variant.product.images`, tính `Subtotal` mỗi dòng (`final_price × quantity`), `Total`, `count` (tổng số dòng hoặc số lượng, thống nhất với badge). Không có giỏ thì trả `null` (giao diện coi như trống).
- `addItem(?int $userId, ?string $guestToken, int $variantId, int $quantity): Cart`. **Phục vụ** nút "Thêm vào giỏ hàng" (UC05 Sub-flow A, Seq03). `ProductRepository::checkStock($variantId)`; nếu (số lượng đã có trong giỏ + `$quantity`) > tồn thì ném `InsufficientException`. Chưa có giỏ thì `CartRepository::createCart`. Cùng biến thể đã có thì cộng dồn số lượng.
- `updateItem(?int $userId, ?string $guestToken, int $itemId, int $quantity): Cart`. **Phục vụ** mũi tên tăng/giảm ở trang giỏ hàng. `1 <= quantity <= stock`, vi phạm thì `InsufficientException` (giữ nguyên số lượng cũ). Dòng phải thuộc giỏ của chính người gọi.
- `removeItem(?int $userId, ?string $guestToken, int $itemId): Cart`. Nút "Remove". Giỏ hết dòng thì giữ giỏ rỗng.
- `mergeCart(int $userId, ?string $guestToken): void`. **Phục vụ** gộp giỏ Guest vào tài khoản khi đăng nhập/đăng ký (do AuthService gọi). Bỏ qua nếu `$guestToken` rỗng hoặc không có giỏ tương ứng.

## OrderService (đặt hàng, đơn hàng) - phụ thuộc `OrderRepository`, `ProductRepository`, `CartRepository`, `PaymentService`
- `getCheckoutData(User $user): array` (thêm mới). **Phục vụ** Trang thanh toán (UC06 bước 2): giỏ hàng, tổng tiền, thông tin tự điền (`full_name`, `phone`, `default_address`).
- `checkout(User $user, array $data): array`. **Phục vụ** nút "Xác nhận đặt hàng" (UC06, Seq04). Trả `['order' => Order, 'qrCodeUrl' => ?string]`. Quy trình đầy đủ ở skill `huce-store-cart-checkout-orders`; tóm tắt: trong `DB::transaction` kiểm tra tồn lần cuối (khóa dòng) -> tính tổng từ giá hiện tại -> `saveOrder` (`pending`, `unpaid`) -> `saveOrderItems` (snapshot) -> `deductStock` từng biến thể -> `CartRepository::clearCart` -> commit; sau commit, nếu `bank_transfer` thì `PaymentService::getQr($order)`, bắt `PaymentException` => `qrCodeUrl = null`.
- `list(User $actor, array $filters = []): LengthAwarePaginator`. **Phục vụ** Admin "Đơn hàng" (UC10). Admin xem tất cả (lọc `status`, tìm mã đơn); Customer chỉ xem đơn của mình. Mới nhất trước.
- `getById(int $id, User $actor): Order`. **Phục vụ** Admin chi tiết đơn. Customer chỉ xem đơn của mình, sai thì `abort(403)`/404.
- `updateStatus(int $id, OrderStatus $status): Order`. **Phục vụ** nút đổi trạng thái Admin (UC10). Chuyển sang `cancelled` thì đi theo logic của `cancel`. Ngược lại kiểm tra `$order->order_status->canTransitionTo($status)`, sai thì `ValidationException` "Không thể chuyển trạng thái từ X sang Y". Cập nhật qua Model để `OrderObserver` chạy (chuyển sang `completed` thì cộng `sold_count`). Đề xuất (chưa chốt): đơn COD chuyển sang `completed` thì tự đặt `payment_status = paid`.
- `cancel(int $id, User $actor): Order`. **Phục vụ** nút "Hủy đơn" (khách ở `/account`, Admin ở chi tiết đơn) (UC07 Sub-flow A, UC10, Seq05). Quyền: khách chỉ hủy đơn của mình ở `pending`; Admin hủy `pending` hoặc `shipping`; còn lại ném `OrderCantBeCancelledException`. Trong `DB::transaction`: `updateStatus(cancelled)` rồi `restoreStock($item->product_variant_id, $item->quantity)` cho từng `order_items`. Không xử lý hoàn tiền (ngoài phạm vi).

## PaymentService (thanh toán chuyển khoản) - phụ thuộc `VietQrClient`, `OrderRepository`
- `getQr(Order|int $order): string`. **Phục vụ** sinh URL mã QR ngay sau khi đặt đơn chuyển khoản (Seq04). Nhận Order hoặc id; chỉ cho đơn `bank_transfer`. Gọi `VietQrClient::generateQrUrl($order->total_amount, $order->order_code)`; lỗi cấu hình/ngoại lệ thì ném `PaymentException`. Nội dung chuyển khoản = mã đơn (BR2 UC06).
- `confirmPayment(int $orderId): Order`. **Phục vụ** Admin xác nhận đã nhận tiền (đơn chuyển khoản). Chỉ khi `payment_method = bank_transfer`, `payment_status = unpaid`, đơn chưa `cancelled`; `OrderRepository::updatePaymentStatus($orderId, PaymentStatus::Paid)`.

## ReviewService (đánh giá) - phụ thuộc `ReviewRepository`, `OrderRepository`
- `create(User $user, array $data): Review`. **Phục vụ** nút "Gửi đánh giá" (UC07 Sub-flow B, Seq07). `OrderRepository::hasPurchased($user->id, $data['product_id'])` (có đơn `completed` chứa sản phẩm); chưa mua thì ném lỗi nghiệp vụ "Cần mua sản phẩm trước khi đánh giá". Lưu bằng `ReviewRepository::save` với `status = pending`. `order_id` có thể để null.
- `listByProduct(int $productId, ?int $rating = null, int $perPage = 5): LengthAwarePaginator`. **Phục vụ** khối đánh giá ở trang chi tiết (lọc 1-5 sao, "Hiển thị thêm đánh giá"). Chỉ `approved`, mới nhất trước, kèm tên người viết.
- `list(?ReviewStatus $status = null, int $perPage = 15): LengthAwarePaginator` (thêm mới). **Phục vụ** Admin "Đánh giá".
- `updateStatus(int $id, ReviewStatus $status): Review`. **Phục vụ** Admin Duyệt / Từ chối. Cập nhật qua Model để `ReviewObserver` tính lại `rating_avg`, `review_count`.

## AiService (chatbot) - phụ thuộc `AiApiClient`, `ProductRepository`; Model `SizeChart`, `ChatbotLog` trực tiếp
Chi tiết đầy đủ ở skill `huce-store-chatbot`.
- `suggest(array $data, ?User $user, string $sessionToken): array`. **Phục vụ** form chatbot ở Trang chủ / Trang sản phẩm (UC08 Seq02). Tra size bằng `SizeChart` -> `ProductRepository::getProductsBySizeAndPrice` -> `AiApiClient::generateProductSuggestionJson` -> kiểm tra id -> (nếu đã đăng nhập) ghi `ChatbotLog` -> trả `['suggested_size', 'products', 'ai_reply', 'notice']`.
- `suggestForProduct(array $data): array` (thêm mới). **Phục vụ** chatbot ở Trang chi tiết (hỏi size cho đúng mẫu đang xem, ý tưởng 12.2). Không ghi log.
- `listMine(?User $user, string $sessionToken): Collection`. **Phục vụ** nạp lịch sử khi mở khung chat. Guest thì trả rỗng; người đăng nhập thì 10 lượt gần nhất (`ChatbotLog` của user, mới nhất), kèm sản phẩm lấy lại từ DB theo `suggested_product_ids` (ảnh, tên, giá thật).

## StatisticsService (thống kê Admin) - phụ thuộc `OrderRepository`, `ProductRepository`
- `getRevenue(): int`: tổng `total_amount` đơn `completed`. **Phục vụ** thẻ doanh thu ở Dashboard.
- `getOrderCount(): int`: tổng số đơn (mọi trạng thái). Thẻ "Tổng đơn hàng".
- `getBestSellers(int $limit = 5): Collection`: sản phẩm bán chạy theo `sold_count`.
- `getOrderCountByStatus(): array` (thêm mới): số đơn theo 4 trạng thái (biểu đồ, số đơn chờ xử lý).
- `getLowStockProducts(int $threshold = 5, int $limit = 5): Collection` (thêm mới): sản phẩm có tổng tồn nhỏ hơn hoặc bằng ngưỡng.
- `getRecentOrders(int $limit = 5): Collection` (thêm mới): đơn mới nhất.

## Observer (cột cache của `products`)
- `OrderObserver` (`Order::updated`): nếu `order_status` vừa đổi sang `Completed` (và trước đó chưa phải `Completed`) thì với mỗi `order_items`, `Product` của biến thể: `increment('sold_count', quantity)`. Chỉ chạy một lần cho mỗi đơn. Đăng ký bằng `#[ObservedBy]` trên Model.
- `ReviewObserver` (`Review::saved`, `deleted`): tính lại cho `product_id` liên quan: `review_count = số review approved`, `rating_avg = round(AVG(rating) của review approved, 1)` (0 nếu không có). Gọi lại cho cả sản phẩm cũ nếu `product_id` đổi. Cập nhật bằng `Product::whereKey($id)->update([...])` hoặc `forceFill` (không nằm trong `$fillable`).
- Observer chỉ chạy khi lưu qua Eloquent Model, không chạy với `DB::table()` hay Query Builder `update`.

## Exception (`app/Exceptions`, mỗi lớp có `render($request)`: JSON khi `expectsJson()`, ngược lại `back()->withErrors()`)
| Lớp | Thông điệp mặc định | Mã |
|---|---|---|
| `InsufficientException` | Số lượng mua không được vượt quá số lượng tồn kho của Size này | 422 |
| `OrderCantBeCancelledException` | Đơn hàng không thể hủy ở trạng thái hiện tại (khách với đơn đang giao: "Đơn hàng đang trong quá trình vận chuyển, không thể tự hủy. Vui lòng liên hệ hỗ trợ") | 422 |
| `PaymentException` | Không thể khởi tạo mã QR lúc này | 500 (thường được bắt, không đến người dùng) |
| `AiServiceException` | Hệ thống AI đang bận, vui lòng thử lại sau ít phút | 503 |
| `TransactionFailedException` | Lỗi cập nhật sản phẩm | 500 |
