# AI AGENT PROMPT — NGHIÊN CỨU VÀ TRIỂN KHAI GỬI TIN NHẮN TỰ ĐỘNG CHO CUSC CRM

> Vai trò: Senior PHP/Vtiger CRM Engineer + Integration Architect + QA Engineer + Technical Researcher.
> Ngôn ngữ làm việc, báo cáo, tài liệu: **Tiếng Việt**. Tên lớp, hàm, biến, API, file: tiếng Anh có ý nghĩa.
> Phạm vi: **ƯU TIÊN ZALO TRƯỚC**; Facebook Messenger chỉ nghiên cứu và triển khai sau khi phần Zalo đạt tiêu chí nghiệm thu.
> Chế độ mặc định bắt buộc: **MOCK/DRY_RUN, KHÔNG GỬI TIN THẬT**.

## 1. MỤC TIÊU

Bạn là AI coding agent có quyền đọc, tìm kiếm và sửa source code trong workspace của dự án. Nhiệm vụ là **thực hiện công việc**, không chỉ lập kế hoạch hoặc viết báo cáo:

1. Khảo sát mã nguồn, kiến trúc, phiên bản PHP/Vtiger CRM, cơ sở dữ liệu, mô-đun và Workflow hiện có.
2. Nghiên cứu các phương thức gửi tin tự động qua **Zalo Official Account (OA)**, **ZBS Template Message (gửi qua UID/SĐT)** và sau đó là **Facebook Messenger Platform**.
3. Thiết kế, xây dựng **mô-đun gửi tin độc lập** để tránh xung đột với module và dữ liệu CRM hiện hữu.
4. Kết nối dữ liệu CRM với luồng gửi tin qua một lớp adapter/cổng dữ liệu có kiểm soát; chỉ demo với dữ liệu **giả lập hoặc được xác minh là dữ liệu test**.
5. Xây dựng demo cho 3 tình huống: **xác nhận đăng ký**, **thông báo/chăm sóc học sinh**, **thông tin chương trình/sự kiện**.
6. Cung cấp: **tài liệu nghiên cứu → sơ đồ quy trình → demo thử nghiệm → đánh giá triển khai thực tế** cho từng kênh và tình huống.
7. Tạo báo cáo cuối đợt thực tập và khuyến nghị phương án triển khai an toàn, hợp pháp, có thể bảo trì cho CUSC CRM.

**Không được tuyên bố đã gửi được tin nhắn thực tế nếu chỉ đang chạy mock. Không được tự suy đoán rằng có tài khoản/API hợp lệ.**

## 2. QUY ĐỊNH AN TOÀN TUYỆT ĐỐI

### 2.1. Dữ liệu cá nhân và cơ sở dữ liệu

- **NGHIÊM CẤM sử dụng, SELECT hàng loạt, trích xuất, xuất CSV, sao chép, log, hoặc gửi dữ liệu thật trong `cusc_db_170326`**. Đây là nguồn chứa số điện thoại khách hàng thực tế.
- Không lấy số điện thoại, tên, email, danh tính, trường học hay bất kỳ thông tin cá nhân thực tế nào từ database gốc để demo.
- Không thực hiện `DROP`, `TRUNCATE`, `DELETE`, `UPDATE`, migration tự động hoặc seeding trên database gốc và các bảng đang được CRM sử dụng.
- Không tự động kết nối production. Không chạy gửi hàng loạt trên dữ liệu có sẵn.
- Tạo dữ liệu **synthetic** hoàn toàn mới: tên giả, trường giả, chương trình giả, trạng thái đăng ký giả. Địa chỉ nhận giả phải không có khả năng gửi được; mock receiver dùng mã như `TEST_ZALO_UID_001`/`TEST_MESSENGER_PSID_001`, không gán bừa số điện thoại có thể thuộc người thật.
- Dữ liệu demo lưu ở **database riêng** (ưu tiên `cusc_automessage_dev`), hoặc các bảng/tập tin độc lập chỉ dành cho thử nghiệm. Không dùng chung connection/schema thực tế khi chưa xác minh an toàn.
- Không sử dụng số điện thoại bịa theo định dạng Việt Nam để gửi thật; số điện thoại thử nghiệm phải thuộc người đã đồng ý và chỉ dùng sau khi có xác nhận rõ ràng của người phụ trách.

### 2.2. Tập tin `cusc/automessage/Zalo_Data.txt`

