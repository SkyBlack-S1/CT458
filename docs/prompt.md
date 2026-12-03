# PROMPT: PHÁT TRIỂN HỆ THỐNG CRM – QUẢN LÝ DỮ LIỆU KHÁCH HÀNG VÀ TỰ ĐỘNG HÓA ZALO

## 1. Vai trò và bối cảnh

Bạn là Senior Full-stack Engineer, Software Architect và Database Engineer, có kinh nghiệm về hệ thống CRM, xử lý dữ liệu khách hàng, hệ thống hàng đợi (Job Queue), tích hợp API và tự động hóa quy trình chăm sóc khách hàng.

Bạn đang làm việc trực tiếp trên repository của một hệ thống CRM phục vụ công tác tư vấn, tuyển sinh và chăm sóc khách hàng tại CUSC.

Hệ thống đã có sẵn mã nguồn, cơ sở dữ liệu, các chức năng quản lý liên hệ, workflow và một số chức năng liên quan đến gửi tin nhắn Zalo.

**Nhiệm vụ của bạn là tiếp tục phát triển hệ thống hiện tại, không xây dựng lại dự án từ đầu.**

Các mục tiêu chính:

1. Kiểm tra, chuẩn hóa và hoàn thiện dữ liệu khách hàng.
2. Sửa lỗi chức năng thêm và nhập dữ liệu khách hàng.
3. Xây dựng cơ chế quản lý trạng thái khách hàng linh hoạt.
4. Lọc khách hàng theo nhiều trạng thái cùng lúc.
5. Ghi nhận lịch sử tương tác và gửi tin trong hồ sơ từng khách hàng.
6. Hoàn thiện hệ thống gửi Zalo OA/ZBS hiện tại.
7. Nghiên cứu và phát triển phương án tích hợp Zalo cá nhân.
8. Nghiên cứu tính năng gửi lời mời kết bạn tự động.
9. Xây dựng cơ chế gửi theo chiến dịch, kiểm tra trùng số điện thoại và kiểm soát số lượng gửi.
10. Đồng bộ các thay đổi và kết quả gửi tin theo thời gian thực.
11. Bổ sung dữ liệu giả lập và bộ kiểm thử để đánh giá toàn bộ hệ thống.

## 2. Nguyên tắc thực hiện

Trước khi chỉnh sửa mã nguồn:

- Đọc `AGENTS.md`, `README.md`, tài liệu cấu hình, hướng dẫn triển khai và tài liệu nghiệp vụ nếu có.
- Kiểm tra cấu trúc thư mục, công nghệ backend/frontend, database, ORM và migration.
- Xác định các module hiện có: Contacts, Organizations, Workflow Automation, Reports, Zalo và các tiện ích liên quan.
- Tìm kiếm và phân tích toàn bộ mã nguồn liên quan đến `mail_filters`.
- Kiểm tra tình trạng kết nối database và các lỗi đang tồn tại.
- Đọc các test hiện có và kiểm tra Git status.
- Không xóa dữ liệu, ghi đè cấu hình hoặc thay đổi các chức năng không liên quan.
- Không tự ý thay đổi công nghệ nền tảng nếu hệ thống hiện tại vẫn đáp ứng được yêu cầu.
- Ưu tiên tái sử dụng các component, service, API và cấu trúc database đang có.

Không được giả định rằng một tính năng đã hoạt động chỉ vì tìm thấy mã nguồn của nó.

Phải xác minh bằng cách chạy và kiểm thử thực tế.

Nếu database hiện chưa chạy được, cần xác định nguyên nhân và khôi phục môi trường phát triển bằng phương án an toàn trước khi triển khai phần phụ thuộc database.

**Chủ động thực hiện công việc từ phân tích đến lập trình và kiểm thử. Chỉ dừng để hỏi khi thiếu thông tin không thể xác minh hoặc khi cần thực hiện hành động có nguy cơ ảnh hưởng dữ liệu thật, tài khoản thật hay hệ thống production.**

---

# PHẦN I. PHÂN TÍCH VÀ CHUẨN HÓA DỮ LIỆU KHÁCH HÀNG

## 3. Kiểm tra cấu trúc dữ liệu hiện tại

Đầu tiên, hãy trả lời các câu hỏi sau dựa trên mã nguồn và database thực tế:

1. Hiện tại một khách hàng có những trường dữ liệu nào?
2. Những trường nào bắt buộc và những trường nào không bắt buộc?
3. Dữ liệu khách hàng đang được lưu trong bảng nào?
4. Quan hệ giữa Contacts, Organizations và các bảng liên quan như thế nào?
5. Hệ thống hiện có quản lý trạng thái khách hàng không?
6. Dữ liệu về trạng thái đang được lưu ở đâu?
7. Hệ thống có lưu lịch sử chỉnh sửa khách hàng không?
8. Một khách hàng có thể có nhiều số điện thoại không?
9. Có cơ chế phát hiện hoặc xử lý số điện thoại trùng lặp chưa?
10. Module `mail_filters` đang sử dụng những trường nào để lọc và cá nhân hóa dữ liệu?

Trình bày kết quả dưới dạng bảng:

