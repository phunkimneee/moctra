# 🍵 Mộc Trà Thái Nguyên — Nền tảng Thương mại Điện tử

> Hệ thống e-commerce chuyên biệt dành cho trà đặc sản Thái Nguyên.  
> Xây dựng hoàn toàn bằng **Vanilla PHP 8.x** — không framework, không jQuery, tối ưu hiệu suất tối đa.

[![PHP](https://img.shields.io/badge/PHP-8.x-777BB4?style=flat-square&logo=php)](https://www.php.net/)
[![MySQL](https://img.shields.io/badge/MySQL-8.x-4479A1?style=flat-square&logo=mysql)](https://www.mysql.com/)
[![XAMPP](https://img.shields.io/badge/XAMPP-Apache-FB7A24?style=flat-square&logo=xampp)](https://www.apachefriends.org/)

---

## Mục lục

1. [Tổng quan](#1-tổng-quan)
2. [Công nghệ sử dụng](#2-công-nghệ-sử-dụng)
3. [Yêu cầu hệ thống](#3-yêu-cầu-hệ-thống)
4. [Cài đặt & Chạy dự án](#4-cài-đặt--chạy-dự-án)
5. [Cấu hình Database](#5-cấu-hình-database)
6. [Cấu hình Email — Quên mật khẩu (Brevo)](#6-cấu-hình-email--quên-mật-khẩu-brevo)
7. [Cấu hình ngrok — URL công khai](#7-cấu-hình-ngrok--url-công-khai)
8. [Cấu hình thanh toán QR — Pay2S Sandbox](#8-cấu-hình-thanh-toán-qr--pay2s-sandbox)
9. [Tài khoản demo](#9-tài-khoản-demo)
10. [Tính năng hệ thống](#10-tính-năng-hệ-thống)
11. [Cấu trúc thư mục](#11-cấu-trúc-thư-mục)
12. [Lược đồ cơ sở dữ liệu](#12-lược-đồ-cơ-sở-dữ-liệu)
13. [Bảo mật](#13-bảo-mật)
14. [Tác giả](#14-tác-giả)

---

## 1. Tổng quan

**Mộc Trà** là hệ thống thương mại điện tử toàn diện gồm hai phân hệ:

- **Giao diện khách hàng:** Mua sắm, giỏ hàng, thanh toán QR, thông báo realtime.
- **Trang quản trị (Admin):** Quản lý đơn hàng, sản phẩm, tồn kho, voucher, báo cáo doanh thu.

**Ba tính năng đặc trưng cần cấu hình riêng:**

| Tính năng | Công nghệ | Mục đích |
|---|---|---|
| Quên mật khẩu | Brevo SMTP | Gửi OTP 6 số qua email thật |
| Thanh toán QR | Pay2S Sandbox + VietQR | Demo thanh toán chuyển khoản ngân hàng |
| URL công khai | ngrok | Cho Pay2S webhook gọi về localhost |

---

## 2. Công nghệ sử dụng

| Thành phần | Công nghệ |
|---|---|
| Backend | PHP 8.x — Vanilla, Procedural/Modular |
| Database | MySQL / MariaDB — Driver `mysqli` |
| Frontend | HTML5, CSS3 (Vanilla + CSS Variables), Vanilla JavaScript ES6+ |
| AJAX | Fetch API (không dùng jQuery) |
| Realtime | Server-Sent Events (SSE) |
| Email (OTP) | PHPMailer + Brevo SMTP (`smtp-relay.brevo.com:587`) |
| Email (đơn hàng) | Dev mode: ghi log file; Production: SMTP |
| Thanh toán | Pay2S Gateway (sandbox) + VietQR |
| Tunnel | ngrok (expose localhost ra internet cho webhook) |
| Icons | Font Awesome 6 |
| Fonts | Google Fonts — Playfair Display, Be Vietnam Pro |
| Môi trường | XAMPP (Apache + MySQL) |

> Không sử dụng: React, Vue, Angular, Laravel, Tailwind, jQuery, Node.js hay bất kỳ framework nào.

---

## 3. Yêu cầu hệ thống

- **XAMPP** >= 8.2 (Apache + MySQL)
- **PHP** >= 8.0 với các extension: `mysqli`, `mbstring`, `curl`, `openssl`
- Trình duyệt hiện đại (Chrome, Firefox, Edge)
- Kết nối internet (để gửi email OTP qua Brevo và gọi Pay2S API)

---

## 4. Cài đặt & Chạy dự án

### Bước 1 — Lấy source code

Tải ZIP và giải nén, hoặc clone:

```bash
git clone https://github.com/phunkimneee/moctra.git C:\xampp\htdocs\moctra
```

Đảm bảo thư mục dự án nằm tại: `C:\xampp\htdocs\moctra\`

### Bước 2 — Khởi động XAMPP

Mở **XAMPP Control Panel**, bật cả hai dịch vụ:

```
[Start] Apache
[Start] MySQL
```

### Bước 3 — Import Database

Xem hướng dẫn chi tiết tại **mục 5**.

### Bước 4 — Tạo file .env

Xem hướng dẫn tại **mục 6**.

### Bước 5 — Khởi động ngrok

Xem hướng dẫn tại **mục 7**.

### Bước 6 — Truy cập ứng dụng

```
Trang khách hàng : http://localhost/moctra/
Trang quản trị   : http://localhost/moctra/admin/dashboard.php

Hoặc dùng URL ngrok (xem mục 7):
https://<your-ngrok-url>/moctra/
https://<your-ngrok-url>/moctra/admin/dashboard.php
```

---

## 5. Cấu hình Database

### 5.1 Tạo database và import schema

1. Mở trình duyệt, vào: `http://localhost/phpmyadmin`
2. Nhấn tab **Import** (hoặc chọn **New** để tạo DB trước)
3. Chọn file: `database/schema.sql`
4. Nhấn **Go**

File `schema.sql` sẽ tự động:
- Tạo database `teashop` (nếu chưa có)
- Tạo toàn bộ 11 bảng
- Chèn danh mục mặc định (5 loại trà)
- Tạo tài khoản admin mặc định

**Hoặc chạy lệnh SQL thủ công trong phpMyAdmin:**

```sql
CREATE DATABASE IF NOT EXISTS `teashop`
  DEFAULT CHARACTER SET utf8mb4
  DEFAULT COLLATE utf8mb4_unicode_ci;
```

### 5.2 Nạp dữ liệu sản phẩm mẫu (tùy chọn)

Sau khi import `schema.sql`, import tiếp file sản phẩm:

```
database/sample_products.sql
```

File này chứa ~40 sản phẩm trà đầy đủ thông tin (tên, giá, ảnh, tồn kho, danh mục).

### 5.3 Kiểm tra kết nối DB

Mở file `config/db.php` — thông tin mặc định cho XAMPP đã được set sẵn:

```php
define('DB_HOST',    'localhost');
define('DB_USER',    'root');
define('DB_PASS',    '');         // XAMPP mặc định không có password
define('DB_NAME',    'teashop');
define('DB_CHARSET', 'utf8mb4');
```

> Nếu MySQL của bạn có password, sửa `DB_PASS` thành password tương ứng.

### 5.4 Cấu trúc các bảng chính

| Bảng | Mô tả |
|---|---|
| `users` | Tài khoản khách hàng và admin |
| `categories` | Danh mục sản phẩm (5 loại trà) |
| `products` | Sản phẩm: giá, giá vốn, tồn kho, xuất xứ, loại |
| `orders` | Đơn hàng: mã đơn, phương thức TT, trạng thái |
| `order_items` | Chi tiết sản phẩm trong đơn (lưu tên & giá tại thời điểm mua) |
| `coupons` | Mã giảm giá: % hoặc cố định, điều kiện, hạn dùng |
| `product_reviews` | Đánh giá sản phẩm của khách sau khi mua |
| `contacts` | Tin nhắn liên hệ từ khách, kèm phản hồi admin |
| `wishlist` | Danh sách yêu thích theo từng user |
| `notifications` | Thông báo realtime (reply review, xác nhận TT, voucher) |
| `inventory_history` | Log lịch sử biến động tồn kho |

---

## 6. Cấu hình Email — Quên mật khẩu (Brevo)

### Tại sao cần Brevo?

Tính năng **Quên mật khẩu** gửi mã OTP 6 chữ số qua email thật đến người dùng.  
Hệ thống dùng **Brevo** (trước đây là Sendinblue) làm SMTP relay — miễn phí 300 email/ngày.

### 6.1 Tạo tài khoản Brevo và lấy SMTP key

1. Đăng ký tại [https://app.brevo.com](https://app.brevo.com) (miễn phí)
2. Vào **Settings → SMTP & API → SMTP**
3. Nhấn **Generate a new SMTP key**
4. Copy **SMTP key** (dạng `xsmtpsib-...`)
5. Vào **Settings → SMTP & API → API Keys**
6. Nhấn **Generate a new API key**
7. Copy **API key** (dạng `xkeysib-...`)

### 6.2 Tạo file .env trong thư mục gốc dự án

Tạo file `.env` tại `C:\xampp\htdocs\moctra\.env` với nội dung:

```env
SMTP_HOST=smtp-relay.brevo.com
SMTP_PORT=587
SMTP_ENCRYPTION=tls
SMTP_USER=your-email@gmail.com
SMTP_PASS=xsmtpsib-YOUR_SMTP_KEY_HERE
SMTP_FROM_NAME=Mộc Trà Thái Nguyên

BREVO_API_KEY=xkeysib-YOUR_API_KEY_HERE
```

> **Quan trọng:** `SMTP_USER` phải là email bạn dùng để đăng ký Brevo.  
> `SMTP_PASS` là SMTP key của Brevo (bắt đầu bằng `xsmtpsib-`), **không phải** mật khẩu email.

### 6.3 Luồng hoạt động Quên mật khẩu (4 bước)

```
Bước 1 — Xác minh tài khoản
  Người dùng nhập: Tên đăng nhập + Email đăng ký
  → Hệ thống kiểm tra khớp trong DB
  → Tạo OTP 6 chữ số ngẫu nhiên, lưu vào SESSION
  → Gửi OTP qua Brevo SMTP đến email người dùng
  → OTP có hiệu lực 5 phút

Bước 2 — Nhập mã OTP
  6 ô input riêng biệt, tự động focus, auto-submit khi điền đủ
  → Tối đa 5 lần nhập sai
  → Tối đa 3 lần gửi lại (sau đó khóa 15 phút)
  → Đếm ngược thời gian hết hạn hiển thị trực tiếp

Bước 3 — Đặt mật khẩu mới
  Nhập mật khẩu mới (tối thiểu 6 ký tự)
  → Không được trùng mật khẩu cũ
  → Thanh đo độ mạnh: Yếu / Trung bình / Mạnh
  → Bcrypt hash trước khi lưu DB

Bước 4 — Thành công
  Tự động chuyển hướng về trang đăng nhập sau 3 giây
  Đồng thời mở khóa tài khoản nếu đang bị khóa
```

### 6.4 Cơ chế dự phòng (Fallback)

Nếu Brevo SMTP thất bại (timeout, sai config...), hệ thống tự động chuyển sang **Brevo HTTP API v3** để gửi lại. Log chi tiết được ghi vào:

```
logs/smtp_debug_YYYY-MM-DD.log
```

### 6.5 Chế độ Dev (không cần internet)

Trong `config/mailer.php`, biến `MAIL_DEV = true` mặc định ở môi trường local.  
Ở chế độ này, email đơn hàng chỉ ghi vào file log thay vì gửi thật.  
**Riêng email OTP luôn gửi thật** qua Brevo (không bị ảnh hưởng bởi MAIL_DEV).

---

## 7. Cấu hình ngrok — URL công khai

### Tại sao cần ngrok?

Pay2S cần gọi về một **URL công khai** (webhook) để thông báo kết quả thanh toán.  
Khi chạy ở localhost, URL như `http://localhost/moctra/api/pay2s_webhook.php` không thể truy cập từ internet.  
**ngrok** tạo một đường hầm (tunnel) giúp expose localhost ra URL dạng `https://xxxx.ngrok-free.app`.

### 7.1 File ngrok.exe đã có sẵn trong dự án

File `ngrok.exe` đã được đóng gói trong thư mục gốc dự án (kích thước ~32MB).  
Không cần cài đặt thêm.

### 7.2 Đăng ký tài khoản ngrok (miễn phí)

1. Vào [https://ngrok.com](https://ngrok.com) → Sign up (miễn phí)
2. Vào Dashboard → **Your Authtoken**
3. Copy authtoken (dạng `2abc...xyz`)
4. Mở terminal tại thư mục dự án, chạy lệnh xác thực một lần:

```bash
# Windows — chạy trong thư mục C:\xampp\htdocs\moctra\
ngrok.exe config add-authtoken YOUR_AUTHTOKEN_HERE
```

### 7.3 Khởi động ngrok

Mở terminal tại `C:\xampp\htdocs\moctra\` và chạy:

```bash
ngrok.exe http 80
```

Màn hình sẽ hiện:

```
Session Status    online
Account           your@email.com
Forwarding        https://aptly-rubbing-bullpen.ngrok-free.app -> http://localhost:80
```

> Copy đoạn URL `https://....ngrok-free.app` — đây là URL công khai.

### 7.4 Cập nhật NGROK_URL trong dự án

Mở file `config/payment.php`, sửa dòng đầu:

```php
// Thay URL cũ bằng URL ngrok vừa lấy được
define('NGROK_URL', 'https://aptly-rubbing-bullpen.ngrok-free.app/moctra/');
```

> **Lưu ý:** URL ngrok thay đổi mỗi lần khởi động lại (trừ khi có gói trả phí).  
> Mỗi lần restart ngrok phải cập nhật lại `NGROK_URL` trong `config/payment.php`.

### 7.5 Truy cập qua ngrok

Sau khi cập nhật xong, truy cập dự án qua URL ngrok:

```
Trang khách hàng : https://<ngrok-url>/moctra/
Trang quản trị   : https://<ngrok-url>/moctra/admin/dashboard.php
```

Trình duyệt có thể hỏi "Visit Site" lần đầu — nhấn xác nhận để tiếp tục.  
Header `ngrok-skip-browser-warning` đã được tự động gắn trong `config/db.php` để bỏ qua cảnh báo này.

---

## 8. Cấu hình thanh toán QR — Pay2S Sandbox

### Tổng quan

Thanh toán QR hoạt động theo luồng:

```
Khách chọn "Chuyển khoản" → Hệ thống tạo QR VietQR
→ Hiển thị số tài khoản sandbox: ACB - 999999999
→ Khách quét QR "giả lập" chuyển tiền
→ Pay2S sandbox gọi webhook về NGROK_URL/moctra/api/pay2s_webhook.php
→ Hệ thống xác nhận → Cập nhật đơn hàng → Thông báo realtime cho khách
```

### 8.1 Credentials sandbox đã có sẵn

File `config/payment.php` đã cấu hình sẵn thông tin sandbox:

```
Ngân hàng  : ACB
Số tài khoản: 999999999
Tên TK     : MOCTRA THAI NGUYEN
Access Key : (xem config/payment.php)
Secret Key : (xem config/payment.php)
Partner Code: (xem config/payment.php)
```

> Đây là thông tin **sandbox** (môi trường test), tiền không thật.  
> Không cần đăng ký thêm — chỉ cần ngrok đang chạy là có thể test thanh toán.

### 8.2 Đăng ký Pay2S để lấy credentials riêng (tùy chọn)

Nếu muốn có tài khoản sandbox riêng:
1. Vào [https://sandbox.pay2s.vn](https://sandbox.pay2s.vn) → Đăng ký
2. Lấy **Access Key**, **Secret Key**, **Partner Code**
3. Cập nhật vào `config/payment.php`
4. Cấu hình Webhook URL tại Pay2S Dashboard:

```
https://<ngrok-url>/moctra/api/pay2s_webhook.php
```

### 8.3 Luồng test thanh toán QR đầy đủ

```
1. Đăng nhập tài khoản khách hàng
2. Thêm sản phẩm vào giỏ hàng
3. Vào Checkout → chọn "Chuyển khoản ngân hàng"
4. Nhấn "Đặt hàng" → Trang thanh toán hiển thị QR VietQR
5. Dùng app ngân hàng quét QR (số TK sandbox: ACB - 999999999)
   → Nhập số tiền = đúng số tiền đơn hàng
   → Nội dung chuyển khoản = MOCTRA_{order_id} (hiển thị trên trang)
6. Pay2S sandbox nhận giao dịch → gọi webhook về ngrok URL
7. Hệ thống xác nhận → trạng thái đơn chuyển "processing"
8. Khách nhận thông báo realtime (SSE) ngay lập tức
```

> Nếu không muốn test webhook, có thể vào Admin → Đơn hàng → chuyển thủ công trạng thái.

### 8.4 QR hiển thị như thế nào?

- **QR VietQR:** Tạo từ API `img.vietqr.io` — có logo ngân hàng, số TK, số tiền
- **QR đơn hàng:** Tạo từ `api.qrserver.com` — mã đơn hàng để tra cứu
- Không cần API key cho cả hai — dùng public API miễn phí

---

## 9. Tài khoản demo

### Admin

```
URL      : http://localhost/moctra/admin/dashboard.php
Username : admin
Password : admin123
```

### Khách hàng

Đăng ký tài khoản mới tại: `http://localhost/moctra/register.php`

Hoặc dùng tài khoản test có sẵn trong `database/sample_products.sql` (nếu file có kèm).

> Tài khoản bị khóa sau **4 lần đăng nhập sai** liên tiếp. Admin có thể mở khóa tại trang Quản lý Người dùng.

---

## 10. Tính năng hệ thống

### Giao diện Khách hàng

| Tính năng | Mô tả |
|---|---|
| Trang chủ | Sản phẩm nổi bật, mới, theo danh mục |
| Live-search | Gợi ý tên sản phẩm ngay khi gõ, không reload |
| Chi tiết sản phẩm | Thông tin xuất xứ, trọng lượng, loại trà, đánh giá |
| Giỏ hàng | Lưu trên `localStorage`, không mất khi F5 |
| Thanh toán | COD hoặc chuyển khoản QR (Pay2S + VietQR) |
| Voucher | Nhập mã giảm giá; tự động tặng 50.000đ khi đơn >= 500.000đ |
| Quên mật khẩu | OTP 6 số qua email thật (Brevo SMTP) |
| Wishlist | Lưu sản phẩm yêu thích, đồng bộ DB khi đăng nhập |
| Đánh giá | Viết review sau khi đơn hoàn thành |
| Thông báo realtime | SSE — nhận ngay khi có reply, xác nhận TT, voucher |
| Lịch sử đơn hàng | Theo dõi trạng thái đơn theo thời gian thực |
| Bảo mật đăng nhập | Khóa tài khoản sau 4 lần sai |

### Trang Quản trị

| Tính năng | Mô tả |
|---|---|
| Dashboard | Doanh thu, số đơn, khách hàng theo thời gian thực |
| Sản phẩm | Thêm/sửa/xóa, upload ảnh (tối đa 5MB), đặt Nổi bật/Sale/Mới |
| Danh mục | Tạo và sắp xếp thứ tự hiển thị |
| Tồn kho | Theo dõi stock, cập nhật AJAX, xem lịch sử biến động |
| Đơn hàng | Xử lý luồng trạng thái, gửi email thông báo tự động |
| Người dùng | Xem danh sách, khóa/mở khóa tài khoản |
| Voucher | Tạo mã % hoặc cố định, điều kiện áp dụng |
| Đánh giá | Duyệt và phản hồi trực tiếp vào review |
| Liên hệ | Xem và trả lời tin nhắn từ khách |
| Báo cáo | Doanh thu theo ngày/tháng, xuất file báo cáo |
| Thông báo realtime | SSE — cảnh báo đơn hàng mới tức thì |

---

## 11. Cấu trúc thư mục

```
moctra/
├── admin/                          # Khu vực quản trị (yêu cầu role = admin)
│   ├── api/                        # AJAX endpoints dành riêng cho admin
│   │   ├── contact_reply.php       # Phản hồi tin nhắn liên hệ
│   │   ├── inventory_update.php    # Cập nhật tồn kho (AJAX)
│   │   ├── sse_admin.php           # Server-Sent Events cho admin panel
│   │   └── update_stock.php        # Cập nhật số lượng tồn kho
│   ├── includes/                   # Components dùng chung trong admin
│   │   ├── auth.php                # Kiểm tra phân quyền admin
│   │   ├── db.php                  # Kết nối DB cho admin
│   │   ├── header.php              # Header admin panel
│   │   └── footer.php              # Footer admin panel
│   ├── css/                        # CSS admin
│   ├── js/                         # JavaScript admin
│   ├── dashboard.php               # Tổng quan hệ thống
│   ├── products.php                # Quản lý sản phẩm
│   ├── product_form.php            # Form thêm/sửa sản phẩm
│   ├── categories.php              # Quản lý danh mục
│   ├── orders.php                  # Quản lý đơn hàng
│   ├── order_detail.php            # Chi tiết đơn hàng
│   ├── users.php                   # Quản lý người dùng
│   ├── reviews.php                 # Quản lý đánh giá sản phẩm
│   ├── coupons.php                 # Quản lý mã giảm giá
│   ├── inventory.php               # Quản lý tồn kho
│   ├── reports.php                 # Báo cáo doanh thu
│   └── export_report.php           # Xuất file báo cáo
│
├── api/                            # AJAX endpoints phía khách hàng
│   ├── pay2s_webhook.php           # Webhook nhận kết quả thanh toán Pay2S
│   ├── check_payment.php           # Kiểm tra trạng thái thanh toán
│   ├── sse_notifications.php       # Server-Sent Events cho khách hàng
│   ├── search_suggest.php          # Gợi ý live-search
│   ├── notification_reply.php      # Xử lý thông báo
│   └── public_coupons.php          # Danh sách coupon công khai
│
├── config/                         # Cấu hình hệ thống
│   ├── db.php                      # Kết nối MySQL + CSRF token + ngrok header
│   ├── constants.php               # Hằng số: phí ship, ngưỡng freeship, giới hạn đăng nhập
│   ├── mailer.php                  # Email helper: Brevo SMTP + HTTP API fallback
│   ├── smtp_config.php             # Load SMTP credentials từ file .env
│   ├── payment.php                 # Pay2S config + hàm tạo QR VietQR
│   └── voucher_functions.php       # Logic tự động phát voucher
│
├── content/                        # Trang tĩnh thông tin
│   ├── faq.php                     # Câu hỏi thường gặp
│   ├── shipping.php                # Chính sách vận chuyển
│   ├── returns.php                 # Chính sách đổi trả
│   └── payment.php                 # Thông tin thanh toán
│
├── css/                            # Stylesheet theo module
│   ├── style.css                   # CSS chung + CSS variables (green theme #1AB578)
│   ├── components.css              # Button, card, modal, badge...
│   ├── index.css                   # CSS trang chủ
│   ├── products.css                # CSS trang danh sách sản phẩm
│   └── product_detail.css          # CSS trang chi tiết sản phẩm
│
├── database/                       # SQL files
│   ├── schema.sql                  # Schema đầy đủ — chạy file này là đủ
│   ├── sample_products.sql         # ~40 sản phẩm trà mẫu
│   └── reset_data.sql              # Reset dữ liệu về trạng thái ban đầu
│
├── images/                         # Ảnh sản phẩm và tài nguyên tĩnh
│
├── js/                             # JavaScript phía client
│   ├── moctra-functions.js         # Thư viện chính: cart, notifications, SSE
│   └── search-suggestion.js        # Logic live-search
│
├── logs/                           # Log files (tự động tạo, không cần tạo thủ công)
│   ├── email_YYYY-MM-DD.log        # Log email gửi đi
│   ├── smtp_debug_YYYY-MM-DD.log   # Debug SMTP (Brevo handshake)
│   └── pay2s_api.log               # Log giao dịch Pay2S
│
├── vendor/                         # PHPMailer (đã có sẵn, không cần composer install)
│
├── ngrok.exe                       # ngrok binary (~32MB) — dùng để expose localhost
├── .env                            # Credentials email (TỰ TẠO — xem mục 6)
│
│   -- Trang khách hàng --
├── index.php                       # Trang chủ
├── products.php                    # Danh sách sản phẩm
├── product_detail.php              # Chi tiết sản phẩm
├── cart.php                        # Giỏ hàng
├── checkout.php                    # Thanh toán
├── order_success.php               # Xác nhận đơn + QR thanh toán
├── forgot_password.php             # Quên mật khẩu (OTP qua email)
├── login.php                       # Đăng nhập
├── register.php                    # Đăng ký tài khoản
├── profile.php                     # Hồ sơ + lịch sử đơn hàng
├── wishlist.php                    # Danh sách yêu thích
├── my_vouchers.php                 # Voucher của tôi
├── reviews.php                     # Đánh giá của tôi
├── contact.php                     # Liên hệ
└── logout.php                      # Đăng xuất
```

---

## 12. Lược đồ cơ sở dữ liệu

### Sơ đồ quan hệ (ERD)

```
[users] 1 ──────── N [orders] 1 ──────── N [order_items] N ──── 1 [products]
   │                    │                                              │
   │ 1                  N                                              │ 1
   │               [coupons]                                           │
   │ N                                                                 │ N
[product_reviews] N ──────────────────────────────────────────────── 1
   │
[categories] 1 ──── N [products]
                         │
[inventory_history] N ── 1

[users] 1 ──── N [wishlist] N ──── 1 [products]
[users] 1 ──── N [notifications]
[users] 1 ──── N [contacts]
```

### Chi tiết bảng quan trọng

**users**
```sql
id, username (UNIQUE), password (bcrypt), email, phone, address,
role (customer|admin), is_locked, failed_attempts, created_at
```

**products**
```sql
id, name, category_id (FK), price, cost_price, price_old,
origin, weight, type (la|tui_loc|bot|hop_qua),
is_featured, is_new, stock, image, description
```

**orders**
```sql
id, order_code (ORDyyyymmdd-xxxx), user_id (FK),
total, ship_fee, discount, coupon_code,
payment_method (cod|bank_transfer),
status (pending|processing|shipping|delivered|reviewed|cancelled),
payment_status (unpaid|paid), paid_at
```

**order_items**
```sql
id, order_id (FK), product_id (FK),
product_name (lưu tên tại thời điểm mua),
price (lưu giá tại thời điểm mua), qty
```

**coupons**
```sql
id, code (UNIQUE), type (percent|fixed), value,
min_order_amount, max_uses, used_count,
is_public, is_active, expires_at
```

---

## 13. Bảo mật

| Loại tấn công | Biện pháp |
|---|---|
| SQL Injection | 100% Prepared Statements (`$conn->prepare()` + `bind_param()`) |
| XSS | `htmlspecialchars()` bắt buộc trước mọi output từ user |
| CSRF | Token ẩn trong mọi form POST, server kiểm tra `$_SESSION['csrf_token']` |
| Brute Force | Khóa tài khoản sau 4 lần đăng nhập sai |
| Unauthorized Access | Mọi trang admin đều `require_once 'includes/auth.php'` kiểm tra role |
| Password | Bcrypt hash (`PASSWORD_BCRYPT`) — không lưu plain text |

---

## 14. Tác giả

| | |
|---|---|
| **Nhóm** | Nguyễn Hoàng Kim Phụng — Võ Lê Hoàng Vân |
| **Email** | pn0503982@gmail.com |
| **GitHub** | https://github.com/phunkimneee |
| **Trường** | Trường Đại Học Văn Hiến |
| **Đồ án** | Đồ án tốt nghiệp — Hệ thống Thương mại Điện tử |
| **Năm** | 2025 – 2026 |

---

<div align="center">

**🍵 Mộc Trà Thái Nguyên** — *Tinh hoa từ vùng đất chè*

Made with ❤️ using Vanilla PHP

</div>
