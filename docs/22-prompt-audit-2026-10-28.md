# Đối chiếu toàn bộ `docs/prompt.md` — 28/10/2026

Tài liệu này phân biệt **đã kiểm thử**, **một phần** và **chưa triển khai/kiểm chứng**. Có mã nguồn không đồng nghĩa chức năng đã hoạt động trên trình duyệt hoặc với Zalo thật. Các test tự động dùng dữ liệu giả và transport giả; không gửi tin thật.

## Kiến trúc và dữ liệu đã xác minh

- CRM là Vtiger 8.4/PHP 8.2/MySQL trên local. Contact chính nằm ở `vtiger_contactdetails`, custom field ở `vtiger_contactscf`, quyền và timestamp ở `vtiger_crmentity`. `accountid` nối đến Organization; `accountname` thường được dùng làm tên THPT nhưng chưa có ràng buộc phân loại trường học.
- Năm trường nghiệp vụ: tên (`firstname`, `lastname`), số (`mobile`, `phone`), trạng thái (`cf_2050`), trạng thái chi tiết (`cf_2052`), THPT (Organization liên kết). Các trường tồn tại nhưng không bắt buộc đầy đủ ở mọi Contact. Chưa có trường chuyên dụng cho đồng ý nhận tin, nguồn và thời điểm đồng ý.
- `mail_filters.php` đọc metadata CRM, hỗ trợ tên, số, email và `accountname`; bộ lọc AutoMessage đọc SQL trực tiếp trước phân trang. Database local kết nối được; lần quét chỉ đọc gần nhất có 12.347 Contact đang hoạt động.
- Lỗi thêm Contact trước đây liên quan trigger gọi procedure thống kê Account bị thiếu; procedure hiện có trên local. Bài test schema tạm sao chép cấu trúc và 11 trigger, thêm/cập nhật Contact giả thành công. Chưa nghiệm thu form Save và import Vtiger trên một bản CRM tách biệt.

## Trạng thái theo phần của prompt

