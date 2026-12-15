---
name: huce-store-overview
description: Tổng quan và quy tắc bắt buộc của dự án Huce Store (website bán giày và phụ kiện, Laravel 11 monolith, MySQL, chatbot Gemini, VietQR). Đọc ĐẦU TIÊN trước mọi tác vụ viết code, sửa code hoặc review trong dự án này. Chứa kiến trúc 3 tầng, quy tắc phụ thuộc giữa các lớp, các quyết định thiết kế đã chốt và thứ tự ưu tiên khi các tài liệu mâu thuẫn.
---

# Huce Store: tổng quan dự án

Website bán giày và phụ kiện (đồ án Chuyên đề tổng hợp). Khách hàng xem và mua hàng, Admin quản trị. Tên cửa hàng: Huce Store. Ngôn ngữ giao diện, thông báo lỗi, ghi chú: **tiếng Việt**.

## 1. Công nghệ và lệnh thường dùng
- Laravel 11 (PHP 8.2+), MySQL, Blade + TailwindCSS/CSS thuần, JS thuần (fetch/AJAX), Vite (nếu có).
- Dịch vụ ngoài: Google Gemini API (chatbot), VietQR Quick Link (mã QR chuyển khoản, chế độ demo). Khóa nằm trong `.env`, đọc qua `config('services.gemini')`, `config('services.vietqr')`. Không bao giờ ghi khóa thật vào code hoặc commit.
- Cài đặt: `composer install`, `cp .env.example .env`, `php artisan key:generate`, `php artisan migrate --seed`, `php artisan storage:link`.
- Reset dữ liệu: `php artisan migrate:fresh --seed`. Xem route: `php artisan route:list`. Chạy test: `php artisan test`.

## 2. Ba loại người dùng
| Vai trò | Có bản ghi `users`? | Được làm gì |
|---|---|---|
| Guest (chưa đăng nhập) | Không | Xem mọi trang công khai, dùng giỏ hàng, dùng chatbot (không có lịch sử), xem đánh giá. Bấm Thanh toán hoặc Gửi đánh giá thì bị yêu cầu đăng nhập |
| Customer (`role = customer`) | Có | Mọi thứ của Guest + thanh toán, xem/hủy đơn của mình, sửa hồ sơ, gửi đánh giá (nếu đã mua), xem lịch sử chatbot |
| Admin (`role = admin`) | Có | Khu vực `/admin/*`: sản phẩm, tồn kho, danh mục, bảng size, đơn hàng, đánh giá, người dùng, thống kê |

Phân biệt hai khái niệm: **đã đăng nhập hay chưa** (quyết định trang `/account` hiện form hay hồ sơ) khác với **vai trò** (quyết định vào được `/admin/*` hay không).

## 3. Kiến trúc 3 tầng (bắt buộc tuân thủ)
```
Route -> Middleware -> Controller -> Service -> Repository -> Model (Eloquent) -> MySQL
                                        \-> Client (Gemini, VietQR)
```
- **Controller** (`app/Http/Controllers`): nhận request, kiểm tra đầu vào bằng FormRequest, gọi **một** Service, chọn View hoặc JSON/redirect. KHÔNG chứa nghiệp vụ, KHÔNG truy vấn DB.
- **Service** (`app/Services`): toàn bộ quy tắc nghiệp vụ, mở `DB::transaction`, ném Exception nghiệp vụ. KHÔNG biết gì về View, session, redirect, HTTP response.
- **Repository** (`app/Repositories`): nơi duy nhất viết truy vấn phức tạp. KHÔNG chứa quy tắc nghiệp vụ. Cập nhật dữ liệu qua Model Eloquent (không dùng `DB::table`) để Observer chạy.
- **Model** (`app/Models`): ánh xạ bảng, quan hệ, cast, scope, accessor.
- **Client** (`app/Services/Clients`): gọi dịch vụ ngoài (HTTP), xử lý khóa, timeout, lỗi mạng. Không chứa nghiệp vụ.

### Bảng phụ thuộc cho phép (mũi tên trong Class Diagram)
| Lớp | Được gọi |
|---|---|
| Mỗi `XxxController` | Chỉ `XxxService` cùng tên (DashboardController gọi StatisticsService) |
| AuthService | Model User (trực tiếp), CartService |
| UserService | Model User (trực tiếp), OrderRepository |
| CategoryService | Model Category, SizeChartGroup, SizeChart (trực tiếp) |
| ProductService | ProductRepository, Model Category (trực tiếp, lấy danh mục cho menu lọc và form) |
| CartService | CartRepository, ProductRepository |
| OrderService | OrderRepository, ProductRepository, CartRepository, PaymentService |
| PaymentService | VietQrClient, OrderRepository |
| ReviewService | ReviewRepository, OrderRepository |
| AiService | AiApiClient, ProductRepository, Model SizeChart và ChatbotLog (trực tiếp) |
| StatisticsService | OrderRepository, ProductRepository |
| Repository | Chỉ Model của nhóm bảng mình |

