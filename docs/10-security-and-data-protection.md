# Bảo vệ dữ liệu và kiểm soát gửi

Nguồn dữ liệu demo chỉ là `fixtures/*.synthetic.json`. `Zalo_Data.txt` có dữ liệu giống SĐT, chưa chứng minh là test; giữ nguyên, ignore Git, không đưa vào engine. Không đọc DB CRM trong module. Mọi recipient Zalo bắt buộc mẫu `TEST_ZALO_UID_###`; Facebook fixture dùng `TEST_MESSENGER_PSID_001`.

Chế độ duy nhất engine chấp nhận: `AUTOMSG_ENABLED=false`, `AUTOMSG_DRY_RUN=true`, `AUTOMSG_PROVIDER_MODE=mock`. Bất kỳ giá trị khác đều ném lỗi trước khi xử lý. Mã không có outbound HTTP client. Kiểm soát: scope consent, opt-out, template khớp mục đích, tham số có mặt và giới hạn độ dài, escape HTML, giới hạn mock nội bộ 3 tin/ngày/UID, idempotency và audit. Không lưu token.

Outbox chỉ chứa dữ liệu giả nhưng vẫn được ignore Git. Nếu thay bằng dữ liệu thật, cần mã hóa lúc lưu, retention, xóa theo yêu cầu, phân quyền và log không PII. Cần đánh giá cơ sở pháp lý, thông báo mục đích, cơ chế từ chối nhận tin, xử lý trẻ vị thành niên và hợp đồng với nhà cung cấp trước triển khai. Không đăng ký cron thật, không gửi hàng loạt.

`.htaccess` chặn truy cập HTTP vào toàn bộ `automessage/` khi Apache cho phép override. Nếu triển khai trên Apache với `AllowOverride None`, phải thêm quy tắc `<Directory /var/www/cusc/automessage>Require all denied</Directory>` vào VirtualHost hoặc đặt package ngoài webroot. CLI vẫn chạy qua filesystem.

Các cấu hình/credential cũ của repository cần chủ sở hữu rà soát và thay mới trước production; tài liệu này không sao chép giá trị đó.
