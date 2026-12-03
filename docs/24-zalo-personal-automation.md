# Tự động hóa gửi tin nhắn Zalo cá nhân qua zca-js

## 1. Tổng quan kiến trúc

Thành phần tự động hóa Zalo cá nhân được phát triển dựa trên thư viện mã nguồn mở [`zca-js`](https://github.com/RFS-ADRENO/zca-js) (phiên bản `2.3.0`), tách biệt thành microservice Node.js nội bộ kết nối với CUSC Vtiger CRM qua bridge HTTP bảo mật (`127.0.0.1`, cổng `18765`, xác thực `Bearer Token`).

```
[ CRM Web UI / CLI Worker ]
            │  (HTTP Localhost + Token Auth)
            ▼
[ Node.js Personal Bridge (server.mjs + core.mjs) ]
            │  (zca-js v2.3.0 Client)
            ▼
   ┌───────────────────────┐
   │  Zalo Web APIs / WSS  │
   └───────────────────────┘
```

### Các API chính của `zca-js` được tích hợp:
1. **`zalo.loginQR({qrPath})` & `zalo.login(session)`**: Đăng nhập bằng mã QR và tự động lưu phiên (`cookie`, `imei`, `userAgent`) vào `automessage/local/personal-session.json` để phục hồi phiên khi khởi động lại.
2. **`api.findUser(phoneNumber)`**: Tra cứu số điện thoại lấy định danh duy nhất (Zalo UID), tên hiển thị (`displayName` / `zName`) và ảnh đại diện.
3. **`api.getAllFriends()`**: Lấy danh sách bạn bè hiện tại để xác định mối quan hệ bạn bè của từng Contact trong CRM.
4. **`api.sendMessage(message, threadId)`**: Gửi tin nhắn cá nhân hóa với nội dung văn bản chèn tên `{{full_name}}`, hỗ trợ định dạng và hình ảnh/tập tin đính kèm (`attachments`).
5. **`api.sendFriendRequest(msg, userId)`**: Tự động gửi lời mời kết bạn kèm lời chào tùy chỉnh tới Contact chưa có trong danh bạ Zalo.
6. **`api.getFriendRequestStatus(userId)`**: Kiểm tra trạng thái lời mời kết bạn (chờ phản hồi, đã chấp nhận, hoặc đã là bạn bè).
7. **`api.listener`**: Lắng nghe tin nhắn phản hồi từ học viên/khách hàng qua kết nối WebSocket trực tiếp, ghi nhận vào hộp thư đến local (`personal-inbox.json`) và kích hoạt tự động trả lời (Auto-reply) nếu được cấu hình.

---

## 2. Các tính năng tự động hóa mới được bổ sung

### 2.1. Chiến dịch gửi tin nhắn tự động theo hàng đợi (`CampaignPersonalWorker`)
- Mở rộng hệ thống chiến dịch CRM (`cusc_am_campaign`) hỗ trợ kênh `ZALO_PERSONAL`.
- Admin có thể chọn tới 100 Contact trực tiếp từ CRM, soạn nội dung có `{{full_name}}`, xem trước danh sách, rồi bấm **Lưu chiến dịch Zalo cá nhân**. Không cần đưa Contact vào danh sách thử. Tùy chọn gửi người chưa kết bạn được lưu cùng chiến dịch và dùng khi worker gửi từng tin.
- Nút **Gửi qua Zalo cá nhân** cũng hỗ trợ 4–100 Contact sau khi xem trước và xác nhận. Một lần bấm tạo chiến dịch và xếp hàng; CRM xử lý từng Contact qua các request riêng, cách nhau 2,5 giây. Nếu đóng trang, các tin còn chờ vẫn nằm trong database; mở chiến dịch và bấm **Tiếp tục gửi chiến dịch Zalo cá nhân** sau khi kiểm tra trạng thái.
- Snapshot người nhận được lưu trữ an toàn trong `cusc_am_recipient` với nội dung cá nhân hóa riêng cho từng người.
- Khi xếp hàng, CRM kiểm tra tài khoản Zalo hiện tại khớp tài khoản tạo chiến dịch. Worker dùng tài khoản đó, xác minh người nhận qua số điện thoại và ghi kết quả từng tin.
- **Worker hàng đợi tự động**:
  - Có thể chạy trong CLI daemon hoặc qua chuỗi request ngắn từ trang CRM đang mở. Mỗi request của CRM chỉ nhận một Contact từ hàng đợi; đóng trang thì các Contact chưa xử lý vẫn ở trạng thái `PENDING`.
  - Xử lý từng Contact theo cơ chế atomic claim trong database (`CampaignQueue::claim`).
  - Giãn cách 2,5 giây giữa các tin; mỗi lượt CLI xử lý tối đa 10 người. Mỗi kết quả của một Contact được ghi riêng, kể cả `UNKNOWN_OUTCOME` và `API_REJECTED`; các Contact còn chờ vẫn tiếp tục. Cùng một lần thử không được gửi lại tự động.
  - Ghi nhận trạng thái `API_ACCEPTED`, `SKIPPED_DUPLICATE` hoặc `API_REJECTED` kèm mã như `STRANGER_BLOCKED`, `NOT_FRIEND`, `NOT_FOUND`.

### 2.2. Tự động gửi lời mời kết bạn (`Auto Friend Request`)
- Với tối đa 100 Contact đã chọn, nút **Chỉ gửi lời mời kết bạn** xử lý 3 người mỗi request trong phiên trình duyệt đang mở; nút này không gửi tin nhắn. Bridge kiểm tra danh sách bạn bè trước từng lời mời. Nếu không đọc được danh sách nhưng đã tìm được UID, bridge vẫn thử lời mời; Zalo có thể trả mã đã là bạn bè.
- Có thể tích **Khi bấm gửi tin, thử mời kết bạn trước** để chạy bước này trong luồng gửi. Lỗi kết bạn của một Contact được ghi riêng, nhưng bước gửi tin vẫn được thử cho Contact đó nếu đã qua xem trước. Tin cho người chưa kết bạn phụ thuộc tùy chọn gửi người lạ và quyền nhận tin của đối phương.
- Admin có thể tùy chỉnh lời chào (ví dụ: *"Xin chào {{full_name}}, mình là tư vấn viên từ CUSC, xin phép kết nối để hỗ trợ bạn thông tin khóa học"*).
- Hệ thống tra cứu UID qua `findUser`, gọi `sendFriendRequest` khi cần và ghi nhận kết quả (`REQUEST_SENT`, `ALREADY_FRIEND`, `ALREADY_REQUESTED`, `BLOCKED`, `UNKNOWN_OUTCOME`). Nhật ký local chặn lời mời lặp cho cùng tài khoản gửi và số nhận. Nếu đóng trình duyệt, các nhóm chưa xử lý không tự chạy tiếp; có thể mở lại danh sách và thao tác lại sau khi đối soát kết quả.

### 2.3. Hỗ trợ gửi tin cho người chưa kết bạn (`Stranger Messaging`)
- Khả năng nhận tin từ người chưa kết bạn phụ thuộc quyền riêng tư của tài khoản nhận và phản hồi từ Zalo.
- Khi bật tùy chọn **Cho phép gửi tới người chưa kết bạn**:
  - Hệ thống bỏ qua bước chặn cứng `NOT_FRIEND` và gửi tin nhắn trực tiếp qua UID.
  - Nếu Zalo từ chối tin nhắn từ người lạ, bridge trả `STRANGER_BLOCKED`; worker ghi `API_REJECTED` kèm mã lỗi cho Contact đó và tiếp tục người kế tiếp.

### 2.4. Hộp thư đến & Tự động trả lời (`Listener & Auto-Reply`)
- Service tự động kích hoạt `api.listener` để nhận các tin nhắn đến theo thời gian thực.
- Các tin nhắn phản hồi từ học viên được lưu vào `automessage/local/personal-inbox.json`.
- Có thể xem ngay trên CRM bằng nút **Xem tin nhắn phản hồi (Inbox)**.
- Khi cấu hình `auto_reply.enabled: true` trong file cấu hình local, bridge sẽ tự động gửi phản hồi cảm ơn hoặc hướng dẫn ngay khi học viên nhắn tin lại.

---

## 3. Hướng dẫn vận hành

### Bước 1: Khởi động dịch vụ Node.js local
Mở terminal tại thư mục `automessage/personal`:
```powershell
cd D:\PROJECT\cusc\automessage\personal
npm.cmd run start
```

### Bước 2: Đăng nhập Zalo cá nhân
1. Trên giao diện CRM (**Send Auto Message Zalo**), chọn **Loại nội dung**: `Zalo cá nhân (thử nghiệm local)`.
2. Bấm **Kết nối bằng QR** và quét mã QR hiển thị trên màn hình bằng ứng dụng Zalo trên điện thoại.
3. Sau khi xác nhận trên điện thoại, bấm **Kiểm tra kết nối cá nhân** để thấy trạng thái `Đã đăng nhập tài khoản cá nhân`.

### Bước 3: Soạn nội dung & Quản lý kết bạn
1. Lọc và chọn danh sách Contact cần gửi tin nhắn.
2. Nếu Contact chưa là bạn bè:
   - Bấm **Chỉ gửi lời mời kết bạn** nếu chỉ muốn xử lý lời mời. Giữ trang mở; bảng tổng hợp cuối lượt hiển thị trạng thái và lỗi của từng Contact. Muốn gửi cả tin, dùng luồng xem trước và **Gửi qua Zalo cá nhân**.
   - Hoặc giữ chọn **Cho phép gửi tới người chưa kết bạn** nếu muốn gửi trực tiếp hoặc qua chiến dịch.

### Bước 4: Gửi từ CRM hoặc chạy qua CLI Worker
Sau khi chọn 1–100 Contact, bấm **Xem trước**, tích xác nhận rồi bấm **Gửi qua Zalo cá nhân**. CRM tạo hàng đợi và xử lý từng người khi trang còn mở. Có thể tích tùy chọn mời kết bạn trước khi bấm gửi; lỗi kết bạn không tự loại người đó khỏi bước gửi tin. Cột **Gửi Zalo cá nhân** ở danh sách Contact hiển thị lượt hiện tại hoặc chiến dịch gần nhất sau khi tải lại; bảng tổng hợp tách quan hệ, lời mời và tin nhắn, kể cả lỗi. Mỗi chiến dịch mới là một lượt gửi mới dù số và nội dung giống chiến dịch cũ; retry trong cùng chiến dịch giữ khóa chống gửi trùng. Nếu đóng trang giữa chừng, mở lại chiến dịch và bấm nút tiếp tục gửi.

Nếu muốn dùng CLI thay cho trang CRM:
1. Bấm **Lưu chiến dịch Zalo cá nhân** để tạo chiến dịch nháp.
2. Vào phần **4. Chiến dịch và kết quả**, chọn chiến dịch vừa tạo và bấm **Xếp hàng gửi Zalo cá nhân**.
3. Chạy lệnh worker trên PowerShell để xử lý một lượt:
```powershell
cd D:\PROJECT\cusc
C:\xampp\php\php.exe automessage\campaign-worker.php run <CAMPAIGN_ID> --confirm-real-send
```
Hoặc tự động xử lý chiến dịch đang chờ:
```powershell
C:\xampp\php\php.exe automessage\campaign-worker.php run-next --confirm-real-send
```
Nếu muốn admin chỉ cần bấm xếp hàng trên CRM, hãy mở thêm một cửa sổ PowerShell và giữ daemon local chạy trước khi xếp hàng:
```powershell
C:\xampp\php\php.exe automessage\personal-daemon.php --confirm-real-send
```
Daemon chỉ lấy chiến dịch Zalo cá nhân đang chờ và tiếp tục các Contact khác khi một người lỗi. Lỗi toàn cục như mất kết nối tài khoản sẽ dừng tiến trình. Dừng thủ công bằng `Ctrl+C`. Kiểm tra nội dung, danh sách người nhận và tài khoản gửi trước khi chạy daemon.

### Bộ lọc nâng cao
Trên CRM, **Thêm điều kiện lọc** dùng cùng 12 toán tử và logic **thỏa tất cả / thỏa bất kỳ** trong `mail_filters.php`. Các trường hiện có trên màn này gồm họ tên, số di động, điện thoại, email, Trường/Account, trạng thái và trạng thái chi tiết. Bộ lọc áp dụng cho phân trang, chọn toàn bộ kết quả và kiểm tra số trùng; phần chọn toàn bộ và chiến dịch cá nhân giới hạn 100 Contact.

### Bước 5: Kiểm tra kết nối và trạng thái
Kiểm tra bridge cá nhân qua CLI:
```powershell
C:\xampp\php\php.exe automessage\campaign-worker.php check-personal
```

---

## 4. Kiểm thử ngoại tuyến (Automated Test Suite)

Tất cả các tính năng đều có bài kiểm tra tự động chạy ngoại tuyến với dữ liệu mock, không gửi dữ liệu thật ra ngoài:

```powershell
# Kiểm thử thư viện Node core và zca-js gateway:
cd D:\PROJECT\cusc\automessage\personal
npm.cmd test

# Kiểm thử PHP Personal CRM client:
cd D:\PROJECT\cusc
C:\xampp\php\php.exe automessage\tests\personal-crm.php

# Kiểm thử Campaign Personal Worker:
C:\xampp\php\php.exe automessage\tests\campaign-personal-worker.php

# Kiểm thử Giao diện CRM (CSRF, XSS, Buttons):
node automessage\tests\admin-ui.cjs
```