| Phần / yêu cầu | Trạng thái và bằng chứng | Phần còn thiếu |
| --- | --- | --- |
| I.3 Cấu trúc Contact, Organization, `mail_filters` | **Đã kiểm tra** mã và DB; bảng trường ở [audit trước](19-audit-and-progress-2026-10-27.md). | Quy tắc phân biệt Organization là THPT. |
| I.4 Năm trường nghiệp vụ | **Một phần**: trường có sẵn và dùng trong màn chọn gửi; số thiếu `0` được chuẩn hóa khi đọc. | Ràng buộc/validation đầy đủ trên form và import; consent có nguồn/thời điểm. |
| I.5 Thêm và import Contact | **Một phần**: trigger/schema tạm và CSV preflight qua test; admin có thể tải CSV lên để xem lỗi/trùng trước khi dùng Import Vtiger. Log import không ghi giá trị Contact. | Nghiệm thu form tạo/sửa/import Vtiger, chống gửi form lặp ở backend, lý do lỗi theo dòng trong UI import Vtiger. |
| II.6 Danh mục và cập nhật trạng thái | **Một phần**: picklist `vtiger_cf_2050`, chi tiết `cf_2052`, ModTracker có lịch sử; 9 giá trị active trên local. | Thử thật UI quản lý picklist, quyền nhân viên và mọi đường cập nhật/import. |
| II.7 Lọc nhiều trạng thái | **Đã kiểm thử trên backend và UI giả lập**: OR trạng thái, kết hợp tên/số/THPT, tổng số, phân trang và chọn nhiều trang. | Chọn để gửi vẫn giới hạn 100 Contact; chỉ có thứ tự ID giảm dần, chưa có chọn cột sắp xếp. |
| III.8 Lịch sử Contact | **Một phần, mới mở rộng**: widget hợp nhất sự kiện ModTracker và chiến dịch, giữ trạng thái lịch sử tại thời điểm từng sự kiện; quyền DetailView được kiểm tra ở backend. Test giả lập và truy vấn local chỉ đọc qua. | Chưa hợp nhất ModComments, luồng gửi ZBS trực tiếp lưu JSON, nội dung đầy đủ của mẫu, sự kiện Zalo cá nhân/kết bạn; chưa kiểm thử widget trên trình duyệt CRM thật. |
| III.9 Gần thời gian thực | **Một phần**: polling 15 giây cho chiến dịch và widget Contact. | Chưa có SSE/WebSocket, đồng bộ toàn CRM và trạng thái kết nối Zalo; chưa có webhook giao tin. |
| IV.10 Chuẩn hóa số | **Đã kiểm thử quy tắc hiện tại**: `0`, `+84`, `84` và 9 chữ số thiếu `0` được quy về `84...`; số gốc giữ nguyên. | Chưa dùng thư viện quốc tế, chưa chuẩn hóa bền vững trong DB; số không chắc chắn vẫn bị loại. |
| IV.11 Trùng số | **Một phần**: kiểm tra trong lựa chọn và toàn bộ kết quả lọc, Dry Run đối chiếu CRM, CSV báo cáo; chiến dịch lưu hàng bị loại và unique key theo số chuẩn hóa. | Preflight chưa được nhúng vào UI import; chưa có quy trình xử lý/đánh dấu quan hệ các hồ sơ trùng trong CRM. |
| V.12 OA/ZBS hiện có | **Một phần**: adapter, template, token local, xử lý lỗi và một lần API từng được chủ sở hữu báo `API_ACCEPTED`; test tự động chỉ mock. | Chưa kiểm chứng giao tin thực tế, làm mới token tự động hoặc webhook có xác thực nguồn. |
| V.13 Chọn và gửi theo danh sách | **Một phần**: chọn Contact, mẫu duyệt, preview, Dry Run, chiến dịch, worker mock và ước tính phí nếu admin điền đơn giá mẫu trong cấu hình local. | Consent/mục đích mẫu chưa có dữ liệu xác minh tự động; giá hiện tại chưa được xác minh với Zalo; gửi chiến dịch thật đang tắt. |
| VI.14 Nghiên cứu `zca-js` | **Nghiên cứu tài liệu**: tác giả tự ghi đây là API không chính thức; có API gửi/tra cứu/kết bạn theo tài liệu. | Chưa thử tài khoản CUSC hoặc xác nhận điều kiện sử dụng. |
| VI.15–16 Dịch vụ Zalo cá nhân | **Chưa triển khai** service đăng nhập, quản lý phiên, mapping người nhận hoặc gửi. | Cần bằng chứng kỹ thuật và quyền sử dụng phù hợp trước POC với tài khoản thử. |
| VII.17 Kết bạn tự động | **Chưa triển khai**; mới có tài liệu khả thi. | POC có kiểm soát, consent, kiểm tra bạn bè, trạng thái và chính sách. |
| VIII.18 Quản lý chiến dịch | **Một phần**: DB snapshot, recipient, event, trạng thái, lịch sử, CSV; test DB tạm và mock worker qua. | Chưa có phê duyệt riêng, thời gian kết thúc và thống kê thành công/thất bại ở mức chiến dịch đầy đủ trên UI. |
| VIII.19 Chia đợt và phục hồi | **Một phần**: batch size local, queue có transaction, pause/resume/cancel/recovery `UNKNOWN_OUTCOME`; test cạnh tranh/idempotency. | Chưa cài scheduler local, chưa thử rate limit với OA thật; không tự retry kết quả chưa xác định. |
| IX.20 Menu | **Đã làm theo chỉ đạo mới của chủ sở hữu**: mục riêng cùng cấp với **CÔNG CỤ**; chỉ admin nhìn thấy. | Khác vị trí trong prompt cũ vì yêu cầu sau của người dùng có ưu tiên cao hơn. |
| IX.21 Giao diện | **Một phần**: OA, trạng thái cấu hình, bộ lọc, preview, kiểm tra trùng, ước tính phí theo đơn giá local, chiến dịch, kết quả, CSV và kiểm tra file trước import. | Chưa có kênh Zalo cá nhân khả dụng và nghiệm thu trực quan toàn bộ UI. |
| IX.22 Phân quyền | **Một phần**: backend chặn non-admin, kiểm tra DetailView từng Contact, CSRF. | Chưa có quyền riêng cho tạo/phê duyệt/gửi/xuất; nhân viên thường chưa dùng được luồng chiến dịch. |
| X.23 Báo cáo | **Đã kiểm thử với chiến dịch giả**: CSV chứa cả bản ghi bị loại, lỗi, chưa rõ kết quả; chặn công thức bảng tính. | Chưa đối chiếu báo cáo với gửi OA thật. |
| XI.24 Dữ liệu mẫu | **Đã có** fixture ngoại tuyến 250 Contact, không dùng số thật để gửi. | Chưa có seed chạy qua UI Vtiger trên CRM test tách biệt. |
| XI.25 Kiểm thử | **Một phần**: unit, UI DOM giả, MySQL schema tạm, smoke local chỉ đọc. | Thiếu nghiệm thu form/import thật, trình duyệt thật, webhook, worker OA thật và POC cá nhân. |
| XII.26–27 Kiến trúc/triển khai | **Một phần**: tách adapter/queue/worker/CSV và tài liệu local. | Chưa có OAuth refresh, webhook có xác thực, scheduler, quy trình triển khai production. |
| XIII.28–30 Báo cáo/nghiệm thu | **Báo cáo này cập nhật tiến độ**; chưa đủ điều kiện đánh dấu nghiệm thu cuối. | Các mục chưa đạt nằm ở cột trên, cần kiểm chứng theo giai đoạn. |

