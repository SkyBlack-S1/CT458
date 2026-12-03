# Gửi mẫu ZBS từ danh sách Contacts trên CRM local

Màn admin đọc Contacts thật, cho chọn người nhận, xem trước tham số mẫu ZBS và gửi qua API số điện thoại. Luồng gửi thử CLI `zbs-dev.php` vẫn riêng biệt; giao diện CRM dùng API gửi thông thường và **không đặt `mode: development`**. Nút gửi chỉ hoạt động sau khi hoàn tất cấu hình local và xem trước danh sách.

## 1. Kiểm tra Contact thử nghiệm

Mở `http://cusc.local/index.php?module=Vtiger&parent=Settings&view=AutoMessage`. Màn hình lấy `lastname` + `firstname` làm tên, ưu tiên `mobile`, chỉ dùng `phone` nếu `mobile` trống. Tìm từng người theo số và kiểm tra đúng tên/số. Đừng sửa số của bản ghi khách hàng thật chỉ để thử.

Tám Contact được thêm theo yêu cầu ngày 16/10/2026 có ID `149395`–`149402` trong database CRM local `cusc_db_bk_170326`. Dữ liệu Contact đã được xác minh qua adapter của màn admin. Người quản lý đã xác nhận ba Contact `149396`, `149400`, `149402` đăng ký đúng chương trình và đồng ý nhận tin; chỉ ba ID này hiện nằm trong danh sách cho phép local. Việc lưu Contact hoặc theo dõi OA tự nó không xác nhận điều kiện nhận mẫu của các Contact khác.

## 2. Kiểm tra mẫu và token

Trong ZBS Account, kiểm tra mẫu `637416` còn hiệu lực, được duyệt cho luồng **gửi qua số điện thoại**, và biến `student_name` có giới hạn 30 ký tự. Nội dung tự soạn trong CRM chỉ là bản nháp, không phải mẫu được duyệt. Muốn gửi nội dung khác, tạo mẫu mới trên ZBS và chờ phê duyệt, sau đó khai báo mẫu trong cấu hình.

Access token cũ đã từng xuất hiện trong cuộc trò chuyện. Thu hồi/đổi token đó trước khi bật gửi từ CRM. Chỉ đặt token mới trong file local phía server; không gửi qua chat, không đặt trong HTML/JavaScript hoặc Git. CRM local hiện chưa tự làm mới token, nên cần cập nhật file khi token hết hạn.

## 3. Cấu hình local

File `automessage/local/zbs-crm.json` đã được tạo với OA ID, App ID, mẫu đã biết và ba Contact ID được người quản lý xác nhận, nhưng `enabled` là `false` và token vẫn là placeholder. File nằm trong thư mục bị chặn HTTP và bị Git bỏ qua.

1. Mở file bằng VS Code. Dán **token mới** vào `access_token`.
2. Kiểm tra `allowed_contact_ids` đang là `[149396, 149400, 149402]`. Chỉ thêm người khác sau khi xác nhận họ có quan hệ/sự kiện phù hợp với mẫu và đồng ý nhận tin. Không tự điền cả tám ID chỉ vì đã có số điện thoại.
3. Đổi `enabled` thành `true` và lưu file. Trên trang CRM, tải lại; nhãn góc trên phải phải chuyển thành “Đã cấu hình mẫu ZBS trên local”. Nếu vẫn chưa bật, kiểm tra JSON, token và các trường bắt buộc.

Nếu thấy lỗi **“Chưa điền OA access token hợp lệ”**, trường `access_token` vẫn là chuỗi mẫu `PASTE_ROTATED_TOKEN_ONLY_HERE` hoặc token không đúng định dạng cơ bản. Tạo token OA mới rồi thay giá trị đó trong file local; không dán token vào cuộc trò chuyện. Lưu file và tải lại trang CRM. Thông báo “Đã cấu hình” chỉ xác nhận các trường local hợp lệ, chưa kiểm tra token còn hiệu lực với Zalo.

Không nhập token vào `.env` của bản CLI mock. `automessage/zbs-crm.example.json` là mẫu cấu hình để tham khảo, không được dùng để gửi.

## 4. Xem trước và gửi