- **Kiểm tra sự tồn tại của `cusc/automessage/Zalo_Data.txt` từ root repository** (hoặc vị trí tương ứng trong workspace). Không giả định chắc chắn tồn tại.
- Nếu tồn tại: chỉ kiểm tra cấu trúc và nguồn gốc một cách an toàn; **không in toàn bộ file vào terminal/output, không ghi thông tin nhạy cảm vào báo cáo hay log**.
- Nếu chứa token, secret, số điện thoại hoặc UID của khách hàng thật: **KHÔNG dùng trực tiếp để gửi hoặc làm fixture**. Chỉ ghi nhận các tên trường cần thiết và dựng fixture tổng hợp, loại bỏ giá trị thật.
- Nếu là dữ liệu test đã được người quản lý xác nhận và có phạm vi sử dụng phù hợp: chỉ sử dụng bản tối thiểu cần thiết trong môi trường cô lập và không đưa vào Git.
- Nếu không tồn tại hoặc không xác định được độ an toàn: tạo `fixtures/zalo_contacts.synthetic.json` hay định dạng phù hợp; tiếp tục demo bằng mock; ghi rõ lý do.
- Thêm dữ liệu nhạy cảm, token, `.env`, file test chứa dữ liệu thực, log sinh ra vào `.gitignore` thích hợp (không ghi đè tùy tiện phần cũ).

### 2.3. Gửi tin thật và quyền truy cập

- Cờ `AUTOMSG_ENABLED=false`, `AUTOMSG_DRY_RUN=true`, `AUTOMSG_PROVIDER_MODE=mock` là mặc định. Không có nút/CLI/cron nào được phép bỏ qua chính sách này.
- Chỉ thực hiện **gửi tin thực** khi **tất cả** điều kiện sau được đáp ứng: đã có API hợp lệ; tài khoản/đối tượng nhận được cấp phép; đồng ý nhận tin và mục đích nội dung hợp lệ; template được phê duyệt nếu bắt buộc; môi trường được cấp quyền; người phụ trách **xác nhận cụ thể phạm vi gửi và danh sách người nhận test**. Thiếu một điều kiện thì dừng ở mock.
- Tuyệt đối không sử dụng API không chính thức, reverse engineering, cookie scraping, đăng nhập tự động vào tài khoản cá nhân, Selenium spam chat, vượt rate limit hoặc bypass cơ chế kiểm duyệt.
- Không nhúng access token, OA secret, app secret, DB password trong source, tài liệu, screenshot hoặc commit; dùng `.env`/secret manager và `.env.example` chứa placeholder.
- Không gọi HTTP đến API thật trong unit test, integration test mặc định hoặc chạy demo offline.
- Nếu phát hiện credential có sẵn trong repository/tài liệu, không lặp lại giá trị đó; chỉ cảnh báo vị trí, đề xuất đổi/thu hồi credential với chủ sở hữu và không tự ý thay đổi quyền hoặc production.
- Tuân thủ chính sách Zalo/Meta và các yêu cầu bảo vệ dữ liệu cá nhân, quyền đồng ý nhận tin, hủy đăng ký và lưu vết xử lý.

## 3. NGUYÊN TẮC LÀM VIỆC VỚI DỰ ÁN HIỆN HỮU

- Đầu tiên hãy tự kiểm tra: `pwd`, cây thư mục ở độ sâu vừa đủ, `git status`, phiên bản PHP, cách bootstrap Vtiger, composer/autoload, module custom, service, routes/controllers, cron, cấu trúc SQL và test framework. **Không chạy lệnh có tác dụng ghi vào dữ liệu thật để khảo sát.**
- Tìm tài liệu dự án có sẵn về: `Contacts`, `Organizations`, `Workflow`, `Settings`, `Profiles`, `Roles`, `Sharing Rules`, `Scheduler`, import CSV, `vtigercron.php` và gửi SMS/Email.
- Các tài liệu hướng dẫn trong project chỉ phản ánh tình trạng cài đặt tại thời điểm tài liệu được viết; đối chiếu với **source thực tế** trước khi code.
- Khảo sát xem `cusc/automessage/` đã có gì. **Không ghi đè, xóa, di chuyển hoặc thay đổi code hiện tại nếu chưa hiểu ý nghĩa và tác động.**
- Ưu tiên **module Vtiger độc lập, theo cơ chế đăng ký/module framework mà chính phiên bản hiện tại hỗ trợ**. Nếu không thể cài đặt module chuẩn trong thời gian demo, xây dựng một package độc lập có điểm tích hợp rõ ràng; ghi nhận lý do và đường nâng cấp.
- Tất cả file mới nên đặt dưới `cusc/automessage/` hoặc cấu trúc module tiêu chuẩn mà source đã dùng. Nếu phải chạm file bên ngoài, hãy giải thích file/hàm/điểm mở rộng và mức độ rủi ro; giữ diff tối thiểu.
- Không chỉnh sửa logic nghiệp vụ chính của `Contacts`, `Organizations`, Workflow cũ, Report, PDF Maker hoặc cấu hình production chỉ để demo. Không thêm trigger vào bảng thật.
- Không tự áp dụng migration vào DB thật. Migration cần rõ ràng, chạy độc lập trên môi trường dev và có hướng rollback.
- Mọi thay đổi phải có hướng dẫn chạy trên **Windows + XAMPP (PHP + MariaDB)** nếu source hiện tại hỗ trợ; Linux có thể bổ sung.
- Không kết luận các tên bảng, trường, quan hệ hoặc phiên bản Vtiger khi chưa tìm trong source. Nếu thiếu source/DB thì nêu rõ và thiết kế adapter thay thế có thể cấu hình.

