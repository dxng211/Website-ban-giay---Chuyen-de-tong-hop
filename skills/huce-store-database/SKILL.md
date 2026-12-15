---
name: huce-store-database
description: Tham chiếu cơ sở dữ liệu của dự án Huce Store gồm 13 bảng, cột, kiểu dữ liệu, khóa ngoại, Enum, quan hệ Eloquent, cờ timestamps của từng Model, scope, accessor, quy tắc nghiệp vụ ánh xạ vào cột và dữ liệu seeder. Dùng khi viết Model, migration, truy vấn Repository, seeder, hoặc khi cần biết một cột có nghĩa là gì.
---

# CSDL Huce Store (MySQL, 13 bảng)

Nguồn: `database_schema.md` + migration trong `database/migrations`. Quy ước chung: khóa chính `id` BIGINT tự tăng (trừ `size_chart_groups`), tiền `DECIMAL(12,0)` (cast `integer` trong Model), cột số lượng dùng `unsigned`.

## 1. Enum (`App\Enums`, backed `string`, mỗi enum có `label()` tiếng Việt)
| Enum | Case => giá trị DB |
|---|---|
| `Role` | Customer=customer, Admin=admin (có `isAdmin()`) |
| `PaymentStatus` | Unpaid=unpaid, Paid=paid |
| `PaymentMethod` | Cod=cod, BankTransfer=bank_transfer |
| `OrderStatus` | Pending=pending, Shipping=shipping, Completed=completed, Cancelled=cancelled (có `allowedTransitions()`, `canTransitionTo()`) |
| `ReviewStatus` | Pending=pending, Approved=approved, Rejected=rejected |
| `Gender` | Male=male, Female=female, Unisex=unisex |
| `CategoryGroupType` | Shoe=shoe, Accessory=accessory |
Cột `enum` trong MySQL dùng chuỗi viết cứng; đổi giá trị Enum thì phải tạo migration mới.

## 2. Các bảng

### users (Model `User`, timestamps đủ)
`full_name`(150), `email`(150, unique), `password`(255, cast `hashed`), `phone`(20, null), `default_address`(255, null), `role`(enum, default customer), `is_locked`(bool, default false), `remember_token`, timestamps.
- Email không cho sửa sau khi tạo (kiểm tra ở tầng ứng dụng). `is_locked = true` thì chặn đăng nhập và mọi request cần đăng nhập.
- Quan hệ: `cart` (hasOne), `orders`, `reviews`, `chatbotLogs` (hasMany). Có `isAdmin()`.
- Có thêm bảng `sessions` của framework (khi `SESSION_DRIVER=database`), không tính vào 13 bảng.

### size_chart_groups (Model `SizeChartGroup`, `$timestamps=false`, PK chuỗi)
`chart_key`(30, **khóa chính chuỗi**, ví dụ `shoe_vn`, `sock_vn`), `chart_name`(100), `size_column_label`(50, tên cột 1), `reference_column_label`(50, tên cột 2, quyết định ý nghĩa cột quy đổi), `unit`(20, null: "cm" hoặc để trống).
- Model: `$primaryKey='chart_key'`, `$incrementing=false`, `$keyType='string'`. Quan hệ `sizeCharts()` (hasMany, xếp `sort_order`), `categories()`.

### size_charts (Model `SizeChart`, `$timestamps=false`)
`chart_key`(FK -> size_chart_groups.chart_key, cascade), `size_label`(20, **không unique**), `reference_value`(30, null, chỉ để hiển thị), `reference_min`/`reference_max` (`DECIMAL(5,2)`, bắt buộc, dùng để tính), `sort_order`.
- Tra size: `SizeChart::where('chart_key','shoe_vn')->coveringValue($cm)->first()` (scope `coveringValue` = `reference_min <= v AND reference_max >= v`).
- `reference_value` trống thì accessor `display_value` tự sinh: min = max -> một số + unit (`"43"`, `"25 cm"`); min != max -> `"24.0 - 24.5 cm"`. Điền tay chỉ khi cần chuỗi đặc biệt (`"Trên 45cm"`).
- Quy ước nhập: các khoảng trong cùng một nhóm KHÔNG chồng nhau; số đo nhập vào làm tròn 1 chữ số thập phân.
- Nên cache cả hai bảng (`Cache::remember`), xóa cache khi Admin cập nhật.

