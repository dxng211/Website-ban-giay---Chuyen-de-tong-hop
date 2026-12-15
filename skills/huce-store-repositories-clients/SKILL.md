---
name: huce-store-repositories-clients
description: Mô tả chi tiết từng hàm của 4 Repository (Product, Cart, Order, Review) và 2 Client (Gemini AiApiClient, VietQrClient) trong Huce Store, gồm chức năng và trang phục vụ, tham số, cách truy vấn và các điểm cần chú ý. Dùng khi viết truy vấn, sửa app/Repositories hoặc app/Services/Clients.
---

# Repository và Client của Huce Store

Quy tắc Repository: chỉ truy vấn và ghi dữ liệu của nhóm bảng mình, KHÔNG chứa quy tắc nghiệp vụ (kiểm tra quyền, luồng trạng thái nằm ở Service). Cập nhật qua Model Eloquent để Observer chạy. Dùng scope đã có trong Model (`Product::active()`, `inGroup()`, `onSale()`, `hasSizeInStock()`, `Review::approved()`, `SizeChart::coveringValue()`). Tránh truy vấn lặp (N+1): luôn `with(...)` các quan hệ cần hiển thị. Giữ nguyên tên hàm; "(thêm mới)" = chưa có trong Class Diagram.

## ProductRepository (bảng products, product_variants, product_images)
- `findWithSizes(int $id): ?Product`. **Phục vụ** Trang chi tiết (Seq01), trang Admin Sửa/Tồn kho. `Product::with(['images','variants'])->find($id)` (không lấy sản phẩm đã xóa mềm). Việc ẩn sản phẩm `is_active=false` với khách do Service xử lý.
- `list(array $filters): LengthAwarePaginator`. **Phục vụ** Trang sản phẩm, Trang phụ kiện, Admin danh sách. Lọc, mỗi khóa tùy chọn: `group` -> `inGroup()`; `sale` -> `onSale()`; `gender` -> `where('gender', ...)` (giày); `size` -> `hasSizeInStock($size)`; `category` (slug) -> `whereHas('category', slug = ?)`; `keyword` -> `name LIKE` hoặc `sku LIKE`; `status` (admin) -> `is_active`; phía khách luôn `active()`. Sắp xếp: mặc định `orderByDesc('sold_count')`; `price_asc|price_desc` sắp theo giá bán thực `COALESCE(sale_price, base_price)` bằng `orderByRaw`. Nạp `with(['images','category'])`, `withSum('variants','stock_quantity')` (để hiện tổng tồn). `paginate(12)` phía khách, `15` phía admin, giữ query string (`withQueryString()`).
- `getProductsBySizeAndPrice(string $size, ?int $priceMin, ?int $priceMax, int $limit = 10): Collection`. **Phục vụ** chatbot (Seq02). Giày (`inGroup(Shoe)`), `active()`, `hasSizeInStock($size)`, giá trong khoảng theo giá bán thực (`COALESCE(sale_price, base_price) BETWEEN min AND max`, bỏ vế nào là null), `orderByDesc('sold_count')`, `limit($limit)`, `with('images')`. Trả đủ để Service gửi cho AI: `id`, `name`, giá bán thực, `description`.
- `checkStock(int $variantId): int`. **Phục vụ** kiểm tra tồn khi thêm giỏ (Seq03). `ProductVariant::whereKey($variantId)->value('stock_quantity') ?? 0`.
- `deductStock(int $variantId, int $qty): void`. **Phục vụ** trừ kho khi đặt hàng (Seq04, BR1 UC06). Phải gọi trong transaction. Cách an toàn: `ProductVariant::whereKey($id)->where('stock_quantity','>=',$qty)->decrement('stock_quantity',$qty)`; kết quả 0 dòng bị ảnh hưởng thì ném `InsufficientException` (chống bán vượt khi hai người cùng mua).
- `restoreStock(int $variantId, int $qty): void`. **Phục vụ** hoàn kho khi hủy đơn (Seq05). `increment('stock_quantity', $qty)`.
- `saveProductAndVariants(array $productData, array $variants, ?int $productId = null): Product`. **Phục vụ** Admin thêm/sửa sản phẩm (Seq06). Transaction do Service mở. Tạo mới hoặc `update` sản phẩm; đồng bộ biến thể: dòng có `id` thì cập nhật, không có `id` thì tạo; biến thể bị bỏ khỏi form: xóa nếu chưa có trong `order_items`, ngược lại đặt `stock_quantity = 0`. Ảnh: `$productData['images_new']` (danh sách `image_url` mới) và `images_remove` (id ảnh cần xóa); gán lại `sort_order` liên tục, ảnh đầu = 0.
- `getBestSellers(int $limit = 8): Collection`. **Phục vụ** Trang chủ "Bán chạy" và thống kê. `active()->orderByDesc('sold_count')->limit()`, `with('images')`.
- `getNewest(int $limit = 8): Collection` (thêm mới). Trang chủ "Mới nhất": `active()->latest('created_at')->limit()`.
- `getRelated(Product $product, int $limit = 4): Collection` (thêm mới). "Sản phẩm liên quan": cùng `category_id`, khác id, `active()`, còn ít nhất một biến thể còn hàng, `orderByDesc('sold_count')`.
- `updateStock(int $productId, array $stocks): void`. **Phục vụ** Admin "Cập nhật tồn kho" (UC09 Sub-flow B). `$stocks = [variant_id => qty]`; chỉ cập nhật biến thể thuộc `product_id` đó.
- `softDelete(int $id): void`. **Phục vụ** Admin nút Xóa (UC09 Sub-flow C). `Product::findOrFail($id)->delete()` (xóa mềm).
- `getLowStock(int $threshold = 5, int $limit = 5): Collection` (thêm mới). **Phục vụ** Dashboard "Sản phẩm sắp hết": `withSum('variants','stock_quantity')` rồi lọc `<= $threshold`.