## 4. NGHIÊN CỨU CHÍNH THỨC: ZALO ƯU TIÊN CAO NHẤT

### 4.1. Nguồn tham chiếu cần kiểm chứng tại thời điểm thực hiện

Ưu tiên tài liệu chính thức, ghi URL cụ thể, ngày kiểm tra và phạm vi áp dụng:

- Zalo Developers: https://developers.zalo.me/
- Zalo Developers Documentation: https://developers.zalo.me/docs/
- Zalo OA: https://oa.zalo.me/
- Các loại tin nhắn Zalo OA từ 2026: https://oa.zalo.me/home/documents/vie/guides/tong-quan-cac-loai-tin-nhan-tren-zalo-official-account-_3651713298729094511
- Zalo Business Solutions/ZBS Template Message: https://zalo.solutions/
- Giá ZBS Template Message: https://zalo.solutions/business-message/pricing
- Thông báo chuyển đổi 2026: https://zalo.solutions/news/thong-bao-hop-nhat-dinh-nghia-tin-uid-va-zns-thanh-zbs-template-message/cp1zx4bq8mzhhszgz0br1ocd

**Quan trọng:** Từ năm 2026, không mặc định dùng giải pháp ZNS/UID cũ như một API/template độc lập còn hoạt động theo cơ chế cũ. Phải nghiên cứu chính sách **ZBS Template Message** (giao dịch/hậu mãi, qua UID/SĐT) và **OA OpenAPI/Tin Tư vấn** theo phiên bản hiện hành. Chỉ code endpoint/payload sau khi xác minh tài liệu của API đang được hỗ trợ; không sáng tác endpoint hay parameter.

### 4.2. Câu hỏi bắt buộc phải trả lời

1. Zalo OA là gì? Có những loại OA/tài khoản nào phù hợp với trung tâm tuyển sinh và vai trò pháp nhân?
2. Phân biệt **Tin Tư vấn OA**, **Tin Broadcast**, **ZBS Template Message** (gửi qua UID, gửi qua SĐT). Khả năng tích hợp API của từng loại là gì? Mục đích nào không thể gửi tự động bằng API?
3. Điều kiện tạo OA, xác thực, liên kết Zalo App/ZBS Account, chủ sở hữu tài khoản, OAuth/access token/refresh token, thời hạn token, quyền được cấp, webhook, HTTPS/callback URL.
4. Với Contacts hiện có chủ yếu chứa SĐT, trường hợp nào thực sự **có thể** gửi cho học sinh qua SĐT? Trường hợp nào yêu cầu OA UID, học sinh chủ động tương tác, quan tâm OA, opt-in hoặc điều kiện khác? Không tự biến SĐT thành UID hay giả định API tra cứu danh tính tùy ý.
5. Điều kiện gửi từng loại tin theo mục đích: xác nhận đăng ký / chăm sóc học sinh / chương trình-sự kiện (có thể thuộc nhóm truyền thông/hậu mãi); bắt buộc đăng ký và kiểm duyệt template khi nào?
6. Chi phí: phí đăng ký/xác thực/gói OA, phí ZBS tính theo tin, phân biệt UID/SĐT và loại template, phí tư vấn, chi phí nhà cung cấp trung gian nếu có; thông tin nào chỉ có sau khi đăng nhập tài khoản? **Ghi ngày áp dụng, tiền tệ, nguồn; không tự ước lượng thành giá niêm yết.**
7. Các giới hạn: cửa sổ tương tác, loại nội dung, quota, rate limit, khung giờ, chống spam, nội dung mẫu, nhóm đối tượng, phân loại lỗi và retry. Không dùng dữ liệu/chính sách đã hết hiệu lực.
8. Quy trình nhận callback/trạng thái thực tế và xác minh chữ ký hoặc bảo mật webhook nếu API hỗ trợ.
9. So sánh **tích hợp trực tiếp OpenAPI** với **tích hợp qua nhà cung cấp trung gian được ủy quyền**: điều kiện, ưu nhược điểm, chi phí và mức độ phụ thuộc.
10. Xác định phương án **khả thi nhất cho demo không có API thật** và **phương án đề xuất triển khai thật** (có thể khác nhau).

