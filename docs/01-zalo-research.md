# Phase 1 — nghiên cứu Zalo 2026

Tra cứu 08/10/2026 từ trang chính thức. [Tổng quan tin nhắn OA](https://oa.zalo.me/home/documents/vie/guides/tong-quan-cac-loai-tin-nhan-tren-zalo-official-account-_3651713298729094511) ghi hiệu lực 01/01/2026. [Thông báo ZBS](https://zalo.solutions/news/thong-bao-hop-nhat-dinh-nghia-tin-uid-va-zns-thanh-zbs-template-message/cp1zx4bq8mzhhszgz0br1ocd) công bố hợp nhất ZNS và UID cũ thành ZBS Template Message. Không thiết kế tích hợp mới dựa trên API ZNS/UID cũ.

## Tài khoản và phương thức

[Hướng dẫn OA](https://oa.zalo.me/home/documents/vie/guides/khoi-tao-zalo-official-account_61) phân biệt Hồ sơ quảng cáo (không có nhắn tin/Broadcast) và OA Doanh nghiệp xác thực (cần giấy phép và xác thực). Trung tâm tuyển sinh nên do pháp nhân quản lý OA Doanh nghiệp xác thực. OA Test kỹ thuật đòi ít nhất một OA chính thức đã xác thực, giới hạn 100 người quan tâm theo [hướng dẫn OA Test](https://oa.zalo.me/home/documents/vie/guides/tao-tai-khoan-oa-thu-nghiem-ky-thuat_4023591696049457534).

| Phương thức | Người nhận và điều kiện | Công cụ/giới hạn đã xác minh |
|---|---|---|
| Tin Tư vấn | UID gắn với OA, đã tương tác và không chặn OA | OA Manager trong 365 ngày sau tương tác; OA OpenAPI trong 7 ngày. Miễn phí trong 48 giờ, ngoài 48 giờ có phí. Không dùng để chủ động quảng cáo. |
| Broadcast | Người đang quan tâm OA | Theo trang Zalo, chỉ gửi bằng OA Manager Web; khung 06:00–19:59, theo hạn mức gói. Không coi là API automation. |
| ZBS Template Message | UID hoặc SĐT; template Giao dịch/Hậu mãi được kiểm duyệt | OpenAPI gửi UID/SĐT có tài liệu trên Zalo Developers, nhưng cần tài khoản/ủy quyền/template thật và xác nhận payload hiện hành. |

SĐT trong CRM **không phải UID** và không cho phép tự tìm UID. Hướng SĐT chỉ có thể đánh giá với ZBS template đã duyệt, mục đích hợp lệ và quyền người nhận. UID cần thu qua tương tác OA/widget/webhook hợp lệ và ánh xạ có kiểm soát. [Zalo Developers](https://developers.zalo.me/docs/) hiện liệt kê nhánh OA OpenAPI và ZBS, nhưng một số chi tiết API đòi đăng nhập; chưa kiểm chứng endpoint, OAuth token lifetime, chữ ký webhook hay payload. Vì thế **không có real adapter**.

## Ma trận use case

| Use case | Phương thức khả thi cần xác nhận | Điều kiện người nhận | Template/consent | API/quyền | Phí | Giới hạn | Mức khả thi |
|---|---|---|---|---|---|---|---|
| Xác nhận đăng ký | ZBS Giao dịch qua UID hoặc SĐT | Đăng ký có thật, định danh đúng | Mẫu duyệt, mục đích giao dịch | OA xác thực, gói/API và ZBS account | Theo mẫu/luồng | Quota tài khoản | Mock chạy; live blocked |
| Nhắc lịch/chăm sóc | ZBS Giao dịch/CSKH tùy nội dung; Tin Tư vấn nếu do khách yêu cầu và còn cửa sổ | Consent, định danh, trạng thái tương tác nếu tư vấn | Mẫu duyệt nếu ZBS | Như trên | Theo luồng | Cửa sổ 7 ngày OpenAPI cho Tư vấn | Mock chạy; live blocked |
| Sự kiện/khóa học | ZBS Hậu mãi nếu được duyệt; Broadcast trên OAM cho follower | Opt-in marketing, không opt-out | Mẫu Hậu mãi duyệt hoặc nội dung Broadcast hợp lệ | ZBS API nếu hậu mãi; OAM nếu Broadcast | Theo mẫu/gói | Quota, chống spam, giờ Broadcast | Mock chạy; live blocked |

Các mức quota ZBS 2026 và nhận tin Hậu mãi được Zalo thay đổi; xem [thông báo ZBS](https://zalo.solutions/news/thong-bao-hop-nhat-dinh-nghia-tin-uid-va-zns-thanh-zbs-template-message/cp1zx4bq8mzhhszgz0br1ocd). Không hardcode hạn mức nhà cung cấp trong demo. `LOCAL_RATE_LIMIT` 3 tin/ngày/người nhận chỉ là giới hạn nội bộ của mock.

## So sánh cách tích hợp

Trực tiếp OpenAPI cho phép kiểm soát luồng dữ liệu và audit nhưng CUSC phải tự duy trì OAuth/refresh token, webhook HTTPS, retry và cập nhật chính sách. Qua đối tác được ủy quyền có thể giảm phần vận hành API nhưng cần hợp đồng, đánh giá xử lý dữ liệu, biểu phí trung gian, khả năng xuất log và quyền rút lại; chưa có đối tác/giá được xác minh. Demo hiện chọn provider mock để không phụ thuộc tài khoản.

Nguồn bổ sung: [bảng giá OA](https://zalo.solutions/oa/pricing), [bảng giá ZBS](https://zalo.solutions/business-message/pricing). Chi tiết chi phí trong [12-api-account-cost-permissions.md](12-api-account-cost-permissions.md).
