---
name: huce-store-admin
description: "Đặc tả khu vực quản trị /admin của Huce Store: đăng nhập admin, dashboard thống kê, quản lý sản phẩm và tồn kho, danh mục, nhóm bảng size, đơn hàng, đánh giá, người dùng (UC09, UC10); gồm route, trang Blade, trường form, quy tắc, và hàm Controller/Service tương ứng. Dùng khi viết hoặc sửa bất kỳ trang hay route nào trong /admin."
---

# Khu vực quản trị `/admin`

## 1. Nguyên tắc chung
- **Dùng chung Controller và Service với phía khách**, không có Controller Admin riêng. Phân quyền bằng middleware: nhóm route `/admin/*` (file `routes/admin.php`, nạp từ `web.php`) có `auth`, `not.locked`, `role:admin`; tên route bắt đầu bằng `admin.` (ví dụ `route('admin.products.index')`). Customer vào `/admin/*` nhận 403; chưa đăng nhập thì chuyển `/admin/login`.
- **Không dùng modal/pop-up**: mỗi form là một trang riêng (Thêm, Sửa). Xóa/khóa/hủy dùng hộp xác nhận của trình duyệt (`confirm`) trên form `DELETE/PATCH/POST`.
- Layout `layouts.admin` (sidebar: Dashboard, Sản phẩm, Danh mục, Bảng size, Đơn hàng, Đánh giá, Người dùng; thanh trên: tên Admin + Đăng xuất; thông báo flash). Trang đăng nhập dùng `layouts.admin-guest`. Lỗi validate hiện bằng `admin/partials/_form-errors`.
- CSS riêng `public/css/admin.css`; JS `public/js/admin.js` (nhân bản dòng size, xem trước ảnh, xem trước bảng size, xác nhận).
- Danh sách phân trang 15 dòng/trang, giữ bộ lọc trên query string.

## 2. Đăng nhập Admin
- `GET /admin/login` (`AuthController::showAdminLogin`, middleware `guest`) -> `admin.auth.login`. `POST /admin/login` (`AuthController::adminLogin`, throttle 10/phút) -> `AuthService::adminLogin`: chỉ `role = admin` và không bị khóa. Tài khoản Customer bị từ chối với thông báo chung "Thông tin đăng nhập không hợp lệ". Thành công về `admin.dashboard`. Đăng xuất (`POST /logout`) từ Admin về `admin.login`.

## 3. Dashboard (`GET /admin/dashboard`, `DashboardController::index` -> `admin.dashboard`)
Dữ liệu từ `StatisticsService`, chia partial trong `admin/dashboard/partials`:
- `_stat-cards`: Doanh thu (tổng `total_amount` đơn `completed`), Tổng đơn hàng, Đơn chờ xử lý, Sản phẩm sắp hết.
- `_orders-by-status`: số đơn theo 4 trạng thái (biểu đồ cột hoặc tròn; thư viện Chart.js từ CDN hoặc CSS thuần).
- `_best-sellers`: bảng sản phẩm bán chạy (`sold_count`).
- `_recent-orders`: đơn mới nhất, mỗi dòng liên kết tới chi tiết đơn.
Sản phẩm sắp hết: tổng tồn kho nhỏ hơn hoặc bằng ngưỡng (mặc định 5).

## 4. Quản lý sản phẩm và tồn kho (UC09)
| Trang | Route | Hàm |
|---|---|---|
| Danh sách | `GET /admin/products` (`admin.products.index`) | `ProductController::list` (scope admin) |
| Thêm | `GET /admin/products/create` -> `POST /admin/products` | `showCreateForm` -> `create` |
| Sửa | `GET /admin/products/{id}/edit` -> `PUT /admin/products/{id}` | `showEditForm` -> `update` |
| Tồn kho | `GET /admin/products/{id}/stock` -> `PATCH /admin/products/{id}/stock` | `showStock` -> `updateStock` |
| Xóa | `DELETE /admin/products/{id}` | `close` |
- **Danh sách:** cột ảnh, tên, SKU, danh mục, giá (gạch giá gốc nếu có giảm), tổng tồn, trạng thái hiển thị; lọc theo tên/SKU, danh mục, đang hiển thị/đã ẩn; nút Sửa, Tồn kho, Xóa. Thấy cả sản phẩm `is_active = false`; sản phẩm đã xóa mềm không hiện.
- **Form Thêm/Sửa** (`admin/products/partials/_form`, dùng chung): danh mục (select; chọn danh mục giày thì hiện ô Giới tính bắt buộc, phụ kiện thì ẩn), SKU (duy nhất), tên, mô tả (**nên viết có từ khóa mục đích sử dụng** như chạy bộ, đi học để chatbot chọn đúng), giá gốc, giá giảm (để trống = không giảm, phải nhỏ hơn giá gốc), công tắc "Đang hiển thị" (`is_active`), công tắc "Có size": tắt thì chỉ có 1 biến thể `Mặc định`; bật thì bảng các dòng size (`_variant-row`: size, mã biến thể tự sinh nếu trống, tồn kho; JS nhân bản từ `<template>`, thêm/xóa dòng), tải ảnh (`_image-uploader`: tối đa 5 ảnh jpg/png/webp, xem trước, ảnh đầu là ảnh chính, xóa ảnh cũ khi sửa). Bắt buộc ít nhất 1 biến thể.
- **Trang tồn kho:** bảng mỗi dòng một size với ô số lượng (>= 0), nút Lưu. Tồn về 0 thì ô size ngoài website tự mờ.
- **Xóa:** xóa mềm có xác nhận ("Sản phẩm sẽ bị ẩn khỏi mọi danh sách"). Khác với công tắc ẩn/hiện. Đơn cũ không bị ảnh hưởng nhờ snapshot.
- Lỗi lưu: `TransactionFailedException` thì quay lại form giữ dữ liệu đã nhập, thông báo "Lỗi cập nhật sản phẩm".