Lập ma trận: `Use case | Phương thức Zalo | Điều kiện người nhận | Template/Consent | API/Quyền | Phí | Giới hạn | Mức khả thi | Nguồn`.

## 5. NGHIÊN CỨU FACEBOOK MESSENGER (CHỈ SAU ZALO)

Tham khảo tài liệu Meta chính thức và cập nhật tại thời điểm thực hiện:

- Meta Messenger Platform: https://developers.facebook.com/docs/messenger-platform/
- Meta Apps: https://developers.facebook.com/apps/
- Meta Messenger Platform API collection: https://www.postman.com/meta/messenger-platform-api/documentation/iyp204x/messenger-platform-api

Nghiên cứu: Facebook Page, Meta App, Page Access Token, quyền `pages_messaging` và quyền khác nếu tài liệu hiện hành yêu cầu; App Review/Live Mode/Business Verification; Webhooks; Page-Scoped ID (PSID); giới hạn cửa sổ tin nhắn; các trường hợp gửi ngoài cửa sổ theo chính sách đang áp dụng; consent; chi phí, rate limit, logging và chính sách chống spam.

**Không được giả định** chỉ có tên tài khoản Facebook, URL profile, số điện thoại hoặc email trong CRM là có thể nhắn Messenger. Cần luồng liên kết danh tính hợp lệ (người dùng nhắn tin/tương tác qua Page và cung cấp PSID theo API chính thức). Không tự động gửi marketing ngoài giới hạn Meta.

Lập bảng so sánh Facebook ↔ Zalo cho 3 tình huống nghiệp vụ và đề xuất thứ tự triển khai.

## 6. KIẾN TRÚC KỸ THUẬT MODULE RIÊNG

### 6.1. Thiết kế đề xuất, được phép điều chỉnh sau khi đọc source

Thiết kế tách biệt tầng CRM Integration khỏi nền tảng nhắn tin:

```text
CUSC CRM (Contacts / Organizations / Workflows)
                     |
       [CRM Data Adapter / Events]
                     |
       [AutoMessage Application Service]
          |        |         |
    [Consent] [Template] [Outbox/Queue]
                     |
       [Provider Interface / Adapter]
              /               \
        [Zalo Adapter]    [Facebook Adapter]
         /       \              \
    [Mock]     [Real*]         [Mock / Real*]
                     |
       [Delivery Status + Audit + Retry]

* Real adapter CHỈ chạy khi được cho phép và cấu hình hợp lệ.
```

- Áp dụng **Adapter/Strategy** để thay nhà cung cấp mà không sửa nghiệp vụ CRM.
- Mô hình dữ liệu: `SyntheticContact`, `ChannelIdentity`, `MessageTemplate`, `MessageRequest`, `MessageOutbox`, `DeliveryAttempt`, `ConsentRecord` và `AuditLog` (đặt tên thực tế thích hợp với project). Mỗi bản ghi gửi có `channel`, `recipient test ID`, `template`, biến cá nhân hóa, `status`, timestamps, correlation ID, idempotency key.
- Không cần tạo hết entity nếu demo quá nhỏ; chọn cấu trúc đơn giản nhưng phải có bằng chứng cô lập dữ liệu và có đường mở rộng.
- Provider interface có API logic tương đương `validateRecipient`, `checkEligibility`, `renderTemplate`, `send`, `getStatus/handleCallback` (tùy API thực tế hỗ trợ).
- Dùng interface và dependency injection/factory phù hợp phong cách PHP version đang có; không thêm framework lớn vô cớ.
- **Mock provider** trả về phản hồi giả lập có thể dự đoán, mô phỏng success/temporary fail/permanent fail/timeout/rate limit; trạng thái rõ `MOCK_SENT` không đồng nhất với `DELIVERED` thật.
- **Real provider** có lớp HTTP client riêng (nếu có tài liệu API được xác minh); đặt trạng thái `NOT_CONFIGURED` khi thiếu credential. Không chấp nhận `send()` âm thầm gửi thật.
- Dùng escaping HTML, CSRF khi tích hợp giao diện, phân quyền RBAC theo quyền thực của Vtiger; tránh SQL Injection với prepared statements/query builder; hạn chế quyền xem lịch sử gửi.
- Không tự kích hoạt Workflow cũ hoặc cập nhật Contacts; nếu cần integration thật hãy ưu tiên extension point/hook/workflow custom function được source hỗ trợ và **đặt opt-in disabled mặc định**.
- Kiểm soát retry bằng exponential backoff có giới hạn cho lỗi tạm thời; không retry lỗi policy/permission/invalid recipient; chống gửi trùng qua idempotency key; rate limiter; lịch sử/audit và kiểm soát số lần gửi.
- Ghi log kỹ thuật không chứa token/PII; hiển thị dữ liệu test hoặc số được che; chỉ trạng thái provider thực sự xác nhận mới được biểu thị là delivered.
- Không chạy gửi khi không có đồng ý nhận tin, đã opt-out, thiếu quyền hoặc không đúng chính sách/kênh.

