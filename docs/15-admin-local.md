# Giao diện admin trên local

Màn hình đọc Contacts thật theo từng trang cho admin; bản CLI mock cũ vẫn sử dụng fixture giả. Không dùng Zalo_Data.txt làm nguồn của màn hình này. Luồng gửi mẫu ZBS từ CRM đã được bổ sung sau đó; xem [hướng dẫn hiện hành](18-crm-zbs-local.md).

## Cách mở

1. Bật Apache và MySQL trong XAMPP, đăng nhập `http://cusc.local/` bằng tài khoản admin của CRM.
2. Mở menu chính bên trái (biểu tượng ba gạch), chọn **Send Auto Message Zalo** cùng cấp với **CÔNG CỤ**. Hoặc mở trực tiếp:
   `http://cusc.local/index.php?module=Vtiger&parent=Settings&view=AutoMessage`
3. Tìm theo tên, số điện thoại hoặc tổ chức. Ô **Trường THPT / Tổ chức liên kết** là bộ lọc riêng: nhập một phần tên trường/tổ chức rồi bấm **Tìm kiếm**. Có thể kết hợp với tìm kiếm chung, nhiều trạng thái và tùy chọn chỉ liên hệ có số điện thoại. Bấm **Xóa bộ lọc** để trở về danh sách đầy đủ. Mỗi trang hiển thị tối đa 25 liên hệ; lựa chọn để gửi được giữ khi chuyển trang nhưng vẫn giới hạn 100 người. **Chọn toàn bộ kết quả lọc** dành cho việc chọn người nhận, tối đa 100 Contact. **Kiểm tra trùng toàn bộ kết quả lọc** kiểm tra mọi Contact khớp bộ lọc, kể cả ở các trang khác và khi có hơn 100 kết quả; thao tác này không chọn người nhận. Nếu vừa sửa ô tìm kiếm hoặc THPT, cần bấm **Tìm kiếm** trước khi chọn hoặc kiểm tra toàn bộ.
4. Soạn nội dung hoặc chọn gợi ý. Biến `{{full_name}}` được thay bằng họ tên từng liên hệ khi xem trước. Các gợi ý không phải template đã được Zalo duyệt.
5. Bấm **Xem trước** để kiểm tra từng người và nội dung. Bấm **Lưu bản nháp** nếu muốn tải lại trang mà vẫn còn lựa chọn.
6. **Gửi qua Zalo** chỉ bật khi chọn mẫu ZBS đã duyệt, cấu hình local sẵn sàng, danh sách tối đa 8 người đã xác nhận, đã xem trước và tích ô xác nhận. Bản nháp tự soạn vẫn không thể gửi nguyên văn.

Bản nháp **nội dung tự soạn** lưu trong session PHP theo ID admin, chỉ gồm ID liên hệ, nội dung và thời điểm lưu. Không lưu bản sao tên/SĐT vào bản nháp. Bản nháp này có thể mất khi đăng xuất, phiên hết hạn hoặc chuyển trình duyệt. Bấm **Xóa bản nháp đã lưu** để xóa bản nháp trong phiên hiện tại. **Chiến dịch nháp ZBS** là chức năng riêng, lưu trong database theo [hướng dẫn chiến dịch](20-campaign-drafts-local.md).

SĐT ưu tiên `mobile`, sau đó `phone`; nếu có cả hai thì hiển thị cả hai. Có SĐT chưa xác minh được tài khoản Zalo, UID, sự đồng ý nhận tin hoặc điều kiện gửi. Chọn vào bản nháp không tự ghi nhận consent. Liên hệ bị xóa sẽ không xuất hiện; các ID được kiểm tra lại khi preview/save.

Số di động Việt Nam có 9 chữ số và bắt đầu bằng 3, 5, 7, 8 hoặc 9 được tự thêm `0` trước khi kiểm tra định dạng; ví dụ `912345678` được hiểu là `0912345678` rồi chuyển sang dạng API `84912345678`. Trường hợp khác vẫn bị từ chối nếu sai định dạng. Màn hình hiện **Số dùng để gửi** cho trường hợp được bổ sung `0`. Bước chuẩn hóa chỉ dùng trong ứng dụng, **không sửa giá trị `mobile`/`phone` trong database**.

Sau khi chọn Contact, bấm **Kiểm tra trùng số nhận trong danh sách**. Hệ thống đọc lại các Contact đã chọn từ CRM, chuẩn hóa số nhận (`mobile` ưu tiên, `phone` dự phòng), rồi liệt kê từng nhóm trùng và Contact thiếu/sai số. Bài kiểm tra này không yêu cầu chọn mẫu ZBS, không ghi database và không gọi Zalo. Nó chỉ kiểm tra trùng **trong lựa chọn hiện tại**; Dry Run còn có kiểm tra đối chiếu với Contact khác trong CRM.

Nếu cần kiểm tra toàn bộ kết quả tìm kiếm, bấm **Kiểm tra trùng toàn bộ kết quả lọc** ngay dưới bộ lọc. Backend đọc liên tục mọi Contact khớp điều kiện, không bị giới hạn 25 dòng/trang hay 100 người được chọn để gửi. Kết quả liệt kê nhóm trùng và Contact có số nhận thiếu/sai. Ví dụ bộ lọc trả 302 Contact thì báo cáo kiểm tra đủ 302 Contact. Nút này không thay đổi lựa chọn hiện có, không sửa dữ liệu và không gửi Zalo. Các số chỉ được đối chiếu với nhau **trong tập kết quả lọc**; để so với Contact khác ngoài tập này, dùng Dry Run trên danh sách đã chọn.