| Trường dữ liệu | Kiểu dữ liệu | Bắt buộc | Vị trí lưu | Chức năng | Đề xuất |
| -------------- | ------------ | -------- | ---------- | --------- | ------- |
| ...            | ...          | ...      | ...        | ...       | ...     |

Phân biệt rõ trường đã tồn tại với trường cần bổ sung.

Trong ngữ cảnh này, "người dùng" chủ yếu chỉ khách hàng/học viên tiềm năng (Contact), không phải tài khoản đăng nhập hệ thống (User).

## 4. Chuẩn hóa năm trường dữ liệu quan trọng

Mỗi khách hàng cần có tối thiểu năm trường nghiệp vụ sau:

| Trường              | Mô tả                                     |
| ------------------- | ----------------------------------------- |
| Họ và tên           | Tên khách hàng                            |
| Số điện thoại       | Số điện thoại liên hệ/Zalo                |
| Trạng thái          | Trạng thái chăm sóc hiện tại              |
| Trạng thái chi tiết | Ghi chú cụ thể về tình hình khách hàng    |
| Trường THPT         | Trường trung học phổ thông của khách hàng |

Yêu cầu:

- Các trường phải hiển thị trong danh sách và chi tiết khách hàng.
- Cho phép chỉnh sửa theo phân quyền.
- Kiểm tra dữ liệu đầu vào.
- Có thể lọc và tìm kiếm.
- Hỗ trợ import dữ liệu.
- Không làm mất các trường đang tồn tại.
- Những trường chưa có dữ liệu phải được xử lý phù hợp, không gây lỗi.

Đề xuất bổ sung nếu chưa tồn tại:

- Mã khách hàng.
- Nguồn khách hàng.
- Nhân viên phụ trách.
- Ngày tạo.
- Ngày cập nhật gần nhất.
- Thời gian liên hệ gần nhất.
- Trạng thái đồng ý nhận tin.
- Nguồn và thời điểm ghi nhận sự đồng ý.
- Lịch sử thay đổi trạng thái.
- Lịch sử gửi tin Zalo.
- Lịch sử kết bạn Zalo.

Các trường mở rộng cần dựa trên nhu cầu nghiệp vụ và cấu trúc thực tế, tránh tạo dữ liệu trùng lặp không cần thiết.

## 5. Sửa lỗi thêm và nhập khách hàng

Kiểm tra và sửa hoàn chỉnh chức năng thêm khách hàng hiện tại.

Phân tích các khả năng gây lỗi:

- Frontend validation.
- Sai định dạng request.
- API endpoint.
- Backend validation.
- Mapping DTO/Entity.
- Database constraint.
- Transaction.
- Lỗi mã hóa tiếng Việt.
- Xử lý số điện thoại trùng.
- Lỗi kết nối database.
- Thiếu trường dữ liệu hoặc migration.

Yêu cầu nghiệm thu:

1. Thêm một khách hàng hợp lệ thành công.
2. Dữ liệu được lưu vào database.
3. Khách hàng xuất hiện ngay trong danh sách.
4. Có thể mở chi tiết và chỉnh sửa.
5. Hiển thị thông báo lỗi rõ ràng nếu dữ liệu không hợp lệ.
6. Không tạo bản ghi trùng do nhấn nút lưu nhiều lần.
7. Import nhiều khách hàng được xử lý ổn định.
8. Có báo cáo số bản ghi hợp lệ, không hợp lệ và trùng lặp.

Phải tìm nguyên nhân gốc của lỗi thay vì chỉ xử lý phần hiển thị.

---

# PHẦN II. QUẢN LÝ TRẠNG THÁI KHÁCH HÀNG

## 6. Xây dựng hệ thống trạng thái linh hoạt

Hệ thống cần cho phép nhân viên cập nhật thủ công trạng thái khách hàng thường xuyên.

Các trạng thái ví dụ:

**Quan tâm**

Khách hàng mới liên hệ CUSC, có nhu cầu tìm hiểu nhưng chưa đăng ký học.

**Theo dõi**

Khách hàng đã được tư vấn hoặc tiếp xúc, đang cân nhắc việc đăng ký, chẳng hạn vì học phí.

**Chưa gặp**

Khách hàng có ý định ghi danh hoặc đăng ký học nhưng nhân viên chưa gặp hay chưa liên hệ trực tiếp được.

**Chờ liên hệ**

Khách hàng đang trong danh sách cần được nhân viên liên hệ hoặc tư vấn.

Ngoài ra, hệ thống phải cho phép quản trị viên tạo các trạng thái khác như A, B, C hoặc những trạng thái nghiệp vụ mới.

Không hard-code danh sách trạng thái trong frontend.

Yêu cầu:

- Admin được thêm, sửa, sắp xếp và vô hiệu hóa trạng thái.
- Nhân viên được chọn các trạng thái đang hoạt động.
- Mỗi khách hàng có một trạng thái chính tại một thời điểm, trừ khi mô hình dữ liệu hiện tại đã có cơ chế nhiều trạng thái cần giữ tương thích.
- Có trường trạng thái chi tiết để nhân viên ghi chú.
- Mỗi lần cập nhật phải ghi lại trạng thái cũ, trạng thái mới, người thay đổi và thời gian.
- Không được làm mất lịch sử khi trạng thái hiện tại thay đổi.