### categories (Model `Category`, `$timestamps=false`)
`name`(100), `group_type`(enum shoe/accessory, cast `CategoryGroupType`), `slug`(120, unique), `size_chart_key`(FK -> size_chart_groups.chart_key, **null**, `nullOnDelete`).
- `size_chart_key` NULL = danh mục không có bảng size (dây giày, chai vệ sinh): ẩn nút "Hướng dẫn chọn size", chatbot bỏ qua tra size.
- Quan hệ: `products`, `sizeChartGroup` (belongsTo theo `size_chart_key`). Scope `ofGroup(CategoryGroupType)`.
- Dữ liệu mẫu: Giày(shoe, shoe_vn), Tất(sock_vn), Lót giày(shoe_vn), Vệ sinh giày(null), Dây giày(null).

### products (Model `Product`, `SoftDeletes`, timestamps đủ)
`category_id`(FK restrict), `sku`(50, unique), `name`(200), `description`(text, null), `gender`(enum null, chỉ giày), `base_price`, `sale_price`(null = không giảm), `sold_count`, `rating_avg`(2,1), `review_count`, `is_active`(bool default true), `deleted_at`.
- `$fillable`: category_id, sku, name, description, gender, base_price, sale_price, is_active. **Không** gồm sold_count, rating_avg, review_count.
- Accessor: `final_price` (= sale_price ?? base_price), `discount_percent` (% giảm tính động, 0 nếu không giảm), `total_stock` (tổng stock_quantity các biến thể, không lưu cột).
- Scope: `active()`, `onSale()`, `inGroup(CategoryGroupType)`, `hasSizeInStock(string $size)`.
- Quan hệ: `category`, `images` (xếp sort_order), `variants`, `reviews`, `approvedReviews`.
- `sold_count`: cộng khi đơn chuyển sang `completed` (OrderObserver); dùng sắp "bán chạy". `created_at` dùng sắp "mới nhất". `rating_avg`/`review_count` chỉ tính review `approved` (ReviewObserver).
- `is_active=false` là ẩn tạm; `deleted_at` là xóa mềm (sản phẩm đã có đơn không xóa cứng).

### product_images (Model `ProductImage`, `$timestamps=false`)
`product_id`(cascade), `image_url`(255), `sort_order`(0 = ảnh khung lớn mặc định). Accessor `url`: giữ nguyên nếu bắt đầu bằng `http`, ngược lại `asset('storage/'.$image_url)` (cần `php artisan storage:link`; ảnh upload lưu `storage/app/public/products`).

### product_variants (Model `ProductVariant`, timestamps đủ)
`product_id`(cascade), `size`(20), `variant_sku`(60, unique), `stock_quantity`(unsigned, default 0). Unique `(product_id, size)`.
- `size` linh hoạt: số size giày, S/M/L, độ dài dây (`90cm`). Sản phẩm không có size -> đúng 1 dòng `size='Mặc định'`.
- `stock_quantity` là cột cốt lõi: ô size mờ khi = 0; chặn mua vượt tồn; trừ khi đặt hàng; hoàn khi hủy.
- Accessor `in_stock`. Quan hệ `product`, `cartItems`, `orderItems`.

### carts (Model `Cart`, timestamps đủ)
`user_id`(FK null, cascade, **unique**), `session_token`(100, null, unique). `user_id` NULL = giỏ của Guest (nhận diện bằng Cookie `cart_token`). Quan hệ `user`, `items`.

### cart_items (Model `CartItem`, chỉ `created_at`: `const UPDATED_AT = null`)
`cart_id`(cascade), `product_variant_id`(cascade), `quantity`(unsigned). Unique `(cart_id, product_variant_id)`. Giỏ lưu theo **biến thể** (size cụ thể). Quan hệ `cart`, `variant`; accessor `subtotal` (= final_price của sản phẩm × quantity; nhớ eager load `variant.product`).

### orders (Model `Order`, timestamps đủ, gắn `OrderObserver`)
`order_code`(30, unique), `user_id`(FK restrict, luôn có vì thanh toán bắt buộc đăng nhập), `recipient_name`, `recipient_phone`, `shipping_address` (snapshot thông tin giao hàng), `payment_method`, `payment_status`(default unpaid), `order_status`(default pending), `total_amount` (= tổng subtotal các dòng), `note`(null). Index `order_status`.
- Cast ba cột enum. Quan hệ `user`, `items`, `reviews`. Hàm `canBeCancelledByCustomer()` (chỉ `pending`).

### order_items (Model `OrderItem`, `$timestamps=false`)
`order_id`(restrict), `product_variant_id`(restrict, để biết biến thể nào cần hoàn kho), `product_name_snapshot`(200), `size_snapshot`(20), `unit_price_snapshot`, `quantity`, `subtotal` (= unit_price_snapshot × quantity). **Snapshot bắt buộc**: sản phẩm có thể bị xóa mềm hoặc đổi giá, đơn cũ phải hiển thị đúng lịch sử.

