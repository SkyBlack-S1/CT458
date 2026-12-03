# Chiến dịch nháp AutoMessage trên local

## Đã triển khai

Nếu đã xác minh đơn giá của một mẫu trên tài khoản ZBS, có thể thêm `"unit_price_vnd": 800` (thay `800` bằng giá đang áp dụng) vào object mẫu đó trong `automessage/local/zbs-crm.json`. Dry Run và chi tiết chiến dịch hiển thị `số READY × đơn giá`. Đây là ước tính theo **giá cấu hình hiện tại**, không phải hóa đơn hoặc cam kết từ Zalo; số READY chỉ phản ánh điều kiện kỹ thuật local. Nếu không điền giá, giao diện ghi rõ chưa có đơn giá.

Trong mục **Send Auto Message Zalo** cùng cấp với **CÔNG CỤ** ở menu chính, admin lọc/chọn Contact, chọn mẫu ZBS đã duyệt, đặt tên và bấm **Lưu chiến dịch nháp**. CRM đọc lại Contact trước khi lưu. Hệ thống tạo một snapshot gồm ID Contact, tên, trạng thái CRM, số gốc/số chuẩn hóa, tham số mẫu và lý do loại. Snapshot có tối đa 100 Contact. Trạng thái chiến dịch là `DRAFT`; **thao tác tạo không gửi Zalo**.

Ba bảng mới `cusc_am_campaign`, `cusc_am_recipient`, `cusc_am_event` được tạo bởi [migration](../migrations/20261027_campaign_drafts.sql). Migration đã chạy trên database local `cusc_db_bk_170326`; số chiến dịch ngay sau khi chạy là 0. Các bảng CRM hiện có không bị sửa. Cần sao lưu database và chạy migration trên môi trường khác trước khi dùng tính năng ở đó.

Ví dụ chạy migration trên một database test đã tạo sẵn trong PowerShell (đổi tên DB theo môi trường, `-p` hỏi mật khẩu):

```powershell
Get-Content -LiteralPath 'automessage/migrations/20261027_campaign_drafts.sql' -Raw -Encoding UTF8 |
  & 'C:\xampp\mysql\bin\mysql.exe' -u root -p -D cusc_automessage_test
```

Trong một chiến dịch, unique key `(campaign_id, dedupe_key)` chặn tạo hai người nhận `READY` cho cùng số chuẩn hóa. Người bị loại do trùng vẫn có hàng riêng để đối soát. Các mã lý do hiện gồm `SAME_NORMALIZED_PHONE`, `NOT_ALLOWLISTED`, `INVALID_NAME`, `MISSING_PHONE`, `INVALID_PHONE`. Không có token OA trong ba bảng mới.
Nhật ký gửi JSON dùng khóa riêng theo ID chiến dịch, OA, mẫu và số chuẩn hóa. Do đó worker không gửi lặp trong cùng chiến dịch; một chiến dịch mới do admin chủ động tạo có thể gửi đến cùng số. Luồng gửi trực tiếp cũ giữ khóa chống trùng riêng của nó.
Trình duyệt sinh mã yêu cầu ngẫu nhiên cho thao tác lưu; nếu gửi lại cùng yêu cầu sau lỗi mạng, backend trả về bản nháp đã lưu. Dùng cùng mã với nội dung khác bị từ chối. Mã này đồng thời là ID chiến dịch, không phải thông tin xác thực.

`CampaignQueue` có lõi trạng thái giao dịch để xếp hàng, lấy một job, ghi kết quả và chuyển job bỏ dở sang `UNKNOWN_OUTCOME`. `CampaignZbsWorker` nối lõi này với adapter ZBS hiện có và giữ cùng tracking ID giữa hàng đợi và request. Bộ test dùng transport giả lập để kiểm tra API accepted/rejected; không gọi mạng.