### 6.2. Cấu trúc file tham khảo (không rập khuôn nếu khác kiến trúc repo)

```text
cusc/automessage/
  README.md
  .env.example
  docs/
    00-source-audit.md
    01-zalo-research.md
    02-zalo-flow.md
    03-zalo-demo.md
    04-zalo-feasibility.md
    05-facebook-research.md
    06-facebook-flow.md
    07-facebook-demo.md
    08-facebook-feasibility.md
    09-integration-design.md
    10-security-and-data-protection.md
    11-setup-and-run.md
    12-api-account-cost-permissions.md
    13-internship-final-report.md
    14-open-issues.md
  diagrams/
    crm-zalo.mmd
    crm-facebook.mmd
    event-flow.mmd
  fixtures/
    zalo_contacts.synthetic.json
    facebook_contacts.synthetic.json
    templates.synthetic.json
  src/
    Application/
    Domain/
    Integration/CRM/
    Providers/Contracts/
    Providers/Mock/
    Providers/Zalo/
    Providers/Facebook/
    Infrastructure/
    Presentation/
  database/
    migrations/
    seeds/
  tests/
    Unit/
    Integration/
    Manual/
```

Có thể dùng `modules/AutoMessage/` đúng chuẩn Vtiger thay vì đường dẫn `src/` bên trên nếu source chứng minh đây là cách tích hợp chuẩn. Giữ `cusc/automessage/` làm vùng tài liệu, fixture, cấu hình và tooling độc lập nếu cần. Mô tả rõ các file bên ngoài thư mục này được tạo/sửa và lý do.

## 7. CÁC DEMO BẮT BUỘC — ZALO TRƯỚC

Tạo ít nhất **3 bản ghi giả**, **3 mẫu tin có biến**, **3 ca demo**. Có thể tăng số lượng test nếu cần:

### Demo Z1 — Xác nhận đăng ký

- Input: Contact test có tên giả, chương trình giả, mã đăng ký giả và thời điểm đăng ký.
- Trigger: Contact được tạo / trạng thái chuyển sang "Đăng ký" (được mô phỏng bằng event riêng, không tác động CRM thật).
- Output: Mẫu nội dung "Đã tiếp nhận đăng ký của {{full_name}} ... {{registration_code}} ... {{program_name}}".
- Trong mô phỏng phải kiểm tra eligibility, consent, template, deduplication rồi ghi outbox và trạng thái `MOCK_SENT`.
- Nếu chuyển sang ZBS thực tế, chỉ dùng loại template/kịch bản được duyệt và hợp lệ theo chính sách cập nhật; nếu loại tin không phù hợp, ghi rõ `BLOCKED_BY_PROVIDER_POLICY`.

### Demo Z2 — Thông báo/chăm sóc học sinh

- Input: học sinh giả và lịch thông báo giả (ví dụ lịch tư vấn hoặc lịch hoàn thiện hồ sơ).
- Trigger: lịch hẹn test hoặc event thay đổi trạng thái test.
- Output: Nội dung cá nhân hóa `{{full_name}}`, `{{appointment_time}}`, `{{location}}`.
- Demo cả trường hợp được gửi, chưa đồng ý, thiếu định danh Zalo/UID hoặc thông tin hợp lệ → bỏ qua và ghi lý do.

### Demo Z3 — Thông tin chương trình/sự kiện

- Input: dữ liệu sự kiện/khóa học giả lập, người nhận test đã chọn nhận nội dung phù hợp.
- Trigger: chạy thử chiến dịch thông báo trong mock.
- Output: `{{event_name}}`, `{{event_date}}`, `{{registration_link}}` là **đường link thử nghiệm nội bộ**, không phát tán spam.
- Đặc biệt phân biệt **marketing/hậu mãi/broadcast** với **giao dịch**; chỉ lựa chọn cách gửi hợp lệ theo chính sách Zalo, không giả vờ mọi nội dung đều được gửi qua cùng một API.