### reviews (Model `Review`, chỉ `created_at`, gắn `ReviewObserver`)
`product_id`(restrict), `user_id`(restrict), `order_id`(null), `rating`(1-5), `comment`(text, null), `status`(default pending), `created_at`. Index `(product_id, status)`. Scope `approved()`. Mặc định sắp mới nhất, 5 đánh giá mỗi lần tải.

### chatbot_logs (Model `ChatbotLog`, chỉ `created_at`)
`user_id`(FK null, nullOnDelete), `session_token`(100), `need_type`(50), `foot_length_cm`(4,1), `price_min`/`price_max`(12,0), `suggested_product_ids`(JSON, cast `array`), `ai_reply`(text, null), `created_at`.
- **Chỉ ghi khi người dùng đã đăng nhập và ở chế độ tư vấn** (chế độ hỏi size ở trang chi tiết không ghi). Vì vậy `user_id` luôn có giá trị khi ghi, `session_token` cho phép NULL.
- Lưu ý đồng bộ: migration hiện tại để `need_type`, `price_min`, `price_max`, `suggested_product_ids` cho phép NULL và `session_token` bắt buộc. Quyết định cuối: `session_token` NULL; `need_type` và `suggested_product_ids` nên bắt buộc; `price_min/max` bắt buộc nếu ô giá trên form bắt buộc. Cần tạo migration mới nếu đã push.

## 3. Cờ timestamps trong Model (quên khai báo sẽ lỗi khi lưu)
| Model | Khai báo |
|---|---|
| SizeChartGroup, SizeChart, Category, ProductImage, OrderItem | `public $timestamps = false;` |
| CartItem, Review, ChatbotLog | `const UPDATED_AT = null;` |
| Product | `use SoftDeletes;` |

## 4. Quy tắc nghiệp vụ ánh xạ vào dữ liệu
| Quy tắc | Cách thể hiện |
|---|---|
| Trang sản phẩm chỉ giày, trang phụ kiện chỉ phụ kiện | `categories.group_type` (scope `inGroup`) |
| Lọc size chỉ ra mẫu còn size đó | `product_variants.size = ? AND stock_quantity > 0` (scope `hasSizeInStock`) |
| Không mua vượt tồn | Kiểm tra `quantity <= stock_quantity` trước khi ghi `cart_items`/`order_items` |
| Trừ kho khi đặt, hoàn kho khi hủy | `DB::transaction`, theo từng `order_items.product_variant_id` |
| Chỉ người đã mua mới đánh giá | Tồn tại đơn của user, `order_status = completed`, chứa sản phẩm đó |
| Review không `approved` không tính sao | `AVG(rating)` chỉ lấy `status = approved` |
| Không xóa cứng sản phẩm đã có đơn | `products.deleted_at` |
| Khóa tài khoản | `users.is_locked`; Service chặn login; middleware `not.locked` chặn request |
| Luồng trạng thái đơn | `OrderStatus::canTransitionTo()` trước khi cập nhật |
| Giỏ Guest và Customer dùng chung bảng | `carts.user_id` NULL hoặc có giá trị |

## 5. Khóa ngoại và chỉ mục
- `restrict`: `order_items` (order, variant), `reviews`, `orders.user_id`, `products.category_id`. `cascade`: `product_images`, `product_variants`, `cart_items`, `carts.user_id`, `size_charts.chart_key`. `nullOnDelete`: `categories.size_chart_key`, `chatbot_logs.user_id`.
- Chỉ mục: `products.sold_count`, `orders.order_status`, `reviews(product_id,status)`, `size_charts(chart_key,reference_min,reference_max)`, unique `product_variants(product_id,size)`, `cart_items(cart_id,product_variant_id)`.

## 6. Dữ liệu mẫu (seeder, chạy `php artisan migrate --seed`)
- Tài khoản: `admin@hucestore.com` / `Admin@123`; `khach1@example.com`, `khach2@example.com` / `Customer@123`; `khoa@example.com` (bị khóa).
- Bảng size `shoe_vn`: size 36 đến 44, mỗi size rộng 0,5 cm, cách nhau 0,6 cm (ví dụ 40 = 24.6-25.1; 24.8 cm ra size 40). `sock_vn`: S 36-38, M 39-41, L 42-44. Số liệu minh họa, thay bằng số thật khi có.
- 7 giày + 5 phụ kiện, có sản phẩm giảm giá, size hết hàng (Samba size 41, tất cổ thấp size L), size `Mặc định`, dây giày nhiều độ dài. Ảnh dùng `placehold.co`.
- 13 đánh giá (Samba có 7 đã duyệt, thêm 1 chờ duyệt, 1 bị từ chối).
- Seeder dùng `updateOrCreate` nên chạy lại không trùng; tạo User qua Eloquent để cast `hashed` hoạt động.
