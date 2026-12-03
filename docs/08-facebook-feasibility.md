# Đánh giá Messenger

Trạng thái: **BLOCKED_FOR_LIVE_INTEGRATION**; mock Messenger cũng chưa làm. Cần Page do CUSC quản lý, Meta App, quyền `pages_messaging`/MESSAGE, Page token, PSID lấy hợp lệ, webhook HTTPS, App Review/Live Mode nếu Meta yêu cầu, consent và phân loại nội dung. Chi phí Meta/đối tác, rate limit và chính sách ngoại lệ hiện chưa xác minh.

Go/no-go tương tự Zalo nhưng thêm kiểm tra 24 giờ từ tương tác mới nhất. Nếu mục đích chính là chiến dịch tuyển sinh, không chọn Messenger Send API chỉ dựa trên danh sách số điện thoại CRM. Ưu tiên Zalo ZBS có mẫu được duyệt nếu dữ liệu và mục đích cho phép; chọn Messenger cho hỗ trợ người đã chủ động nhắn Page và có PSID.
