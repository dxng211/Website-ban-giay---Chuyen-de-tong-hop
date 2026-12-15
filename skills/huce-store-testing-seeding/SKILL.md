---
name: huce-store-testing-seeding
description: "Hướng dẫn viết test, dữ liệu mẫu và checklist nghiệm thu cho Huce Store: danh sách 5 file test cần có và từng tình huống phải kiểm tra, cách dùng seeder, tài khoản và dữ liệu mẫu, kịch bản thử tay theo từng use case (UC01 đến UC10 và chatbot), và tiêu chí \"xong\" cho mỗi tác vụ. Dùng khi viết test, thử tính năng hoặc kiểm tra một tác vụ đã hoàn thành."
---

# Kiểm thử, dữ liệu mẫu, nghiệm thu

## 1. Chạy và cấu hình test
- `php artisan test` (hoặc `php artisan test --filter=TênTest`). Dùng `RefreshDatabase`. Test tạo dữ liệu bằng seeder hoặc factory (`php artisan make:factory` cho Product, ProductVariant, Order... khi cần; `UserFactory` mặc định dùng cột `name` cũ, phải sửa thành `full_name`, `role`, `is_locked`).
- CSDL test: SQLite in-memory (cấu hình `phpunit.xml`) cho nhanh, hoặc MySQL riêng `shoe_store_test` khi cần kiểm tra khóa dòng (`lockForUpdate` không có tác dụng trên SQLite).
- **Không gọi dịch vụ ngoài trong test:** mock `AiApiClient` và `VietQrClient` (`$this->mock(AiApiClient::class, ...)`).

## 2. Năm file test đã tạo và việc cần kiểm tra
| File | Loại | Các tình huống bắt buộc |
|---|---|---|
| `Unit/CartServiceTest` | Unit | Thêm vượt tồn bị `InsufficientException`; thêm cùng biến thể thì cộng dồn; `updateItem` không vượt tồn và >= 1; Guest và Customer có giỏ độc lập; `mergeCart`: tài khoản chưa có giỏ nhận giỏ Guest, tài khoản đã có giỏ cộng dồn và bị giới hạn bởi tồn, giỏ Guest bị xóa |
| `Unit/OrderServiceTest` | Unit | `checkout` đủ hàng: đơn `pending` + `unpaid`, `order_items` có snapshot đúng, kho giảm, giỏ rỗng, `total_amount` đúng; thiếu hàng: rollback toàn bộ (kho và đơn không đổi); `cancel`: khách hủy `pending` hoàn kho đúng, khách hủy `shipping` bị `OrderCantBeCancelledException`, Admin hủy `shipping` hoàn kho, hủy đơn người khác bị chặn; `updateStatus` sai luồng bị chặn, sang `completed` tăng `sold_count` đúng một lần |
| `Feature/CheckoutFlowTest` | Feature | Guest vào `/checkout` bị chuyển `/account`; đăng nhập xong quay lại `/checkout` và giỏ Guest đã gộp; `POST /checkout` COD trả JSON có `redirect`; chuyển khoản trả `qrCodeUrl` (mock VietQrClient); lỗi sinh QR: đơn vẫn tạo, `qrCodeUrl = null`; hết hàng trả 422 và không tạo đơn |
| `Feature/AdminAccessTest` | Feature | Guest vào `/admin/dashboard` bị chuyển `/admin/login`; Customer vào `/admin/*` nhận 403; Admin vào được; `/admin/login` từ chối tài khoản Customer; tài khoản `is_locked` bị đăng xuất và về `/account`; Admin đã đăng nhập vào `/admin/login` được đưa về dashboard |
| `Feature/ChatbotFlowTest` | Feature | Xem skill `huce-store-chatbot` mục 9: size 40 với chân 24.8 cm; ngoài bảng; không ứng viên thì không gọi AI; AI trả sai thì `AiServiceException`; Guest và chế độ size không ghi `chatbot_logs`; người đăng nhập chế độ tư vấn có ghi log |
Nên bổ sung test cho đánh giá (`ReviewServiceTest`: chưa mua bị chặn, mua rồi tạo `pending`, chỉ `approved` tính `rating_avg`) và cho `OrderStatus::canTransitionTo`.

