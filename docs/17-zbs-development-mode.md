# Thử kết nối ZBS bằng một tin thật tới admin OA/App

Zalo có **development mode** cho API ZBS gửi qua SĐT. Chế độ này chỉ gửi thử tới **quản trị viên của App hoặc OA**, vẫn dùng template được duyệt và quyền **Gửi tin qua số điện thoại**. Đây là bước thử kết nối trước khi nối nút Gửi danh sách của CRM. [Tài liệu API development mode của Zalo](https://docs.zaloplatforms.com/docs/ZBS/gui-tin-template-qua-sdt/api-gui-tin-qua-sdt/api-gui-tin-su-dung-development-mode).

## Chuẩn bị trên tài khoản Zalo

1. Xác nhận OA, Zalo App và ZBS Account đã liên kết; App được OA cấp quyền **Gửi tin qua số điện thoại**. Xem [nhóm quyền ZBS](https://docs.zaloplatforms.com/docs/ZBS/bat-dau/gioi-thieu-ve-cac-nhom-quyen-thuoc-zbs-template-message).
   Nếu chưa rõ quyền: đăng nhập [Zalo Developers → Ứng dụng](https://developers.zalo.me/apps), mở đúng App ID và kiểm tra mục quyền/API được cấp, tìm **Gửi tin qua số điện thoại** cùng OA được ủy quyền. Kiểm tra liên kết App trong ZBS Account. Theo [bảng mã lỗi Zalo](https://docs.zaloplatforms.com/docs/ZBS/bang-ma-loi), `-138` là App thiếu quyền gửi SĐT; `-136` là App chưa liên kết ZBS; `-117` là App/OA không có quyền dùng template. Nếu quyền chưa được duyệt, hoàn tất yêu cầu cấp quyền trong cổng developer trước khi thử.
2. Xác nhận Template ID có trạng thái `ENABLE` và gửi được qua SĐT. Lấy **tên chính xác** và giá trị thử hợp lệ cho từng tham số của template. Nếu chưa rõ, xem chi tiết mẫu trong ZBS Account hoặc [API thông tin template](https://docs.zaloplatforms.com/docs/ZBS/quan-ly-template/template-api/api-lay-thong-tin-chi-tiet-template).
3. Lấy OA access token đã được cấp quyền cho App từ [API Explorer](https://developers.zalo.me/docs/api/official-account-api/xac-thuc-va-uy-quyen/cach-2-xac-thuc-voi-cong-cu-api-explorer/phuong-thuc-lay-oa-access-token-su-dung-cong-cu-api-explorer-post-5004) hoặc OAuth theo [hướng dẫn Zalo](https://zalo.solutions/business-message/guidelines/en/gui-api). Token có thể hết hạn; giai đoạn này cần thay token thủ công khi hết hạn. **Không gửi token/App Secret/OTP trong chat hoặc commit.**
4. Chọn **số di động của chính admin OA/App**, xác nhận người này đồng ý nhận một tin thử. Development mode không dành cho số bạn bè nếu họ không phải admin OA/App.

## Cấu hình local trên Windows

Mở Command Prompt ở `D:\PROJECT\cusc`, chạy:

```bat
mkdir automessage\local
copy automessage\zbs-dev.example.json automessage\local\zbs-dev.json
notepad automessage\local\zbs-dev.json
```

Trong bản sao local, điền OA ID, App ID, access token, Template ID, `admin_phone` và `template_data` **đúng tên tham số đã duyệt**. Ví dụ nếu mẫu yêu cầu `customer` thì dùng `"customer": "Tên thử phù hợp"`; xóa trường `YOUR_APPROVED_PARAMETER`. Đổi bốn cờ xác nhận thành `true` **chỉ sau khi kiểm tra đúng thực tế**. File trong `automessage/local/` đã bị Git ignore và thư mục `automessage` bị Apache từ chối truy cập HTTP.

Kiểm tra cú pháp/cấu hình cơ bản, **không gọi Zalo**:

```bat
C:\xampp\php\php.exe automessage\zbs-dev.php check
```

Sau khi đối chiếu người nhận, mẫu, quyền và mục đích gửi, chủ động gửi **một tin thật**:

```bat
C:\xampp\php\php.exe automessage\zbs-dev.php send-dev --confirm-admin-test
```

Lệnh gửi gọi đúng API ZBS tại `https://business.openapi.zalo.me/message/template` với `mode=development`, số admin, Template ID, `template_data` và tracking ID ngẫu nhiên. Kết quả `API_ACCEPTED` nghĩa là API nhận yêu cầu, **chưa chứng minh máy người nhận đã nhận tin**. `API_REJECTED` kèm mã lỗi cụ thể nghĩa là Zalo đã từ chối; sau khi sửa đúng nguyên nhân, có thể chủ động thử lại. `UNKNOWN_OUTCOME` cần đối soát; không tự chạy lại sau timeout để tránh gửi trùng. Phần mềm ghi trạng thái tối thiểu vào `automessage/runtime/zbs-dev-once.json` và chặn lần thử lặp cùng OA/App/mẫu/admin trong cùng ngày UTC nếu kết quả là `API_ACCEPTED` hoặc `UNKNOWN_OUTCOME`. Chỉ chạy lệnh gửi khi bạn đã kiểm tra nội dung và người nhận, vì đây là tin thật và có thể phát sinh phí theo mẫu/tài khoản.

Chương trình không in token, số điện thoại, nội dung tin hoặc response thô. Không dùng số điện thoại của Contacts thật trong file này trừ khi chính người nhận là admin OA/App và đủ điều kiện. File cấu hình chỉ dành cho máy local; nếu chia sẻ workspace, phải bảo vệ quyền đọc file ở hệ điều hành.

Nếu API trả mã lỗi: `-124` là token không hợp lệ; `-127` chỉ được gửi thử cho admin; `-135` liên quan quyền OA/gói gửi SĐT; `-138` là App thiếu quyền; `-1122` là thiếu tham số mẫu; `-131` là mẫu chưa được duyệt. Đối chiếu [bảng mã lỗi đầy đủ của Zalo](https://docs.zaloplatforms.com/docs/ZBS/bang-ma-loi). Không chạy lại lệnh ngay nếu gặp `UNKNOWN_OUTCOME`.

## Giới hạn hiện tại

Đây là thử **một người nhận admin qua CLI**, chưa nối với nút **Gửi qua Zalo** của CRM. Màn admin hiện cho nhập văn bản tự do; ZBS chỉ gửi nội dung của mẫu đã duyệt và các tham số được phép. Sau khi biết Template ID và tên tham số chính xác, cần sửa màn admin để chọn mẫu, điền tham số, kiểm tra điều kiện từng người, tạo hàng đợi và nhật ký trước khi cho gửi danh sách. Chưa có OAuth refresh token hoặc webhook xác nhận giao tin; bản thử sử dụng token cấp thủ công. Không mở chế độ gửi thường bằng cách bỏ `mode=development` trong mã.
