# Phase 3 — đánh giá triển khai Zalo thật

**BLOCKED_FOR_LIVE_INTEGRATION**. Mock đã chạy; chưa có OA/ZBS account được xác nhận, App/API grant, template được duyệt, UID/SĐT test tự nguyện, chính sách consent và ngân sách. Chưa kiểm chứng endpoint/payload/token/webhook bằng tài khoản thật, nên không viết adapter HTTP dựa trên phỏng đoán.

Lộ trình: (1) pháp nhân tạo/xác thực OA; (2) chọn gói hỗ trợ OpenAPI, liên kết ZBS; (3) duyệt mẫu riêng cho giao dịch, chăm sóc, hậu mãi; (4) lấy danh sách test tự nguyện và bằng chứng consent; (5) trong môi trường staging, xác thực OAuth/token, endpoint, webhook HTTPS/chữ ký, lỗi/rate limit; (6) pilot giới hạn; (7) production sau go/no-go. Không được đổi `AUTOMSG_ENABLED` trong bản mock để gửi thật: code cố ý fail closed.

Go/no-go: chứng minh ủy quyền tài khoản, mapping người nhận, template/purpose, opt-out, kiểm soát truy cập, idempotency xuyên tiến trình, quota, log không PII, sao lưu và đối soát callback. Với chiến dịch sự kiện, bộ phận phụ trách phải phân loại Hậu mãi/Broadcast đúng quy định; không gắn nhãn giao dịch cho quảng cáo.

Rủi ro chính: thay đổi giá/quy định Zalo, dữ liệu nhận tin không có consent, sai UID, template bị từ chối, retry gây trùng, lộ token. Giải pháp: policy gate phía server, token trong secret manager, event outbox DB độc lập, callback xác minh chữ ký theo tài liệu được cấp, giới hạn batch và kill switch.