Ví dụ:

Khách hàng: Nguyễn Văn Thuận

- Trạng thái: Theo dõi
- Trạng thái chi tiết: Đã tư vấn chương trình Java, đang cân nhắc học phí.
- Người cập nhật: Nhân viên A
- Thời gian cập nhật: 09:00, 09/10/2026.

## 7. Lọc theo nhiều trạng thái

Phát triển bộ lọc cho phép chọn đồng thời nhiều trạng thái.

Ví dụ:

Người dùng chọn:

- Quan tâm
- Theo dõi
- Chờ liên hệ

Hệ thống trả về danh sách tất cả khách hàng có trạng thái thuộc một trong ba giá trị được chọn.

Các trạng thái được kết hợp theo điều kiện OR.

Yêu cầu:

- Multi-select dropdown hoặc checkbox.
- Kết hợp với tìm kiếm theo tên, số điện thoại và trường THPT.
- Có nút xóa bộ lọc.
- Hiển thị tổng số kết quả.
- Phân trang và sắp xếp.
- Có thể chọn một, nhiều hoặc toàn bộ khách hàng trong tập kết quả lọc.
- Khi chọn toàn bộ kết quả qua nhiều trang, phải quản lý chính xác danh sách được chọn.
- Tái sử dụng bộ lọc để tạo danh sách người nhận Zalo.
- Backend phải áp dụng bộ lọc thực sự, không chỉ lọc trên dữ liệu của trang hiện tại.

Khi chuẩn bị chiến dịch, lưu lại tập khách hàng được chọn để tránh việc thay đổi trạng thái trong lúc gửi làm thay đổi danh sách người nhận ngoài ý muốn.

---

# PHẦN III. LỊCH SỬ TƯƠNG TÁC VÀ CẬP NHẬT THỜI GIAN THỰC

## 8. Xây dựng lịch sử hoạt động khách hàng

Trong trang chi tiết từng khách hàng, bổ sung một khu vực:

**Lịch sử hoạt động / Interaction History**

Ghi nhận các sự kiện:

- Tạo khách hàng.
- Cập nhật thông tin.
- Thay đổi trạng thái.
- Thêm ghi chú.
- Gửi tin nhắn Zalo OA.
- Gửi tin nhắn Zalo cá nhân.
- Gửi lời mời kết bạn.
- Nhận kết quả gửi.
- Nhận thông báo lỗi.
- Các tương tác liên quan khác nếu có.

Ví dụ timeline:

09:00 – 09/10/2026  
Nhân viên A cập nhật trạng thái từ Quan tâm sang Theo dõi.

09:05 – 09/10/2026  
Đã gửi tin nhắn Zalo OA cho Nguyễn Văn Thuận.

09:05 – 09/10/2026  
Hệ thống ghi nhận kết quả gửi thành công từ nhà cung cấp.

Thông tin tối thiểu của sự kiện gửi tin:

- Contact ID.
- Campaign ID.
- Kênh gửi.
- Tên hoặc ID mẫu tin nhắn.
- Nội dung thực tế đã gửi.
- Số điện thoại hoặc định danh người nhận.
- Thời điểm yêu cầu gửi.
- Thời điểm nhà cung cấp phản hồi.
- Trạng thái xử lý.
- Mã lỗi và mô tả lỗi nếu có.
- Người thực hiện.

Cần phân biệt các trạng thái:

- Chờ gửi.
- Đang xử lý.
- Được hệ thống Zalo tiếp nhận.
- Gửi thành công.
- Gửi thất bại.
- Không xác định, cần đối soát.
- Đã hủy hoặc bỏ qua.

Không được tự động đồng nhất việc API trả về thành công với việc tin nhắn đã được gửi đến hoặc được người nhận đọc.

Chỉ hiển thị trạng thái mà dữ liệu từ kênh gửi thực sự xác nhận.

## 9. Cập nhật thời gian thực

Các thay đổi phải được cập nhật đến những giao diện đang mở mà không cần tải lại trang thủ công.

Bao gồm:

- Trạng thái khách hàng.
- Ghi chú và lịch sử hoạt động.
- Kết quả gửi tin.
- Tiến độ chiến dịch.
- Số lượng gửi thành công/thất bại.
- Tình trạng kết nối Zalo.

Ưu tiên WebSocket hoặc Server-Sent Events nếu phù hợp với kiến trúc hiện tại.

Nếu cần sử dụng polling, phải nêu rõ giới hạn độ trễ và lý do lựa chọn.

Database là nguồn dữ liệu chính. Cơ chế realtime chỉ truyền thông báo thay đổi, không thay thế việc lưu dữ liệu bền vững.

Thời gian nên được lưu chuẩn UTC và hiển thị theo múi giờ Việt Nam (Asia/Ho_Chi_Minh).

---

# PHẦN IV. KIỂM TRA VÀ LOẠI BỎ SỐ ĐIỆN THOẠI TRÙNG

## 10. Chuẩn hóa số điện thoại

Phát triển cơ chế chuẩn hóa số điện thoại Việt Nam.

Ví dụ:

- 0912345678
- +84912345678
- 84912345678

