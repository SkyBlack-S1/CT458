# Tiến độ và vấn đề còn mở

Ngày 08/10/2026.

| Phase | Đã làm | Kiểm thử/kết quả | Blocker/bước tiếp |
|---|---|---|---|
| 0 | Audit source, kiểm tra Zalo_Data theo cấu trúc, ranh giới cô lập | PHP 8.2.12, Vtiger 8.4.0; file needs_review | Không dùng dữ liệu thật |
| 1 | Tài liệu Zalo 2026, chi phí, ma trận, sơ đồ, thiết kế | Nguồn chính thức đã truy cập | API/token/payload chi tiết cần tài khoản |
| 2 | Package Zalo mock, 3 fixtures/cases, outbox/audit/tests | 18/18 PASS; 3/3 MOCK_SENT | Chưa tích hợp giao diện Vtiger |
| 3 | Đánh giá live, không dựng endpoint đoán | BLOCKED_FOR_LIVE_INTEGRATION | OA/ZBS, template, quyền, consent, giá thực |
| 4 | Nghiên cứu Messenger, flow, feasibility | Tài liệu Meta Postman đã xem | Chưa có Page/App/PSID; mock Messenger chưa làm |
| 5 | README, setup, báo cáo cuối, kiểm tra diff | Sẽ cập nhật sau rà soát cuối | Xác minh lại chính sách trước pilot |

Để production: chủ sở hữu cần cung cấp phê duyệt bằng văn bản về tài khoản, mục đích, người nhận test và dữ liệu; đội kỹ thuật cần viết real adapter dựa trên API trong tài khoản, webhook HTTPS xác minh, outbox DB độc lập và quyền truy cập. Không có cron/live send trong bản hiện tại.

UI Vtiger/RBAC chưa triển khai vì sẽ phải đăng ký module và quyền trong DB CRM đang được sử dụng; hiện chưa có DB dev riêng hoặc tài khoản quản trị dành cho thử nghiệm. CLI offline hoàn thành demo nhưng chưa đáp ứng tiêu chí duyệt danh sách và lịch sử trong UI CRM. Trước khi thêm UI cần tạo DB dev cô lập, module permission, CSRF và chỉ hiển thị dữ liệu synthetic.