## Thay đổi trong lượt này

1. Widget Contact đọc thêm ModTracker và ghép với sự kiện chiến dịch qua `ContactTimeline.php`; truy vấn chỉ đọc và giới hạn tối đa 100 sự kiện trả về.
2. Lịch sử chiến dịch lấy `status` từ `detail_json` của từng sự kiện. Trạng thái hiện tại của recipient không còn ghi đè nhãn sự kiện cũ; ví dụ snapshot `READY` vẫn là “chưa gửi” sau khi có sự kiện `DELIVERED` riêng.
3. Thời điểm ModTracker được chuyển từ múi giờ cấu hình PHP của CRM sang UTC ở API, sau đó widget hiển thị giờ Việt Nam. Điều này dựa trên việc Vtiger ghi `changedon` từ `modifiedtime` theo múi giờ cấu hình hiện tại; bản ghi lịch sử được tạo dưới cấu hình múi giờ khác cần đối chiếu riêng.
4. Widget hiển thị người cập nhật, trạng thái trước/sau, chi tiết trạng thái mới khi chỉ sửa chi tiết, mẫu chiến dịch và mã lỗi nếu có. Không trả raw provider payload hoặc token.

## Kiểm tra và giới hạn

- `contact-timeline.php`, `contact-history.php` và `contact-history-ui.cjs` qua; smoke local chỉ đọc thấy 3 sự kiện ModTracker ở Contact mẫu và truy vấn campaign events hợp lệ. `campaign-store.php --mysql-test` qua trên schema tạm.
- `admin.php` (75 kiểm tra), `admin-ui.cjs`, `zbs-dev.php` (26), `zbs-crm.php` (34), `run.php`, `import-preflight.php`, `import-diagnostics.php`, `contact-duplicates.php` và `contact-db-isolation.php` đều qua. Không test nào gọi Zalo thật.
- `campaign_send_enabled=false` trên local. Chưa gửi chiến dịch thật; chưa xác nhận delivery qua webhook. Browser automation không kết nối được phiên trình duyệt của người dùng, nên widget mới chưa được kiểm tra trực quan.

## Thứ tự tiếp theo

