# Cài đặt và chạy demo trên Windows + XAMPP

**Giao diện admin mới:** xem [15-admin-local.md](15-admin-local.md). Mở qua route CRM `index.php?module=Vtiger&parent=Settings&view=AutoMessage`, không mở trực tiếp file trong `automessage`. Phần dưới áp dụng riêng cho CLI mock.

Yêu cầu: PHP 8.1+ CLI. Máy local đã kiểm tra PHP 8.2.12. Demo không cần MySQL, Composer, Apache, Zalo token hoặc Internet. Chạy trong Command Prompt ở thư mục `D:\PROJECT\cusc`:

```bat
C:\xampp\php\php.exe automessage\tests\run.php
C:\xampp\php\php.exe automessage\cli.php demo
C:\xampp\php\php.exe automessage\cli.php show
```

Chạy một ca: `C:\xampp\php\php.exe automessage\cli.php demo Z1` (tương tự Z2/Z3). Lần sau cùng event ID sẽ trả `DUPLICATE`. Muốn lặp lại demo từ đầu, đóng tiến trình demo rồi xóa **duy nhất** `D:\PROJECT\cusc\automessage\runtime\outbox.json`. Không xóa database CRM. `cli.php retry` xử lý mock retry đã đến hạn.

File `.env.example` mô tả ba cờ; demo đọc biến môi trường của tiến trình và tự mặc định về false/true/mock. Không cần tạo `.env`. Nếu máy có biến `AUTOMSG_ENABLED=true`, demo sẽ dừng với `BLOCKED`; hãy chạy trong cửa sổ không đặt biến đó. Không chạy CLI như web endpoint vì chưa có xác thực giao diện.

Linux: thay `C:\xampp\php\php.exe` bằng `php`. Không đưa package này vào cron Production. Không có migration hoặc seed DB. Để xóa bản demo, sao lưu tài liệu nếu cần rồi bỏ thư mục `automessage`; CRM gốc không bị ảnh hưởng.

XAMPP VirtualHost phải có `AllowOverride All` để `automessage/.htaccess` từ chối HTTP. Kiểm tra `http://cusc.local/automessage/cli.php` trả 403; không mở demo bằng trình duyệt. Nếu Apache cấu hình `AllowOverride None`, chặn thư mục trong VirtualHost hoặc giữ package ngoài webroot.
