# Phase 4 — nghiên cứu Facebook Messenger

Tra cứu 08/10/2026. [Bộ sưu tập API do Meta công bố](https://www.postman.com/meta/messenger-platform-api/documentation/iyp204x/messenger-platform-api) nêu rõ cần Facebook Page, Meta App, quyền `pages_messaging`, Page access token do người có tác vụ `MESSAGE` cấp. Send API sử dụng **Page-scoped ID (PSID)** của người đã nhắn Page; tên Facebook, URL profile, email hoặc SĐT trong CRM không tự biến thành PSID. Người nhận phải nhắn Page trong 24 giờ gần nhất hoặc đã đồng ý nhận ngoài cửa sổ chuẩn theo cơ chế được Meta cho phép. Không dùng Messenger để chủ động marketing ngoài quyền đó. Các loại ngoại lệ, app review và chính sách cụ thể phải kiểm tra trong App Dashboard hiện hành trước live.

[Meta Apps](https://developers.facebook.com/apps/) là nơi quản lý App, quyền, token và chế độ Live. [Tài liệu Messenger Platform](https://developers.facebook.com/docs/messenger-platform/) là nguồn chính nhưng trong phiên tra cứu trang không trả được nội dung; do đó chưa xác minh chi tiết webhook signature, rate limit, policy ngoại lệ và giá. Không gán giá bằng 0. Cần Page admin và nhóm pháp lý/marketing xác nhận nội dung, consent, opt-out.

| Use case | Zalo | Messenger |
|---|---|---|
| Xác nhận đăng ký | ZBS Giao dịch với mẫu duyệt qua UID/SĐT có điều kiện | Chỉ khi người đăng ký đã nhắn Page/được quyền phù hợp; cần PSID |
| Nhắc lịch/chăm sóc | ZBS hoặc Tin Tư vấn nếu còn cửa sổ hợp lệ | Cần PSID và cửa sổ 24 giờ hoặc ngoại lệ được phê duyệt |
| Sự kiện/khóa học | ZBS Hậu mãi/Broadcast đúng chính sách | Không mặc định được gửi quảng cáo tới toàn bộ CRM; cần kênh/cơ chế riêng được Meta cho phép |

Thứ tự đề xuất: Zalo mock → Zalo staging có tài khoản/consent → Messenger nghiên cứu quyền và luồng PSID → Messenger staging; không làm Messenger live khi Zalo chưa có go/no-go.