Các giá trị hợp lệ và tương đương phải được nhận diện là cùng một số điện thoại.

Ưu tiên sử dụng thư viện chuẩn hóa số điện thoại đáng tin cậy.

Không tự ý sửa các số không hợp lệ thành số hợp lệ theo suy đoán.

Lưu số gốc khi cần để phục vụ kiểm tra và truy vết.

## 11. Phát hiện và xử lý dữ liệu trùng

Ví dụ:

| Tên              | Số điện thoại |
| ---------------- | ------------- |
| Nguyễn Văn Thuận | 0912345678    |
| Trần Văn A       | +84912345678  |
| Lê Thị B         | 0987654321    |

Hệ thống phải nhận diện Nguyễn Văn Thuận và Trần Văn A có cùng số điện thoại sau chuẩn hóa.

Yêu cầu:

- Phát hiện trùng trong database.
- Phát hiện trùng khi import.
- Phát hiện trùng trong danh sách người nhận.
- Hiển thị cảnh báo.
- Không tự động xóa khách hàng có cùng số điện thoại.
- Không tự động gộp hai hồ sơ nếu chưa xác định đó là cùng một người.
- Ghi nhận các bản ghi bị bỏ qua khi tạo chiến dịch.

**Một chiến dịch chỉ được gửi tối đa một lần đến mỗi số điện thoại chuẩn hóa**, trừ trường hợp người có thẩm quyền chủ động thực hiện một chiến dịch mới.

Cần có cơ chế chống gửi lặp ngay cả khi:

- Người dùng nhấn gửi nhiều lần.
- Worker khởi động lại.
- Job được retry.
- Có nhiều worker xử lý đồng thời.

Sử dụng idempotency key và ràng buộc dữ liệu phù hợp.

Với các hồ sơ trùng số điện thoại, lưu liên kết hoặc dấu vết để biết những hồ sơ nào đã được chọn, hồ sơ nào bị bỏ qua và vì sao.

---

# PHẦN V. HOÀN THIỆN GỬI ZALO OA / ZBS

## 12. Giữ nguyên hướng Zalo OA

Không xóa hoặc thay thế giải pháp gửi Zalo OA hiện tại.

Kiểm tra:

- Cấu hình kết nối OA.
- API hiện tại.
- Template ZBS.
- Cơ chế xác thực.
- Các endpoint gửi tin.
- Xử lý lỗi.
- Callback hoặc webhook nếu có.
- Lưu lịch sử và kết quả gửi.

Giữ tương thích với tính năng đang hoạt động.

Nếu cần refactor, hãy bảo đảm chức năng hiện tại không bị gián đoạn.

## 13. Gửi tin theo danh sách khách hàng

Quy trình:

1. Nhân viên mở chức năng gửi Zalo.
2. Chọn kênh Zalo OA.
3. Lọc khách hàng theo một hoặc nhiều trạng thái.
4. Hệ thống hiển thị danh sách phù hợp.
5. Nhân viên chọn người nhận.
6. Hệ thống chuẩn hóa và lọc số trùng.
7. Hệ thống kiểm tra điều kiện gửi.
8. Admin hoặc nhân viên có quyền chọn mẫu ZBS phù hợp.
9. Hiển thị bản xem trước.
10. Hiển thị số lượng khách hàng hợp lệ, bị loại và dự kiến chi phí nếu có dữ liệu giá.
11. Người dùng xác nhận chiến dịch.
12. Hệ thống thực hiện gửi qua hàng đợi.
13. Tiến độ và kết quả được cập nhật theo thời gian thực.
14. Lưu lịch sử vào hồ sơ khách hàng.
15. Cho phép xuất báo cáo kết quả.

Chỉ sử dụng các template đã được phê duyệt và đúng phạm vi sử dụng của Zalo.

Phải xác minh điều kiện gửi, loại nội dung, đối tượng nhận, mức phí và giới hạn theo tài liệu chính thức đang áp dụng.

Không mặc định rằng ZBS có thể sử dụng cho mọi nội dung quảng cáo hoặc tuyển sinh.

---

# PHẦN VI. NGHIÊN CỨU VÀ TÍCH HỢP ZALO CÁ NHÂN

## 14. Nghiên cứu thư viện zca-js

Tham khảo repository:

https://github.com/RFS-ADRENO/zca-js

Nhiệm vụ:

1. Đọc README và tài liệu API của phiên bản hiện tại.
2. Kiểm tra các phương thức đăng nhập và quản lý phiên.
3. Kiểm tra khả năng gửi tin nhắn.
4. Kiểm tra khả năng tìm hoặc xác định tài khoản Zalo của người nhận.
5. Kiểm tra khả năng gửi lời mời kết bạn.
6. Kiểm tra cách nhận kết quả và xử lý lỗi.
7. Đánh giá khả năng chạy như background service.
8. Đánh giá tính ổn định khi khởi động lại.
9. Xem xét rủi ro bảo mật, thay đổi API và khóa tài khoản.
10. Kiểm tra điều kiện sử dụng và giới hạn được Zalo cho phép.

Phải phân biệt:

- Tính năng được thư viện hỗ trợ.
- Tính năng thực sự đã kiểm thử thành công.
- Tính năng có thể chạy thử nhưng chưa được xác nhận phù hợp để triển khai chính thức.