## CartRepository (bảng carts, cart_items)
- `findByUserOrSession(?int $userId, ?string $guestToken): ?Cart`. **Phục vụ** trang giỏ hàng, badge, thêm/sửa/xóa giỏ. Có `userId`: `where('user_id', $userId)`; không thì `whereNull('user_id')->where('session_token', $guestToken)` (trả null nếu token rỗng). Nạp `items.variant.product.images`.
- `createCart(?int $userId, ?string $guestToken): Cart` (thêm mới). Tạo giỏ mới (Customer: `user_id`; Guest: `session_token`).
- `saveItem(Cart $cart, int $variantId, int $quantity): CartItem`. **Phục vụ** Seq03. `updateOrCreate(['cart_id','product_variant_id'], ['quantity' => $quantity])`; `$quantity` là số lượng CUỐI (Service đã cộng dồn), không cộng thêm ở đây.
- `removeItem(Cart $cart, int $itemId): void`. Xóa dòng với điều kiện `cart_id` đúng giỏ (không cho xóa dòng của giỏ khác).
- `clearCart(int $userId): void`. **Phục vụ** sau khi đặt hàng (Seq04). Xóa mọi `cart_items` của giỏ người dùng (giữ lại bản ghi giỏ).
- `deleteCart(Cart $cart): void` (thêm mới). **Phục vụ** xóa giỏ Guest sau khi gộp.

## OrderRepository (bảng orders, order_items)
- `saveOrder(array $data): Order`. **Phục vụ** Seq04. `Order::create($data)`. `order_code` do Service sinh (duy nhất, ví dụ `HC` + ngày + 6 ký tự ngẫu nhiên).
- `saveOrderItems(int $orderId, array $items): void`. **Phục vụ** Seq04. Mỗi phần tử gồm `product_variant_id`, `product_name_snapshot`, `size_snapshot`, `unit_price_snapshot`, `quantity`, `subtotal`. Tạo qua `OrderItem::create`.
- `findById(int $id): ?Order`. **Phục vụ** chi tiết đơn, hủy đơn (Seq05). `Order::with(['items.variant','user'])->find($id)`.
- `updateStatus(int $id, OrderStatus $status): Order`. Gán `order_status` rồi `save()` (để `OrderObserver` chạy). Không kiểm tra luồng ở đây.
- `updatePaymentStatus(int $id, PaymentStatus $status): Order`. Dùng cho Admin xác nhận đã nhận tiền.
- `hasPurchased(int $userId, int $productId): bool`. **Phục vụ** kiểm tra điều kiện đánh giá (Seq07, BR3 UC07). Tồn tại đơn `user_id = ?`, `order_status = completed`, có dòng `order_items` mà `variant.product_id = ?`.
- `list(?int $userId, array $filters = []): LengthAwarePaginator`. **Phục vụ** "Đơn hàng của tôi" (có `$userId`) và Admin danh sách đơn (`null`). Lọc `status`, `keyword` (mã đơn, tên người nhận). `with('items')`, `latest()`, `paginate(10)` (khách) / `paginate(15)` (admin).
- `sumRevenue(): int`. **Phục vụ** Dashboard. `where('order_status','completed')->sum('total_amount')`.
- `countOrder(): int`. Tổng số đơn mọi trạng thái.
- `countByStatus(): array` (thêm mới). `groupBy('order_status')` với 4 trạng thái, thiếu thì 0.
- `getRecent(int $limit = 5): Collection` (thêm mới). Đơn mới nhất kèm tên khách.

