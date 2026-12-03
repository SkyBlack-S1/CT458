# Luồng Zalo

Sơ đồ kiến trúc và sự kiện tại `../diagrams/crm-zalo.mmd`, `../diagrams/event-flow.mmd`. Bản chạy hiện tại lấy sự kiện giả từ CLI, đọc fixture JSON, kiểm tra UID/consent/opt-out/template, render đã escape HTML, lưu outbox, gọi provider mock, ghi audit. Không có kết nối CRM hoặc API.

```mermaid
flowchart LR
 E[Synthetic event] --> C[SyntheticCrmAdapter]
 C --> G{UID test, consent, opt-out, template?}
 G -- No --> B[BLOCKED + reason + audit]
 G -- Yes --> D{Duplicate or local limit?}
 D -- Yes --> B
 D -- No --> Q[Outbox]
 Q --> P[MockZaloProvider]
 P --> S[MOCK_SENT]
 P --> T[RETRY_PENDING / MOCK_FAILED]
 S --> A[Audit]
 T --> A
```

Mapping hiện tại: `contact.id` → synthetic contact ID, `contact.recipient` → mã UID không thể gửi, `contact.full_name` → `{{full_name}}`; event params → các biến còn lại. Không có mapping DB thật. Z1 dùng scope `transactional`, Z2 `care`, Z3 `marketing`. Nếu nội dung marketing không được nhà cung cấp duyệt, tích hợp live phải gắn `BLOCKED_BY_PROVIDER_POLICY`.

Luồng Z2 nhắc lịch:

```mermaid
flowchart LR
 A[Lịch hẹn giả] --> B{Consent care và UID test?}
 B -- Không --> X[BLOCKED + audit]
 B -- Có --> C{Mẫu chăm sóc giả khớp mục đích?}
 C -- Không --> X
 C -- Có --> D[Render giờ và địa điểm]
 D --> E[Outbox]
 E --> F[Mock provider + audit]
```

Luồng Z3 sự kiện:

```mermaid
flowchart LR
 A[Sự kiện giả] --> B{Opt-in marketing, không opt-out?}
 B -- Không --> X[BLOCKED + audit]
 B -- Có --> C{Mẫu Hậu mãi được duyệt cho mục đích thật?}
 C -- Không khi live --> P[BLOCKED_BY_PROVIDER_POLICY]
 C -- Mock giả định --> D[Render link example.invalid]
 D --> E[Outbox mock]
 E --> F[MOCK_SENT + audit]
```