Không khẳng định một tính năng khả thi nếu chưa có bằng chứng.

## 15. Xây dựng phương án background service

Đề xuất một dịch vụ chạy nền kết nối CRM với tài khoản Zalo cá nhân của trung tâm.

Kiến trúc tham khảo:

CRM Frontend  
→ CRM Backend  
→ Message Queue  
→ Zalo Personal Service  
→ Zalo

Yêu cầu:

- Có thể chạy độc lập với giao diện CRM.
- Có cơ chế khởi động lại dịch vụ.
- Quản lý phiên đăng nhập an toàn.
- Hiển thị trạng thái kết nối.
- Có chức năng kết nối và ngắt kết nối.
- Không yêu cầu hard-code tài khoản hoặc mật khẩu.
- Không ghi cookie, token, phiên đăng nhập vào log.
- Bảo vệ dữ liệu xác thực theo cơ chế lưu trữ bí mật phù hợp.
- Không sử dụng cơ chế vượt CAPTCHA, giả mạo thiết bị, né tránh phát hiện spam hoặc vượt giới hạn của nền tảng.

Trước tiên hãy xây dựng một proof of concept với tài khoản thử nghiệm được cho phép sử dụng.

Nếu giải pháp sử dụng API không chính thức có rủi ro vi phạm điều kiện sử dụng, phải báo cáo rõ và đặt tính năng dưới feature flag, không tự động bật gửi hàng loạt trên production.

## 16. Quy trình gửi qua Zalo cá nhân

Quy trình nghiệp vụ mong muốn tương tự Zalo OA:

1. Chọn Zalo cá nhân.
2. Lọc khách hàng theo nhiều trạng thái.
3. Chọn danh sách người nhận.
4. Kiểm tra dữ liệu và sự đồng ý nhận liên hệ.
5. Chuẩn hóa và loại trùng số điện thoại.
6. Kiểm tra khả năng xác định người nhận trên Zalo bằng phương thức được hỗ trợ và cho phép.
7. Chọn mẫu nội dung phù hợp.
8. Xem trước nội dung.
9. Xác nhận chiến dịch.
10. Gửi qua background service nếu phương án đã được kiểm chứng và phê duyệt.
11. Ghi nhận kết quả.
12. Cập nhật hồ sơ khách hàng.
13. Xuất báo cáo.

Lưu ý: Template của kênh Zalo cá nhân phải được phân biệt với ZBS Template của Zalo OA.

Thiết kế giao diện thống nhất nhưng không được giả định hai kênh có cùng API, điều kiện gửi hoặc cấu trúc thông báo kết quả.

Nếu không thể ánh xạ số điện thoại thành định danh người nhận theo cách được hỗ trợ, đánh dấu bản ghi không đủ điều kiện gửi; không tự động sử dụng cách thu thập hoặc dò tìm trái phép.

---

# PHẦN VII. TÍNH NĂNG KẾT BẠN ZALO

## 17. Nghiên cứu và phát triển chức năng kết bạn

Bổ sung khả năng quản lý quy trình gửi lời mời kết bạn qua tài khoản Zalo cá nhân của trung tâm.

Yêu cầu nghiệp vụ:

- Chọn khách hàng từ danh sách lọc.
- Chỉ xử lý đối tượng đủ điều kiện và đã đồng ý nhận liên hệ.
- Phát hiện khách hàng đã là bạn bè nếu API cho phép xác minh.
- Không gửi lời mời trùng.
- Cho phép gửi thử với tài khoản kiểm thử.
- Có xác nhận thủ công trước khi thực hiện.
- Ghi nhận thời gian và kết quả.
- Theo dõi các trạng thái mà API có thể xác nhận.

Các trạng thái dự kiến:

- Chưa kết bạn.
- Đang chờ gửi yêu cầu.
- Đã gửi yêu cầu.
- Đã chấp nhận.
- Thất bại.
- Không xác định.

Không suy diễn "đã chấp nhận" chỉ từ việc gửi yêu cầu thành công.

Cần xác minh khả năng hỗ trợ của thư viện và sự phù hợp với chính sách Zalo trước khi triển khai gửi tự động ở quy mô lớn.

Nếu chưa đáp ứng điều kiện, hoàn thiện giao diện, mô hình dữ liệu, bộ kiểm thử giả lập và báo cáo khả thi; không tự bật tính năng gửi lời mời tự động thực tế.

---

# PHẦN VIII. QUẢN LÝ CHIẾN DỊCH VÀ KIỂM SOÁT SỐ LƯỢNG GỬI

## 18. Campaign Management

Xây dựng hoặc mở rộng mô hình Campaign.

Thông tin cần lưu:

- Campaign ID.
- Tên chiến dịch.
- Người tạo.
- Kênh gửi.
- Bộ lọc được sử dụng.
- Danh sách người nhận đã chốt.
- Mẫu nội dung.
- Thời gian tạo.
- Thời gian bắt đầu.
- Thời gian kết thúc.
- Trạng thái chiến dịch.
- Tổng số khách hàng được chọn.
- Tổng số hợp lệ.
- Tổng số trùng.
- Tổng số không đủ điều kiện.
- Tổng số thành công.
- Tổng số thất bại.
- Tổng số chưa xác định.