**Gửi chiến dịch mặc định đang tắt.** Chỉ khi `campaign_send_enabled` được bật rõ ràng trong bản sao local của `zbs-crm.example.json`, UI mới hiện nút **Xếp hàng gửi ZBS thật**. Nút đó chỉ đổi trạng thái sang `QUEUED`, chưa gọi Zalo. Sau khi người vận hành chạy `campaign-worker.php run-next --confirm-real-send` hoặc một tác vụ định kỳ tương đương, worker mới xử lý tối đa `campaign_batch_size` (1–8) người trong một lượt. Worker dừng lượt khi có lỗi, hạn chế hoặc kết quả không rõ. Trước mỗi lần gửi, worker kiểm tra lại allowlist, mẫu và snapshot; một số không hợp lệ sẽ bị bỏ qua mà không gọi Zalo. Không được tự động gửi lại `UNKNOWN_OUTCOME`.

Lệnh kiểm tra an toàn:

```powershell
C:\xampp\php\php.exe automessage\campaign-worker.php check
```

Lệnh sau **có thể gửi tin thật và phát sinh phí** sau khi admin đã xếp hàng, bật cờ local và tự chạy lệnh:

```powershell
C:\xampp\php\php.exe automessage\campaign-worker.php run-next --confirm-real-send
```

Nếu worker bị tắt giữa lúc xử lý, kiểm tra trạng thái trên CRM và nhật ký nhà cung cấp trước. Sau khi chắc chắn job đã vượt ngưỡng chờ phù hợp, lệnh dưới đây chỉ đánh dấu job `PROCESSING` cũ thành `UNKNOWN_OUTCOME`; **không gửi lại**. Ví dụ ngưỡng 300 giây, thay ID bằng ID chiến dịch thực tế:

```powershell
C:\xampp\php\php.exe automessage\campaign-worker.php recover <campaign_id> 300 --confirm-reconciliation
```

Chỉ dùng khi worker không còn xử lý job đó; kết quả `UNKNOWN_OUTCOME` cần đối chiếu trên Zalo trước khi có bất kỳ quyết định gửi lại nào.

