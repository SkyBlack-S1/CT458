# Kết nối Zalo OA với CUSC CRM trên local

Cập nhật 09/10/2026. Chủ sở hữu đã xác nhận có **OA doanh nghiệp đã xác thực, Zalo App, ZBS Account và một mẫu ZBS đã được duyệt**; danh sách Contacts của CRM **chủ yếu có số điện thoại**. Cần kiểm tra liên kết/quyền của các tài khoản và nhận diện mẫu cụ thể. Hướng chính là **ZBS Template Message gửi qua SĐT**. [Zalo OA: khởi tạo ứng dụng và cấp quyền](https://oa.zalo.me/home/documents/guides/Khoi-tao-ung-dung-va-cap-quyen_117071366476220195), [các loại tin OA áp dụng từ 01/01/2026](https://oa.zalo.me/home/documents/vie/guides/tong-quan-cac-loai-tin-nhan-tren-zalo-official-account-_3651713298729094511).

## Trạng thái phần mềm

Mục **Send Auto Message Zalo** trong menu chính bên trái đã có luồng gửi mẫu ZBS từ Contacts trên local, mặc định tắt đến khi hoàn tất cấu hình riêng và xác nhận người nhận. Xem [hướng dẫn gửi từ CRM](18-crm-zbs-local.md). CLI `automessage/zbs-dev.php` vẫn là luồng development mode độc lập. CRM chưa có OAuth tự làm mới token hay webhook; token cần cập nhật thủ công trên local. Không đổi `AUTOMSG_ENABLED` trong `.env` để bật gửi: các biến ở `automessage/.env.example` chỉ dành cho CLI mock.

## Phần cần hoàn tất trên Zalo

1. Vào [OA Manager](https://oa.zalo.me/manage) và kiểm tra OA đúng là doanh nghiệp đã xác thực, tài khoản của bạn có quyền admin, gói đang dùng có quyền tích hợp tương ứng. Ghi lại **OA ID** (không phải mật khẩu hay token).
2. Trong **Zalo App** đã có trên [Zalo Developers](https://developers.zalo.me/apps), kiểm tra App đang được đúng OA ủy quyền và có quyền **Gửi tin qua số điện thoại**. Đây là quyền API ZBS yêu cầu. Ghi lại **App ID**; không gửi App Secret. [Danh sách quyền ZBS](https://docs.zaloplatforms.com/docs/ZBS/bat-dau/gioi-thieu-ve-cac-nhom-quyen-thuoc-zbs-template-message).
3. Trong **ZBS Account** tại [cổng ZBS](https://account.zalo.solutions/), kiểm tra đã liên kết với **OA và Zalo App**; kiểm tra số dư/hạn mức theo giao diện. [Zalo OA: sơ đồ tài khoản](https://oa.zalo.me/home/documents/guides/Khoi-tao-ung-dung-va-cap-quyen_117071366476220195).
4. Trong mẫu **ZBS Template Message** đã được duyệt, kiểm tra trạng thái còn `ENABLE`, có thể **gửi qua SĐT**; ghi lại **Template ID**, loại mẫu, tên/kiểu/độ dài các tham số bắt buộc và giá hiển thị. Nội dung tự do đang soạn trong CRM chưa phải mẫu được duyệt. [Thông tin template qua API](https://docs.zaloplatforms.com/docs/ZBS/quan-ly-template/template-api/api-lay-thong-tin-chi-tiet-template), [chính sách tin nhắn 2026](https://oa.zalo.me/home/documents/vie/guides/tong-quan-cac-loai-tin-nhan-tren-zalo-official-account-_3651713298729094511).
5. Chọn một liên hệ thử có số điện thoại Zalo, đã đồng ý nhận thông báo và có **sự kiện giao dịch phù hợp** với mẫu được duyệt. Danh sách bạn bè chỉ để thử kỹ thuật không tự chứng minh điều kiện nhận ZBS. Kiểm tra [chính sách ZBS hiện hành](https://zalo.solutions/terms) trước khi gửi.

## Phần cần lập trình tiếp trong CRM

- Tạo luồng ủy quyền App/OA và quản lý access token, refresh token ở vị trí bí mật trên máy local; không ghi token vào source, Git, ảnh chụp hoặc cuộc trò chuyện.
- Xác minh tài liệu API gửi **ZBS qua SĐT** trong tài khoản developer đã đăng nhập, rồi xây provider theo endpoint/payload/quyền thực tế. Trước khi có thông số đã được xác minh, không đoán endpoint.
- Thay trường soạn nội dung tự do bằng **chọn Template ID đã duyệt** và điền đúng các biến của mẫu. Đọc lại danh sách Contacts ngay trước khi tạo yêu cầu; kiểm tra điều kiện nhận tin và giới hạn thử nghiệm.
- Tạo hàng đợi và nhật ký riêng để tránh gửi lặp, xử lý từng kết quả API. Chỉ gọi là `đã gửi`/`đã nhận` theo đúng phản hồi, không đồng nhất việc API chấp nhận yêu cầu với đã giao đến máy người nhận.
- Nếu cần nhận webhook/OAuth callback từ Zalo trên local, cung cấp URL HTTPS công khai qua tunnel hoặc môi trường thử nghiệm có HTTPS và xác minh chữ ký theo tài liệu API. `http://cusc.local` không truy cập được từ Zalo.
- Chạy thử **một** người nhận đủ điều kiện trước, sau đó mới mở rộng. Không tự động gửi các bản nháp cũ ngay khi cấu hình xong.

**Thông tin có thể trao đổi để triển khai:** trạng thái OA, App ID, ZBS Account đã liên kết hay chưa, Template ID và danh sách tên biến của mẫu (không kèm dữ liệu người thật). **Giữ riêng:** App Secret, access token, refresh token, mật khẩu, OTP. Không gửi các bí mật này qua chat.

## Đường thử khác nếu chưa có mẫu ZBS

Nếu một người bạn chủ động nhắn tin tới OA, có thể đánh giá luồng **Tin Tư vấn OA OpenAPI** qua UID gắn với OA, trong cửa sổ tương tác của Zalo (OpenAPI: 7 ngày kể từ tương tác cuối theo tài liệu 2026). Đây là luồng khác với gửi từ danh sách SĐT trong CRM; cần lưu và ánh xạ UID một cách hợp lệ. [Zalo OA: Tin Tư vấn](https://oa.zalo.me/home/documents/guides/tin-tu-van).