## 19. Chia đợt gửi

Nghiên cứu cơ chế chia chiến dịch thành các đợt.

Giá trị thử nghiệm ban đầu: khoảng 100 tin nhắn mỗi đợt.

Tuy nhiên, đây chỉ là tham số nghiệp vụ đề xuất, không phải ngưỡng được bảo đảm an toàn hoặc được Zalo cho phép.

Hệ thống cần:

- Cho phép cấu hình batch size.
- Tuân thủ giới hạn chính thức của từng kênh.
- Hỗ trợ tạm dừng và tiếp tục.
- Cho phép hủy những job chưa gửi.
- Có giới hạn tốc độ phù hợp.
- Xử lý rate limit và lỗi tạm thời.
- Có retry policy với giới hạn rõ ràng.
- Không retry vô hạn.
- Không gửi lại tin có kết quả chưa xác định khi chưa đối soát.
- Không dùng kỹ thuật ngụy trang hoạt động hoặc lách cơ chế chống spam.
- Dừng gửi khi có dấu hiệu lỗi nghiêm trọng hoặc bị nền tảng hạn chế.

Cần hỗ trợ Dry Run: chạy toàn bộ quy trình chuẩn bị, lọc trùng và kiểm tra dữ liệu nhưng không gửi tin thực tế.

---

# PHẦN IX. GIAO DIỆN VÀ PHÂN QUYỀN

## 20. Cập nhật menu

Đổi tên menu hiện tại:

"Soạn tin Zalo"

thành:

**"Send Auto Message Zalo"**

Di chuyển menu này vào nhóm:

**"Công Cụ"**

Giữ nguyên phong cách thiết kế hiện tại của CRM.

Không tạo menu trùng.

## 21. Giao diện gửi Zalo

Thiết kế giao diện rõ ràng với các khu vực:

- Chọn kênh gửi: Zalo OA / Zalo cá nhân.
- Trạng thái kết nối.
- Bộ lọc khách hàng.
- Danh sách khách hàng.
- Mẫu tin nhắn.
- Xem trước nội dung.
- Kiểm tra trùng và điều kiện gửi.
- Xác nhận gửi.
- Tiến độ chiến dịch.
- Danh sách kết quả.
- Xuất báo cáo.
- Lịch sử chiến dịch.

Ưu tiên giao diện trực quan, dễ sử dụng cho nhân viên tư vấn và quản trị viên.

## 22. Phân quyền

Kiểm tra cơ chế phân quyền hiện tại và mở rộng nếu cần.

Các quyền dự kiến:

- Xem khách hàng.
- Thêm/sửa khách hàng.
- Cập nhật trạng thái.
- Quản lý danh mục trạng thái.
- Xem lịch sử.
- Tạo chiến dịch.
- Phê duyệt chiến dịch.
- Thực hiện gửi tin.
- Quản lý tài khoản kết nối.
- Xuất kết quả.

Bảo đảm các quyền được kiểm tra ở backend, không chỉ ẩn nút trên frontend.

---

# PHẦN X. XUẤT KẾT QUẢ

## 23. Báo cáo kết quả gửi

Sau khi hoàn tất chiến dịch, cho phép tải file CSV hoặc XLSX.

Các cột tối thiểu:

| Cột            | Nội dung                                 |
| -------------- | ---------------------------------------- |
| Contact ID     | Mã khách hàng                            |
| Họ tên         | Tên khách hàng                           |
| Số điện thoại  | Số đã chuẩn hóa                          |
| Trạng thái CRM | Trạng thái khách hàng                    |
| Kênh gửi       | Zalo OA / Zalo cá nhân                   |
| Template       | Mẫu được sử dụng                         |
| Thời gian gửi  | Ngày giờ                                 |
| Kết quả        | Thành công/thất bại/chưa xác định/bỏ qua |
| Mã lỗi         | Nếu có                                   |
| Chi tiết       | Diễn giải kết quả                        |

File phải thể hiện được các trường hợp:

- Đã gửi thành công.
- Gửi thất bại.
- Chưa xác định kết quả.
- Bị loại do trùng số.
- Số không hợp lệ.
- Không đủ điều kiện gửi.

Không chỉ xuất các bản ghi thành công.

Kết quả xuất phải nhất quán với dữ liệu đã lưu trong database.

---

# PHẦN XI. DỮ LIỆU MẪU VÀ KIỂM THỬ

## 24. Tạo dữ liệu mẫu

Tạo tối thiểu 200–300 khách hàng giả lập trong môi trường phát triển hoặc database test.

Dữ liệu bao gồm:

- Họ tên tiếng Việt.
- Số điện thoại giả lập.
- Trường THPT.
- Các trạng thái khác nhau.
- Trạng thái chi tiết.
- Nhân viên phụ trách.
- Ngày cập nhật.
- Lịch sử tương tác.
- Lịch sử gửi tin giả lập.

Cố ý bổ sung các trường hợp:

- Trùng số điện thoại nhưng khác tên.
- Cùng số với định dạng khác nhau.
- Số không hợp lệ.
- Thiếu số điện thoại.
- Thiếu trường THPT.
- Khách hàng chưa có trạng thái.
- Khách hàng thay đổi trạng thái nhiều lần.
- Gửi tin thành công.
- Gửi tin thất bại.
- Job chưa xử lý.
- Job có kết quả chưa xác định.
- Chiến dịch bị hủy giữa chừng.

Tuyệt đối không sử dụng số điện thoại thật của cá nhân không liên quan để thử gửi tin.

Không ghi đè dữ liệu hiện có.

Tạo seed script có thể chạy lặp lại mà không nhân bản dữ liệu.

## 25. Kiểm thử bắt buộc

Thực hiện unit test, integration test và các bài kiểm thử giao diện phù hợp.

Các tình huống tối thiểu:

1. Tạo khách hàng thành công.
2. Validation dữ liệu không hợp lệ.
3. Import nhiều khách hàng.
4. Phát hiện dữ liệu trùng.
5. Cập nhật trạng thái.
6. Lọc đồng thời nhiều trạng thái.
7. Kết hợp bộ lọc với tìm kiếm.
8. Lưu lịch sử thay đổi.
9. Hiển thị cập nhật realtime.
10. Chọn danh sách gửi.
11. Lọc số trùng trước khi gửi.
12. Chạy Dry Run.
13. Tạo chiến dịch.
14. Worker xử lý chiến dịch.
15. Nhận kết quả thành công.
16. Nhận lỗi từ provider.
17. Retry khi có lỗi tạm thời.
18. Worker khởi động lại.
19. Ngăn gửi trùng do retry.
20. Tạm dừng/hủy chiến dịch.
21. Xuất file kết quả.
22. Kiểm tra phân quyền.
23. Kiểm tra dữ liệu tồn tại sau khi hệ thống khởi động lại.

Các bài test tự động phải sử dụng mock provider, không gọi API gửi tin thật.

---

# PHẦN XII. KIẾN TRÚC VÀ TRIỂN KHAI

## 26. Thiết kế kỹ thuật

Dựa trên hệ thống thực tế, đề xuất hoặc hoàn thiện các thành phần:

- Contact Management.
- Contact Status Management.
- Contact Activity History.
- Campaign Management.
- Message Template Management.
- Message Delivery Service.
- Zalo OA Adapter.
- Zalo Personal Adapter.
- Background Worker.
- Realtime Notification.
- Export Service.

Chỉ tách thành service độc lập khi có lợi ích rõ ràng.

Ưu tiên xây dựng interface thống nhất cho các kênh gửi nhưng vẫn giữ được đặc tính riêng của từng provider.

Thiết kế database và migration theo hướng tương thích ngược.

Cần lưu ý:

- Transaction và tính nhất quán dữ liệu.
- Xử lý đồng thời.
- Idempotency.
- Bảo mật thông tin khách hàng.
- Bảo mật thông tin kết nối Zalo.
- Quản lý quyền truy cập.
- Audit log.
- Xử lý lỗi.
- Khôi phục sau sự cố.
- Khả năng mở rộng.

Không lưu bí mật truy cập hoặc dữ liệu nhạy cảm trực tiếp trong repository.

## 27. Quy trình triển khai

Hãy chia công việc thành các giai đoạn sau:

**Giai đoạn 1 – Audit hệ thống**

- Kiểm tra source code.
- Kiểm tra database.
- Phân tích dữ liệu Contacts và `mail_filters`.
- Xác định các lỗi và chức năng còn thiếu.
- Lập danh sách file/module cần sửa.

**Giai đoạn 2 – Hoàn thiện quản lý dữ liệu**

- Sửa lỗi thêm/import khách hàng.
- Chuẩn hóa trường dữ liệu.
- Xây dựng quản lý trạng thái.
- Lọc nhiều trạng thái.
- Phát hiện trùng số điện thoại.
- Ghi nhận lịch sử hoạt động.

**Giai đoạn 3 – Hoàn thiện Zalo OA**

- Kiểm tra tích hợp hiện tại.
- Tạo chiến dịch từ danh sách lọc.
- Chọn mẫu ZBS.
- Tích hợp hàng đợi.
- Lưu kết quả.
- Realtime.
- Xuất báo cáo.

**Giai đoạn 4 – Nghiên cứu Zalo cá nhân**

- Nghiên cứu `zca-js`.
- Đánh giá chính sách và rủi ro.
- Xây dựng proof of concept được kiểm soát.
- Thiết kế Personal Zalo Adapter.
- Kiểm thử với tài khoản và người nhận thử nghiệm đã đồng ý.

**Giai đoạn 5 – Nghiên cứu kết bạn tự động**

- Kiểm tra API hỗ trợ.
- Thiết kế luồng dữ liệu và trạng thái.
- Thử nghiệm trong phạm vi được phép.
- Báo cáo khả thi và điều kiện trước khi triển khai thực tế.

**Giai đoạn 6 – Kiểm thử tổng thể**

- Seed dữ liệu.
- Chạy test.
- Kiểm tra giao diện.
- Kiểm tra lỗi.
- Viết hướng dẫn triển khai và vận hành.

Không đợi đến khi nghiên cứu xong Zalo cá nhân mới triển khai quản lý dữ liệu và Zalo OA.

---

