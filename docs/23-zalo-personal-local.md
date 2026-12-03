# Zalo cá nhân trên CRM local

## Trạng thái và giới hạn

Đã thêm dịch vụ Node riêng dùng `zca-js` 2.3.0, bridge chỉ lắng nghe `127.0.0.1`, các thao tác đăng nhập QR, trạng thái, tra người nhận và gửi tin, cùng luồng chọn/xem trước/gửi trong trang **Send Auto Message Zalo** của CRM. Dịch vụ tìm UID từ số điện thoại bằng `findUser`; có thể gửi tới Contact chưa kết bạn khi chọn tùy chọn cho phép người lạ. Giao diện CRM xếp hàng mọi lượt gửi **1–100 Contact** để lưu trạng thái từng người trong database. Không cần đưa Contact vào danh sách thử trước. Tài khoản gửi luôn là tài khoản cá nhân đang đăng nhập QR trên bridge local; khả năng gửi đến người lạ phụ thuộc cài đặt nhận tin của họ và phản hồi Zalo.

`zca-js` tự mô tả là API không chính thức, mô phỏng Zalo Web và cảnh báo có thể khóa tài khoản. Kết quả `API_ACCEPTED` chỉ nói thư viện trả về ID tin, chưa chứng minh người nhận đã đọc hoặc tin đã được giao. [README của zca-js](https://github.com/RFS-ADRENO/zca-js), [sendMessage](https://zca-js.tdung.com/vi/apis/sendMessage).

## Chuẩn bị trên máy local

1. Mở PowerShell tại `D:\PROJECT\cusc\automessage\personal`. Node.js 18 trở lên được yêu cầu. Bản local hiện có Node 22.
2. Chạy `npm.cmd install --ignore-scripts --no-audit --no-fund`. Gói `zca-js` đã được khóa phiên bản `2.3.0` trong `package-lock.json`.
3. Chạy `npm.cmd run configure`. Lệnh này tạo `automessage/local/personal-bridge.json` với secret ngẫu nhiên và `send_enabled: false`. Không chia sẻ file này.
4. Chạy `npm.cmd run start` và giữ cửa sổ PowerShell mở. Trong CRM, chọn **Zalo cá nhân (thử nghiệm local)** rồi bấm **Kết nối bằng QR**. Quét mã hiển thị ngay trên trang bằng ứng dụng Zalo trên điện thoại và xác nhận đăng nhập. Mã QR tự cập nhật khi hết hạn. Nếu muốn quét từ file local, có thể thay lệnh bằng `npm.cmd run login` rồi mở `D:\PROJECT\cusc\automessage\local\personal-login-qr.png`; mã QR cũ từ lần chạy trước không còn hiệu lực. QR và cookie không nhập vào CRM bằng tay. Sau khi đăng nhập, dịch vụ lưu phiên vào `automessage/local/personal-session.json` để thử khôi phục khi khởi động lại.
5. Chọn Contact trực tiếp trong CRM. Hệ thống loại số thiếu, sai định dạng hoặc trùng; bản xem trước kiểm tra tài khoản Zalo tìm được. Nếu người nhận chưa kết bạn, giữ tùy chọn **Cho phép gửi tới người chưa kết bạn**; Zalo vẫn có thể từ chối theo quyền riêng tư của người nhận.
6. Sau khi thấy trạng thái đã kết nối, dừng dịch vụ bằng `Ctrl+C`. Đổi `"send_enabled": false` thành `true` trong `personal-bridge.json`, rồi chạy `npm.cmd run start` lại. Chỉ bật cờ này khi thật sự muốn gửi tin thử. Cấu hình được đọc lúc khởi động. Nếu phiên hết hạn, bấm **Kết nối bằng QR** lần nữa.

`automessage/local` và `automessage/personal/node_modules` được Git bỏ qua. `automessage/.htaccess` chặn truy cập HTTP vào thư mục chứa phiên và cấu hình trên Apache local; đã kiểm tra URL cấu hình trả `403` trên `cusc.local`. Không đưa file QR, cookie, secret hoặc nhật ký này lên Git.

## Gửi thử từ CRM

1. Đăng nhập CRM bằng admin, mở **Send Auto Message Zalo**.
2. Chọn tối đa 3 Contact có số điện thoại hợp lệ, không trùng. Chọn **Zalo cá nhân (thử nghiệm local)** trong **Loại nội dung**. Không cần thêm Contact vào danh sách thử.
3. Soạn nội dung hoặc chọn gợi ý, dùng `{{full_name}}` để chèn tên từng Contact.
4. Bấm **Kiểm tra kết nối cá nhân**. Phải thấy đã đăng nhập và đã bật gửi local. Nếu chưa đăng nhập, bấm **Kết nối bằng QR**; chỉ admin CRM có thể xem ảnh QR qua bridge.
5. Bấm **Xem trước**. Hệ thống đọc lại Contact từ database, kiểm tra số, UID và tùy chọn gửi người chưa kết bạn; các Contact không đạt sẽ bị bỏ cùng lý do.
6. Đọc nội dung của từng người, tích ô xác nhận, rồi bấm **Gửi qua Zalo cá nhân** và xác nhận lần cuối.
7. Xem trạng thái trên **thẻ của từng Contact**. Dòng tổng kết hiển thị số lần API tiếp nhận thực tế; `API_ACCEPTED` chỉ xuất hiện khi bridge trả về ID tin. `NOT_SENT` nghĩa là bridge từ chối trước khi ghi nhận lần gửi. Với `UNKNOWN_OUTCOME`, kiểm tra Zalo người nhận và nhật ký local trước khi tạo lần gửi mới; không tự gửi lại liên tiếp.
8. Bấm **Ngắt kết nối trên máy này** khi kết thúc. Thao tác này xóa phiên local và mã QR trên máy; để kết nối lại cần quét QR.

Với 1–100 Contact, bấm **Xem trước** để xem nội dung và số đã chuẩn hóa. Bản xem trước chưa tra Zalo cho toàn bộ danh sách; khi xử lý, bridge sẽ tra từng người. Tích ô xác nhận rồi bấm **Gửi qua Zalo cá nhân** một lần: CRM tạo chiến dịch, xếp hàng và xử lý lần lượt khi trang còn mở. Nếu muốn mời kết bạn trước, tích **Khi bấm gửi tin, thử mời kết bạn trước**; lời mời không đảm bảo người nhận chấp nhận, tin nhắn vẫn có thể bị từ chối. Lỗi của một Contact được ghi riêng, người đó không bị gửi lại tự động và danh sách còn lại tiếp tục. Cột **Gửi Zalo cá nhân** trong danh sách Contact lấy kết quả lượt hiện tại hoặc chiến dịch gần nhất từ database; bảng tổng hợp dưới bản xem trước tách lỗi kết bạn và lỗi gửi tin. `API_ACCEPTED` không có nghĩa là tin đã đến điện thoại. Nếu đóng trang giữa chừng, mở lại chiến dịch và bấm **Tiếp tục gửi chiến dịch Zalo cá nhân**. Có thể dùng `personal-daemon.php` hoặc `campaign-worker.php` nếu muốn xử lý hàng đợi bằng CLI như tài liệu `24-zalo-personal-automation.md`.

Nếu đóng trang ngay lúc một tin đang xử lý, trạng thái `PROCESSING` có thể tồn tại dù request đã mất. Sau ít nhất 5 phút, mở chiến dịch và bấm **Đối soát job bị kẹt sau 5 phút**. Job đó được đánh dấu `UNKNOWN_OUTCOME`, không tự gửi lại. Kiểm tra người nhận trước khi tiếp tục các Contact còn chờ.

Nút **Chỉ gửi lời mời kết bạn** xử lý tối đa 100 Contact được chọn khi trang CRM còn mở; nút này không gửi tin nhắn. Mỗi request nhận 3 Contact; bridge kiểm tra quan hệ trước khi mời và lưu dấu lần thử theo tài khoản gửi cùng số nhận. Nếu danh sách bạn bè lỗi nhưng đã tìm được UID, bridge vẫn thử gửi lời mời để Zalo trả kết quả trực tiếp. Nếu một Contact có trạng thái không rõ, bị chặn hoặc tra cứu lỗi, hệ thống ghi lỗi đó và tiếp tục các Contact khác. Khi bật tùy chọn mời kết bạn trong luồng gửi tin, lỗi ở bước kết bạn không tự loại Contact khỏi bước gửi tin; bảng tổng hợp tách riêng cả hai kết quả. Không có lời mời nào được tự gửi khi chỉ bấm xem trước.

Dịch vụ ghi khóa theo lượt gửi đã xác nhận: bản xem trước cho gửi trực tiếp hoặc chiến dịch và job cho hàng đợi. Retry trong cùng lượt trả `ALREADY_ATTEMPTED` và không gửi lặp; một bản xem trước/chiến dịch mới có thể gửi lại cùng nội dung sau khi admin xác nhận. Nhật ký chỉ lưu hash số điện thoại, trạng thái và ID tin. Không có cơ chế kiểm tra đã đọc qua API ở bản thử này.

Nhật ký nằm ở `automessage/local/personal-send-journal.json`. Nếu thẻ báo `UNKNOWN_OUTCOME` nhưng file chưa được tạo, yêu cầu có thể đã hỏng trước khi bridge ghi lần thử. Bản CRM hiện tại sẽ hỏi lại bridge theo khóa gửi khi bridge trả lỗi rõ ràng; nếu vẫn không đối chiếu được, giữ `UNKNOWN_OUTCOME`. Khi khởi động bridge bằng công cụ có giới hạn mạng và gặp `EACCES`, hãy chạy nó trong PowerShell của máy có quyền kết nối Zalo. Không chia sẻ nội dung file phiên hoặc cấu hình bridge.

Nếu CRM báo bridge chưa sẵn sàng, chạy `npm.cmd run start` trong `automessage/personal` và giữ tiến trình chạy. Dòng `LOGIN_REQUIRED` hoặc `LOGIN_FAILED` nghĩa là bridge **đang chạy** nhưng phiên Zalo chưa đăng nhập; bấm **Kết nối bằng QR** trên CRM. Dòng `CONNECTED` nghĩa là có thể bấm **Kiểm tra kết nối cá nhân**. Lệnh `C:\xampp\php\php.exe automessage\tests\personal-bridge-smoke.php` kiểm tra kết nối PHP với bridge mà không gửi tin; nó vẫn chạy được khi chưa quét QR.

## Kiểm tra mã không cần tài khoản thật

Tại thư mục dự án:

```powershell
cd D:\PROJECT\cusc\automessage\personal
npm.cmd test
cd D:\PROJECT\cusc
C:\xampp\php\php.exe automessage\tests\personal-crm.php
node automessage\tests\admin-ui.cjs
C:\xampp\php\php.exe automessage\tests\personal-bridge-smoke.php
```

Các bài kiểm tra dùng bạn bè và phản hồi giả. Bài kiểm tra bridge cuối cần dịch vụ Node đang chạy, chỉ xác nhận trạng thái và ảnh QR. Chưa quét QR hoặc gửi tin thật trong quá trình phát triển.
