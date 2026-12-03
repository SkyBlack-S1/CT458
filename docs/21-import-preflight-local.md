# Kiểm tra CSV Contact trước khi import trên local

Admin có thể mở **Send Auto Message Zalo → 5. Kiểm tra CSV trước khi import Contact**, chọn CSV và bấm **Kiểm tra trước khi import**. Màn này dùng cùng quy tắc với lệnh bên dưới, so sánh số đã chuẩn hóa với Contact còn hoạt động trong CRM và chỉ hiện số lượng cùng tối đa 30 số dòng lỗi. File tải lên chỉ được đọc trong request, không lưu thành Contact hay gọi Zalo. Chức năng Import Contacts của Vtiger vẫn là bước riêng sau khi kiểm tra.

Lưu file CSV ở UTF-8, ngăn cách cột bằng dấu phẩy. Dòng đầu cần có `lastname` và ít nhất một trong `mobile`, `phone`. Có thể thêm `firstname`, `cf_2050` (trạng thái), `cf_2052` (trạng thái chi tiết) và `accountname` (tên tổ chức/trường). Trường THPT hiện là liên kết Organization trong CRM; tên `accountname` trong CSV chỉ được kiểm tra có trống hay không, chưa tự tạo hoặc liên kết Organization.

Chạy từ thư mục gốc `D:\PROJECT\cusc`:

```powershell
C:\xampp\php\php.exe automessage\import-preflight.php "D:\duong-dan\contacts.csv" --read-local-crm
```

Lệnh **chỉ đọc** CSV và số điện thoại/trạng thái của Contact còn hoạt động trong CRM local. Kết quả chỉ có số lượng và tối đa 30 số dòng CSV gặp vấn đề; không in tên hay số điện thoại. Các mục `missing_name`, `missing_phone`, `invalid_phone`, `duplicate_in_file`, `already_in_crm`, `unknown_status`, `missing_school` được đếm độc lập nên tổng các mục có thể lớn hơn tổng dòng. `already_in_crm` là cảnh báo để đối chiếu, không tự gộp hồ sơ. Số được chuẩn hóa giống màn chọn người nhận AutoMessage, ưu tiên `mobile`, sau đó `phone`.

File tối đa 10 MB và 10.000 dòng dữ liệu. Lệnh này **không thực hiện import** và không chứng minh chức năng thêm/import qua UI đã hoạt động. Sau khi sửa các dòng cảnh báo, hãy import thử trên database test tách biệt, kiểm tra số hàng tạo/thất bại/trùng và mở từng Contact mới để xác nhận đủ năm trường nghiệp vụ. Tránh thử bằng số điện thoại thật của người không liên quan.

Mã import CRM trước đây bỏ qua ngoại lệ tạo bản ghi mà không ghi chẩn đoán. Lần sửa này ghi `import ID`, `row ID`, module, thao tác, loại ngoại lệ và mã lỗi vào PHP error log; không ghi nội dung ngoại lệ vì có thể chứa dữ liệu Contact. Báo cáo import của Vtiger vẫn là số hàng `CREATED`, `MERGED`, `SKIPPED`, `FAILED`; chưa có lý do lỗi theo từng dòng ngay trong UI.

Để kiểm tra riêng tầng MySQL của lỗi thêm Contact cũ, chạy bài test sau nếu MySQL root của XAMPP trên máy local chưa đặt mật khẩu:

```powershell
C:\xampp\php\php.exe automessage\tests\contact-db-isolation.php --isolated-db --local-root
```

Script tạo schema tạm có tên ngẫu nhiên, sao chép **chỉ cấu trúc** của sáu bảng, procedure và trigger liên quan, thêm hai Contact giả, kiểm tra insert/cập nhật trạng thái/thống kê Account rồi xóa schema tạm. Nó không sao chép dữ liệu khách hàng thật và không đụng các hàng trong database CRM. Nếu root đã đặt mật khẩu, bài test sẽ không chạy; không sửa `.env` hoặc bỏ mật khẩu để chạy test. Bài này không thay thế nghiệm thu Save/import qua giao diện Vtiger.