## 5. Quản lý danh mục (`CategoryController`, `CategoryService`)
Trang: `GET /admin/categories` (danh sách: tên, slug, nhóm, bảng size dùng, số sản phẩm), `GET /admin/categories/create` -> `POST /admin/categories`, `GET /admin/categories/{id}/edit` -> `PUT /admin/categories/{id}`, `DELETE /admin/categories/{id}`.
Form `admin/categories/partials/_form`: tên, slug (tự sinh từ tên, duy nhất), nhóm (Giày hoặc Phụ kiện), nhóm bảng size (select hoặc "Không cần bảng size": dây giày, vệ sinh giày). **Không cho xóa danh mục còn sản phẩm** (kể cả sản phẩm đã xóa mềm), hiện thông báo thay vì lỗi 500.

## 6. Quản lý nhóm bảng size (`CategoryController`, tham số `{key}` là chuỗi)
Trang: `GET /admin/size-charts` (chart_key, tên, đơn vị, số dòng, số danh mục đang dùng), `GET /admin/size-charts/create` -> `POST /admin/size-charts`, `GET /admin/size-charts/{key}/edit` -> `PUT /admin/size-charts/{key}`, `DELETE /admin/size-charts/{key}`.
Form `admin/size-charts/partials/_form`: `chart_key` (chữ thường, số, gạch dưới, duy nhất; **chỉ nhập khi tạo, không đổi sau khi tạo**), tên bảng, tên cột 1 (`size_column_label`), tên cột 2 (`reference_column_label`), đơn vị (cm hoặc để trống), và bảng các dòng: `size_label`, `reference_min`, `reference_max`, `reference_value` (tùy chọn; trống thì hệ thống tự sinh từ min - max + đơn vị), thứ tự; thêm/xóa dòng bằng JS. Có **xem trước** theo dữ liệu đang nhập, dùng cùng markup `partials/size-chart-table` như pop-up ngoài website. Lưu = cập nhật nhóm và **thay toàn bộ các dòng** trong một transaction. Kiểm tra: `max >= min` mỗi dòng; các khoảng trong nhóm không chồng nhau. Sau khi lưu hoặc xóa phải xóa cache `size_chart.{key}`. **Không cho xóa nhóm còn danh mục đang dùng.** Số liệu bảng ảnh hưởng trực tiếp chatbot (tra size) nên cần cẩn thận.

## 7. Quản lý đơn hàng (UC10)
| Trang | Route | Hàm |
|---|---|---|
| Danh sách | `GET /admin/orders` | `OrderController::list` |
| Chi tiết | `GET /admin/orders/{id}` | `getById` |
| Đổi trạng thái | `PATCH /admin/orders/{id}/status` | `updateStatus` |
| Hủy đơn | `POST /admin/orders/{id}/cancel` | `cancel` |
| Xác nhận đã nhận tiền | `PATCH /admin/orders/{id}/payment` | `PaymentController::confirmPayment` |
- **Danh sách:** mã đơn, khách, ngày đặt, tổng, phương thức và trạng thái thanh toán, trạng thái đơn (`<x-admin.status-badge>`); lọc theo trạng thái, tìm theo mã đơn.
- **Chi tiết:** thông tin người nhận (snapshot), ghi chú, bảng sản phẩm (từ `order_items` snapshot: tên, size, đơn giá, số lượng, thành tiền), tổng tiền, các nút theo trạng thái hiện tại: `pending` -> "Chuyển sang Đang giao" và "Hủy đơn"; `shipping` -> "Đánh dấu Đã hoàn thành" và "Hủy đơn"; `completed`/`cancelled` không còn nút đổi. Nút "Xác nhận đã nhận tiền" chỉ hiện với đơn chuyển khoản chưa thanh toán và chưa hủy.
- **Quy tắc:** luồng trạng thái ở `OrderStatus::canTransitionTo`; hủy đơn hoàn kho từng size (BR2 UC10); chuyển sang `completed` thì `OrderObserver` tăng `sold_count`. Hủy có hộp xác nhận.

## 8. Quản lý đánh giá (UC10)
- `GET /admin/reviews` (`ReviewController::list`): mặc định lọc **chờ duyệt**, lọc thêm theo trạng thái và số sao; cột sản phẩm, người viết, sao, nội dung, ngày, trạng thái; nút "Duyệt" (`approved`) và "Từ chối" (`rejected`) qua `PATCH /admin/reviews/{id}/status`. Có thể đổi lại trạng thái. "Xóa" nghĩa là từ chối (không xóa cứng). `ReviewObserver` tính lại sao trung bình và số đánh giá chỉ từ review đã duyệt (BR3).

## 9. Quản lý người dùng
- `GET /admin/users` (`UserController::list`): tên, email, SĐT, vai trò, trạng thái khóa, ngày tạo; tìm theo tên hoặc email. Nút Khóa / Mở khóa qua `PATCH /admin/users/{id}/lock|unlock`. Không cho khóa chính mình (nên không khóa tài khoản Admin). Tài khoản bị khóa không đăng nhập được, và nếu đang đăng nhập sẽ bị đăng xuất ở request kế tiếp. Admin không sửa email người dùng.
