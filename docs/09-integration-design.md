# Thiết kế tích hợp

**Cập nhật giao diện local:** đã thêm route Settings/Vtiger/AutoMessage, adapter `AdminContacts` đọc Contacts theo trang, preview và bản nháp trong session admin; xem [15-admin-local.md](15-admin-local.md). Người dùng đã yêu cầu chọn danh sách từ database, nên phần đọc này được thực hiện ngoài adapter synthetic của CLI. Chưa có sender thật hoặc hook tự gửi. Nội dung bên dưới mô tả kiến trúc CLI ban đầu.

Package hiện có `SyntheticCrmAdapter` → `Engine` → `JsonOutbox` → `MockZaloProvider`. Interface `Provider` cho phép thay provider về sau. Vtiger hỗ trợ module tại `modules/` và event `vtiger.entity.aftersave` qua `VTEventsManager`, nhưng bản demo không cài module/hook vì việc đọc Contacts thật hoặc ghi trạng thái vào CRM nằm ngoài phạm vi dữ liệu thử.

Mô hình demo: synthetic contact (ID, UID giả, consent scopes, opt-out), template (purpose, classification, approved_mock), event (ID, contact, template, params), outbox (idempotency hash, status, attempt, UTC timestamp), audit (ID/status/reason). Outbox lưu JSON riêng và khóa file khi cập nhật. Với production nhiều worker, thay bằng bảng độc lập trong DB riêng có unique key và transaction, không dùng file JSON.

State: `BLOCKED` → lý do; hợp lệ → `MOCK_SENT`, `RETRY_PENDING` hoặc `MOCK_FAILED`; `DUPLICATE` là phản hồi không tạo bản ghi mới. Retry mock chạy sau tối thiểu 60 giây; lỗi vĩnh viễn không retry. Cần thêm provider callback để phân biệt provider accepted/delivered khi có API thật. `MOCK_SENT` không đồng nghĩa delivered.

Các điểm mở rộng cần thiết trước production: CRM field mapping và quyền đọc theo role, event handler opt-in, consent evidence có thời hạn, real provider được kiểm chứng, webhook signature, queue DB, job lock, kill switch, đối soát và dashboard RBAC. Không có migration áp dụng hiện tại; rollback demo là xóa riêng `automessage/runtime/outbox.json` và bỏ thư mục `automessage`.