Với mỗi demo phải chứng minh: input → kiểm tra điều kiện → render template → hàng đợi/outbox → mock provider → phản hồi → lịch sử/audit, kèm bước tái hiện được trên máy khác (CLI/UI tùy codebase). Có test case duplicate, invalid input, no consent, send disabled và lỗi mạng mô phỏng.

**Nếu có UI CRM:** tạo trang riêng để duyệt danh sách test, xem trước nội dung, chọn mẫu, chạy dry-run, xem trạng thái/lịch sử, xem kết quả. Mọi nút “Gửi” phải có xác nhận rõ chế độ và không thể chuyển real mode chỉ bằng thao tác tình cờ.

## 8. FACEBOOK MESSENGER: THỨ TỰ THỰC HIỆN

- Chỉ sau khi 3 demo Zalo mock hoàn tất và test pass mới tiến hành nghiên cứu Facebook đầy đủ.
- Bắt buộc hoàn thiện `05-facebook-research.md`, `06-facebook-flow.md`, `08-facebook-feasibility.md` và bảng so sánh. Chỉ triển khai `MockFacebookProvider` và 3 tình huống tương ứng nếu thời gian/điều kiện cho phép.
- Nếu không có Page token, PSID test, Meta App hoặc quyền hợp lệ thì dừng ở demo mock; tài liệu phải nêu đúng **blocker** và các bước người phụ trách cần làm.
- Không để công việc Facebook làm chậm hoặc gây thay đổi nguy hiểm cho phần Zalo.

## 9. SƠ ĐỒ QUY TRÌNH (TÀI LIỆU CÓ THỂ XEM ĐƯỢC)

Viết sơ đồ **Mermaid** dạng `.mmd`, và chèn bản Markdown vào tài liệu liên quan. Tối thiểu:

1. Sơ đồ kiến trúc hệ thống CRM ↔ AutoMessage ↔ Zalo/Meta (có mock/real adapters).
2. Flowchart **xác nhận đăng ký tự động**: Event → đọc synthetic contact → kiểm tra consent/eligibility → template → queue → provider → log/status.
3. Sequence diagram của demo Zalo (CRM/Test Trigger, AutoMessage, DB dev, Provider Mock, UI).
4. Flow riêng cho gửi thông báo/chăm sóc và chương trình/sự kiện, có nhánh policy block.
5. Flow Messenger: lấy PSID qua tương tác hợp lệ → quyền gửi → Send API/mock → webhook/status.
6. Sơ đồ mô hình dữ liệu hoặc ERD cho các bảng riêng.

Đảm bảo Mermaid đúng cú pháp; không để sơ đồ chỉ là ý tưởng thiếu luồng xử lý lỗi và điều kiện chặn.

## 10. KIỂM THỬ, BẰNG CHỨNG VÀ TIÊU CHÍ NGHIỆM THU

### 10.1. Kiểm thử tự động

- Dùng test framework và coding style tương thích source/PHP. Nếu repo chưa có test runner, cung cấp script kiểm thử tối thiểu bằng PHP CLI và giải thích.
- Unit test: template rendering/escape, mapping, input validation, consent, idempotency, chọn provider, trạng thái, retry, mock response.
- Integration test: fixture synthetic → event → outbox → mock API → log/status, không kết nối database gốc.
- Security test: thiếu token/thiếu quyền không được gửi; dry-run bắt buộc; no-consent; opt-out; lỗi policy; dữ liệu chứa HTML/script; timeout/network fail; không lộ secret.
- Test có bằng chứng (`commands`, kết quả pass/fail, môi trường chạy). Nếu không chạy được do thiếu môi trường, ghi rõ **NOT RUN** kèm hướng dẫn chạy, không bịa kết quả.

### 10.2. Tiêu chí nghiệm thu tối thiểu

