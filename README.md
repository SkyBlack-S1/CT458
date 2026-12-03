# AutoMessage — giao diện admin local và demo ngoại tuyến

**Thử nghiệm Zalo cá nhân trên local:** xem [cài đặt và sử dụng](docs/23-zalo-personal-local.md) và [hướng dẫn tự động hóa với zca-js](docs/24-zalo-personal-automation.md). Dịch vụ Node `zca-js` tách khỏi luồng ZBS OA và mặc định tắt gửi thật. Hỗ trợ chiến dịch gửi tuần tự, tự động gửi kết bạn và xem tin nhắn phản hồi.

**Mới:** màn CRM đã có luồng gửi mẫu ZBS qua số điện thoại cho tối đa 8 Contact được xác nhận trong cấu hình local. Luồng này mặc định tắt, không gửi nội dung tự soạn. Xem [hướng dẫn gửi ZBS từ CRM local](docs/18-crm-zbs-local.md).

Giao diện admin chọn người nhận từ Contacts trong database CRM, lọc nhiều trạng thái/tìm kiếm/phân trang, dọn số trùng/thiếu/sai trước khi gửi, soạn và lưu bản nháp. Có thể chọn toàn bộ kết quả lọc tối đa 100 Contact, chạy Dry Run, lưu chiến dịch trong database, theo dõi tiến độ, tạm dừng/tiếp tục/hủy job chờ và xuất CSV. Luồng gửi ZBS trực tiếp và worker chiến dịch đều cần cấu hình local; cờ gửi chiến dịch hiện đang tắt và worker mới được kiểm thử bằng transport giả lập. Mở `http://cusc.local/index.php?module=Vtiger&parent=Settings&view=AutoMessage` sau khi đăng nhập admin, hoặc chọn mục **Send Auto Message Zalo** cùng cấp với **CÔNG CỤ** trong menu chính bên trái. Xem [hướng dẫn giao diện admin](docs/15-admin-local.md), [luồng gửi local](docs/18-crm-zbs-local.md), [báo cáo kiểm tra](docs/19-audit-and-progress-2026-10-27.md) và [chiến dịch](docs/20-campaign-drafts-local.md).

Chủ sở hữu đã xác nhận có OA doanh nghiệp xác thực, App, ZBS Account và mẫu được duyệt. CRM dùng file `automessage/local/zbs-crm.json` riêng để gửi mẫu qua SĐT; giữ token và thông tin OA trong file local, không đưa vào repository. Có thể [thử một tin tới admin OA/App bằng ZBS development mode](docs/17-zbs-development-mode.md) qua CLI riêng.

Trạng thái bản CLI bên dưới: **ĐÃ CHẠY MOCK ZALO**, sử dụng fixture giả. Luồng CLI này tách biệt với client ZBS của giao diện admin; chạy demo không gọi Zalo.

Chạy trên Windows/XAMPP từ thư mục gốc repository:

```bat
C:\xampp\php\php.exe automessage\tests\run.php
C:\xampp\php\php.exe automessage\cli.php demo
C:\xampp\php\php.exe automessage\cli.php show
```

Ba ca Z1/Z2/Z3 lần lượt mô phỏng xác nhận đăng ký, nhắc lịch chăm sóc, thông tin sự kiện. Tất cả người nhận mang mã `TEST_ZALO_UID_...` không thể gửi thật. `MOCK_SENT` chỉ là phản hồi của provider giả. Lần chạy thứ hai trả về `DUPLICATE`; trạng thái được lưu trong `runtime/outbox.json` (đã ignore Git). Muốn chạy lại từ đầu, **chỉ xóa file riêng này** khi không có tiến trình demo đang chạy.

Đọc [hướng dẫn chạy](docs/11-setup-and-run.md), [nghiên cứu Zalo](docs/01-zalo-research.md), [demo](docs/03-zalo-demo.md), [đánh giá](docs/04-zalo-feasibility.md). Các vấn đề còn mở ở [14-open-issues.md](docs/14-open-issues.md).
