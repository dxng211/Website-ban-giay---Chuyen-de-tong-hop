![CI Status](https://github.com/dxng211/Website-ban-giay---Chuyen-de-tong-hop/actions/workflows/ci.yml/badge.svg)
# Huce Store - Website bán giày

Đồ án Chuyên đề tổng hợp — Đại học Xây dựng Hà Nội (HUCE).  
Hệ thống thương mại điện tử bán giày xây dựng trên **Laravel** (kiến trúc 3 tầng Controller – Service – Repository/Model), cơ sở dữ liệu **MySQL/MariaDB**, giao diện **Blade + CSS/JavaScript**, tích hợp chatbot tư vấn chọn size bằng **Google Gemini API** và thanh toán chuyển khoản **VietQR**.

- **Link Demo trực tuyến:** *https://hucestore.onrender.com*
- **Thành viên thực hiện:** Nhóm 2 thành viên

## Yêu cầu môi trường
- PHP 8.2 trở lên, Composer
- MySQL 8.0 hoặc MariaDB 10.4+ (XAMPP, Laragon...)
- Node.js 18 trở lên (nếu biên dịch tài nguyên qua Vite)

## Hướng dẫn cài đặt & chạy cục bộ
```bash
git clone https://github.com/dxng211/Website-ban-giay---Chuyen-de-tong-hop.git
cd Website-ban-giay---Chuyen-de-tong-hop

composer install
cp .env.example .env          # Windows CMD: copy .env.example .env
php artisan key:generate

# Tạo sẵn CSDL rỗng tên "shoe_store" trong MySQL, sau đó cập nhật thông số DB_* trong .env
php artisan migrate --seed    # Khởi tạo bảng và dữ liệu mẫu
php artisan storage:link      # Tạo liên kết thư mục lưu trữ ảnh sản phẩm

php artisan serve             # Truy cập http://127.0.0.1:8000
```
Làm mới lại toàn bộ dữ liệu mẫu: `php artisan migrate:fresh --seed`.

## Chạy kiểm thử tự động (Unit & Feature Test)
Dự án sử dụng SQLite `:memory:` cấu hình sẵn trong `phpunit.xml` để chạy test độc lập, không ảnh hưởng dữ liệu thật:
```bash
php artisan test
```

## Tài khoản mẫu (Môi trường phát triển)
| Vai trò | Email | Mật khẩu |
| :--- | :--- | :--- |
| Admin | `admin@hucestore.com` | `Admin@123` |
| Khách hàng | `khach1@example.com` | `Customer@123` |
| Khách hàng | `khach2@example.com` | `Customer@123` |
| Tài khoản bị khóa (test luồng khóa) | `khoa@example.com` | `Customer@123` |

## Cấu hình dịch vụ ngoài
Bổ sung các khóa cấu hình vào file `.env` cá nhân (không commit lên Git):
- **Google Gemini AI:** `GEMINI_API_KEY`, `GEMINI_MODEL`
- **Thanh toán VietQR:** `VIETQR_BANK_ID`, `VIETQR_ACCOUNT_NO`, `VIETQR_ACCOUNT_NAME`, `VIETQR_TEMPLATE`

## Cấu trúc thư mục chính
```text
app/Http/Controllers   Tầng Controller (tiếp nhận request, điều hướng sang Service)
app/Services           Tầng Service (xử lý nghiệp vụ); Services/Clients: Gemini, VietQR
app/Repositories       Tầng Repository (truy vấn dữ liệu: Product, Cart, Order, Review)
app/Models, app/Enums  Eloquent Model và Enum phân quyền/trạng thái
routes/web.php         Định tuyến giao diện khách hàng
routes/admin.php       Định tuyến trang quản trị (/admin)
tests/Unit             Kiểm thử đơn vị cô lập tầng Service (Mockery)
tests/Feature          Kiểm thử tích hợp luồng HTTP, RBAC, Checkout và Chatbot
```

## Quy ước làm việc nhóm
- Không commit trực tiếp lên `main`; tách nhánh theo chức năng (`feature/...`) và tạo Pull Request trước khi merge.
- Cập nhật code mới nhất trước khi làm việc: `git pull origin main`.
- Mọi thay đổi cấu trúc bảng phải tạo file migration mới (`php artisan make:migration ...`), không sửa các migration đã đẩy lên `main`.
- Tuyệt đối không commit file `.env` và các thư mục `vendor/`, `node_modules/`.