1. Bật Apache và MySQL trong XAMPP, đăng nhập tài khoản admin CRM.
2. Mở trang AutoMessage. Tìm người nhận theo tên/số, tích chọn tối đa **8** người cho mỗi lần thử. Có thể chọn tối đa 100 người để lưu bản nháp, nhưng luồng gửi thật giới hạn ở 8.
3. Ở **Loại nội dung**, chọn **Mẫu ZBS đã duyệt để gửi**, sau đó chọn mẫu tuyển sinh.
4. Có thể bấm **Bỏ số trùng, thiếu hoặc không hợp lệ** để dọn danh sách đã chọn. Hệ thống đọc lại Contact từ database, chuẩn hóa số (kể cả trường hợp thiếu số `0` đầu), giữ Contact được chọn đầu tiên cho mỗi số hợp lệ và liệt kê các Contact bị bỏ cùng lý do. Thao tác chỉ bỏ khỏi danh sách gửi trên màn hình, không xóa Contact hoặc sửa số trong CRM.
5. Bấm **Xem trước**. Server đọc lại Contacts, tự bỏ số trùng/thiếu/sai và các Contact không đủ điều kiện của mẫu/cấu hình local, rồi hiển thị số giữ lại và số bị bỏ. Mỗi người còn lại được kiểm tra tên, danh sách cho phép và tạo `template_data.student_name`. Nếu không còn ai đủ điều kiện, hệ thống không tạo mã xác nhận gửi. Lần gửi trực tiếp vẫn tối đa 8 người đủ điều kiện.
6. Tích ô xác nhận đã kiểm tra người nhận và điều kiện gửi. Bấm **Gửi qua Zalo**, đọc hộp xác nhận số người và đồng ý. Backend đọc lại Contact và cấu hình; nếu danh sách đã thay đổi sau xem trước, yêu cầu bị từ chối và cần xem trước lại.
7. Xem kết quả từng người. `API_ACCEPTED` nghĩa là Zalo nhận yêu cầu và trả `message_id`; chưa chứng minh đã giao đến điện thoại. `API_REJECTED` là lỗi API; `UNKNOWN_OUTCOME` cần đối soát trước khi thử lại; `SKIPPED_DUPLICATE` nghĩa là hệ thống đã thấy lần thử trước với cùng OA, mẫu và số.
8. Bấm **Kiểm tra đã nhận** để hỏi API trạng thái mà không gửi lại. `DELIVERED` nghĩa là Zalo báo đã giao đến điện thoại; `PENDING_DELIVERY` nghĩa là Zalo đã nhận nhưng chưa giao; `MESSAGE_NOT_FOUND` là Zalo không tìm thấy mã tin, cần đối soát. Nếu tra cứu lỗi, trạng thái trước đó được giữ nguyên.

Nhật ký local `automessage/runtime/zbs-crm-send.json` chỉ lưu Contact ID, 4 số cuối, tracking/message ID và trạng thái. Một lần `API_ACCEPTED` hoặc kết quả chưa chắc chắn sẽ chặn gửi lặp cho cùng OA/mẫu/số. Đừng xóa nhật ký để ép gửi lại trước khi đối soát.

Nếu Zalo trả `API_REJECTED` với mã `-133`, loại tin đó không được gửi từ **22:00 đến 07:00 giờ Việt Nam**. Không cần đổi số nhận hoặc xóa nhật ký. Sau 07:00, xem trước lại danh sách và gửi lại thủ công; nhật ký cho phép thử lại sau lỗi API bị từ chối. Không có cơ chế tự gửi lại.

## 5. Tự soạn nội dung

Chọn **Tự soạn bản nháp**, nhập nội dung hoặc chọn gợi ý, dùng `{{full_name}}`, rồi **Xem trước** hoặc **Lưu bản nháp**. Nút **Gửi qua Zalo** không hoạt động ở chế độ này. Với luồng ZBS qua số điện thoại, nội dung gửi phải theo cấu trúc mẫu đã được Zalo phê duyệt; trường tự soạn chỉ phục vụ chuẩn bị nội dung cho mẫu mới.

## Kiểm tra kỹ thuật, không gọi Zalo

```bat
C:\xampp\php\php.exe automessage\tests\zbs-crm.php
C:\xampp\php\php.exe automessage\tests\admin.php
node automessage\tests\admin-ui.cjs
```

Các kiểm tra này chỉ dùng dữ liệu giả và transport giả. Chúng không gửi tin, không đọc token local.