## ReviewRepository (bảng reviews)
- `save(array $data): Review`. **Phục vụ** Seq07. `Review::create($data)` (status `pending`).
- `listByProduct(int $productId, ?int $rating = null, int $perPage = 5): LengthAwarePaginator`. **Phục vụ** khối đánh giá ở trang chi tiết. `Review::approved()->where('product_id', ...)`, nếu có `$rating` thì `where('rating', $rating)`, `with('user:id,full_name')`, `latest('created_at')`, `paginate($perPage)`.
- `list(?ReviewStatus $status = null, int $perPage = 15): LengthAwarePaginator` (thêm mới). Admin: `with(['product:id,name','user:id,full_name'])`, lọc theo trạng thái, mới nhất trước.
- `updateStatus(int $id, ReviewStatus $status): Review`. Đổi `status` qua Model để `ReviewObserver` tính lại sao.

## AiApiClient (Google Gemini) - `app/Services/Clients/AiApiClient.php`
- Cấu hình: `config('services.gemini.key')`, `config('services.gemini.model')` (từ `.env`: `GEMINI_API_KEY`, `GEMINI_MODEL`). Thiếu khóa thì ném `AiServiceException`. Gọi HTTP bằng `Http::timeout(15)` (tối đa 1 lần thử lại); không ghi khóa vào log hoặc thông điệp lỗi. Kiểm tra tài liệu Gemini API hiện hành về endpoint `generateContent`, cách truyền khóa (header `x-goog-api-key`) và tham số `generationConfig.responseMimeType = "application/json"`.
- `generateText(string $prompt): string`. **Phục vụ** viết lời tư vấn cho chế độ hỏi size ở trang chi tiết (ý tưởng 12.2). Gửi một lời nhắc, trả văn bản. Lỗi mạng, quá thời gian, phản hồi không hợp lệ thì `AiServiceException`.
- `generateProductSuggestionJson(string $need, array $candidates): array`. **Phục vụ** chatbot chế độ tư vấn (Seq02). `$candidates` mỗi phần tử: `id`, `name`, `price`, `description` (cắt tối đa khoảng 200 ký tự). Lời nhắc bắt buộc nêu: chỉ được chọn 2 đến 3 sản phẩm trong danh sách này, trả đúng JSON `{"product_ids":[...],"advice":"1-2 câu tư vấn ngắn, tiếng Việt"}`, không bịa sản phẩm hay size. Đọc phản hồi, parse JSON, kiểm tra `product_ids` là mảng số nguyên và `advice` là chuỗi; sai định dạng thì `AiServiceException`. Trả `['product_ids' => [...], 'advice' => '...']`. (Việc kiểm tra id có thuộc danh sách ứng viên làm ở `AiService`.)

## VietQrClient - `app/Services/Clients/VietQrClient.php`
- Cấu hình: `config('services.vietqr')` gồm `bank_id`, `account_no`, `account_name`, `template` (`VIETQR_*` trong `.env`). Chế độ demo.
- `generateQrUrl(int $amount, string $orderCode): string`. **Phục vụ** mã QR chuyển khoản ở trang thanh toán (UC06, BR2). Không cần gọi HTTP: ghép URL Quick Link `https://img.vietqr.io/image/{bank_id}-{account_no}-{template}.png?amount={amount}&addInfo={orderCode}&accountName={account_name}` (mã hóa tham số bằng `rawurlencode`/`http_build_query`); trình duyệt tải ảnh trực tiếp từ VietQR. `addInfo` là mã đơn (chỉ chữ và số) để đối soát. Thiếu cấu hình hoặc `amount <= 0` thì ném `PaymentException`.