Sau khi kiểm tra, bấm **Tải CSV kết quả kiểm tra** để lấy các dòng cần xử lý: nhóm trùng và Contact thiếu/sai số, kèm ID, tên, số gốc và số nhận chuẩn hóa nếu có. File được tạo trong trình duyệt từ báo cáo vừa xem, không gọi lại API; đổi bộ lọc sẽ xóa báo cáo cũ. Nếu mới sửa ô tìm kiếm mà chưa áp dụng, cần bấm **Tìm kiếm** và kiểm tra lại trước khi tải. CSV có BOM UTF-8, ký tự công thức ở đầu dữ liệu Contact được vô hiệu hóa để mở an toàn hơn trong bảng tính. File chứa dữ liệu liên hệ thật, chỉ lưu/chia sẻ theo quyền của đơn vị.

## Tích hợp và dữ liệu

- Route theo cơ chế Vtiger: `modules/Settings/Vtiger/views/AutoMessage.php` và `actions/AutoMessage.php`. Tái sử dụng đăng nhập CRM, quyền admin, quyền đọc Contacts và CSRF của CRM; endpoint dùng POST.
- Phần nghiệp vụ mới: `automessage/src/Admin.php`; phần HTML nội bộ: `automessage/ui/admin.php`.
- JS/CSS ở `layouts/v7/modules/Settings/Vtiger/resources/AutoMessage.*` để Apache có thể phục vụ tài nguyên tĩnh. Thư mục `automessage` tiếp tục bị chặn HTTP bằng `.htaccess`.
- Menu chính thêm một mục admin **Send Auto Message Zalo** vào `layouts/v7/modules/Vtiger/partials/SidebarAppMenu.tpl`. Không đăng ký menu bằng cách ghi database.
- Bộ lọc THPT đọc tên Organization đang liên kết với Contact (`contactdetails.accountid → account.accountname`) và chỉ lấy Organization chưa xóa. CRM chưa có trường THPT riêng, nên Contact chưa liên kết Organization sẽ không khớp; Organization không phải trường học vẫn có thể khớp theo tên. Bộ lọc được lưu trong snapshot của chiến dịch. Dùng prepared parameters, phân trang, bỏ bản ghi đã xóa. Không migration, seed, sửa Contacts hoặc đăng ký workflow tự gửi.
- Khi mở chi tiết chiến dịch, mục **Bộ lọc khi tạo** hiển thị lại tên THPT / Tổ chức cùng các điều kiện tìm kiếm khác đã lưu trong snapshot. Danh sách người nhận vẫn là các Contact được chọn và chốt tại thời điểm tạo chiến dịch.
- Dữ liệu người nhận nằm trong bộ nhớ trang, không dùng localStorage. Endpoint và trang đặt `Cache-Control: no-store`. Module không tự ghi log tên/SĐT; tránh bật log SQL DEBUG của CRM khi dùng dữ liệu thật vì logger lõi có thể ghi tham số tìm kiếm.

## Kiểm tra

Tại thư mục gốc dự án:

```bat
C:\xampp\php\php.exe automessage\tests\run.php
C:\xampp\php\php.exe automessage\tests\admin.php
node automessage\tests\admin-ui.cjs
```

Hai bộ kiểm tra admin dùng dữ liệu giả, không gọi database hoặc Zalo. Bộ JS kiểm tra trạng thái giao diện bằng DOM giả, không thay thế kiểm tra hình thức trên trình duyệt.

Kiểm tra tùy chọn trên database local (chỉ đọc tối đa một trang và liên hệ được chọn, output chỉ có số lượng/trạng thái):

```bat
C:\xampp\php\php.exe automessage\tests\check-local-admin.php --read-local-contacts
```

Kết quả `school_filter: OK` nghĩa là truy vấn bộ lọc riêng đã tìm được Contact theo Organization trên database local; không kiểm chứng Organization đó thực sự là THPT.

Để kiểm tra riêng khả năng quét toàn bộ Contact đang hoạt động trên database local mà không in tên hoặc số điện thoại, chạy:

```bat
C:\xampp\php\php.exe automessage\tests\check-local-admin.php --scan-all-local-contacts
```

Lệnh này chỉ đọc nhưng sẽ quét toàn bộ tập Contact đang hoạt động; kết quả gồm tổng số đã kiểm tra và số nhóm trùng/Contact thiếu hoặc sai số. Nút trên giao diện dùng đúng bộ lọc đang hiển thị để thu hẹp tập quét.

Kiểm tra thủ công sau đăng nhập: chọn một dòng → trang sau → chọn thêm → quay lại → xem trước → lưu → tải lại trang. Tài khoản thường không mở được route; chế độ tự soạn vẫn không bật nút gửi.

## Gửi qua OA trên local

Luồng gửi trực tiếp mẫu ZBS qua SĐT hiện dùng token cập nhật thủ công, giới hạn 8 người mỗi lần và ghi kết quả API riêng. Xem [cấu hình và cách gửi](18-crm-zbs-local.md). Luồng **chiến dịch ZBS** đã có hàng đợi lưu trong database và worker riêng, nhưng cờ gửi thật trên local đang tắt; xem [hướng dẫn chiến dịch](20-campaign-drafts-local.md). Chưa có OAuth tự làm mới token hoặc webhook. Không tự gửi các bản nháp cũ khi vừa cấu hình OA. Nội dung sự kiện có thể thuộc loại tin khác với tư vấn/giao dịch và phải kiểm tra riêng.
