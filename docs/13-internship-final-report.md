# Báo cáo cuối đợt — nghiên cứu gửi tin tự động CUSC CRM

Ngày 08/10/2026. Mục tiêu là thử quy trình xác nhận đăng ký, chăm sóc học viên và thông tin chương trình/sự kiện. Kết quả đã đạt: package mock Zalo độc lập, fixture tổng hợp, outbox, audit, consent/opt-out, kiểm tra template, chống trùng, giới hạn nội bộ, retry mock, 3 ca demo và 18 unit/integration/security checks pass. Không dùng dữ liệu khách hàng, không kết nối DB thật và không gửi tin thật.

Nghiên cứu chính sách Zalo 2026 xác định ZBS Template Message thay luồng ZNS/UID cũ; template phải được duyệt, UID và SĐT là hai luồng khác nhau. Broadcast dùng OAM Web; Tin Tư vấn OpenAPI có cửa sổ 7 ngày sau tương tác. Kênh Messenger cần Page/App/`pages_messaging`, Page token, PSID và cửa sổ 24 giờ hoặc quyền khác phù hợp. Các thông tin này được dẫn nguồn trong tài liệu kênh.

| Hạng mục | Trạng thái | Bằng chứng |
|---|---|---|
| Zalo Z1/Z2/Z3 | ĐÃ CHẠY MOCK | `cli.php demo`, `docs/03-zalo-demo.md` |
| Test | PASS 18/18 | `tests/run.php` |
| Zalo API thật | CHƯA KIỂM CHỨNG API | Thiếu tài khoản, token, template, test consent |
| Messenger | NGHIÊN CỨU; CHƯA CHẠY MOCK | `docs/05-08` |
| Production | CHƯA THỰC HIỆN | Không có integration live hoặc migration |

Khuyến nghị: CUSC ưu tiên Zalo ZBS cho thông báo giao dịch/chăm sóc nếu mẫu và consent hợp lệ; phân loại sự kiện là Hậu mãi/Broadcast theo chính sách. Quy trình chuyển tiếp: xác thực OA và gói API → template phê duyệt → pilot danh sách tự nguyện → xác minh API/webhook/chi phí → kiểm tra pháp lý, RBAC, dữ liệu → go/no-go production. So sánh trực tiếp/trung gian tại `04-zalo-feasibility.md`.

Rủi ro tồn đọng: dữ liệu định danh người nhận thực, quyền API, webhook/token, giới hạn và giá theo tài khoản, consent/opt-out, lưu trữ an toàn. Không đưa demo vào production khi chưa giải quyết. Danh sách chi tiết tại `14-open-issues.md`.