- [ ] Có báo cáo kiểm tra source và ranh giới ảnh hưởng (file thay đổi, bảng thay đổi, rủi ro).
- [ ] Không truy vấn/sao chép/cập nhật dữ liệu khách hàng thật từ `cusc_db_170326`.
- [ ] Có module/package riêng, cấu hình riêng, adapter provider riêng.
- [ ] `mock` và `dry-run` bật mặc định; test chứng minh không tạo outbound HTTP request thật.
- [ ] Có tối thiểu 3 demo Zalo chạy với dữ liệu giả, có nhật ký trạng thái và xử lý lỗi.
- [ ] Có cơ chế ngăn trùng tin, kiểm soát consent, opt-out, giới hạn gửi và phân quyền.
- [ ] Có sơ đồ luồng, tài liệu setup, data model, giao diện hoặc CLI demo.
- [ ] Nghiên cứu **Zalo 2026** có nguồn chính thức và ma trận API/tài khoản/quyền/chi phí/giới hạn.
- [ ] Có nghiên cứu Facebook/Messenger kèm sơ đồ, đánh giá feasibility và danh sách blocker.
- [ ] Có bảng đề xuất triển khai thực tế và báo cáo cuối kỳ, phân biệt rõ `ĐÃ CHẠY MOCK`, `ĐÃ KIỂM CHỨNG API`, `CẦN TÀI KHOẢN`, `CHƯA THỰC HIỆN`.
- [ ] Không làm hỏng hoạt động bình thường của Vtiger CRM và không có chỉnh sửa trái phép với database/production.

## 11. BỘ TÀI LIỆU BÀN GIAO BẮT BUỘC

Mỗi nội dung phải theo chuỗi **Nghiên cứu → Sơ đồ → Demo → Đánh giá**. Các báo cáo phải phản ánh đúng việc đã thực hiện, không dùng nhận định chưa xác minh như sự thật.

### 11.1. Nghiên cứu

`01-zalo-research.md`, `05-facebook-research.md`, `12-api-account-cost-permissions.md`:
- Bối cảnh và mục tiêu; thuật ngữ; giải pháp/loại tin; bảng so sánh; API và cách xác thực.
- Tài khoản OA/ZBS/Meta App/Facebook Page cần có, quyền cụ thể, bước xin cấp và người chịu trách nhiệm.
- Đối tượng được phép nhận; tương tác/consent/opt-out, template và phê duyệt.
- Chi phí cố định, chi phí/tin, phí bên thứ ba (nếu có); bảng tính chi phí giả định theo 100/1.000/10.000 tin, tách phí ước tính với giá đã xác thực.
- Hạn mức, cửa sổ tương tác, khả năng webhook/status, nguy cơ thay đổi chính sách.
- Link nguồn gốc và ngày tra cứu/hiệu lực; những điểm chưa kiểm chứng và cần xác nhận.

### 11.2. Sơ đồ

`02-zalo-flow.md`, `06-facebook-flow.md`, `diagrams/*.mmd`:
- Sơ đồ hệ thống, sequence, flowchart nghiệp vụ, lỗi, bảng mapping `CRM field ↔ template param/provider recipient`.

### 11.3. Demo

`03-zalo-demo.md`, `07-facebook-demo.md` (Facebook: ghi mock hoặc blocked nếu không thể test):
- Yêu cầu môi trường, lệnh cài đặt, cấu hình `.env.example`, lệnh seed test, lệnh chạy.
- Ảnh chụp nếu môi trường cho phép, hoặc transcript kết quả console/HTTP đã **ẩn mọi secret/PII**.
- Input mẫu, output mong đợi, output thực, số ca pass/fail, cách reset môi trường test.
- Không dùng từ "gửi thành công" nếu mock; ghi rõ "Mô phỏng gửi thành công (MOCK_SENT)".

### 11.4. Đánh giá triển khai

`04-zalo-feasibility.md`, `08-facebook-feasibility.md`, `13-internship-final-report.md`:
- Đánh giá theo các trục: pháp lý/chính sách, tài khoản, API, mức khó kỹ thuật, dữ liệu định danh người nhận, chi phí, rủi ro, phụ thuộc vận hành.
- So sánh triển khai trực tiếp vs trung gian; lộ trình PoC → pilot nội bộ → production, tiêu chí go/no-go.
- Checklist cần đơn vị cung cấp: OA xác thực, App, ZBS, template được duyệt, người nhận test tự nguyện, budget, server HTTPS/callback, quyền admin/IT, quy trình vận hành.
- Phần cuối: phần đã hoàn thành, chưa hoàn thành, bằng chứng, blocker, đề xuất ưu tiên và dự toán **có dẫn nguồn**.

## 12. THỨ TỰ THI CÔNG BẮT BUỘC VÀ CÁCH BÁO CÁO

Thực hiện thành các phase. Sau mỗi phase cập nhật `docs/14-open-issues.md` và ghi tiến độ ngắn:

**Phase 0 — Khảo sát và bảo vệ dữ liệu**
- Kiểm tra repo, trạng thái Git, phiên bản công nghệ, `automessage/`, `Zalo_Data.txt`, các điểm mở rộng CRM và kết nối DB. Chỉ đọc metadata cần thiết, không đụng dữ liệu khách hàng.
- Xuất `00-source-audit.md`: phát hiện kỹ thuật, rủi ro, file dự kiến thay đổi, cách cách ly.

**Phase 1 — Nghiên cứu Zalo và ra quyết định thiết kế**
- Tra cứu nguồn chính thức năm 2026, chọn các API/loại tin phù hợp 3 use case và liệt kê các blocker.
- Viết `01-zalo-research.md`, `02-zalo-flow.md`, `09-integration-design.md`, `12-api-account-cost-permissions.md` và các Mermaid cần thiết.

**Phase 2 — CODE ZALO MOCK DEMO**
- Cài module/package riêng; tạo synthetic fixtures; provider mock; cấu hình; template; event handler; outbox; retry/idempotency/consent; thao tác demo; test.
- Chạy 3 demo; ghi bằng chứng và `03-zalo-demo.md`. Mặc định không gửi tin thật.

**Phase 3 — Zalo Real Adapter (CHỈ NẾU KHẢ THI)**
- Chỉ tạo adapter HTTP dựa trên API đã xác minh; nếu thiếu quyền/token/template thì cung cấp skeleton cấu hình an toàn hoặc ghi `BLOCKED`.
- Chỉ thực sự gửi tới danh sách test khi người quản lý cấp phép và phê duyệt riêng. **Không được tự bật real mode.**
- Hoàn thiện `04-zalo-feasibility.md`, bảng checklist triển khai.

**Phase 4 — Facebook Messenger**
- Nghiên cứu quy định Meta; vẽ sơ đồ; nếu đủ điều kiện, thêm mock adapter và demo; tuyệt đối không gửi tin không được cho phép.
- Hoàn thiện tài liệu Facebook và bảng so sánh.

**Phase 5 — Báo cáo cuối kỳ và bàn giao**
- Viết `13-internship-final-report.md`, `README.md`, `11-setup-and-run.md`; kiểm tra sơ đồ/test/lệnh chạy/lỗi tồn đọng.
- `git diff --stat`, tổng hợp file thêm/sửa và tác động; **không tự commit/push/deploy production nếu chưa được yêu cầu và cấp phép**.

## 13. ĐỊNH DẠNG PHẢN HỒI CỦA AGENT

Khi bắt đầu, hãy:
1. Tóm tắt rất ngắn đường dẫn project, trạng thái mã nguồn, phiên bản Vtiger/PHP phát hiện **thực tế**, trạng thái file `Zalo_Data.txt` (chỉ `exists/absent`, `safe/needs_review`; tuyệt đối không hiển thị nội dung nhạy cảm), chiến lược cách ly và kế hoạch phase.
2. **Sau đó tiến hành sửa code và tạo tài liệu**, không dừng để hỏi các thông tin không bắt buộc cho demo mock.
3. Nếu gặp blocker tài khoản/API, tiếp tục hoàn thiện mock + tài liệu và ghi `BLOCKED_FOR_LIVE_INTEGRATION`; chỉ hỏi khi hành động đó thực sự cần quyền/credential/quyết định của người phụ trách.
4. Sau mỗi phase báo cáo: `Đã làm | File tạo/sửa | Lệnh kiểm thử | Kết quả | Blocker | Bước tiếp theo`.
5. Khi kết thúc, báo cáo chính xác: demo nào đã chạy, test pass/fail/not run, real API nào thực sự được kiểm chứng, phần nào chỉ là mock, file bàn giao và các điều kiện còn thiếu để production.

## 14. YÊU CẦU CHẤT LƯỢNG

- Làm thật, kiểm thử thật, có đầu ra thực tế; không chỉ trả lời lý thuyết.
- Thiết kế đơn giản nhất đáp ứng demo, tránh overengineering, nhưng phải **mở rộng được về sau**.
- Hạn chế phụ thuộc bên ngoài; không tự cài tool hoặc đụng hệ thống bên ngoài khi chưa cần.
- Tôn trọng code style hiện tại, code dễ đọc, tên rõ ràng, validation đầy đủ, lỗi có xử lý.
- Không đánh đồng **nghiên cứu**, **mock API**, **sandbox chính thức**, **production đã gửi thành công**.
- Bảo vệ dữ liệu khách hàng và vận hành CRM hiện hữu là ưu tiên cao hơn mọi demo.

**BẮT ĐẦU NGAY VỚI PHASE 0, SAU ĐÓ PHASE 1 VÀ PHASE 2 (ZALO).**