Cấm: Controller gọi Repository hoặc Model; Repository gọi Service; Service gọi vòng tròn nhau (A gọi B và B gọi A). Bảng "đơn giản" (users, categories, size_chart_groups, size_charts, chatbot_logs) được Service gọi Model trực tiếp; nhóm bảng sản phẩm, giỏ hàng, đơn hàng, đánh giá phải đi qua Repository.

## 4. Quy ước code
- Namespace gốc `App\` (viết hoa chữ A). Enum trong `App\Enums`. Mỗi Service/Repository/Client nhận phụ thuộc qua constructor (`private readonly`), không `new` thủ công.
- **Không đổi tên lớp, tên hàm, chữ ký hàm** đã có trong khung (xem skill `huce-store-controllers`, `huce-store-services`, `huce-store-repositories-clients`). Hàm mới chỉ thêm khi thật sự cần, và ghi rõ "(thêm mới)".
- Tiền (VND) là **số nguyên**, không số thực. Hiển thị bằng `number_format($v, 0, ',', '.') . 'đ'`.
- Dùng Enum thay vì chuỗi: `OrderStatus::Pending`, `Role::Admin`; so sánh bằng `===` với case.
- Mật khẩu: Model `User` có cast `'password' => 'hashed'` nên chỉ gán mật khẩu thô, KHÔNG gọi `Hash::make` (tránh mã hóa hai lần). Kiểm tra mật khẩu cũ bằng `Hash::check`.
- Thao tác động đến tồn kho (đặt hàng, hủy đơn) luôn trong `DB::transaction`, trừ/hoàn kho bằng `increment`/`decrement` có điều kiện, khóa dòng khi cần (`lockForUpdate`).
- Cột cache `products.sold_count`, `rating_avg`, `review_count` KHÔNG nằm trong `$fillable`; Observer cập nhật. Dùng `increment()` hoặc `forceFill()`.
- Migration đã push thì KHÔNG sửa; cần đổi schema thì tạo migration mới.
- Kiểu trả lời lỗi cho AJAX: JSON `{"message": "...", "errors": {...}}` với mã 401 (chưa đăng nhập), 403 (không đủ quyền), 422 (dữ liệu sai hoặc vi phạm nghiệp vụ như hết hàng), 404, 429 (quá tần suất).
- Router: tham số `{id}` luôn là số (`Route::pattern('id','[0-9]+')`), `{key}` là `[a-z0-9_]+` (chart_key của bảng size).

## 5. Quyết định thiết kế đã chốt (ưu tiên cao nhất)
1. **Giỏ hàng Guest** lưu trong DB (`carts.user_id` NULL) và nhận diện bằng token trong Cookie tên `cart_token` (ghi vào `carts.session_token`). KHÔNG dùng session id của Laravel (bị đổi khi đăng nhập). Giữ khi tắt mở trình duyệt. Khi đăng nhập/đăng ký thì gộp giỏ (xem skill `huce-store-cart-checkout-orders`).
2. **Thanh toán bắt buộc đăng nhập.** Guest bấm "Thanh toán" thì bị chuyển về `/account`, đăng nhập xong quay lại `/checkout` (`redirect()->intended()`).
3. **Trạng thái đơn ban đầu** luôn `order_status = pending` + `payment_status = unpaid`, cho cả COD lẫn chuyển khoản. KHÔNG có trạng thái "Chờ thanh toán".
4. **Trừ kho ngay khi đặt hàng** (kể cả đơn chuyển khoản chưa trả tiền); hủy đơn thì hoàn kho.
5. **Khách chỉ hủy đơn `pending`.** Admin hủy được `pending` và `shipping`. Luồng trạng thái cho Admin: `pending -> shipping -> completed`, hoặc `pending/shipping -> cancelled`; không quay ngược từ `completed`/`cancelled` (`OrderStatus::canTransitionTo`).
6. **Form thanh toán gửi bằng AJAX.** COD: trả JSON chuyển về `/account` kèm thông báo. Chuyển khoản: trả JSON có `qrCodeUrl`, JS hiện mã QR ngay tại trang thanh toán; QR chỉ hiện một lần, không có route xem lại. Không có trang "đặt hàng thành công" riêng. Admin xác nhận đã nhận tiền thủ công.
7. **Chatbot:** code quy đổi size bằng bảng `size_charts` và lọc sản phẩm; Gemini chỉ chọn 2-3 mẫu trong danh sách đã lọc và viết lời tư vấn. Lịch sử chỉ ghi và hiện cho người đã đăng nhập, chỉ ở chế độ tư vấn (trang chủ, trang sản phẩm). Chi tiết: skill `huce-store-chatbot`.
8. **Đánh giá:** chỉ người đã mua sản phẩm (có đơn `completed` chứa sản phẩm) được gửi; lưu `pending`; Admin duyệt (`approved`) hoặc từ chối (`rejected`, "xóa" nghĩa là từ chối, không xóa cứng); chỉ `approved` hiển thị công khai và tính sao.
9. **Sản phẩm:** `is_active` là công tắc ẩn/hiện; nút Xóa là xóa mềm (`deleted_at`). Sản phẩm không có size dùng 1 biến thể `size = 'Mặc định'`.
10. **Admin dùng chung Controller/Service** với phía khách, phân quyền bằng middleware; đăng nhập Admin ở trang riêng `/admin/login`.
11. Doanh thu chỉ tính đơn `completed`.

## 6. Khi tài liệu mâu thuẫn, ưu tiên theo thứ tự
1. `ý_tưởng_trang_web_v4.txt` (mục 13 đến 23 là quyết định mới nhất, mục 0 đến 12 là mô tả giao diện) và các skill này.
2. `database_schema.md` (cấu trúc dữ liệu).
3. Báo cáo CDTH (UC, Sequence, Class). **Báo cáo có vài chỗ cũ, KHÔNG làm theo:**
| Báo cáo cũ ghi | Làm theo |
|---|---|
| UC06: trạng thái "Chờ thanh toán" cho đơn QR | `pending` + `unpaid` |
| UC06 và UC05 BR2: giỏ Guest lưu Session | DB + Cookie `cart_token` |
| UC06 bước 8: giao diện "Đặt hàng thành công kèm QR" | AJAX, QR hiện tại trang thanh toán; COD về `/account` |
| UC06 nhánh 7a: gợi ý chuyển COD khi lỗi QR | Đơn vẫn được tạo, báo không tạo được QR, hướng dẫn liên hệ cửa hàng |
| Seq02 ghi log cho mọi người | Chỉ ghi khi đã đăng nhập và ở chế độ tư vấn |
| Seq06/Seq04 vài tên hàm khác Class | Tên trong Class Diagram và skill này là chuẩn |

## 7. Cấu trúc thư mục (tình trạng hiện tại)
Có sẵn và đã có nội dung: `app/Enums` (7 enum), `app/Models` (13 model), `database/migrations` (13 bảng), `database/seeders`, `routes/web.php`, `routes/admin.php`, `bootstrap/app.php` (alias `role`, `not.locked`, chuyển hướng). Đã có khung hàm rỗng (`// TODO`): Controllers, Services, Repositories, Clients. Đã tạo file nhưng trống: Requests, Middleware (`EnsureUserHasRole`, `EnsureAccountNotLocked`), Observers (`OrderObserver`, `ReviewObserver`), Exceptions, tests. Chưa tạo: `resources/views` (làm theo skill `huce-store-frontend-blade`).