## 3. Dữ liệu mẫu (`php artisan migrate --seed`, chạy lại an toàn nhờ `updateOrCreate`)
- Tài khoản: `admin@hucestore.com` / `Admin@123` (Admin); `khach1@example.com`, `khach2@example.com` / `Customer@123`; `khoa@example.com` / `Customer@123` (bị khóa). Chỉ dùng khi phát triển.
- Bảng size `shoe_vn` (36 đến 44, khoảng 0,5 cm cách nhau 0,6 cm) và `sock_vn` (S, M, L). 5 danh mục. 7 giày + 5 phụ kiện có đủ tình huống: giảm giá, size hết hàng (Adidas Samba size 41, tất cổ thấp size L), size `Mặc định`, dây giày 3 độ dài. 13 đánh giá (Samba có 7 đã duyệt, 1 chờ duyệt; Chuck 70 có 1 bị từ chối).
- Seeder đặt thẳng `sold_count`, `rating_avg`, `review_count` (không phụ thuộc Observer). Ảnh dùng `placehold.co`.
- Chỉ chạy một seeder: `php artisan db:seed --class=ProductSeeder`.
- Cần thêm dữ liệu thử đơn hàng: tạo qua luồng thật (đặt hàng bằng tài khoản khách) hoặc trong test; seeder hiện chưa tạo đơn.

## 4. Kịch bản thử tay theo use case
| UC | Kịch bản | Kết quả đúng |
|---|---|---|
| UC01 | Đăng ký email trùng; đăng nhập sai mật khẩu; đăng nhập tài khoản bị khóa | Có thông báo lỗi tương ứng; tài khoản mới là `customer`; mật khẩu trong DB bắt đầu bằng `$2y$` |
| UC02 | Sửa họ tên, SĐT, địa chỉ; đổi mật khẩu sai mật khẩu cũ | Lưu được; email không sửa được; mật khẩu cũ sai thì báo lỗi |
| UC03 | Trang giày: lọc size 41 (Samba phải biến mất), giá giảm dần, chỉ giảm giá, giới tính; trang phụ kiện: lọc theo loại | Đúng sản phẩm; mặc định bán chạy trước; rỗng thì có thông báo và nút xóa bộ lọc |
| UC04 | Mở chi tiết Samba; xem ô size 41; mở bảng size; mở chi tiết sản phẩm đã ẩn | Ô 41 mờ; pop-up hiện đúng bảng; sản phẩm ẩn trả 404 |
| UC05 | Guest thêm sản phẩm, đóng và mở lại trình duyệt; thêm vượt tồn; đăng nhập | Giỏ còn nguyên; vượt tồn bị chặn; giỏ được gộp vào tài khoản |
| UC06 | Guest bấm Thanh toán; đặt COD; đặt chuyển khoản; đặt khi một size vừa hết | Chuyển `/account` rồi quay lại `/checkout`; COD về `/account` kèm thông báo; chuyển khoản hiện QR tại trang; hết hàng báo lỗi, không tạo đơn |
| UC07 | Khách hủy đơn `pending`; thử hủy đơn `shipping`; gửi đánh giá khi chưa mua; gửi khi đã mua | Hoàn kho đúng; bị chặn kèm thông báo; 422 "Cần mua sản phẩm trước khi đánh giá"; tạo `pending` |
| UC08 | Xem skill `huce-store-chatbot` mục 9 | |
| UC09 | Thêm, sửa sản phẩm (có ảnh, nhiều size); cập nhật tồn kho; xóa | Hiển thị đúng ngoài website; tồn 0 thì ô size mờ; xóa mềm không ảnh hưởng đơn cũ |
| UC10 | Chuyển `pending -> shipping -> completed`; hủy đơn `shipping` (Admin); duyệt và từ chối đánh giá; khóa tài khoản | `sold_count` tăng một lần; hoàn kho; sao trung bình chỉ tính đã duyệt; tài khoản bị khóa không đăng nhập được |
| Dashboard | So sánh số liệu với dữ liệu thật | Doanh thu chỉ tính đơn `completed` |

## 5. Tiêu chí "xong" cho một tác vụ (AI tự kiểm tra trước khi báo hoàn thành)
1. Tên lớp, tên hàm, chữ ký khớp skill và khung; không thêm bảng hay cột ngoài schema.
2. Đúng tầng: Controller không có nghiệp vụ, Service không dùng `request()`, `session()`, `redirect()`.
3. Có validation (FormRequest) và thông báo tiếng Việt; lỗi nghiệp vụ ném đúng Exception.
4. `php artisan route:list` không lỗi; `php artisan test` xanh (bao gồm test mới cho hàm vừa viết).
5. Đã thử bằng dữ liệu seeder cho các kịch bản ở mục 4 liên quan đến tác vụ.
6. Không commit `.env`, khóa API hay mật khẩu thật; không sửa migration đã push; làm trên nhánh `feature/...`.