1. Tạo CRM test tách biệt, nghiệm thu form thêm/sửa và import CSV của Vtiger bằng Contact giả; sửa lỗi phát sinh dựa trên kết quả thật. Không dùng database vận hành để thử tạo hàng loạt.
2. Thiết kế consent có nguồn/thời điểm và quy tắc điều kiện theo mẫu ZBS; bổ sung quyền phê duyệt/gửi riêng trước khi mở rộng cho nhân viên.
3. Xác minh webhook/đối soát từ tài liệu và tài khoản OA hiện hành, rồi thử với người nhận đủ điều kiện; giữ `API_ACCEPTED` khác `DELIVERED`.
4. Chỉ làm POC Zalo cá nhân/kết bạn khi có tài khoản thử được cho phép, mục đích phù hợp và phương thức ổn định. [Repository `zca-js`](https://github.com/RFS-ADRENO/zca-js) tự xác định là API không chính thức; chưa có bằng chứng phù hợp để bật gửi hàng loạt.

## Bổ sung trong lượt tiếp theo cùng ngày

- Đã thêm `unit_price_vnd` tùy chọn cho từng mẫu ZBS trong cấu hình local. Dry Run và chi tiết chiến dịch tính `số READY × đơn giá` khi giá là số nguyên hợp lệ. Giá không được tự điền từ ảnh hoặc mặc định; thiếu giá thì giao diện ghi rõ không có ước tính. Giá ở trang chi tiết dựa trên cấu hình **hiện tại**, chưa được chốt tại thời điểm tạo chiến dịch.
- Đã thêm mục kiểm tra CSV ngay trong giao diện admin. Backend chỉ nhận upload tối đa 10 MB, so sánh số chuẩn hóa với Contact hiện có, dùng `ImportPreflight` để đếm lỗi/trùng và trả tối đa 30 số dòng. Request này không lưu file vĩnh viễn, không tạo Contact và không gọi Zalo. Import Vtiger thật vẫn cần nghiệm thu riêng.
- Test `zbs-crm.php` (37 kiểm tra), `import-preflight.php`, `admin-ui.cjs`, `campaign-store.php --mysql-test` và smoke CRM local chỉ đọc đều qua. Lệnh preflight CLI với CSV synthetic một dòng đã so sánh 10.748 số chuẩn hóa đang có trong CRM, không ghi database. Chưa thử upload qua phiên trình duyệt CRM thật.
- Browser Use không trả về trình duyệt nào đang kết nối; Computer Use native trả lỗi `failed to connect native pipe`. Vì vậy chưa thể nghiệm thu bằng thao tác trình duyệt thật trong lượt này.

## Bổ sung ngày 17/11/2026: loại số trước khi gửi

- Giao diện có nút **Bỏ số trùng, thiếu hoặc không hợp lệ trong danh sách đã chọn**. Backend đọc lại Contact, chuẩn hóa số và giữ Contact đầu tiên theo thứ tự chọn cho mỗi số hợp lệ. Danh sách bị bỏ ghi rõ Contact và lý do; không sửa hoặc xóa Contact trong CRM.
- **Xem trước mẫu ZBS** cũng tự loại số trùng/thiếu/sai và Contact không đủ điều kiện mẫu/cấu hình. Chỉ danh sách còn lại được cấp mã xác nhận gửi. Nếu không còn ai, màn hình hiển thị lý do và không cấp mã. Khi bấm gửi, backend vẫn đọc lại Contact và so sánh fingerprint; dữ liệu thay đổi thì phải xem trước lại.
- Chiến dịch đã lưu vẫn giữ hàng cho Contact bị loại (`SKIPPED_DUPLICATE` hoặc `NOT_ELIGIBLE`) để CSV báo cáo có đủ dấu vết; worker chỉ nhận hàng `READY/PENDING` theo luồng hiện có.
- Test synthetic `admin.php` (79 kiểm tra), `zbs-crm.php` (39), `admin-ui.cjs`, `campaign-store.php --mysql-test` đều qua. Smoke local chỉ đọc trên 25 Contact đầu giữ 20, bỏ 5; không in tên/số và không ghi CRM. `campaign_send_enabled=false`, không gửi Zalo thật.