Mã đối soát trạng thái giao tin của chiến dịch đã được kiểm thử với phản hồi giả lập, nhưng `campaign_status_lookup_enabled` **mặc định tắt**. Endpoint tra cứu của mã cũ chưa được xác minh bằng tài liệu API hiện hành hoặc thử với OA thật, nên chưa dùng kết quả đó làm bằng chứng giao tin trong vận hành. [Hướng dẫn Zalo về gửi qua API](https://zalo.solutions/blog/gui-api/rrzepi6v8x0yrrlhnvlbogkh) mô tả webhook `user_received_message` với `delivery_time` là bằng chứng tin đến thiết bị. Tích hợp webhook cần cấu hình URL nhận công khai và xác minh nguồn sự kiện trước khi bật.

Admin có thể **Tạm dừng**, **Tiếp tục** hoặc **Hủy các tin chưa gửi** trong chi tiết chiến dịch. Worker chỉ lấy job mới khi chiến dịch là `QUEUED`. Tạm dừng và hủy không thu hồi được request đã bắt đầu; job đang xử lý vẫn được lưu kết quả, hoặc được đánh dấu `UNKNOWN_OUTCOME` khi đối soát sau sự cố. Hủy không tự gửi lại job. Để admin chỉ cần xếp hàng trên UI rồi hệ thống tự xử lý, cần cấu hình một tiến trình định kỳ trên máy local chạy lệnh `run-next`. Hiện chưa có tác vụ định kỳ được đăng ký tự động. Khi mở chi tiết chiến dịch, giao diện hỏi lại database mỗi 15 giây trong lúc trang đang hiển thị; độ trễ cập nhật có thể đến 15 giây.

Nếu muốn thử tự động xử lý trên Windows local sau khi đã rà lại người nhận, mẫu và bật cờ cấu hình, mở **Task Scheduler → Create Task**: đặt trigger lặp mỗi 1 phút, action **Start a program** với chương trình `C:\xampp\php\php.exe`, arguments `D:\PROJECT\cusc\automessage\campaign-worker.php run-next --confirm-real-send`, **Start in** `D:\PROJECT\cusc`. Trong Settings chọn **Do not start a new instance** khi task trước còn chạy. Dùng một tài khoản Windows có quyền đọc cấu hình local, rồi kiểm tra lịch sử task và kết quả chiến dịch. Tác vụ này có thể gửi tin thật và phát sinh phí mỗi lần chạy; không đăng ký task trước khi sẵn sàng thử nghiệm. Cờ `campaign_send_enabled=false` hiện giữ worker không gửi dù lệnh được gọi.
Dry Run quét các Contact còn hoạt động để cảnh báo khi một Contact đã chọn có cùng số chuẩn hóa với hồ sơ khác trong CRM, kể cả số nằm trong trường `phone` thay vì `mobile`. Đây là kiểm tra chỉ đọc; hệ thống không tự gộp hoặc xóa hồ sơ.

Admin xem lịch sử chiến dịch và tải CSV gồm cả hàng `READY`, `PENDING`, `CANCELLED`, `API_ACCEPTED`, `API_REJECTED`, `UNKNOWN_OUTCOME`, `SKIPPED_DUPLICATE`, `NOT_ELIGIBLE` nếu các trạng thái này phát sinh. CSV có dấu BOM UTF-8 và chặn công thức bảng tính bắt đầu bằng `=`, `+`, `-`, `@`. Chưa chạy worker gửi thật từ chiến dịch trong lượt phát triển này.

Trang tóm tắt Contact có khu vực **Lịch sử hoạt động và Zalo**, ghép thay đổi CRM từ ModTracker với sự kiện chiến dịch của đúng Contact. Endpoint chỉ đọc kiểm tra quyền DetailView của bản ghi. Giao diện kiểm tra lại mỗi 15 giây khi trang đang hiển thị. Trạng thái của mỗi sự kiện chiến dịch được đọc từ nhật ký bất biến; `READY` được diễn giải là đã chốt vào chiến dịch nháp, chưa gửi, kể cả sau khi recipient có trạng thái mới.

## Kiểm thử

```powershell
C:\xampp\php\php.exe automessage\tests\campaign-store.php --mysql-test
C:\xampp\php\php.exe automessage\tests\check-local-admin.php --read-local-contacts
node automessage\tests\admin-ui.cjs
C:\xampp\php\php.exe automessage\tests\contact-history.php
node automessage\tests\contact-history-ui.cjs
C:\xampp\php\php.exe automessage\tests\contact-duplicates.php
```

Test đầu tiên dùng database **`cusc_automessage_test`** riêng, tạo và xóa đúng các hàng synthetic của lần chạy test. Database test cần được tạo trước và chạy migration. Test không gọi Zalo. Smoke test thứ hai chỉ đọc database CRM local, không in tên/số điện thoại.

## Giới hạn hiện tại

- `READY` chỉ có nghĩa là qua kiểm tra kỹ thuật của mẫu và allowlist local. Chưa chứng minh sự đồng ý, sự kiện giao dịch hoặc việc tin có thể được giao.
- Nút **Gửi qua Zalo** hiện vẫn là luồng thử local cũ, giới hạn 8 Contact và nhật ký JSON. Nó **chưa tiêu thụ chiến dịch nháp**. Không mô tả một chiến dịch `DRAFT` là đã gửi.
- Chưa có tác vụ định kỳ được cài trên máy hoặc callback/webhook. Adapter worker và truy vấn trạng thái chiến dịch mới chỉ được kiểm thử với transport giả lập, chưa chạy với Zalo thật. Polling hiện chỉ cập nhật dữ liệu đã lưu trong DB, chưa tự đối soát trạng thái giao tin với Zalo. Lịch sử Contact chưa hợp nhất ghi chú ModComments hoặc nhật ký ZBS JSON cũ. `API_ACCEPTED` không có nghĩa là đã giao đến điện thoại.
- Admin thao tác với chiến dịch; quyền nhân viên/phê duyệt riêng chưa có.