## 8. Quy trình làm việc cho AI
1. Đọc skill này, rồi skill của phần đang làm. Xác định hàm cần viết và đọc mục tương ứng.
2. Viết code vào đúng hàm trong khung, giữ nguyên tên và chữ ký.
3. Có quy tắc nghiệp vụ thì đặt ở Service; truy vấn thì đặt ở Repository; Controller chỉ điều phối.
4. Ném đúng Exception nghiệp vụ (xem skill services), Controller/handler biến thành phản hồi.
5. Tự kiểm tra: chạy `php artisan route:list` và `php artisan test`; thử với dữ liệu seeder (xem skill `huce-store-testing-seeding`).
6. Không tự thêm bảng, cột, thư viện lớn hay đổi kiến trúc. Gặp chỗ chưa rõ thì hỏi người dùng thay vì đoán.
7. Làm việc trên nhánh riêng (`feature/<module>`), không commit trực tiếp lên `main`, không commit `.env`.

## 9. Các skill khác
| Skill | Khi nào đọc |
|---|---|
| `huce-store-database` | Viết Model, migration, truy vấn, seeder; cần biết cột và ràng buộc |
| `huce-store-controllers` | Viết Controller, route, FormRequest, phản hồi |
| `huce-store-services` | Viết nghiệp vụ trong Service, Exception, Observer |
| `huce-store-repositories-clients` | Viết truy vấn Repository, Gemini/VietQR client |
| `huce-store-chatbot` | Mọi thứ liên quan chatbot AI |
| `huce-store-cart-checkout-orders` | Giỏ hàng, gộp giỏ, đặt hàng, QR, hủy đơn, đánh giá |
| `huce-store-frontend-blade` | Viết Blade, JS, nối giao diện HTML/CSS có sẵn |
| `huce-store-admin` | Mọi trang `/admin/*` |
| `huce-store-testing-seeding` | Viết test, dữ liệu mẫu, checklist nghiệm thu |
