# Phase 2 — bằng chứng demo Zalo

Môi trường: Windows XAMPP PHP 8.2.12, ngày 08/10/2026. Chạy từ `D:\PROJECT\cusc`:

```bat
C:\xampp\php\php.exe automessage\tests\run.php
C:\xampp\php\php.exe automessage\cli.php demo
C:\xampp\php\php.exe automessage\cli.php show
```

Kết quả thực tế của lượt thử: **18/18 kiểm tra PASS**, Z1/Z2/Z3 đều trả `MOCK_SENT` với `MOCK_ACK_ONLY`. Đây là **mô phỏng gửi thành công**, không phải người dùng Zalo đã nhận. Outbox giữ event ID, template, nội dung giả, trạng thái, attempt, UTC timestamp; audit giữ ID, trạng thái, lý do.

| Case | Input giả | Kiểm tra | Kết quả thực |
|---|---|---|---|
| Z1 | `SYN-001`, `TEST-REG-001`, Chương trình Giả lập A | transactional consent, UID, template, dedup | MOCK_SENT |
| Z2 | `SYN-001`, 10:00 15/10/2026 tại Phòng Mẫu 01 | care consent, UID, template | MOCK_SENT |
| Z3 | `SYN-001`, Ngày hội Mẫu, link `example.invalid` | marketing consent, opt-out, template giả | MOCK_SENT |

Test bổ sung kiểm tra duplicate, thiếu consent, opt-out, thiếu UID, sai phân loại template, timeout/backoff/retry, lỗi vĩnh viễn, HTML injection, thiếu biến, input sai, rate limit và các cờ real/dry-run. Chạy lần hai trả `DUPLICATE` theo idempotency key. Không có HTTP request outbound trong mã demo.

Reset chỉ file `automessage/runtime/outbox.json` sau khi đã đóng các tiến trình demo; fixture không đổi. Chi tiết lệnh tại [11-setup-and-run.md](11-setup-and-run.md).
