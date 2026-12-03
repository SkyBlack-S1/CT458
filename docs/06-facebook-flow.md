# Luồng Messenger dự kiến

Xem `../diagrams/crm-facebook.mmd`. Người dùng chủ động nhắn Page → webhook đã xác minh → liên kết PSID với CRM contact theo consent → kiểm tra cửa sổ/quyền/opt-out → outbox → Send API → đối soát phản hồi/webhook. Nếu thiếu PSID hoặc cửa sổ/ngoại lệ, ghi `BLOCKED_BY_PROVIDER_POLICY`.

```mermaid
flowchart LR
 U[User messages Page] --> W[Verified webhook]
 W --> I[Consent-based PSID mapping]
 I --> G{Permission and 24h window or approved exception?}
 G -- No --> B[BLOCKED]
 G -- Yes --> Q[Outbox]
 Q --> M[Meta Send API in future staging]
 M --> A[Status and audit]
```

Không có webhook hay PSID thực trong demo hiện tại.