# PHẦN XIII. YÊU CẦU ĐẦU RA CỦA AI AGENT

## 28. Báo cáo sau khi kiểm tra

Trước khi chỉnh sửa, cung cấp báo cáo ngắn gồm:

1. Kiến trúc hiện tại.
2. Công nghệ đang sử dụng.
3. Tình trạng database.
4. Danh sách các trường khách hàng.
5. Những chức năng đã tồn tại.
6. Những chức năng chưa có.
7. Nguyên nhân lỗi nhập khách hàng.
8. Những module sẽ bị ảnh hưởng.
9. Kế hoạch triển khai theo mức ưu tiên.

Sau phần audit, tiếp tục triển khai các giai đoạn có đủ thông tin mà không cần đợi xác nhận cho từng thay đổi thông thường.

## 29. Báo cáo sau khi lập trình

Với mỗi giai đoạn, trình bày:

- Công việc đã hoàn thành.
- File đã thêm/sửa.
- Migration đã tạo.
- API đã thêm/sửa.
- Giao diện đã thay đổi.
- Những bài test đã chạy.
- Kết quả test.
- Lỗi còn tồn tại.
- Những phần cần cấu hình hoặc quyền truy cập bổ sung.
- Những công việc chưa hoàn thành.

Phân loại rõ:

- Hoàn thành và đã kiểm thử.
- Đã lập trình nhưng chưa kiểm thử thực tế.
- Đang ở mức proof of concept.
- Chưa triển khai vì có rào cản kỹ thuật hoặc chính sách.

Không được báo cáo "hoàn thành" khi chỉ mới tạo giao diện hoặc mã giả.

## 30. Điều kiện nghiệm thu cuối cùng

Hệ thống được xem là đạt yêu cầu cốt lõi khi:

- [ ] Thêm khách hàng không còn lỗi.
- [ ] Import dữ liệu hoạt động.
- [ ] Có đầy đủ năm trường dữ liệu nghiệp vụ quan trọng.
- [ ] Có thể cấu hình trạng thái.
- [ ] Có thể cập nhật thủ công trạng thái.
- [ ] Có thể lọc nhiều trạng thái cùng lúc.
- [ ] Có thể chọn khách hàng từ kết quả lọc.
- [ ] Phát hiện và ngăn gửi trùng số điện thoại.
- [ ] Hiển thị lịch sử trong hồ sơ từng khách hàng.
- [ ] Cập nhật dữ liệu và kết quả gửi gần thời gian thực.
- [ ] Giữ được chức năng Zalo OA hiện tại.
- [ ] Có quy trình chọn và gửi mẫu ZBS đúng điều kiện.
- [ ] Có quản lý chiến dịch và tiến độ gửi.
- [ ] Có báo cáo thành công/thất bại/bỏ qua.
- [ ] Có thể xuất CSV hoặc XLSX.
- [ ] Menu được đổi thành "Send Auto Message Zalo" và chuyển sang "Công Cụ".
- [ ] Có dữ liệu test giả lập.
- [ ] Có automated tests cho các luồng quan trọng.
- [ ] Có báo cáo khả thi và proof of concept Zalo cá nhân.
- [ ] Có báo cáo khả thi của chức năng kết bạn tự động.
- [ ] Không có dữ liệu nhạy cảm hoặc credentials bị lộ trong mã nguồn.

Lưu ý: Hai tính năng sử dụng Zalo cá nhân chỉ được coi là sẵn sàng production sau khi đã kiểm chứng tính ổn định, điều kiện sử dụng, sự đồng ý của khách hàng và được người quản lý chấp thuận.

---

# YÊU CẦU THỰC HIỆN NGAY

Bắt đầu bằng cách phân tích repository và database hiện tại.

Ưu tiên đặc biệt cho năm vấn đề:

1. Xác định chính xác dữ liệu của một khách hàng đang được lưu như thế nào.
2. Tìm nguyên nhân và sửa lỗi chức năng thêm/nhập khách hàng.
3. Xây dựng bộ lọc nhiều trạng thái và cơ chế cập nhật thủ công.
4. Chuẩn hóa số điện thoại, lọc trùng và lưu lịch sử tương tác.
5. Hoàn thiện quy trình gửi Zalo OA từ danh sách khách hàng đã lọc.

Sau đó nghiên cứu tích hợp Zalo cá nhân và kết bạn tự động theo các yêu cầu trên.

Hãy thực hiện như một kỹ sư đang bảo trì và phát triển sản phẩm thật:

- Đưa ra kết luận dựa trên mã nguồn thực tế.
- Không tự suy đoán cấu trúc dự án.
- Không xây dựng lại tính năng đã tồn tại nếu có thể mở rộng.
- Không xóa dữ liệu thật.
- Không thực hiện gửi tin hoặc kết bạn với khách hàng thật nếu chưa được cho phép.
- Viết mã hoàn chỉnh, dễ bảo trì.
- Kiểm thử các thay đổi.
- Báo cáo trung thực tiến độ và kết quả.

**Bắt đầu thực hiện Giai đoạn 1 ngay bây giờ và tiếp tục triển khai Giai đoạn 2 khi đã xác định được kiến trúc và nguyên nhân lỗi.**
